<?php

/**
 * Admin screens: settings, knowledge base builder, support requests, privacy tools.
 *
 * @package OzamiAIChatbot
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Custom tables; direct queries are intentional.
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

/**
 * Admin.
 */
class Ozami_AI_Admin {
	use Ozami_AI_Admin_Pro;
	use Ozami_AI_Admin_Settings;
	use Ozami_AI_Admin_Ajax;
	use Ozami_AI_Admin_Requests;
	use Ozami_AI_Admin_Privacy;


	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'wp_ajax_ozami_ai_sources', array( __CLASS__, 'ajax_sources' ) );
		add_action( 'wp_ajax_ozami_ai_index', array( __CLASS__, 'ajax_index' ) );
		add_action( 'wp_ajax_ozami_ai_finish', array( __CLASS__, 'ajax_finish' ) );
		add_action( 'wp_ajax_ozami_ai_test_email', array( __CLASS__, 'ajax_test_email' ) );
		add_action( 'wp_ajax_ozami_ai_test_chat', array( __CLASS__, 'ajax_test_chat' ) );
		add_action( 'wp_ajax_ozami_ai_reveal_key', array( __CLASS__, 'ajax_reveal_key' ) );
		add_action( 'wp_ajax_ozami_ai_frontend_ok', array( __CLASS__, 'ajax_frontend_ok' ) );
		add_action( 'admin_post_ozami_ai_delete_lead', array( __CLASS__, 'delete_lead' ) );
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'register_eraser' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( OZAMI_AI_FILE ), array( __CLASS__, 'action_links' ) );
		add_filter( 'set-screen-option', array( __CLASS__, 'save_screen_option' ), 10, 3 );
		add_filter( 'admin_body_class', array( __CLASS__, 'body_class' ) );
		add_action( 'admin_init', array( __CLASS__, 'maybe_encrypt_keys' ), 20);
		add_action( 'admin_notices', array( __CLASS__, 'api_alert_notice' ) );
		add_action( 'admin_post_ozami_ai_dismiss_alert', array( __CLASS__, 'dismiss_alert' ) );
	}

	/**
	 * "Settings" link on the Plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=ozami-ai-chatbot' ) ) . '">' . esc_html__( 'Settings', 'ozami-ai-chatbot' ) . '</a>' );
		return $links;
	}

	/**
	 * Menu.
	 */
	public static function menu() {
		add_menu_page( __( 'Ozami AI Chatbot', 'ozami-ai-chatbot' ), __( 'Ozami AI Chatbot', 'ozami-ai-chatbot' ), 'manage_options', 'ozami-ai-chatbot', array( __CLASS__, 'page_settings' ), 'none' );
		add_submenu_page( 'ozami-ai-chatbot', __( 'Settings', 'ozami-ai-chatbot' ), __( 'Settings', 'ozami-ai-chatbot' ), 'manage_options', 'ozami-ai-chatbot', array( __CLASS__, 'page_settings' ) );
		$hook = add_submenu_page( 'ozami-ai-chatbot', __( 'Support Requests', 'ozami-ai-chatbot' ), __( 'Support Requests', 'ozami-ai-chatbot' ), 'manage_options', 'ozami-ai-leads', array( __CLASS__, 'page_leads' ) );
		add_action( 'load-' . $hook, array( __CLASS__, 'load_leads_page' ) );
		add_submenu_page( 'ozami-ai-chatbot', __( 'Questions', 'ozami-ai-chatbot' ), __( 'Questions', 'ozami-ai-chatbot' ), 'manage_options', 'ozami-ai-questions', array( 'Ozami_AI_Insights', 'page' ) );
		add_submenu_page( 'ozami-ai-chatbot', __( 'Pro', 'ozami-ai-chatbot' ), __( 'Pro', 'ozami-ai-chatbot' ), 'manage_options', 'ozami-ai-pro', array( __CLASS__, 'page_pro' ) );
	}

	/**
	 * Register the setting.
	 */
	public static function register() {
		register_setting(
			'ozami_ai',
			'ozami_ai_settings',
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
			)
		);
	}

	/**
	 * Point at "Build knowledge base" right after settings were saved, when an API key was just added or
	 * changed, or when the knowledge base is empty or out of date.
	 *
	 * @return bool
	 */
	private static function highlight_build() {
		if ( empty( $_GET['settings-updated'] ) || ! ozami_ai_is_ready() ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display flag.
			return false;
		}
		$key   = 'ozami_ai_key_saved_' . get_current_user_id();
		$saved = (bool) get_transient( $key );
		if ( $saved ) {
			delete_transient( $key ); // Show once.
		}
		return $saved || 0 === Ozami_AI_Indexer::stats()['chunks'] || Ozami_AI_Indexer::needs_rebuild();
	}

	/**
	 * Admin CSS/JS on the plugin's own screens only.
	 *
	 * @param string $hook Current screen.
	 */
	public static function assets( $hook ) {
		if ( 'toplevel_page_ozami-ai-chatbot' !== $hook && false === strpos( $hook, 'ozami-ai-leads' ) && false === strpos( $hook, 'ozami-ai-questions' ) && false === strpos( $hook, 'ozami-ai-pro' ) ) {
			return;
		}
		wp_enqueue_style( 'ozami-ai-admin', OZAMI_AI_URL . 'assets/admin.css', array(), ozami_ai_asset_version( 'assets/admin.css' ) );
		wp_enqueue_script( 'ozami-ai-admin', OZAMI_AI_URL . 'assets/admin.js', array( 'jquery' ), ozami_ai_asset_version( 'assets/admin.js' ), true );
		wp_localize_script(
			'ozami-ai-admin',
			'OzamiAIAdmin',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'ozami_ai_admin' ),
				'restUrl' => esc_url_raw( rest_url( 'ozami-ai/v1/' ) ),
				// Right after saving settings, when the knowledge base still has to be built: point at the Build button.
				'highlightBuild' => self::highlight_build(),
				'buildEmpty'     => 0 === Ozami_AI_Indexer::stats()['chunks'] || Ozami_AI_Indexer::needs_rebuild(),
				'i18n'    => array(
					'checkingFront' => __( 'Checking that visitors\' browsers can reach the chat...', 'ozami-ai-chatbot' ),
					'frontOk'       => __( 'Visitors\' browsers can reach the chat on your website', 'ozami-ai-chatbot' ),
					'frontBad'      => __( 'Visitors\' browsers cannot reach the chat. A security plugin, firewall or theme may be blocking the REST API (/wp-json/). Ask your host or developer to allow requests to /wp-json/ozami-ai/v1/.', 'ozami-ai-chatbot' ),
					/* translators: 1: steps done, 2: total steps */
					'stepsDone'     => __( '%1$d of %2$d steps done. Finish them and you’re set.', 'ozami-ai-chatbot' ),
					'buildTip'      => __( 'Next step: click here to start learning your pages', 'ozami-ai-chatbot' ),
					'buildTipRefresh' => __( 'API key saved. Click here to refresh what the chatbot has learned', 'ozami-ai-chatbot' ),
					'collecting'    => __( 'Collecting pages...', 'ozami-ai-chatbot' ),
					/* translators: 1: pages done, 2: total pages */
					'progress'      => __( 'Reading pages... %1$d / %2$d', 'ozami-ai-chatbot' ),
					/* translators: %d: number of pages */
					'done'          => __( 'Done! %d pages learned.', 'ozami-ai-chatbot' ),
					/* translators: %d: number of errors */
					'errors'        => __( '%d errors (see log).', 'ozami-ai-chatbot' ),
					'timeout'       => __( 'A batch failed (server timeout?).', 'ozami-ai-chatbot' ),
					'testing'       => __( 'Testing... this can take up to a minute.', 'ozami-ai-chatbot' ),
					'testAnswer'    => __( 'Answer the visitor would see:', 'ozami-ai-chatbot' ),
					'testAllOk'     => __( 'All good. If the chatbot still doesn’t reply on your site, clear your browser and caching plugin and try again.', 'ozami-ai-chatbot' ),
					/* translators: %s: seconds */
					'seconds'       => __( '%s s', 'ozami-ai-chatbot' ),
					'testNoReply'   => __( 'Your server didn’t finish the test. It may be blocking outgoing connections, or PHP stopped the request (max_execution_time). Ask your host or check the PHP error log.', 'ozami-ai-chatbot' ),
					'mailFailed'    => __( 'Email failed:', 'ozami-ai-chatbot' ),
					'sendingEmail'  => __( 'Sending the test email…', 'ozami-ai-chatbot' ),
					'mailNoReply'   => __( 'The request did not finish. Please try again.', 'ozami-ai-chatbot' ),
					'confirmDelete' => __( 'Delete this support request? This cannot be undone.', 'ozami-ai-chatbot' ),
					'showKey'       => __( 'Show key', 'ozami-ai-chatbot' ),
					'hideKey'       => __( 'Hide key', 'ozami-ai-chatbot' ),
					'copied'        => __( 'Key copied to clipboard.', 'ozami-ai-chatbot' ),
					'copyFailed'    => __( 'Could not copy. Select the key and press Ctrl+C.', 'ozami-ai-chatbot' ),
					'revealFailed'  => __( 'Could not load the saved key.', 'ozami-ai-chatbot' ),
					'confirmBulk'   => __( 'Delete the selected support requests? This cannot be undone.', 'ozami-ai-chatbot' ),
					'veryLenient'   => __( 'Very lenient: answers almost everything, may go off-topic', 'ozami-ai-chatbot' ),
					'lenient'       => __( 'Lenient: answers more often', 'ozami-ai-chatbot' ),
					'balanced'      => __( 'Balanced (recommended)', 'ozami-ai-chatbot' ),
					'strict'        => __( 'Strict: sends more questions to support', 'ozami-ai-chatbot' ),
					'veryStrict'    => __( 'Very strict: only very close matches are answered', 'ozami-ai-chatbot' ),
				),
			)
		);
	}

	/**
	 * Sanitize settings.
	 *
	 * @param mixed $in Submitted values.
	 * @return array
	 */
	public static function sanitize( $in ) {
		$old = ozami_ai_settings();
		$in  = is_array( $in ) ? $in : array();
		// A hand-made request can send a list or an object where one text or number is expected: treat that as empty instead of failing.
		foreach ( $in as $k => $v ) {
			if ( ! in_array( $k, array( 'post_types', 'qa', 'exclude_ids', 'min_scores', 'starters_list' ), true ) && null !== $v && ! is_scalar( $v ) ) {
				$in[ $k ] = '';
			} elseif ( is_float( $v ) ) {
				$in[ $k ] = (string) $v; // A huge float cast straight to an integer raises a deprecation notice; as text it is fine.
			}
		}
		$get = function ( $key, $fallback = '' ) use ( $in ) {
			return isset( $in[$key] ) ? $in[$key] : $fallback;
		};

		// Models: dropdown value, or the custom ID when "custom" is chosen.
		$claude = sanitize_text_field( $get( 'claude_model_select', $old['claude_model'] ) );
		$claude = 'custom' === $claude ? ozami_ai_sanitize_model_id( $get( 'claude_model_custom' ) ) : ozami_ai_sanitize_model_id( $claude );
		$voyage = sanitize_text_field( $get( 'voyage_model_select', $old['voyage_model'] ) );
		$voyage = 'custom' === $voyage ? ozami_ai_sanitize_model_id( $get( 'voyage_model_custom' ) ) : ozami_ai_sanitize_model_id( $voyage );
		$openai = sanitize_text_field( $get( 'openai_model_select', $old['openai_model'] ) );
		$openai = 'custom' === $openai ? ozami_ai_sanitize_model_id( $get( 'openai_model_custom' ) ) : ozami_ai_sanitize_model_id( $openai );
		$gemini = sanitize_text_field( $get( 'gemini_model_select', $old['gemini_model'] ) );
		$gemini = 'custom' === $gemini ? ozami_ai_sanitize_model_id( $get( 'gemini_model_custom' ) ) : ozami_ai_sanitize_model_id( $gemini );
		$provider = sanitize_key( $get( 'provider', $old['provider'] ) );
		$provider = isset( ozami_ai_providers()[$provider] ) ? $provider : $old['provider'];
		// An empty key field keeps the saved key: keys are never printed back into the page.
		$key = function ( $field ) use ( $get, $old ) {
			$value = trim( (string) $get( $field ) );
			if ( '' === $value ) {
				return $old[$field];
			}
			// WordPress can run this function twice on the first save; an already-encrypted value is ours.
			if ( 0 === strpos( $value, 'enc:v1:' ) ) {
				return ozami_ai_decrypt( $value );
			}
			return sanitize_text_field( $value );
		};

		// Support emails: several allowed.
		$invalid = array();
		$emails  = ozami_ai_parse_emails( $get( 'support_email' ), $invalid );
		if ( $invalid ) {
			add_settings_error(
				'ozami_ai_settings',
				'ozami_ai_bad_emails',
				/* translators: %s: list of invalid entries */
				sprintf( __( 'These support emails were not valid and were skipped: %s', 'ozami-ai-chatbot' ), implode( ', ', array_map( 'sanitize_text_field', $invalid ) ) ),
				'warning'
			);
		}

		// A typo in the domain (for example wpschoolpres.com) makes every support email bounce: warn about it.
		$no_domain = array();
		foreach ( $emails as $email ) {
			if ( ozami_ai_email_domain_missing( $email ) ) {
				$no_domain[] = $email;
			}
		}
		if ( $no_domain ) {
			add_settings_error(
				'ozami_ai_settings',
				'ozami_ai_email_domain',
				/* translators: %s: list of email addresses */
				sprintf( __( 'These support emails use a domain that doesn’t seem to exist, so mail may bounce: %s. Check for typos.', 'ozami-ai-chatbot' ), implode( ', ', array_map( 'sanitize_text_field', $no_domain ) ) ),
				'warning'
			);
		}

		$out = array(
			'enabled'        => empty( $in['enabled'] ) ? 0 : 1,
			'ai_source'      => ( isset( $in['ai_source'] ) && 'own' === $in['ai_source'] ) || ! ozami_ai_core_available() ? 'own' : 'core',
			'core_provider'  => ( isset( $in['core_provider'] ) && in_array( $in['core_provider'], array( 'anthropic', 'openai', 'google' ), true ) ) ? $in['core_provider'] : 'auto',
			'provider'       => $provider,
			'claude_key'     => $key( 'claude_key' ),
			'openai_key'     => $key( 'openai_key' ),
			'gemini_key'     => $key( 'gemini_key' ),
			'voyage_key'     => $key( 'voyage_key' ),
			'claude_model'   => $claude ? $claude : $old['claude_model'],
			'openai_model'   => $openai ? $openai : $old['openai_model'],
			'gemini_model'   => $gemini ? $gemini : $old['gemini_model'],
			'voyage_model'   => $voyage ? $voyage : $old['voyage_model'],
			'support_email'  => $emails ? implode( ', ', $emails ) : $old['support_email'],
			'bot_name'       => '' !== trim( sanitize_text_field( $get( 'bot_name' ) ) ) ? sanitize_text_field( $get( 'bot_name' ) ) : ozami_ai_default_settings()['bot_name'], // Empty = default name.
			'welcome'        => sanitize_text_field( $get( 'welcome' ) ),
			'color'          => sanitize_hex_color( $get( 'color' ) ) ? sanitize_hex_color( $get( 'color' ) ) : '#2563eb',
			'position'       => 'left' === $get( 'position' ) ? 'left' : 'right',
			'min_score'      => isset( $old['min_score'] ) ? (float) $old['min_score'] : 0.35,
			'min_scores'     => self::sanitize_scores( $in, $old ),
			// Only real public content types, only web addresses (http or https, at most 20), and a sensible length for the extra instructions.
			'post_types'     => array_values( array_intersect( array_map( 'sanitize_key', (array) $get( 'post_types', array() ) ), get_post_types( array( 'public' => true ) ) ) ),
			'extra_urls'     => self::sanitize_urls( $get( 'extra_urls' ) ),
			'instructions'   => mb_substr( sanitize_textarea_field( $get( 'instructions' ) ), 0, 2000 ),
			// The standard text (with the AI service name) is saved as the default, so it follows the chosen service.
			'privacy_notice' => ozami_ai_privacy_notice_for( $provider ) === sanitize_text_field( $get( 'privacy_notice' ) ) ? ozami_ai_default_settings()['privacy_notice'] : sanitize_text_field( $get( 'privacy_notice' ) ),
			'show_branding'  => empty( $in['show_branding'] ) ? 0 : 1,
			'show_logo'      => empty( $in['show_logo'] ) ? 0 : 1,
			'daily_chat_limit' => min( 1000000, absint( $get( 'daily_chat_limit', $old['daily_chat_limit'] ) ) ),
			'daily_lead_limit' => min( 100000, absint( $get( 'daily_lead_limit', $old['daily_lead_limit'] ) ) ),
			'log_questions'    => empty( $in['log_questions'] ) ? 0 : 1,
			'weekly_summary'   => empty( $in['weekly_summary'] ) ? 0 : 1,
			'starters'         => self::sanitize_starters( isset( $in['starters_present'] ) ? implode( "\n", array_map( 'sanitize_text_field', array_filter( (array) $get( 'starters_list', array() ), 'is_scalar' ) ) ) : $get( 'starters' ) ),
			'qa'               => isset( $in['qa_present'] ) ? self::sanitize_qa( $get( 'qa', array() ) ) : $old['qa'],
			'exclude_ids'      => isset( $in['exclude_ids_present'] ) ? array_values( array_filter( array_map( 'absint', (array) $get( 'exclude_ids', array() ) ) ) ) : $old['exclude_ids'],
			'alert_emails'     => empty( $in['alert_emails'] ) ? 0 : 1,
		);
		// Own answers changed: learn them again shortly (not inside this request, it may call the AI).
		if ( $out['qa'] !== $old['qa'] ) {
			wp_clear_scheduled_hook( 'ozami_ai_reindex_qa' );
			wp_schedule_single_event( time() + 3, 'ozami_ai_reindex_qa' );
		}
		// New or changed key: remember it briefly so the next page load can point at "Build knowledge base".
		foreach ( ozami_ai_secret_fields() as $field ) {
			if ( '' !== (string) $out[$field] && (string) $out[$field] !== (string) $old[$field] ) {
				set_transient( 'ozami_ai_key_saved_' . get_current_user_id(), 1, 5 * MINUTE_IN_SECONDS );
				break;
			}
		}
		if ( ! empty( $in['clear_keys'] ) ) {
			$out['claude_key'] = '';
			$out['openai_key'] = '';
			$out['gemini_key'] = '';
			$out['voyage_key'] = '';
		}
		// × next to a key of a provider that is NOT in use (the active provider's key is required).
		$names = ozami_ai_providers();
		foreach ( array( 'claude', 'openai', 'gemini' ) as $p ) {
			if ( ! empty( $in['remove_' . $p . '_key'] ) && $p !== $out['provider'] ) {
				$out[$p . '_key'] = '';
				add_settings_error(
					'ozami_ai_settings',
					'ozami_ai_' . $p . '_removed',
					/* translators: %s: AI provider name, e.g. ChatGPT */
					sprintf( __( '%s API key removed.', 'ozami-ai-chatbot' ), $names[$p][0] ),
					'success'
				);
			}
		}
		// "Remove" button next to a saved key: remove just that key.
		if ( ! empty( $in['remove_voyage_key'] ) ) {
			$out['voyage_key'] = '';
			add_settings_error( 'ozami_ai_settings', 'ozami_ai_voyage_removed', __( 'Voyage AI key removed. The chatbot now uses keyword search. Click "Build knowledge base" to finish switching.', 'ozami-ai-chatbot' ), 'success' );
		}
		/**
		 * Filter sanitized settings (add-ons can save their own fields).
		 *
		 * @param array $out Sanitized settings.
		 * @param array $in  Raw input.
		 */
		$out = apply_filters( 'ozami_ai_sanitize_settings', $out, $in );
		// Store API keys encrypted.
		foreach ( ozami_ai_secret_fields() as $field ) {
			$out[$field] = ozami_ai_encrypt( isset( $out[$field] ) ? $out[$field] : '' );
		}
		return $out;
	}

	/**
	 * Save the strictness slider into the value for the engine it was shown for; keep the others.
	 *
	 * @param array $in  Submitted values.
	 * @param array $old Saved settings.
	 * @return array
	 */
	private static function sanitize_scores( $in, $old ) {
		$presets = ozami_ai_score_presets();
		$scores  = array();
		foreach ( array_keys( $presets ) as $family ) {
			if ( isset( $old['min_scores'][$family] ) && is_numeric( $old['min_scores'][$family] ) ) {
				$scores[$family] = round( min( 1, max( 0, (float) $old['min_scores'][$family] ) ), 2 );
			}
		}
		// Sites upgraded from the single value keep it for Voyage.
		if ( ! isset( $scores['voyage'] ) && empty( $old['min_scores'] ) && isset( $old['min_score'] ) && 0.35 !== (float) $old['min_score'] ) {
			$scores['voyage'] = round( (float) $old['min_score'], 2 );
		}
		$family = isset( $in['min_score_family'] ) ? sanitize_key( $in['min_score_family'] ) : '';
		if ( isset( $presets[$family], $in['min_score'] ) && is_numeric( $in['min_score'] ) ) {
			$scores[$family] = round( min( 1, max( 0, (float) $in['min_score'] ) ), 2 );
		}
		return $scores;
	}

	/**
	 * Warning when the AI provider stopped working (Plugins screen and the plugin's own screens only).
	 */
	public static function api_alert_notice() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$screen = get_current_screen();
		$id     = $screen ? $screen->id : '';
		if ( 'plugins' !== $id && false === strpos( $id, 'ozami-ai' ) ) {
			return;
		}
		$alert = ozami_ai_api_alert();
		if ( ! $alert ) {
			return;
		}
		$urgent  = in_array( $alert['type'], ozami_ai_urgent_alert_types(), true );
		$dismiss = wp_nonce_url( admin_url( 'admin-post.php?action=ozami_ai_dismiss_alert' ), 'ozami_ai_dismiss_alert' );
