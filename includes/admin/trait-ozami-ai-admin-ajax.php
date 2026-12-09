<?php
/**
 * AJAX handlers for the settings screen: knowledge base builder, tests.
 *
 * @package OzamiAIChatbot
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Custom tables; direct queries are intentional.
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

/**
 * AJAX handlers for the settings screen: knowledge base builder, tests.
 */
trait Ozami_AI_Admin_Ajax {

	/**
	 * AJAX: list sources.
	 */
	public static function ajax_sources() {
		check_ajax_referer( 'ozami_ai_admin' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'Not allowed.', 'ozami-ai-chatbot' ), 403 );
		}
		$keys = Ozami_AI_Indexer::sources();
		if ( ! $keys ) {
			wp_send_json_error( __( 'No published content found. Tick a content type and save first.', 'ozami-ai-chatbot' ) );
		}
		wp_send_json_success( $keys );
	}

	/**
	 * AJAX: index a small batch.
	 */
	public static function ajax_index() {
		check_ajax_referer( 'ozami_ai_admin' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'Not allowed.', 'ozami-ai-chatbot' ), 403 );
		}
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 180); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Squiz.PHP.DiscouragedFunctions.Discouraged -- Some hosts disable it.
		}
		$valid = Ozami_AI_Indexer::sources();
		$keys  = isset( $_POST['keys'] ) ? array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['keys'] ) ) : array();
		$out   = array();
		foreach ( array_slice( $keys, 0, 5 ) as $key ) {
			if ( ! in_array( $key, $valid, true ) ) {
				continue;
			}
			$n     = Ozami_AI_Indexer::index_source( $key );
			$data  = is_wp_error( $n ) && is_array( $n->get_error_data() ) ? $n->get_error_data() : array();
			$type  = isset( $data['type'] ) ? $data['type'] : '';
			$stop  = in_array( $type, array( 'payment_setup', 'auth', 'billing', 'model' ), true );
			$out[] = is_wp_error( $n )
				? array(
					'key'     => $key,
					'error'   => $n->get_error_message(),
					// When the AI service cannot continue (no payment method, wrong key, no credit), every other page
					// would fail the same way: tell the browser to stop and show one clear message.
					'stop'    => $stop,
					'message' => $stop ? ozami_ai_alert_message( array( 'service' => isset( $data['service'] ) ? $data['service'] : ozami_ai_provider(), 'type' => $type, 'code' => 0) ) : '',
				)
				: array(
					'key'    => $key,
					'chunks' => $n,
				);
		}
		wp_send_json_success( $out );
	}

	/**
	 * AJAX: finish build.
	 */
	public static function ajax_finish() {
		check_ajax_referer( 'ozami_ai_admin' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'Not allowed.', 'ozami-ai-chatbot' ), 403 );
		}
		Ozami_AI_Indexer::cleanup();
		wp_send_json_success( array_merge( Ozami_AI_Indexer::stats(), array( 'html' => self::stats_html() ) ) );
	}

	/**
	 * AJAX: send a test email.
	 */
	public static function ajax_test_email() {
		check_ajax_referer( 'ozami_ai_admin' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'Not allowed.', 'ozami-ai-chatbot' ), 403 );
		}
		$to = ozami_ai_support_emails();
		if ( wp_mail( $to, 'Ozami AI Chatbot - ' . __( 'Test email', 'ozami-ai-chatbot' ), __( 'If you can read this, chatbot support emails will reach you.', 'ozami-ai-chatbot' ) ) ) {
			update_option( 'ozami_ai_test_email_ok', 1, false );
			/* translators: %s: email address */
			wp_send_json_success( sprintf( __( 'Test email sent to %s. Check the inbox (and spam folder).', 'ozami-ai-chatbot' ), implode( ', ', $to ) ) );
		}
		wp_send_json_error( __( 'WordPress couldn’t send the email. Install an SMTP plugin such as WP Mail SMTP and try again.', 'ozami-ai-chatbot' ) );
	}

	/**
	 * "Test chatbot": run one question through every step a visitor's question takes,
	 * timing each step, so the owner can see exactly where it fails or is slow.
	 */
	public static function ajax_test_chat() {
		check_ajax_referer( 'ozami_ai_admin' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'Not allowed.', 'ozami-ai-chatbot' ), 403 );
		}
		$q = isset( $_POST['question'] ) ? sanitize_text_field( wp_unslash( $_POST['question'] ) ) : '';
		$q = '' !== $q ? mb_substr( $q, 0, 500) : __( 'What does this website offer?', 'ozami-ai-chatbot' );
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 120); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Squiz.PHP.DiscouragedFunctions.Discouraged -- Some hosts disable it.
		}
		$steps = array();
		$step  = function ( $label, $ok, $start, $detail = '' ) use ( &$steps ) {
			$steps[] = array(
				'label'  => $label,
				'ok'     => $ok,
				'time'   => round( microtime( true ) - $start, 1 ),
				'detail' => $detail,
			);
		};
		$finish = function ( $answer = '' ) use ( &$steps ) {
			wp_send_json_success( array( 'steps' => $steps, 'answer' => $answer ) );
		};

		// 1) Can this server reach the AI provider, and is the key accepted?
		$provider = ozami_ai_provider();
		$name     = ozami_ai_service_name( $provider );
		$t        = microtime( true );
		if ( ozami_ai_use_core() ) {
			$ok = ozami_ai_core_ready() ? true : new WP_Error( 'nocore', __( 'No AI provider is connected in WordPress yet.', 'ozami-ai-chatbot' ) );
			$step( __( 'Connect to WordPress AI', 'ozami-ai-chatbot' ), true === $ok, $t, is_wp_error( $ok ) ? $ok->get_error_message() : '' );
		} else {
			$ok = ozami_ai_provider_key( $provider ) ? Ozami_AI_API::check_key( $provider, ozami_ai_provider_key( $provider ) ) : new WP_Error( 'nokey', __( 'No API key saved.', 'ozami-ai-chatbot' ) );
			/* translators: %s: AI service name */
			$step( sprintf( __( 'Connect to %s', 'ozami-ai-chatbot' ), $name ), true === $ok, $t, is_wp_error( $ok ) ? $ok->get_error_message() : '' );
		}
		if ( true !== $ok ) {
			$finish();
		}

		// 2) Search the knowledge base (same as the chatbot).
		Ozami_AI_API::set_deadline( 60);
		$t       = microtime( true );
		$results = Ozami_AI_Indexer::search( $q, 5, array() );
		if ( is_wp_error( $results ) ) {
			$step( __( 'Search your content', 'ozami-ai-chatbot' ), false, $t, $results->get_error_message() );
			$finish();
		}
		$smart    = Ozami_AI_Indexer::use_smart_search();
		$min      = ozami_ai_min_score( ozami_ai_score_family( get_option( 'ozami_ai_index_model', '' ) ) );
		$relevant = array_values( array_filter( $results, function ( $r ) use ( $min ) {
			return ( isset( $r['mode'] ) && 'keyword' === $r['mode'] ) || $r['score'] >= $min;
		} ) );
		$titles   = implode( ', ', array_unique( wp_list_pluck( $relevant, 'title' ) ) );
		$engine = $smart ? ozami_ai_search_engine_name() : __( 'keyword search', 'ozami-ai-chatbot' );
		/* translators: 1: number of sections, 2: search mode, 3: page titles */
		$found = sprintf( __( '%1$d matching sections found with %2$s: %3$s', 'ozami-ai-chatbot' ), count( $relevant ), $engine, $titles );
		$step( __( 'Search your content', 'ozami-ai-chatbot' ), (bool) $relevant, $t, $relevant
			? $found
			: __( 'Nothing on your site matched this question, so a visitor would see the contact form. Try one your pages can answer.', 'ozami-ai-chatbot' ) );
		if ( ! $relevant ) {
			$finish();
		}

		// 3) Write the answer.
		$t      = microtime( true );
		$answer = Ozami_AI_API::answer( $q, $relevant, array() );
		Ozami_AI_API::set_deadline( 0);
		if ( is_wp_error( $answer ) ) {
			$step( __( 'Write the answer', 'ozami-ai-chatbot' ), false, $t, $answer->get_error_message() );
			$finish();
		}
		$no = false !== strpos( (string) $answer, OZAMI_AI_NO_ANSWER );
		$step( __( 'Write the answer', 'ozami-ai-chatbot' ), ! $no, $t, $no ? __( 'The AI read the matching sections, but they don’t answer this question, so a visitor would see the contact form.', 'ozami-ai-chatbot' ) : '' );
		$finish( $no ? '' : $answer );
	}
}
