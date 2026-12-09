<?php

/**
 * Public REST endpoints used by the chat widget.
 *
 * @package OzamiAIChatbot
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * REST controller: /wp-json/ozami-ai/v1/chat and /lead
 */
class Ozami_AI_REST {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/**
	 * Register routes. Both are public (visitors are not logged in); they are
	 * protected by a same-site check, rate limiting and input validation.
	 */
	public static function routes() {
		register_rest_route(
			'ozami-ai/v1',
			'/chat',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'chat' ),
				'permission_callback' => '__return_true',
				// Reject oversized or malformed input early.
				'args'                => array(
					'message' => array(
						'type'      => 'string',
						'required'  => true,
						'minLength' => 1,
						'maxLength' => 1000,
					),
					'history' => array(
						'type'     => 'array',
						'maxItems' => 20,
						'default'  => array(),
						'items'    => self::message_schema(),
					),
					'chat_id' => array(
						'type'      => 'string',
						'default'   => '',
						'maxLength' => 32,
					),
				),
			)
		);
		register_rest_route(
			'ozami-ai/v1',
			'/feedback',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'feedback' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'id'    => array(
						'type'     => 'integer',
						'required' => true,
						'minimum'  => 1,
					),
					'token' => array(
						'type'      => 'string',
						'required'  => true,
						'maxLength' => 32,
					),
					'value' => array(
						'type'     => 'integer',
						'required' => true,
						'enum'     => array( 1, -1 ),
					),
				),
			)
		);
		// Used by the admin "Test chatbot" to check that visitors' browsers can reach the chat route.
		register_rest_route(
			'ozami-ai/v1',
			'/ping',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'ping' ),
				'permission_callback' => '__return_true',
			)
		);
		register_rest_route(
			'ozami-ai/v1',
			'/lead',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'lead' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'name'        => array(
						'type'      => 'string',
						'required'  => true,
						'maxLength' => 100,
					),
					'email'       => array(
						'type'      => 'string',
						'required'  => true,
						'maxLength' => 200,
					),
					'phone'       => array(
						'type'      => 'string',
						'maxLength' => 40,
					),
					'requirement' => array(
						'type'      => 'string',
						'required'  => true,
						'maxLength' => 3000,
					),
					'pageUrl'     => array(
						'type'      => 'string',
						'maxLength' => 2000,
					),
					'ozami_confirm' => array( // Honeypot (an unusual name, so browsers and password managers don't autofill it).
						'type'      => 'string',
						'maxLength' => 500,
					),
					'transcript'  => array(
						'type'     => 'array',
						'maxItems' => 40,
						'default'  => array(),
						'items'    => self::message_schema(),
					),
				),
			)
		);
	}

	/**
	 * Schema for one chat message sent by the widget.
	 *
	 * @return array
	 */
	private static function message_schema() {
		return array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'properties'           => array(
				'role'    => array(
					'type' => 'string',
					'enum' => array( 'user', 'assistant' ),
				),
				'content' => array(
					'type'      => 'string',
					'maxLength' => 4000,
				),
			),
		);
	}

	/**
	 * Allow browser requests only from this website.
	 *
	 * @return bool
	 */
	private static function same_site() {
		$origin = isset( $_SERVER['HTTP_ORIGIN'] ) ? esc_url_raw( wp_unslash( $_SERVER['HTTP_ORIGIN'] ) ) : '';
		if ( '' === $origin ) {
			return true;
		}
		$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$from = (string) wp_parse_url( $origin, PHP_URL_HOST );
		return '' !== $from && preg_replace( '/^www\./', '', strtolower( $from ) ) === preg_replace( '/^www\./', '', strtolower( $host ) );
	}

	/**
	 * Simple per-visitor rate limit.
	 *
	 * @param string $bucket  Bucket name.
	 * @param int    $max     Max requests.
	 * @param int    $seconds Window.
	 * @return bool True when limited.
	 */
	private static function limited( $bucket, $max, $seconds ) {
		$key = 'ozami_ai_rl_' . $bucket . '_' . md5( ozami_ai_client_ip() );
		$n   = (int) get_transient( $key );
		if ( $n >= $max ) {
			return true;
		}
		set_transient( $key, $n + 1, $seconds );
		return false;
	}

	/**
	 * Response when the AI service can't be used right now: show the contact form.
	 *
	 * @return array
	 */
	private static function unavailable() {
		return array(
			'handoff' => true,
			'answer'  => '',
			'reason'  => 'unavailable',
		);
	}

	/**
	 * Error response.
	 *
	 * @param string $msg    Message.
	 * @param int    $status HTTP status.
	 * @return WP_REST_Response
	 */
	private static function error( $msg, $status ) {
		return new WP_REST_Response( array( 'error' => $msg ), $status );
	}

	/**
	 * Answer a visitor question.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|array
	 */
	public static function chat( WP_REST_Request $req ) {
		if ( ! self::same_site() ) {
			return self::error( __( 'Not allowed.', 'ozami-ai-chatbot' ), 403 );
		}
		if ( ! ozami_ai_is_ready() ) {
			return self::error( __( 'The chatbot is not set up yet.', 'ozami-ai-chatbot' ), 503 );
		}
		$message = mb_substr( trim( sanitize_textarea_field( (string) $req->get_param( 'message' ) ) ), 0, 1000);
		if ( '' === $message ) {
			return self::error( __( 'Please type a message.', 'ozami-ai-chatbot' ), 400);
		}
		if ( self::limited( 'chat', (int) apply_filters( 'ozami_ai_visitor_chat_limit', 20), MINUTE_IN_SECONDS ) ) {
			return self::error( __( 'Too many messages, please wait a minute.', 'ozami-ai-chatbot' ), 429 );
		}
		// One visitor can't use up the whole site's daily allowance.
		if ( self::limited( 'chatday', (int) apply_filters( 'ozami_ai_visitor_daily_chat_limit', 150), DAY_IN_SECONDS ) ) {
			return self::error( __( 'The daily message limit has been reached. Please try again tomorrow or contact us.', 'ozami-ai-chatbot' ), 429 );
		}
		// Site-wide daily limit reached: don't call the AI, offer the contact form instead.
		if ( ! ozami_ai_daily_allow( 'chat' ) ) {
			return array(
				'handoff' => true,
				'answer'  => '',
			);
		}
		$history = $req->get_param( 'history' );
		$history = is_array( $history ) ? $history : array();

		// Give up after a time budget so the widget never hangs on "Typing...".
		$budget = (int) apply_filters( 'ozami_ai_chat_time_budget', 40);
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( $budget + 20); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Squiz.PHP.DiscouragedFunctions.Discouraged -- Some hosts disable it.
		}
		Ozami_AI_API::set_deadline( $budget );

		$results = Ozami_AI_Indexer::search( $message, 5, $history );
		if ( is_wp_error( $results ) ) {
			ozami_ai_log( $results->get_error_message() );
			// The AI service failed (out of credit, invalid key, outage...): the admin gets an alert,
			// and the visitor is offered the contact form instead of an error.
			return self::unavailable();
		}
		// Strictness of the engine that built the index being searched (each scores on its own scale).
		$min      = ozami_ai_min_score( ozami_ai_score_family( get_option( 'ozami_ai_index_model', '' ) ) );
		$relevant = array_values(
			array_filter(
				$results,
				function ( $r ) use ( $min ) {
					// Match strictness applies to smart search scores (0-1). Keyword search
					// results are already filtered; Claude decides whether they answer the question.
					return ( isset( $r['mode'] ) && 'keyword' === $r['mode'] ) || $r['score'] >= $min;
				}
			)
		);

		$response = array(
			'handoff' => true,
			'answer'  => '',
		);
		if ( $relevant ) {
			$answer = Ozami_AI_API::answer( $message, $relevant, $history );
			if ( is_wp_error( $answer ) ) {
				ozami_ai_log( $answer->get_error_message() );
				return self::unavailable();
			}
			if ( '' !== $answer && false === strpos( $answer, OZAMI_AI_NO_ANSWER ) ) {
				$response = array(
					'handoff' => false,
					'answer'  => $answer,
				);
			}
		}

		// Log the question and return the ids the widget needs for thumbs up/down.
		$logged = Ozami_AI_Insights::log( $message, empty( $response['handoff'] ) );
		if ( $logged ) {
			$response['qid']   = $logged['id'];
			$response['qtok']  = $logged['token'];
		}

		/**
		 * Fires after every chat exchange (add-ons can log questions for analytics).
		 *
		 * @param string $message  Visitor question.
		 * @param array  $response Response sent to the widget.
		 * @param array  $relevant Matched content.
		 * @param string $chat_id  Random id the widget made for this chat (empty if none): questions with the same id are one chat.
		 */
		$chat_id = (string) $req->get_param( 'chat_id' );
		$chat_id = preg_match( '/^[a-f0-9]{8,32}$/', $chat_id ) ? $chat_id : '';
		do_action( 'ozami_ai_chat_completed', $message, $response, $relevant, $chat_id );

		/**
		 * Filter the response sent to the chat widget.
		 *
		 * @param array  $response Response.
		 * @param string $message  Question.
		 */
		return apply_filters( 'ozami_ai_chat_response', $response, $message );
	}

	/**
	 * Thumbs up / down on an answer.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|array
	 */
	public static function feedback( WP_REST_Request $req ) {
		if ( ! self::same_site() ) {
			return self::error( __( 'Not allowed.', 'ozami-ai-chatbot' ), 403 );
		}
		if ( self::limited( 'feedback', 30, MINUTE_IN_SECONDS ) ) {
			return self::error( __( 'Too many requests, please try later.', 'ozami-ai-chatbot' ), 429 );
		}
		Ozami_AI_Insights::feedback( (int) $req->get_param( 'id' ), sanitize_text_field( (string) $req->get_param( 'token' ) ), (int) $req->get_param( 'value' ) );
		return array( 'ok' => true );
	}

	/**
	 * Reachability check (no AI call, nothing stored).
	 *
	 * @return WP_REST_Response|array
	 */
	public static function ping() {
		if ( ! self::same_site() ) {
			return self::error( __( 'Not allowed.', 'ozami-ai-chatbot' ), 403 );
		}
		return array( 'ok' => true );
	}

	/**
	 * Save a support request and email it to the support team.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|array
	 */
	public static function lead( WP_REST_Request $req ) {
		global $wpdb;
		if ( ! self::same_site() ) {
			return self::error( __( 'Not allowed.', 'ozami-ai-chatbot' ), 403 );
		}
		if ( $req->get_param( 'ozami_confirm' ) ) { // Honeypot: only spam bots fill this hidden field.
			return array( 'ok' => true );
		}
		$lead = array(
			'name'        => mb_substr( sanitize_text_field( (string) $req->get_param( 'name' ) ), 0, 100),
			'email'       => sanitize_email( trim( (string) $req->get_param( 'email' ) ) ),
			'phone'       => mb_substr( sanitize_text_field( (string) $req->get_param( 'phone' ) ), 0, 40),
			'requirement' => mb_substr( sanitize_textarea_field( (string) $req->get_param( 'requirement' ) ), 0, 3000),
			'page_url'    => esc_url_raw( (string) $req->get_param( 'pageUrl' ) ),
		);
		// An address that sanitizing had to change (for example one with a line break and extra header text) is rejected, not repaired.
		if ( ! $lead['name'] || ! is_email( $lead['email'] ) || trim( (string) $req->get_param( 'email' ) ) !== $lead['email'] || ! $lead['requirement'] ) {
			return self::error( __( 'Please enter your name, a valid email and your requirement.', 'ozami-ai-chatbot' ), 400);
		}
		// Limits count real submissions only, so a mistyped email doesn't use up the visitor's allowance.
		if ( self::limited( 'lead', (int) apply_filters( 'ozami_ai_visitor_lead_limit', 3 ), 10 * MINUTE_IN_SECONDS ) ) {
			return self::error( __( 'Too many requests, please try later.', 'ozami-ai-chatbot' ), 429 );
		}
		if ( ! ozami_ai_daily_allow( 'lead' ) ) {
			return self::error( __( 'We’re getting a lot of requests right now. Please try again tomorrow or contact us another way.', 'ozami-ai-chatbot' ), 429 );
		}

		$transcript = array();
		$raw        = $req->get_param( 'transcript' );
		foreach ( array_slice( is_array( $raw ) ? $raw : array(), -12 ) as $m ) {
			if ( is_array( $m ) && isset( $m['content'] ) ) {
				$transcript[] = array(
					'role'    => ( isset( $m['role'] ) && 'user' === $m['role'] ) ? 'Visitor' : 'Bot',
					'content' => mb_substr( sanitize_textarea_field( (string) $m['content'] ), 0, 1500),
				);
			}
		}

		// 1) Always save in WordPress so nothing is lost if email fails.
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- custom table.
			$wpdb->prefix . 'ozami_ai_leads',
			array(
				'created'     => current_time( 'mysql' ),
				'name'        => $lead['name'],
				'email'       => $lead['email'],
				'phone'       => $lead['phone'],
				'requirement' => $lead['requirement'],
				'transcript'  => wp_json_encode( $transcript ),
				'page_url'    => $lead['page_url'],
			),
			array( '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
		);
		$lead_id = (int) $wpdb->insert_id;

		// 2) Email the support team.
		$convo = '';
		foreach ( $transcript as $m ) {
			$text = nl2br( esc_html( $m['content'] ) );
			if ( 'Bot' === $m['role'] ) {
				$text = make_clickable( $text ); // The bot's "More info" links are clickable; links typed by visitors stay plain text.
			}
			$convo .= '<p><b>' . esc_html( $m['role'] ) . ':</b> ' . $text . '</p>';
		}
		$body = '<h2>' . esc_html__( 'New request from the website chatbot', 'ozami-ai-chatbot' ) . '</h2>'
			. '<p>' . esc_html__( 'The chatbot could not answer this visitor, so they left their details.', 'ozami-ai-chatbot' ) . '</p>'
			. '<p><b>' . esc_html__( 'Name', 'ozami-ai-chatbot' ) . ':</b> ' . esc_html( $lead['name'] )
			. '<br><b>' . esc_html__( 'Email', 'ozami-ai-chatbot' ) . ':</b> ' . esc_html( $lead['email'] )
			. '<br><b>' . esc_html__( 'Phone', 'ozami-ai-chatbot' ) . ':</b> ' . ( $lead['phone'] ? esc_html( $lead['phone'] ) : '-' )
			. '<br><b>' . esc_html__( 'Page', 'ozami-ai-chatbot' ) . ':</b> ' . ( $lead['page_url'] ? '<a href="' . esc_url( $lead['page_url'] ) . '">' . esc_html( $lead['page_url'] ) . '</a>' : '-' ) . '</p>'
			. '<h3>' . esc_html__( 'Requirement', 'ozami-ai-chatbot' ) . '</h3><p>' . nl2br( esc_html( $lead['requirement'] ) ) . '</p>'
			. '<h3>' . esc_html__( 'Chat transcript', 'ozami-ai-chatbot' ) . '</h3>' . ( $convo ? $convo : '<p>-</p>' )
			. '<p style="color:#888">' . esc_html__( 'Reply to this email to answer the visitor directly.', 'ozami-ai-chatbot' ) . '</p>';

		/**
		 * Filter who receives support request emails.
		 *
		 * @param string|string[] $to   Recipient(s).
		 * @param array           $lead Lead data.
		 */
		$to = apply_filters( 'ozami_ai_lead_recipients', ozami_ai_support_emails(), $lead );

		/* translators: %s: visitor name */
		$subject = get_bloginfo( 'name' ) . ' ' . sprintf( __( 'AI Chatbot request from %s', 'ozami-ai-chatbot' ), $lead['name'] );
		$sent    = wp_mail( $to, $subject, $body, array( 'Content-Type: text/html; charset=UTF-8', 'Reply-To: ' . $lead['email'] ) );
		if ( $sent && $lead_id ) {
			$wpdb->update( $wpdb->prefix . 'ozami_ai_leads', array( 'emailed' => 1 ), array( 'id' => $lead_id ), array( '%d' ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table.
		}

		/**
		 * Fires after a support request is saved (add-ons can send it to Slack, a CRM, etc.).
		 *
		 * @param int   $lead_id    Lead ID.
		 * @param array $lead       Lead data.
		 * @param array $transcript Chat transcript.
		 */
		do_action( 'ozami_ai_lead_created', $lead_id, $lead, $transcript );

		return array( 'ok' => true );
	}
}
