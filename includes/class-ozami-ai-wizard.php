<?php
/**
 * Setup wizard: connect Claude (required), Voyage AI (optional),
 * choose content and support emails, learn the website, then switch the chatbot on.
 *
 * @package OzamiAIChatbot
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Wizard.
 */
class Ozami_AI_Wizard {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'maybe_skip' ) );
		add_action( 'admin_notices', array( __CLASS__, 'setup_notice' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ), 20 );
		add_action( 'wp_ajax_ozami_ai_wizard_key', array( __CLASS__, 'ajax_key' ) );
		add_action( 'wp_ajax_ozami_ai_wizard_site', array( __CLASS__, 'ajax_site' ) );
		add_action( 'wp_ajax_ozami_ai_wizard_finish', array( __CLASS__, 'ajax_finish' ) );
	}

	/**
	 * Show the wizard instead of the settings page?
	 *
	 * @return bool
	 */
	public static function should_show() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only chooses which screen to display.
		if ( isset( $_GET['setup'] ) ) {
			return true;
		}
		return ! ozami_ai_is_ready() && ! get_option( 'ozami_ai_setup_skipped' ) && ! get_option( 'ozami_ai_setup_done' );
	}

	/**
	 * URL of the wizard.
	 *
	 * @return string
	 */
	public static function url() {
		return admin_url( 'admin.php?page=ozami-ai-chatbot&setup=1' );
	}

	/**
	 * "Skip setup" link handler.
	 */
	public static function maybe_skip() {
		if ( ! isset( $_GET['ozami_ai_skip_setup'] ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		check_admin_referer( 'ozami_ai_skip_setup' );
		update_option( 'ozami_ai_setup_skipped', 1, false );
		wp_safe_redirect( admin_url( 'admin.php?page=ozami-ai-chatbot' ) );
		exit;
	}

	/**
	 * Setup reminder on the Plugins screen only, until a key is saved or the owner dismisses it.
	 */
	public static function setup_notice() {
		$screen = get_current_screen();
		$id     = $screen ? $screen->id : '';
		if ( '' === $id || ozami_ai_is_ready() || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		// Was working before (knowledge base built), but the key is gone: say so on the plugin's own screens only.
		if ( '' !== (string) get_option( 'ozami_ai_last_indexed', '' ) ) {
			if ( false === strpos( $id, 'ozami-ai' ) ) {
				return;
			}
			printf(
				'<div class="notice notice-warning"><p><strong>%1$s</strong> %2$s <a class="button" style="margin-left:8px" href="%3$s">%4$s</a></p></div>',
				esc_html__( 'Ozami AI Chatbot is hidden on your website.', 'ozami-ai-chatbot' ),
				esc_html__( 'No AI key is connected anymore.', 'ozami-ai-chatbot' ),
				esc_url( self::url() ),
				esc_html__( 'Fix it', 'ozami-ai-chatbot' )
			);
			return;
		}
		if ( 'plugins' !== $id || get_option( 'ozami_ai_setup_skipped' ) ) {
			return;
		}
		printf(
			'<div class="notice notice-info"><p><strong>%1$s</strong> %2$s <a class="button button-primary" style="margin-left:8px" href="%3$s">%4$s</a> <a class="button-link" style="margin-left:8px" href="%5$s">%6$s</a></p></div>',
			esc_html__( 'Ozami AI Chatbot is almost ready.', 'ozami-ai-chatbot' ),
			esc_html__( 'Connect an AI provider and let the chatbot learn your site.', 'ozami-ai-chatbot' ),
			esc_url( self::url() ),
			esc_html__( 'Start setup (2 minutes)', 'ozami-ai-chatbot' ),
			esc_url( wp_nonce_url( add_query_arg( 'ozami_ai_skip_setup', '1', admin_url( 'plugins.php' ) ), 'ozami_ai_skip_setup' ) ),
			esc_html__( 'Dismiss', 'ozami-ai-chatbot' )
		);
	}

	/**
	 * Wizard strings for admin.js.
	 *
	 * @param string $hook Screen hook.
	 */
	public static function assets( $hook ) {
		if ( 'toplevel_page_ozami-ai-chatbot' !== $hook ) {
			return;
		}
		wp_localize_script(
			'ozami-ai-admin',
			'OzamiAIWizard',
			array(
				'checking'   => __( 'Checking...', 'ozami-ai-chatbot' ),
				'saving'     => __( 'Saving...', 'ozami-ai-chatbot' ),
				'keyMissing' => __( 'Please paste your API key first.', 'ozami-ai-chatbot' ),
				'netError'   => __( 'Could not reach your website. Please try again.', 'ozami-ai-chatbot' ),
				'learned'    => __( 'Your chatbot has learned your website.', 'ozami-ai-chatbot' ),
				/* translators: %d: number of pages */
				'pages'      => __( '%d pages learned.', 'ozami-ai-chatbot' ),
			)
		);
	}

	/**
	 * Save some settings through the normal settings sanitizer.
	 *
	 * @param array $changes Changed fields (same names as the settings form).
	 */
	private static function save( array $changes ) {
		$s  = ozami_ai_settings();
		$in = array_merge(
			$s,
			array(
				'claude_model_select' => $s['claude_model'],
				'openai_model_select' => $s['openai_model'],
				'gemini_model_select' => $s['gemini_model'],
				'voyage_model_select' => $s['voyage_model'],
				'claude_key'          => '', // Empty = keep the saved key.
				'openai_key'          => '',
				'gemini_key'          => '',
				'voyage_key'          => '',
			),
			$changes
		);
		update_option( 'ozami_ai_settings', $in ); // Runs Ozami_AI_Admin::sanitize() via register_setting().
	}

	/**
	 * AJAX: check an API key and save it if it works.
	 */
	public static function ajax_key() {
		check_ajax_referer( 'ozami_ai_admin' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'Not allowed.', 'ozami-ai-chatbot' ), 403 );
		}
		$provider = isset( $_POST['provider'] ) ? sanitize_key( wp_unslash( $_POST['provider'] ) ) : '';
		$key      = isset( $_POST['key'] ) ? sanitize_text_field( wp_unslash( $_POST['key'] ) ) : '';
		$chat_providers = array_keys( ozami_ai_providers() );
		// "Use WordPress AI": no key here, the owner connects a provider in WordPress (Settings → Connectors).
		if ( 'core' === $provider ) {
			if ( ! ozami_ai_core_available() ) {
				wp_send_json_error( __( 'The WordPress AI Client needs WordPress 7.0 or newer.', 'ozami-ai-chatbot' ) );
			}
			if ( ! ozami_ai_core_ready() ) {
				wp_send_json_error( __( 'No AI provider is connected in WordPress yet. Connect one under Settings → Connectors, then try again.', 'ozami-ai-chatbot' ) );
			}
			self::save( array( 'ai_source' => 'core' ) );
			wp_send_json_success( __( 'Connected!', 'ozami-ai-chatbot' ) );
		}
		if ( ! in_array( $provider, array_merge( $chat_providers, array( 'voyage' ) ), true ) ) {
			wp_send_json_error( __( 'Unknown provider.', 'ozami-ai-chatbot' ) );
		}
		// "Keep saved key": only switch to this provider.
		if ( ! empty( $_POST['keep'] ) && in_array( $provider, $chat_providers, true ) && '' !== ozami_ai_provider_key( $provider ) ) {
			self::save( array( 'provider' => $provider, 'ai_source' => 'own' ) );
			wp_send_json_success();
		}
		if ( '' === $key ) {
			wp_send_json_error( __( 'Please paste your API key first.', 'ozami-ai-chatbot' ) );
		}
		$ok = Ozami_AI_API::check_key( $provider, $key );
		if ( is_wp_error( $ok ) ) {
			wp_send_json_error( $ok->get_error_message() );
		}
		$changes = array( $provider . '_key' => $key );
		if ( in_array( $provider, $chat_providers, true ) ) {
			$changes['provider']  = $provider;
			$changes['ai_source'] = 'own';
		}
		self::save( $changes );
		wp_send_json_success( __( 'Connected!', 'ozami-ai-chatbot' ) );
	}

	/**
	 * AJAX: save support emails and content types.
	 */
	public static function ajax_site() {
		check_ajax_referer( 'ozami_ai_admin' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'Not allowed.', 'ozami-ai-chatbot' ), 403 );
		}
		$raw     = isset( $_POST['support_email'] ) ? sanitize_textarea_field( wp_unslash( $_POST['support_email'] ) ) : '';
		$invalid = array();
		$emails  = ozami_ai_parse_emails( $raw, $invalid );
		if ( ! $emails ) {
			wp_send_json_error( __( 'Please enter at least one valid support email.', 'ozami-ai-chatbot' ) );
		}
		$types = isset( $_POST['post_types'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['post_types'] ) ) : array();
		if ( ! $types ) {
			wp_send_json_error( __( 'Please choose at least one type of content to learn from.', 'ozami-ai-chatbot' ) );
		}
		self::save(
			array(
				'support_email' => implode( ', ', $emails ),
				'post_types'    => $types,
			)
		);
		wp_send_json_success();
	}

	/**
	 * AJAX: finish setup and optionally switch the chatbot on.
	 */
	public static function ajax_finish() {
		check_ajax_referer( 'ozami_ai_admin' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'Not allowed.', 'ozami-ai-chatbot' ), 403 );
		}
		$enable = ! empty( $_POST['enabled'] );
		self::save( array( 'enabled' => $enable ? 1 : 0 ) );
		update_option( 'ozami_ai_setup_done', 1, false );
		wp_send_json_success();
	}

	/**
	 * Wizard screen.
	 */
	public static function render() {
		$s       = ozami_ai_settings();
		$types   = get_post_types( array( 'public' => true ), 'objects' );
		unset( $types['attachment'] );
		$skip    = wp_nonce_url( admin_url( 'admin.php?page=ozami-ai-chatbot&ozami_ai_skip_setup=1' ), 'ozami_ai_skip_setup' );
		$has_kb  = Ozami_AI_Indexer::stats()['chunks'] > 0;
		$providers = ozami_ai_providers();
		$current   = ozami_ai_provider();
		$costs     = array(
			'claude' => __( 'You pay Anthropic for what you use, with no monthly fee. With the recommended model, 1,000 visitor questions cost roughly $0.30. You can set a spending limit in your Anthropic account.', 'ozami-ai-chatbot' ),
			'openai' => __( 'You pay OpenAI for what you use, with no monthly fee. With the recommended model, 1,000 visitor questions cost roughly $0.30, and smart search is included. You can set a spending limit in your OpenAI account.', 'ozami-ai-chatbot' ),
			'gemini' => __( 'You pay Google for what you use, with no monthly fee. With the recommended model, 1,000 visitor questions cost roughly $1, and smart search is included. You can set a spending limit in your Google account.', 'ozami-ai-chatbot' ),
		);
		$signup    = array(
			'claude' => __( "Don't have a key? Create a free Anthropic account, add a little credit, and create an API key", 'ozami-ai-chatbot' ),
			'openai' => __( "Don't have a key? Create an OpenAI account, add a little credit, and create an API key", 'ozami-ai-chatbot' ),
			'gemini' => __( "Don't have a key? Get a Gemini API key in Google AI Studio", 'ozami-ai-chatbot' ),
		);
		?>
		<div class="wrap ozami-ai-wrap">
			<?php Ozami_AI_Admin::header( 'setup', __( 'Setup Wizard', 'ozami-ai-chatbot' ), '<span class="ozami-ai-count">' . esc_html__( 'About 2 minutes · you can change everything later', 'ozami-ai-chatbot' ) . '</span>' ); ?>
			<div class="ozami-ai-body ozami-ai-wizard">
			<ol class="ozami-ai-steps">
				<li class="is-active" data-step="1"><?php esc_html_e( 'Connect your AI', 'ozami-ai-chatbot' ); ?></li>
				<li data-step="2"><?php esc_html_e( 'Smarter search', 'ozami-ai-chatbot' ); ?></li>
				<li data-step="3"><?php esc_html_e( 'Your website', 'ozami-ai-chatbot' ); ?></li>
				<li data-step="4"><?php esc_html_e( 'Go live', 'ozami-ai-chatbot' ); ?></li>
			</ol>

			<div class="ozami-ai-card ozami-ai-wz-card" data-panel="1">
				<h2><?php esc_html_e( 'Connect your AI', 'ozami-ai-chatbot' ); ?> <span class="ozami-ai-tag is-required"><?php esc_html_e( 'Required', 'ozami-ai-chatbot' ); ?></span></h2>
				<p><?php esc_html_e( 'Pick the AI that writes the answers. Use whichever one you already have an account with.', 'ozami-ai-chatbot' ); ?></p>
				<?php if ( ozami_ai_core_available() ) : ?>
					<div class="ozami-ai-radio-list">
						<label><input type="radio" name="ozami_ai_wz_source" value="core" <?php checked( 'core', $s['ai_source'] ); ?>> <strong><?php esc_html_e( 'WordPress AI settings (recommended)', 'ozami-ai-chatbot' ); ?></strong></label>
						<label><input type="radio" name="ozami_ai_wz_source" value="own" <?php checked( 'own', $s['ai_source'] ); ?>> <strong><?php esc_html_e( 'A key saved in this plugin', 'ozami-ai-chatbot' ); ?></strong></label>
					</div>
					<div class="ozami-ai-wz-core"<?php echo 'core' === $s['ai_source'] ? '' : ' hidden'; ?>>
						<div class="ozami-ai-cost">
							<strong><?php esc_html_e( 'How it works', 'ozami-ai-chatbot' ); ?></strong>
							<?php esc_html_e( 'WordPress stores the AI provider and key for all your plugins. Connect one (Anthropic, for example) under Settings → Connectors, then come back here.', 'ozami-ai-chatbot' ); ?>
						</div>
						<p class="ozami-ai-signup"><a href="<?php echo esc_url( admin_url( 'options-connectors.php' ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open Settings → Connectors', 'ozami-ai-chatbot' ); ?> <span class="dashicons dashicons-arrow-right-alt2" aria-hidden="true"></span></a></p>
						<p class="ozami-ai-msg-line" aria-live="polite"></p>
						<p class="ozami-ai-actions">
							<button type="button" class="button button-primary button-hero ozami-ai-wz-usecore" data-next="2"><?php esc_html_e( 'Use WordPress AI & continue', 'ozami-ai-chatbot' ); ?></button>
						</p>
					</div>
				<?php endif; ?>
				<div class="ozami-ai-wz-own"<?php echo ( ozami_ai_core_available() && 'core' === $s['ai_source'] ) ? ' hidden' : ''; ?>>
				<div class="ozami-ai-providers" role="radiogroup" aria-label="<?php esc_attr_e( 'AI provider', 'ozami-ai-chatbot' ); ?>">
					<?php foreach ( $providers as $pid => $p ) : ?>
						<label class="ozami-ai-provider">
							<input type="radio" name="ozami_ai_wz_provider" value="<?php echo esc_attr( $pid ); ?>" <?php checked( $current, $pid ); ?>>
							<span class="ozami-ai-provider-card"><span class="ozami-ai-provider-top"><span class="ozami-ai-pi ozami-ai-pi-<?php echo esc_attr( $pid ); ?>" aria-hidden="true"></span><span class="ozami-ai-provider-text"><strong><?php echo esc_html( $p[0] ); ?></strong><small><?php echo esc_html( $p[1] ); ?></small></span></span></span>
						</label>
					<?php endforeach; ?>
				</div>

				<?php foreach ( $providers as $pid => $p ) : ?>
					<div class="ozami-ai-wz-provider<?php echo $current === $pid ? ' is-active' : ''; ?>" data-provider="<?php echo esc_attr( $pid ); ?>">
						<div class="ozami-ai-cost">
							<strong><?php esc_html_e( 'What does it cost?', 'ozami-ai-chatbot' ); ?></strong>
							<?php echo esc_html( $costs[ $pid ] ); ?>
						</div>
						<p>
							<?php /* translators: %s: AI provider name, e.g. ChatGPT */ ?>
							<label for="ozami-ai-wz-<?php echo esc_attr( $pid ); ?>"><strong><?php echo esc_html( sprintf( __( '%s API key', 'ozami-ai-chatbot' ), 'openai' === $pid ? 'OpenAI' : $p[0] ) ); ?></strong></label><br>
							<span class="ozami-ai-key-input">
								<input type="password" spellcheck="false" id="ozami-ai-wz-<?php echo esc_attr( $pid ); ?>" class="regular-text" autocomplete="off" placeholder="<?php echo esc_attr( ozami_ai_provider_key( $pid ) ? sprintf( /* translators: %s: last 4 characters of the saved API key */ __( 'Saved key ending in ...%s, paste a new key to replace it', 'ozami-ai-chatbot' ), ozami_ai_key_tail( ozami_ai_provider_key( $pid ) ) ) : $p[3] ); ?>">
								<span class="ozami-ai-key-icons"><button type="button" class="ozami-ai-icon-btn ozami-ai-copy-key" hidden title="<?php esc_attr_e( 'Copy key', 'ozami-ai-chatbot' ); ?>" aria-label="<?php esc_attr_e( 'Copy key', 'ozami-ai-chatbot' ); ?>"><span class="dashicons dashicons-admin-page" aria-hidden="true"></span></button><button type="button" class="ozami-ai-icon-btn ozami-ai-toggle-key" title="<?php esc_attr_e( 'Show key', 'ozami-ai-chatbot' ); ?>" aria-label="<?php esc_attr_e( 'Show key', 'ozami-ai-chatbot' ); ?>" aria-pressed="false"><span class="dashicons dashicons-visibility" aria-hidden="true"></span></button></span>
							</span>
							<?php if ( ozami_ai_provider_key( $pid ) ) : ?>
								<br><span class="ozami-ai-saved"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span><?php esc_html_e( 'Key saved', 'ozami-ai-chatbot' ); ?></span>
							<?php endif; ?>
						</p>
						<p class="ozami-ai-signup"><a href="<?php echo esc_url( $p[2] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $signup[ $pid ] ); ?> <span class="dashicons dashicons-arrow-right-alt2" aria-hidden="true"></span></a></p>
						<p class="ozami-ai-msg-line" aria-live="polite"></p>
						<p class="ozami-ai-actions">
							<button type="button" class="button button-primary button-hero ozami-ai-wz-check" data-provider="<?php echo esc_attr( $pid ); ?>" data-input="#ozami-ai-wz-<?php echo esc_attr( $pid ); ?>" data-next="2" data-saved="<?php echo ozami_ai_provider_key( $pid ) ? '1' : '0'; ?>"><?php esc_html_e( 'Check key & continue', 'ozami-ai-chatbot' ); ?></button>
							<?php if ( ozami_ai_provider_key( $pid ) ) : ?>
								<button type="button" class="button button-hero ozami-ai-wz-keep" data-provider="<?php echo esc_attr( $pid ); ?>" data-next="2"><?php esc_html_e( 'Keep saved key', 'ozami-ai-chatbot' ); ?></button>
							<?php endif; ?>
						</p>
					</div>
				<?php endforeach; ?>
				</div><!-- /own -->
			</div>

			<div class="ozami-ai-card ozami-ai-wz-card" data-panel="2" hidden>
				<div class="ozami-ai-wz-step2" data-for="claude">
					<h2><?php esc_html_e( 'Smarter search with Voyage AI', 'ozami-ai-chatbot' ); ?> <span class="ozami-ai-tag"><?php esc_html_e( 'Optional', 'ozami-ai-chatbot' ); ?></span></h2>
					<p><?php esc_html_e( 'Voyage AI is used with Claude and WordPress AI. ChatGPT and Gemini already include smart search. It helps the chatbot find the right page even when visitors use different words. For example, "how do I get my money back?" finds your refund policy.', 'ozami-ai-chatbot' ); ?></p>
					<div class="ozami-ai-cost">
						<strong><?php esc_html_e( 'Billed by Voyage AI:', 'ozami-ai-chatbot' ); ?></strong>
						<?php esc_html_e( 'Voyage AI is a separate service. You will probably need to add a payment method there, or it limits you to a few requests a minute. A typical site uses very little. You can skip this step.', 'ozami-ai-chatbot' ); ?>
					</div>
					<p><?php esc_html_e( 'Without Voyage AI the chatbot still works, using keyword search. You can add a key later.', 'ozami-ai-chatbot' ); ?></p>
					<p>
						<label for="ozami-ai-wz-voyage"><strong><?php esc_html_e( 'Voyage AI API key', 'ozami-ai-chatbot' ); ?></strong></label><br>
						<span class="ozami-ai-key-input">
							<input type="password" spellcheck="false" id="ozami-ai-wz-voyage" class="regular-text" autocomplete="off" placeholder="<?php echo esc_attr( $s['voyage_key'] ? sprintf( /* translators: %s: last 4 characters of the saved API key */ __( 'Saved key ending in ...%s, paste a new key to replace it', 'ozami-ai-chatbot' ), ozami_ai_key_tail( $s['voyage_key'] ) ) : 'pa-...' ); ?>">
							<span class="ozami-ai-key-icons"><button type="button" class="ozami-ai-icon-btn ozami-ai-copy-key" hidden title="<?php esc_attr_e( 'Copy key', 'ozami-ai-chatbot' ); ?>" aria-label="<?php esc_attr_e( 'Copy key', 'ozami-ai-chatbot' ); ?>"><span class="dashicons dashicons-admin-page" aria-hidden="true"></span></button><button type="button" class="ozami-ai-icon-btn ozami-ai-toggle-key" title="<?php esc_attr_e( 'Show key', 'ozami-ai-chatbot' ); ?>" aria-label="<?php esc_attr_e( 'Show key', 'ozami-ai-chatbot' ); ?>" aria-pressed="false"><span class="dashicons dashicons-visibility" aria-hidden="true"></span></button></span>
						</span>
						<?php if ( $s['voyage_key'] ) : ?>
							<br><span class="ozami-ai-saved"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span><?php esc_html_e( 'Key saved', 'ozami-ai-chatbot' ); ?></span>
						<?php endif; ?>
					</p>
					<p class="ozami-ai-signup"><a href="https://dash.voyageai.com/" target="_blank" rel="noopener noreferrer"><?php esc_html_e( "Don't have a key? Create a Voyage AI account and get your API key", 'ozami-ai-chatbot' ); ?> <span class="dashicons dashicons-arrow-right-alt2" aria-hidden="true"></span></a></p>
					<p class="ozami-ai-msg-line" aria-live="polite"></p>
					<p class="ozami-ai-actions">
						<button type="button" class="button button-primary button-hero ozami-ai-wz-check" data-provider="voyage" data-input="#ozami-ai-wz-voyage" data-next="3" data-saved="<?php echo $s['voyage_key'] ? '1' : '0'; ?>"><?php esc_html_e( 'Check key & continue', 'ozami-ai-chatbot' ); ?></button>
						<button type="button" class="button button-hero ozami-ai-wz-go" data-next="3"><?php echo esc_html( $s['voyage_key'] ? __( 'Keep saved key', 'ozami-ai-chatbot' ) : __( 'Skip for now, use keyword search', 'ozami-ai-chatbot' ) ); ?></button>
					</p>
				</div>
				<div class="ozami-ai-wz-step2" data-for="included" hidden>
					<h2><?php esc_html_e( 'Smart search is included', 'ozami-ai-chatbot' ); ?> <span class="ozami-ai-tag is-free"><?php esc_html_e( 'Nothing to set up', 'ozami-ai-chatbot' ); ?></span></h2>
					<p class="ozami-ai-wz-included-text" data-openai="<?php esc_attr_e( 'Your OpenAI key also powers smart search, so the chatbot finds the right page by meaning, even in another language. No extra key needed.', 'ozami-ai-chatbot' ); ?>" data-gemini="<?php esc_attr_e( 'Your Gemini key also powers smart search, so the chatbot finds the right page by meaning, even in another language. No extra key needed.', 'ozami-ai-chatbot' ); ?>"></p>
					<p class="ozami-ai-actions">
						<button type="button" class="button button-primary button-hero ozami-ai-wz-go" data-next="3"><?php esc_html_e( 'Continue', 'ozami-ai-chatbot' ); ?></button>
					</p>
				</div>
			</div>

			<div class="ozami-ai-card ozami-ai-wz-card" data-panel="3" hidden>
				<h2><?php esc_html_e( 'Your website', 'ozami-ai-chatbot' ); ?></h2>
				<p>
					<label for="ozami-ai-wz-email"><strong><?php esc_html_e( 'Support emails', 'ozami-ai-chatbot' ); ?></strong></label><br>
					<textarea id="ozami-ai-wz-email" class="large-text" rows="2"><?php echo esc_textarea( $s['support_email'] ); ?></textarea>
					<span class="description"><?php esc_html_e( 'Requests the chatbot can\'t answer are sent here. Separate several emails with commas.', 'ozami-ai-chatbot' ); ?></span>
				</p>
				<p><strong><?php esc_html_e( 'Content to learn from', 'ozami-ai-chatbot' ); ?></strong><br>
					<?php foreach ( $types as $t ) : ?>
						<label class="ozami-ai-inline"><input type="checkbox" class="ozami-ai-wz-type" value="<?php echo esc_attr( $t->name ); ?>" <?php checked( in_array( $t->name, (array) $s['post_types'], true ) ); ?>> <?php echo esc_html( $t->labels->name ); ?></label>
					<?php endforeach; ?>
				</p>
				<p class="ozami-ai-msg-line" aria-live="polite"></p>
				<div class="ozami-ai-wz-progress" hidden>
					<div class="ozami-ai-bar-track"><div class="ozami-ai-wz-bar"></div></div>
					<p class="ozami-ai-wz-status"></p>
				</div>
				<p class="ozami-ai-actions">
					<button type="button" class="button button-primary button-hero" id="ozami-ai-wz-learn"><?php esc_html_e( 'Save & learn my website', 'ozami-ai-chatbot' ); ?></button>
					<?php if ( $has_kb ) : ?>
						<button type="button" class="button button-hero ozami-ai-wz-go" data-next="4"><?php esc_html_e( 'Skip, already learned', 'ozami-ai-chatbot' ); ?></button>
					<?php endif; ?>
				</p>
			</div>

			<div class="ozami-ai-card ozami-ai-wz-card" data-panel="4" hidden>
				<h2><?php esc_html_e( 'Your chatbot is ready!', 'ozami-ai-chatbot' ); ?></h2>
				<p class="ozami-ai-wz-learned"></p>
				<p><label><input type="checkbox" id="ozami-ai-wz-enable" checked> <strong><?php esc_html_e( 'Show the chatbot on my website now', 'ozami-ai-chatbot' ); ?></strong></label></p>
				<p class="ozami-ai-actions">
					<button type="button" class="button button-primary button-hero" id="ozami-ai-wz-finish" data-site="<?php echo esc_url( home_url( '/' ) ); ?>" data-settings="<?php echo esc_url( admin_url( 'admin.php?page=ozami-ai-chatbot' ) ); ?>"><?php esc_html_e( 'Finish & open my website', 'ozami-ai-chatbot' ); ?></button>
				</p>
				<p class="description"><?php esc_html_e( 'Tip: open your site in a private window, click the chat bubble and ask something your pages answer.', 'ozami-ai-chatbot' ); ?></p>
			</div>

			<p class="ozami-ai-skip"><a href="<?php echo esc_url( $skip ); ?>"><?php esc_html_e( 'Skip the wizard and show all settings', 'ozami-ai-chatbot' ); ?></a></p>
			</div>
		</div>
		<?php
	}
}