?>
		<div class="notice <?php echo $urgent ? 'notice-error' : 'notice-warning'; ?> ozami-ai-alert">
			<p><strong><?php esc_html_e( 'Ozami AI Chatbot:', 'ozami-ai-chatbot' ); ?></strong> <?php echo esc_html( ozami_ai_alert_message( $alert ) ); ?></p>
			<p class="ozami-ai-alert-meta">
				<?php
				/* translators: %s: time, e.g. "5 mins" */
				printf( esc_html__( 'Last seen %s ago.', 'ozami-ai-chatbot' ), esc_html( human_time_diff( (int) $alert['time'] ) ) );
				echo ' ';
				esc_html_e( 'This message disappears automatically once the chatbot works again.', 'ozami-ai-chatbot' );
				?>
			</p>
			<p>
				<?php if ( ozami_ai_service_dashboard_url( $alert['service'] ) ) : ?>
					<?php /* translators: %s: AI service name */ ?>
					<a class="button button-primary" href="<?php echo esc_url( ozami_ai_service_dashboard_url( $alert['service'] ) ); ?>" target="_blank" rel="noopener noreferrer"><?php printf( esc_html__( 'Open %s dashboard', 'ozami-ai-chatbot' ), esc_html( ozami_ai_service_name( $alert['service'] ) ) ); ?></a>
				<?php endif; ?>
				<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=ozami-ai-chatbot' ) ); ?>"><?php esc_html_e( 'Chatbot settings', 'ozami-ai-chatbot' ); ?></a>
				<a class="button-link" href="<?php echo esc_url( $dismiss ); ?>" style="margin-left:8px"><?php esc_html_e( 'Dismiss', 'ozami-ai-chatbot' ); ?></a>
			</p>
		</div>
	<?php
	}

	/**
	 * Dismiss the AI provider alert.
	 */
	public static function dismiss_alert() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'ozami-ai-chatbot' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'ozami_ai_dismiss_alert' );
		delete_option( 'ozami_ai_api_alert' );
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url( 'admin.php?page=ozami-ai-chatbot' ) );
		exit;
	}

	/**
	 * One-time upgrade: encrypt API keys that were saved as plain text by an earlier version.
	 */
	public static function maybe_encrypt_keys() {
		if ( ! current_user_can( 'manage_options' ) || ! ozami_ai_can_encrypt() ) {
			return;
		}
		$raw = (array) get_option( 'ozami_ai_settings', array() );
		foreach ( ozami_ai_secret_fields() as $field ) {
			if ( ! empty( $raw[$field] ) && 0 !== strpos( $raw[$field], 'enc:v1:' ) ) {
				$raw[$field] = ozami_ai_encrypt( $raw[$field] );
				$changed     = true;
			}
		}
		if ( ! empty( $changed ) ) {
			// Values are already clean: store them as-is, then restore the normal sanitizer.
			$cb       = array( __CLASS__, 'sanitize' );
			$priority = has_filter( 'sanitize_option_ozami_ai_settings', $cb );
			if ( false !== $priority ) {
				remove_filter( 'sanitize_option_ozami_ai_settings', $cb, $priority );
			}
			update_option( 'ozami_ai_settings', $raw );
			if ( false !== $priority ) {
				add_filter( 'sanitize_option_ozami_ai_settings', $cb, $priority );
			}
		}
	}

	/**
	 * API key field: password input with show/hide and copy icons inside, and an optional remove (×) button.
	 * Saved keys are never printed into the page; the eye icon fetches it on demand for administrators.
	 *
	 * @param string $provider    claude|openai|gemini|voyage.
	 * @param string $saved       Saved key ('' if none).
	 * @param string $placeholder Placeholder when no key is saved.
	 * @param bool   $removable   Show the remove (×) button.
	 */
	private static function key_field( $provider, $saved, $placeholder, $removable ) {
		$name = 'ozami_ai_settings[' . $provider . '_key]';
		$hint = $saved
			/* translators: %s: last 4 characters of the saved API key */
			? sprintf( __( 'Saved key ending in ...%s, paste a new key to replace it', 'ozami-ai-chatbot' ), ozami_ai_key_tail( $saved ) )
			: $placeholder;
	?>
		<div class="ozami-ai-key-field">
			<div class="ozami-ai-key-input">
				<input type="password" id="ozami-ai-<?php echo esc_attr( $provider ); ?>-key" name="<?php echo esc_attr( $name ); ?>" autocomplete="new-password" spellcheck="false" placeholder="<?php echo esc_attr( $hint ); ?>" data-provider="<?php echo esc_attr( $provider ); ?>" data-saved="<?php echo $saved ? '1' : '0'; ?>">
				<div class="ozami-ai-key-icons">
					<button type="button" class="ozami-ai-icon-btn ozami-ai-copy-key" hidden title="<?php esc_attr_e( 'Copy key', 'ozami-ai-chatbot' ); ?>" aria-label="<?php esc_attr_e( 'Copy key', 'ozami-ai-chatbot' ); ?>"><span class="dashicons dashicons-admin-page" aria-hidden="true"></span></button>
					<button type="button" class="ozami-ai-icon-btn ozami-ai-toggle-key" title="<?php esc_attr_e( 'Show key', 'ozami-ai-chatbot' ); ?>" aria-label="<?php esc_attr_e( 'Show key', 'ozami-ai-chatbot' ); ?>" aria-pressed="false"><span class="dashicons dashicons-visibility" aria-hidden="true"></span></button>
				</div>
			</div>
			<?php if ( $removable && $saved ) : ?>
				<button type="submit" class="ozami-ai-remove-key" name="ozami_ai_settings[remove_<?php echo esc_attr( $provider ); ?>_key]" value="1"
					title="<?php esc_attr_e( 'Remove key', 'ozami-ai-chatbot' ); ?>" aria-label="<?php esc_attr_e( 'Remove key', 'ozami-ai-chatbot' ); ?>"
					data-confirm="<?php echo esc_attr( 'voyage' === $provider ? __( 'Remove the Voyage AI key? The chatbot will switch to keyword search.', 'ozami-ai-chatbot' ) : __( 'Remove this API key?', 'ozami-ai-chatbot' ) ); ?>"><span class="dashicons dashicons-no-alt" aria-hidden="true"></span></button>
			<?php endif; ?>
		</div>
		<p class="ozami-ai-key-msg" aria-live="polite"></p>
		<?php if ( $saved ) : ?>
			<span class="ozami-ai-saved"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span><?php esc_html_e( 'Key saved', 'ozami-ai-chatbot' ); ?></span>
		<?php endif; ?>
	<?php
	}

	/**
	 * AJAX: return a saved API key so an administrator can view or copy it.
	 */
	public static function ajax_reveal_key() {
		check_ajax_referer( 'ozami_ai_admin' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'Not allowed.', 'ozami-ai-chatbot' ), 403 );
		}
		$provider = isset( $_POST['provider'] ) ? sanitize_key( wp_unslash( $_POST['provider'] ) ) : '';
		if ( ! in_array( $provider, array( 'claude', 'openai', 'gemini', 'voyage' ), true ) ) {
			wp_send_json_error( __( 'Unknown key.', 'ozami-ai-chatbot' ) );
		}
		$key = ozami_ai_settings()[$provider . '_key'];
		if ( '' === $key ) {
			wp_send_json_error( __( 'No key is saved.', 'ozami-ai-chatbot' ) );
		}
		wp_send_json_success( $key );
	}

	/**
	 * Print a model dropdown with a "Custom model ID" option.
	 *
	 * @param string $field   claude|voyage.
	 * @param array  $options id => label.
	 * @param string $current Saved model ID.
	 */
	private static function model_select( $field, array $options, $current ) {
		$name      = 'ozami_ai_settings[' . $field . '_model_select]';
		$is_custom = ! isset( $options[$current] );
		echo '<select class="ozami-ai-model-select" id="ozami-ai-' . esc_attr( $field ) . '-model" name="' . esc_attr( $name ) . '">';
		foreach ( $options as $id => $label ) {
			printf( '<option value="%1$s" %2$s>%3$s</option>', esc_attr( $id ), selected( $current, $id, false ), esc_html( $label ) );
		}
		printf( '<option value="custom" %1$s>%2$s</option>', selected( $is_custom, true, false ), esc_html__( 'Custom model ID...', 'ozami-ai-chatbot' ) );
		echo '</select> ';
		printf(
			'<input type="text" class="regular-text ozami-ai-model-custom" name="%1$s" value="%2$s" placeholder="%3$s" %4$s>',
			esc_attr( 'ozami_ai_settings[' . $field . '_model_custom]' ),
			esc_attr( $is_custom ? $current : '' ),
			esc_attr__( 'Exact model ID', 'ozami-ai-chatbot' ),
			$is_custom ? '' : 'style="display:none"'
		);
	}

	/**
	 * Body class on the plugin's screens (for the full-width header).
	 *
	 * @param string $classes Classes.
	 * @return string
	 */
	public static function body_class( $classes ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && ( false !== strpos( $screen->id, 'ozami-ai-chatbot' ) || false !== strpos( $screen->id, 'ozami-ai-leads' ) || false !== strpos( $screen->id, 'ozami-ai-questions' ) || false !== strpos( $screen->id, 'ozami-ai-pro' ) ) ) {
			$classes .= ' ozami-ai-screen';
		}
		return $classes;
	}

	/**
	 * Shared header: dark navigation bar + white title bar (ACF-style).
	 *
	 * @param string $active  settings|leads|setup.
	 * @param string $title   Page title.
	 * @param string $actions Pre-escaped HTML for buttons on the right of the title bar.
	 * @param string $before  Pre-escaped HTML shown before the title (e.g. a back link).
	 */
	public static function header( $active, $title, $actions = '', $before = '', $sections = array() ) {
		$tabs = array(
			'settings' => array( __( 'Settings', 'ozami-ai-chatbot' ), admin_url( 'admin.php?page=ozami-ai-chatbot' ), 'dashicons-admin-generic' ),
			'leads'    => array( __( 'Support Requests', 'ozami-ai-chatbot' ), admin_url( 'admin.php?page=ozami-ai-leads' ), 'dashicons-email-alt' ),
			'questions' => array( __( 'Questions', 'ozami-ai-chatbot' ), admin_url( 'admin.php?page=ozami-ai-questions' ), 'dashicons-format-chat' ),
			'pro'      => array( __( 'Pro', 'ozami-ai-chatbot' ), admin_url( 'admin.php?page=ozami-ai-pro' ), 'dashicons-star-filled' ),
			'setup'    => array( __( 'Setup Wizard', 'ozami-ai-chatbot' ), Ozami_AI_Wizard::url(), 'dashicons-admin-tools' ),
		);
		/**
		 * Filter the tabs in the top bar. Add-ons can add their own: key => array( label, url, dashicon class ).
		 *
		 * @param array $tabs Tabs.
		 */
		$tabs = apply_filters( 'ozami_ai_admin_tabs', $tabs );
	?>
		<div class="ozami-ai-topbar">
			<div class="ozami-ai-brand">
				<a class="ozami-ai-topbar-logo" href="<?php echo esc_url( $tabs['settings'][1] ); ?>" tabindex="-1" aria-hidden="true">
					<img src="<?php echo esc_url( ozami_ai_product_logo_url() ); ?>" alt="" width="32" height="32">
				</a>
				<div class="ozami-ai-brand-text">
					<a class="ozami-ai-brand-name" href="<?php echo esc_url( $tabs['settings'][1] ); ?>"><?php esc_html_e( 'Ozami AI Chatbot', 'ozami-ai-chatbot' ); ?></a>
					<span class="ozami-ai-brand-meta">
						<span class="ozami-ai-version">v<?php echo esc_html( OZAMI_AI_VERSION ); ?></span>
						<a href="https://ozami.com.au/" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Ozami Technologies', 'ozami-ai-chatbot' ); ?></a>
					</span>
				</div>
			</div>
			<nav class="ozami-ai-tabs" aria-label="<?php esc_attr_e( 'Ozami AI Chatbot menu', 'ozami-ai-chatbot' ); ?>">
				<?php foreach ( $tabs as $key => $tab ) : ?>
					<a class="ozami-ai-tab<?php echo $key === $active ? ' is-active' : ''; ?>" href="<?php echo esc_url( $tab[1] ); ?>" <?php echo $key === $active ? 'aria-current="page"' : ''; ?>>
						<span class="dashicons <?php echo esc_attr( $tab[2] ); ?>" aria-hidden="true"></span><?php echo esc_html( $tab[0] ); ?>
					</a>
				<?php endforeach; ?>
			</nav>
		</div>
		<div class="ozami-ai-titlebar<?php echo $sections ? ' has-sectionnav' : ''; ?>">
			<div class="ozami-ai-titlebar-left">
				<button type="button" class="ozami-ai-menu-btn" aria-controls="ozami-ai-drawer" aria-expanded="false" aria-label="<?php esc_attr_e( 'Open menu', 'ozami-ai-chatbot' ); ?>"><span class="dashicons dashicons-menu-alt" aria-hidden="true"></span></button>
				<?php echo wp_kses( $before, ozami_ai_allowed_html() ); ?>
				<h1><?php echo esc_html( $title ); ?></h1>
			</div>
			<div class="ozami-ai-titlebar-actions"><?php echo wp_kses( $actions, ozami_ai_allowed_html() ); ?></div>
		</div>
		<?php if ( $sections ) : ?>
			<nav class="ozami-ai-sectionnav" aria-label="<?php esc_attr_e( 'Jump to section', 'ozami-ai-chatbot' ); ?>">
				<?php foreach ( $sections as $id => $label ) : ?>
					<a href="#<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</nav>
		<?php endif; ?>
		<hr class="wp-header-end">
		<?php // The same menu as the tabs, as a side drawer for small screens. ?>
		<div class="ozami-ai-drawer-backdrop" hidden></div>
		<aside class="ozami-ai-drawer" id="ozami-ai-drawer" aria-label="<?php esc_attr_e( 'Ozami AI Chatbot menu', 'ozami-ai-chatbot' ); ?>">
			<div class="ozami-ai-drawer-head">
				<img src="<?php echo esc_url( ozami_ai_product_logo_url() ); ?>" alt="" width="32" height="32">
				<div class="ozami-ai-brand-text">
					<span class="ozami-ai-brand-name"><?php esc_html_e( 'Ozami AI Chatbot', 'ozami-ai-chatbot' ); ?></span>
					<span class="ozami-ai-brand-meta"><span class="ozami-ai-version">v<?php echo esc_html( OZAMI_AI_VERSION ); ?></span></span>
				</div>
				<button type="button" class="ozami-ai-drawer-close" aria-label="<?php esc_attr_e( 'Close menu', 'ozami-ai-chatbot' ); ?>"><span class="dashicons dashicons-no-alt" aria-hidden="true"></span></button>
			</div>
			<nav class="ozami-ai-drawer-nav" aria-label="<?php esc_attr_e( 'Ozami AI Chatbot menu', 'ozami-ai-chatbot' ); ?>">
				<?php foreach ( $tabs as $key => $tab ) : ?>
					<a class="ozami-ai-drawer-link<?php echo $key === $active ? ' is-active' : ''; ?>" href="<?php echo esc_url( $tab[1] ); ?>" <?php echo $key === $active ? 'aria-current="page"' : ''; ?>>
						<span class="dashicons <?php echo esc_attr( $tab[2] ); ?>" aria-hidden="true"></span><?php echo esc_html( $tab[0] ); ?>
					</a>
				<?php endforeach; ?>
			</nav>
			<div class="ozami-ai-drawer-foot"><a href="https://ozami.com.au/" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Ozami Technologies', 'ozami-ai-chatbot' ); ?></a></div>
		</aside>
	<?php
	}

	/**
	 * Knowledge base numbers and hints (re-sent after a build so the page updates without a refresh).
	 *
	 * @return string HTML.
	 */
	private static function stats_html() {
		$stats    = Ozami_AI_Indexer::stats();
		$smart    = Ozami_AI_Indexer::use_smart_search();
		$provider = ozami_ai_provider();
		ob_start();
		?>
			<div class="ozami-ai-stats">
				<div class="ozami-ai-stat">
					<span class="ozami-ai-stat-label"><?php esc_html_e( 'Pages learned', 'ozami-ai-chatbot' ); ?></span>
					<strong><?php echo esc_html( number_format_i18n( (int) $stats['sources'] ) ); ?></strong>
				</div>
				<div class="ozami-ai-stat">
					<span class="ozami-ai-stat-label"><?php esc_html_e( 'Sections', 'ozami-ai-chatbot' ); ?></span>
					<strong><?php echo esc_html( number_format_i18n( (int) $stats['chunks'] ) ); ?></strong>
				</div>
				<div class="ozami-ai-stat">
					<span class="ozami-ai-stat-label"><?php esc_html_e( 'Last full build', 'ozami-ai-chatbot' ); ?></span>
					<strong class="is-small"><?php echo $stats['last'] ? esc_html( mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $stats['last'] ) ) : esc_html__( 'Not built yet', 'ozami-ai-chatbot' ); ?></strong>
				</div>
				<div class="ozami-ai-stat">
					<span class="ozami-ai-stat-label"><?php esc_html_e( 'Search mode', 'ozami-ai-chatbot' ); ?></span>
					<?php if ( $smart ) : ?>
						<span class="ozami-ai-tag is-free"><?php /* translators: %s: search engine name, e.g. Voyage AI, OpenAI or Gemini */ printf( esc_html__( 'Smart search (%s)', 'ozami-ai-chatbot' ), esc_html( ozami_ai_search_engine_name() ) ); ?></span>
					<?php else : ?>
						<span class="ozami-ai-tag is-keyword"><?php esc_html_e( 'Keyword search', 'ozami-ai-chatbot' ); ?></span>
					<?php endif; ?>
				</div>
			</div>
			<?php if ( ! $smart && 'claude' === $provider && ! ozami_ai_has_voyage() ) : ?>
				<p class="ozami-ai-hint"><span class="dashicons dashicons-lightbulb" aria-hidden="true"></span><?php esc_html_e( 'Optional: with Claude or WordPress AI, add a Voyage AI key in "AI connection" below for better search. It\'s a separate service with its own pricing.', 'ozami-ai-chatbot' ); ?></p>
			<?php elseif ( ! $smart && ozami_ai_has_embeddings() ) : ?>
				<p class="ozami-ai-hint"><span class="dashicons dashicons-lightbulb" aria-hidden="true"></span><?php /* translators: %s: search engine name */ printf( esc_html__( 'Smart search with %s is ready to use: click "Build knowledge base" to turn it on.', 'ozami-ai-chatbot' ), esc_html( ozami_ai_search_engine_name() ) ); ?></p>
			<?php endif; ?>
		<?php
		return ob_get_clean();
	}

	/**
	 * One web address per line: only http and https are kept (no javascript:, file: and so on), at most 20.
	 *
	 * @param mixed $text Posted text.
	 * @return string
	 */
	private static function sanitize_urls( $text ) {
		$out = array();
		foreach ( preg_split( '/\r?\n/', (string) $text ) as $line ) {
			$url = esc_url_raw( trim( $line ), array( 'http', 'https' ) );
			if ( '' !== $url && ! in_array( $url, $out, true ) ) {
				$out[] = $url;
			}
		}
		return implode( "\n", array_slice( $out, 0, 20 ) );
	}

	/**
	 * Suggested questions: one per line, short, up to the limit.
	 *
	 * @param mixed $raw Raw text.
	 * @return string
	 */
	private static function sanitize_starters( $raw ) {
		$lines = array();
		foreach ( preg_split( '/\r?\n/', sanitize_textarea_field( (string) $raw ) ) as $line ) {
			$line = mb_substr( trim( $line ), 0, 80);
			if ( '' !== $line ) {
				$lines[] = $line;
			}
		}
		return implode( "\n", array_slice( $lines, 0, ozami_ai_starter_limit() ) );
	}

	/**
	 * Own Q&A answers from the form.
	 *
	 * @param mixed $raw Submitted rows.
	 * @return array[]
	 */
	private static function sanitize_qa( $raw ) {
		$out = array();
		foreach ( (array) $raw as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$q = mb_substr( sanitize_text_field( isset( $row['q'] ) ? (string) $row['q'] : '' ), 0, 200);
			$a = mb_substr( sanitize_textarea_field( isset( $row['a'] ) ? (string) $row['a'] : '' ), 0, 1500);
			if ( '' !== $q && '' !== $a ) {
				$out[] = array( 'q' => $q, 'a' => $a );
			}
			if ( count( $out ) >= ozami_ai_qa_limit() ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * AJAX: the browser-side check of "Test chatbot" passed.
	 */
	public static function ajax_frontend_ok() {
		check_ajax_referer( 'ozami_ai_admin' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'Not allowed.', 'ozami-ai-chatbot' ), 403 );
		}
		update_option( 'ozami_ai_frontend_ok', 1, false );
		wp_send_json_success();
	}

	/**
	 * "Get started" checklist: shown until every step is done.
	 */
	private static function checklist() {
		$steps = array(
			array( ozami_ai_use_core() ? __( 'Connect an AI provider in WordPress', 'ozami-ai-chatbot' ) : __( 'Save your AI provider key', 'ozami-ai-chatbot' ), ozami_ai_is_ready(), '#ozami-ai-sec-connection', 'key' ),
			array( __( 'Build the knowledge base', 'ozami-ai-chatbot' ), ozami_ai_is_live(), '#ozami-ai-sec-knowledge', 'kb' ),
			array( __( 'Send a test email to check support requests reach you', 'ozami-ai-chatbot' ), (bool) get_option( 'ozami_ai_test_email_ok' ), '#ozami-ai-sec-knowledge', 'email' ),
			array( __( 'Run "Test chatbot" to check it works on your website', 'ozami-ai-chatbot' ), (bool) get_option( 'ozami_ai_frontend_ok' ), '#ozami-ai-sec-knowledge', 'frontend' ),
		);
		$done = count( array_filter( wp_list_pluck( $steps, 1 ) ) );
		if ( $done === count( $steps ) ) {
			return;
		}
		?>
		<div class="ozami-ai-card" id="ozami-ai-checklist">
			<div class="ozami-ai-card-head">
				<div>
					<h2><?php esc_html_e( 'Get started', 'ozami-ai-chatbot' ); ?></h2>
					<?php /* translators: 1: steps done, 2: total steps */ ?>
					<p id="ozami-ai-checklist-count"><?php printf( esc_html__( '%1$d of %2$d steps done. Finish them and you’re set.', 'ozami-ai-chatbot' ), (int) $done, count( $steps ) ); ?></p>
				</div>
			</div>
			<div class="ozami-ai-card-body">
				<ul class="ozami-ai-checklist">
					<?php foreach ( $steps as $step ) : ?>
						<li class="<?php echo $step[1] ? 'is-done' : ''; ?>" data-step="<?php echo esc_attr( $step[3] ); ?>">
							<span class="dashicons <?php echo $step[1] ? 'dashicons-yes-alt' : 'dashicons-no-alt'; ?>" aria-hidden="true"></span>
							<a href="<?php echo esc_attr( $step[2] ); ?>"><?php echo esc_html( $step[0] ); ?></a>
						</li>
					<?php endforeach; ?>
				</ul>
			</div>
		</div>
		<?php
	}

}
