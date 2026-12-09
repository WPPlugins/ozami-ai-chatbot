<?php
/**
 * Settings screen.
 *
 * @package OzamiAIChatbot
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Custom tables; direct queries are intentional.
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

/**
 * Settings screen.
 */
trait Ozami_AI_Admin_Settings {

	/**
	 * Settings page.
	 */
	public static function page_settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( Ozami_AI_Wizard::should_show() ) {
			Ozami_AI_Wizard::render();
			return;
		}
		$s     = ozami_ai_settings();
		$stats = Ozami_AI_Indexer::stats();
		$types = get_post_types( array( 'public' => true ), 'objects' );
		unset( $types['attachment'] );
		$name  = 'ozami_ai_settings';
		$smart = Ozami_AI_Indexer::use_smart_search();
		$provider = ozami_ai_provider();
	?>
		<div class="wrap ozami-ai-wrap">
			<?php
			self::header(
				'settings',
				__( 'Settings', 'ozami-ai-chatbot' ),
				'<button type="submit" form="ozami-ai-settings-form" class="ozami-ai-btn is-primary"><span class="dashicons dashicons-saved" aria-hidden="true"></span>' . esc_html__( 'Save Changes', 'ozami-ai-chatbot' ) . '</button>',
				'',
				array(
					'ozami-ai-sec-knowledge' => __( 'Knowledge base', 'ozami-ai-chatbot' ),
					'ozami-ai-sec-connection' => __( 'AI connection', 'ozami-ai-chatbot' ),
					'ozami-ai-sec-chatbot'   => __( 'Chatbot', 'ozami-ai-chatbot' ),
					'ozami-ai-sec-qa'        => __( 'Your own answers', 'ozami-ai-chatbot' ),
					'ozami-ai-sec-answers'   => __( 'Knowledge & answers', 'ozami-ai-chatbot' ),
					'ozami-ai-sec-limits'    => __( 'Usage limits & alerts', 'ozami-ai-chatbot' ),
					'ozami-ai-sec-remove-keys' => __( 'Remove API keys', 'ozami-ai-chatbot' ),
				)
			);
			?>
			<div class="ozami-ai-body">
				<?php settings_errors(); ?>

				<?php if ( ! ozami_ai_is_ready() && '' !== (string) get_option( 'ozami_ai_last_indexed', '' ) ) : ?>
					<div class="notice notice-warning">
						<p>
							<strong><?php esc_html_e( 'Your chatbot is hidden on your website.', 'ozami-ai-chatbot' ); ?></strong>
							<?php
							if ( ozami_ai_use_core() ) {
								esc_html_e( 'No AI provider is connected in WordPress. Connect one under Settings → Connectors, or add a key in this plugin under AI connection.', 'ozami-ai-chatbot' );
							} else {
								esc_html_e( 'There is no API key saved for the selected AI provider. Add a key under AI connection and save, and the chat bubble will come back.', 'ozami-ai-chatbot' );
							}
							?>
						</p>
					</div>
				<?php elseif ( ! ozami_ai_is_ready() ) : ?>
					<div class="notice notice-info">
						<p>
							<?php
							if ( ozami_ai_use_core() ) {
								esc_html_e( 'To get started, connect an AI provider under Settings → Connectors, then click "Build knowledge base". Or add a key in this plugin under AI connection.', 'ozami-ai-chatbot' );
							} else {
								esc_html_e( 'To get started: pick your AI provider below, add its API key, save, then click "Build knowledge base".', 'ozami-ai-chatbot' );
							}
							?>
							<a href="<?php echo esc_url( Ozami_AI_Wizard::url() ); ?>"><?php esc_html_e( 'Or use the setup wizard', 'ozami-ai-chatbot' ); ?> <span class="dashicons dashicons-arrow-right-alt2" aria-hidden="true"></span></a>
						</p>
					</div>
				<?php endif; ?>
				<?php foreach ( array( 'chat' => __( 'chat messages', 'ozami-ai-chatbot' ), 'lead' => __( 'support requests', 'ozami-ai-chatbot' ) ) as $what => $label ) : ?>
					<?php if ( get_transient( 'ozami_ai_limit_hit_' . $what ) === wp_date( 'Y-m-d' ) ) : ?>
						<div class="notice notice-warning">
							<?php /* translators: %s: "chat messages" or "support requests" */ ?>
							<p><?php printf( esc_html__( 'Today\'s limit for %s was reached. If that’s normal traffic, raise the limit under "Usage limits". If not, someone may be hammering your chatbot, and the limit is doing its job.', 'ozami-ai-chatbot' ), esc_html( $label ) ); ?></p>
						</div>
					<?php endif; ?>
				<?php endforeach; ?>
				<?php if ( Ozami_AI_Indexer::needs_rebuild() ) : ?>
					<div class="notice notice-warning" id="ozami-ai-rebuild-notice">
						<p><?php esc_html_e( 'Your AI provider or search setup changed. Click "Build knowledge base" to rebuild the search. Until then, keyword search is used.', 'ozami-ai-chatbot' ); ?></p>
					</div>
				<?php endif; ?>

				<?php self::checklist(); ?>

				<!-- Knowledge base -->
				<div class="ozami-ai-card" id="ozami-ai-sec-knowledge">
					<div class="ozami-ai-card-head">
						<div>
							<h2><?php esc_html_e( 'Knowledge base', 'ozami-ai-chatbot' ); ?></h2>
							<p><?php esc_html_e( 'What the chatbot has learned from your site. Pages you publish or edit later update automatically.', 'ozami-ai-chatbot' ); ?></p>
						</div>
					</div>
					<div class="ozami-ai-card-body">
						<div id="ozami-ai-stats-wrap"><?php echo wp_kses( self::stats_html(), ozami_ai_allowed_html() ); ?></div>
						<div class="ozami-ai-button-row">
							<button type="button" class="ozami-ai-btn is-primary" id="ozami-ai-build" <?php disabled( ! ozami_ai_is_ready() ); ?>><span class="dashicons dashicons-update" aria-hidden="true"></span><?php esc_html_e( 'Build knowledge base', 'ozami-ai-chatbot' ); ?></button>
							<button type="button" class="ozami-ai-btn" id="ozami-ai-test-chat-toggle" <?php disabled( ! ozami_ai_is_ready() ); ?>><span class="dashicons dashicons-format-chat" aria-hidden="true"></span><?php esc_html_e( 'Test chatbot', 'ozami-ai-chatbot' ); ?></button>
							<button type="button" class="ozami-ai-btn" id="ozami-ai-test-email"><span class="dashicons dashicons-email" aria-hidden="true"></span><?php esc_html_e( 'Send test email', 'ozami-ai-chatbot' ); ?></button>
						</div>
						<p class="ozami-ai-msg-line" id="ozami-ai-test-email-msg" role="status" aria-live="polite"></p>
						<div class="ozami-ai-test-chat" id="ozami-ai-test-chat" hidden>
							<label for="ozami-ai-test-q"><?php esc_html_e( 'Ask a question a visitor might ask. Each step is timed, so you can see where it goes wrong.', 'ozami-ai-chatbot' ); ?></label>
							<div class="ozami-ai-test-row">
								<input type="text" id="ozami-ai-test-q" class="regular-text" maxlength="500" placeholder="<?php esc_attr_e( 'e.g. How much does it cost?', 'ozami-ai-chatbot' ); ?>">
								<button type="button" class="ozami-ai-btn is-primary" id="ozami-ai-test-chat-run"><?php esc_html_e( 'Run test', 'ozami-ai-chatbot' ); ?></button>
							</div>
							<ol class="ozami-ai-test-steps" id="ozami-ai-test-steps" aria-live="polite"></ol>
						</div>
						<?php if ( ! ozami_ai_is_ready() ) : ?>
							<p class="description"><?php esc_html_e( '"Build knowledge base" becomes available after you save an API key for your AI provider below.', 'ozami-ai-chatbot' ); ?></p>
						<?php endif; ?>
						<div id="ozami-ai-progress" style="display:none">
							<div class="ozami-ai-bar-track">
								<div id="ozami-ai-bar"></div>
							</div>
							<p id="ozami-ai-status"></p>
						</div>
						<pre id="ozami-ai-log" style="display:none"></pre>
						<div class="ozami-ai-result" id="ozami-ai-build-alert" role="status" aria-live="polite" hidden><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span><span class="ozami-ai-result-text"></span></div>
					</div>
				</div>

				<form method="post" action="options.php" id="ozami-ai-settings-form">
					<?php settings_fields( 'ozami_ai' ); ?>

					<!-- AI connection -->
					<div class="ozami-ai-card" id="ozami-ai-sec-connection">
						<div class="ozami-ai-card-head">
							<div>
								<h2><?php esc_html_e( 'AI connection', 'ozami-ai-chatbot' ); ?></h2>
								<p><?php esc_html_e( 'Pick the AI that writes the answers. You only need a key for that one.', 'ozami-ai-chatbot' ); ?></p>
								<?php if ( ozami_ai_can_encrypt() ) : ?>
									<p class="ozami-ai-secure"><span class="dashicons dashicons-lock" aria-hidden="true"></span><?php esc_html_e( 'Keys are stored encrypted and never appear in the page source.', 'ozami-ai-chatbot' ); ?></p>
								<?php endif; ?>
							</div>
						</div>
						<div class="ozami-ai-fields">
							<?php if ( ozami_ai_core_available() ) : ?>
							<div class="ozami-ai-field">
								<div class="ozami-ai-field-label">
									<label><?php esc_html_e( 'Where is your AI key kept?', 'ozami-ai-chatbot' ); ?></label>
									<p><?php esc_html_e( 'Let WordPress handle the key, or save one just for this plugin.', 'ozami-ai-chatbot' ); ?></p>
								</div>
								<div class="ozami-ai-field-input">
									<div class="ozami-ai-radio-list">
										<label><input type="radio" name="<?php echo esc_attr( $name ); ?>[ai_source]" value="core" <?php checked( 'core', $s['ai_source'] ); ?>> <?php esc_html_e( 'WordPress AI settings (recommended)', 'ozami-ai-chatbot' ); ?></label>
										<label><input type="radio" name="<?php echo esc_attr( $name ); ?>[ai_source]" value="own" <?php checked( 'own', $s['ai_source'] ); ?>> <?php esc_html_e( 'A key saved in this plugin (choose a provider below)', 'ozami-ai-chatbot' ); ?></label>
									</div>
									<?php if ( 'core' === $s['ai_source'] ) : ?>
										<p class="description">
											<?php
											if ( ozami_ai_core_ready() ) {
												esc_html_e( 'WordPress has an AI provider connected. The chatbot will use it, so you don\'t need a key here.', 'ozami-ai-chatbot' );
											} elseif ( ozami_ai_core_connected() ) {
												esc_html_e( 'That provider isn\'t connected in WordPress. Connect it under Settings → Connectors, or choose Automatic.', 'ozami-ai-chatbot' );
											} else {
												esc_html_e( 'No AI provider is connected in WordPress yet. Connect one under Settings → Connectors, or choose the second option and add a key here. You can save these settings first.', 'ozami-ai-chatbot' );
												echo ' <a href="' . esc_url( admin_url( 'options-connectors.php' ) ) . '">' . esc_html__( 'Open Connectors', 'ozami-ai-chatbot' ) . '</a>';
											}
											?>
										</p>
									<?php endif; ?>
									<?php if ( ozami_ai_core_connected() ) : ?>
									<div class="ozami-ai-core-provider"<?php echo ozami_ai_use_core() ? '' : ' hidden'; ?>>
										<label for="ozami-ai-core-provider"><strong><?php esc_html_e( 'Preferred AI provider', 'ozami-ai-chatbot' ); ?></strong></label>
										<select id="ozami-ai-core-provider" name="<?php echo esc_attr( $name ); ?>[core_provider]">
											<?php foreach ( ozami_ai_core_providers() as $cid => $clabel ) : ?>
												<option value="<?php echo esc_attr( $cid ); ?>" <?php selected( ozami_ai_core_provider_id(), $cid ); ?>><?php echo esc_html( $clabel ); ?></option>
											<?php endforeach; ?>
										</select>
										<p class="description"><?php esc_html_e( 'Only matters if you have connected more than one provider in WordPress.', 'ozami-ai-chatbot' ); ?></p>
									</div>
									<?php endif; ?>
								</div>
							</div>
							<?php endif; ?>
							<div class="ozami-ai-own-key"<?php echo ozami_ai_use_core() ? ' hidden' : ''; ?>>
								<?php if ( ozami_ai_core_connected() ) : ?>
									<p class="description ozami-ai-field-note"><?php esc_html_e( 'WordPress already has an AI provider connected. Choose "WordPress AI settings" above to use it without adding a key here. A key saved in WordPress isn\'t shared with this plugin.', 'ozami-ai-chatbot' ); ?></p>
								<?php endif; ?>
							<div class="ozami-ai-field">
								<div class="ozami-ai-field-label">
									<label><?php esc_html_e( 'AI provider', 'ozami-ai-chatbot' ); ?></label>
									<p><?php esc_html_e( 'Use whichever provider you already have an account with. You can switch later.', 'ozami-ai-chatbot' ); ?></p>
								</div>
								<div class="ozami-ai-field-input">
									<div class="ozami-ai-providers" role="radiogroup" aria-label="<?php esc_attr_e( 'AI provider', 'ozami-ai-chatbot' ); ?>">
										<?php foreach ( ozami_ai_providers() as $pid => $p ) : ?>
											<label class="ozami-ai-provider">
												<input type="radio" name="<?php echo esc_attr( $name ); ?>[provider]" value="<?php echo esc_attr( $pid ); ?>" <?php checked( $provider, $pid ); ?>>
												<span class="ozami-ai-provider-card">
													<span class="ozami-ai-provider-top">
														<span class="ozami-ai-pi ozami-ai-pi-<?php echo esc_attr( $pid ); ?>" aria-hidden="true"></span>
														<span class="ozami-ai-provider-text"><strong><?php echo esc_html( $p[0] ); ?></strong><small><?php echo esc_html( $p[1] ); ?></small></span>
													</span>
													<?php if ( ozami_ai_provider_key( $pid ) ) : ?><span class="ozami-ai-provider-ok"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span><?php esc_html_e( 'Key saved', 'ozami-ai-chatbot' ); ?></span><?php endif; ?>
												</span>
											</label>
										<?php endforeach; ?>
									</div>
								</div>
							</div>

							<!-- Claude -->
							<div class="ozami-ai-provider-section<?php echo 'claude' === $provider ? ' is-active' : ''; ?>" data-provider="claude">
								<div class="ozami-ai-field">
									<div class="ozami-ai-field-label">
										<label for="ozami-ai-claude-key"><?php esc_html_e( 'Claude API key', 'ozami-ai-chatbot' ); ?> <span class="ozami-ai-tag is-required"><?php esc_html_e( 'Required', 'ozami-ai-chatbot' ); ?></span></label>
										<p><?php esc_html_e( 'Writes the answers. API usage is billed by Anthropic.', 'ozami-ai-chatbot' ); ?></p>
									</div>
									<div class="ozami-ai-field-input">
										<?php self::key_field( 'claude', $s['claude_key'], 'sk-ant-...', 'claude' !== $provider ); ?>
										<p class="ozami-ai-signup"><a href="https://platform.claude.com/" target="_blank" rel="noopener noreferrer"><?php esc_html_e( "Don't have a key? Create a free Anthropic account and get your API key", 'ozami-ai-chatbot' ); ?> <span class="dashicons dashicons-arrow-right-alt2" aria-hidden="true"></span></a></p>
									</div>
								</div>
								<div class="ozami-ai-field">
									<div class="ozami-ai-field-label">
										<label for="ozami-ai-claude-model"><?php esc_html_e( 'Claude model', 'ozami-ai-chatbot' ); ?></label>
										<p><?php esc_html_e( 'Haiku is recommended for support chat: fast and low-cost.', 'ozami-ai-chatbot' ); ?></p>
									</div>
									<div class="ozami-ai-field-input">
										<?php self::model_select( 'claude', wp_list_pluck( ozami_ai_claude_models(), 0), $s['claude_model'] ); ?>
										<p class="description"><?php esc_html_e( 'Choose "Custom model ID" to use a newer model.', 'ozami-ai-chatbot' ); ?></p>
									</div>
								</div>
							</div>

							<!-- OpenAI -->
							<div class="ozami-ai-provider-section<?php echo 'openai' === $provider ? ' is-active' : ''; ?>" data-provider="openai">
								<div class="ozami-ai-field">
									<div class="ozami-ai-field-label">
										<label for="ozami-ai-openai-key"><?php esc_html_e( 'OpenAI API key', 'ozami-ai-chatbot' ); ?> <span class="ozami-ai-tag is-required"><?php esc_html_e( 'Required', 'ozami-ai-chatbot' ); ?></span></label>
										<p><?php esc_html_e( 'Writes the answers and powers smart search with the same key. API usage is billed by OpenAI.', 'ozami-ai-chatbot' ); ?></p>
									</div>
									<div class="ozami-ai-field-input">
										<?php self::key_field( 'openai', $s['openai_key'], 'sk-...', 'openai' !== $provider ); ?>
										<p class="ozami-ai-signup"><a href="https://platform.openai.com/api-keys" target="_blank" rel="noopener noreferrer"><?php esc_html_e( "Don't have a key? Create an OpenAI account and get your API key", 'ozami-ai-chatbot' ); ?> <span class="dashicons dashicons-arrow-right-alt2" aria-hidden="true"></span></a></p>
									</div>
								</div>
								<div class="ozami-ai-field">
									<div class="ozami-ai-field-label">
										<label for="ozami-ai-openai-model"><?php esc_html_e( 'ChatGPT model', 'ozami-ai-chatbot' ); ?></label>
										<p><?php esc_html_e( 'Luna is recommended for support chat: fast and low-cost.', 'ozami-ai-chatbot' ); ?></p>
									</div>
									<div class="ozami-ai-field-input">
										<?php self::model_select( 'openai', wp_list_pluck( ozami_ai_openai_models(), 0), $s['openai_model'] ); ?>
										<p class="description"><?php esc_html_e( 'Smart search is included: no extra key needed.', 'ozami-ai-chatbot' ); ?></p>
									</div>
								</div>
							</div>

							<!-- Gemini -->
							<div class="ozami-ai-provider-section<?php echo 'gemini' === $provider ? ' is-active' : ''; ?>" data-provider="gemini">
								<div class="ozami-ai-field">
									<div class="ozami-ai-field-label">
										<label for="ozami-ai-gemini-key"><?php esc_html_e( 'Gemini API key', 'ozami-ai-chatbot' ); ?> <span class="ozami-ai-tag is-required"><?php esc_html_e( 'Required', 'ozami-ai-chatbot' ); ?></span></label>
										<p><?php esc_html_e( 'Writes the answers and powers smart search with the same key. API usage is billed by Google.', 'ozami-ai-chatbot' ); ?></p>
									</div>
									<div class="ozami-ai-field-input">
										<?php self::key_field( 'gemini', $s['gemini_key'], 'AIza...', 'gemini' !== $provider ); ?>
										<p class="ozami-ai-signup"><a href="https://aistudio.google.com/apikey" target="_blank" rel="noopener noreferrer"><?php esc_html_e( "Don't have a key? Get a Gemini API key in Google AI Studio", 'ozami-ai-chatbot' ); ?> <span class="dashicons dashicons-arrow-right-alt2" aria-hidden="true"></span></a></p>
									</div>
								</div>
								<div class="ozami-ai-field">
									<div class="ozami-ai-field-label">
										<label for="ozami-ai-gemini-model"><?php esc_html_e( 'Gemini model', 'ozami-ai-chatbot' ); ?></label>
										<p><?php esc_html_e( 'Flash-Lite is recommended for support chat: fast and low-cost.', 'ozami-ai-chatbot' ); ?></p>
									</div>
									<div class="ozami-ai-field-input">
										<?php self::model_select( 'gemini', ozami_ai_gemini_models(), $s['gemini_model'] ); ?>
										<p class="description"><?php esc_html_e( 'Smart search is included: no extra key needed.', 'ozami-ai-chatbot' ); ?></p>
									</div>
								</div>
							</div>
							</div><!-- /own key -->
							<div class="ozami-ai-voyage-block"<?php echo ( ozami_ai_use_core() || 'claude' === $provider ) ? '' : ' hidden'; ?>>
								<?php if ( ozami_ai_use_core() ) : ?><p class="description ozami-ai-field-note"><?php esc_html_e( 'WordPress AI can\'t search by meaning. Add a Voyage AI key below if you want that. Otherwise the chatbot uses keyword search.', 'ozami-ai-chatbot' ); ?></p><?php endif; ?>
								<div class="ozami-ai-field">
									<div class="ozami-ai-field-label">
										<label for="ozami-ai-voyage-key"><?php esc_html_e( 'Voyage AI API key', 'ozami-ai-chatbot' ); ?> <span class="ozami-ai-tag"><?php esc_html_e( 'Optional', 'ozami-ai-chatbot' ); ?></span></label>
										<p><?php esc_html_e( 'Optional smart search for Claude and WordPress AI (ChatGPT and Gemini already include it). Finds pages by meaning, not just matching words. Voyage AI is a separate service and may need a payment method. Without a key, keyword search is used.', 'ozami-ai-chatbot' ); ?></p>
									</div>
									<div class="ozami-ai-field-input">
										<?php self::key_field( 'voyage', $s['voyage_key'], 'pa-...', true ); ?>
										<p class="ozami-ai-signup"><a href="https://dash.voyageai.com/" target="_blank" rel="noopener noreferrer"><?php esc_html_e( "Don't have a key? Create a Voyage AI account and get your API key", 'ozami-ai-chatbot' ); ?> <span class="dashicons dashicons-arrow-right-alt2" aria-hidden="true"></span></a></p>
									</div>
								</div>
								<div class="ozami-ai-field">
									<div class="ozami-ai-field-label">
										<label for="ozami-ai-voyage-model"><?php esc_html_e( 'Voyage model', 'ozami-ai-chatbot' ); ?></label>
										<p><?php esc_html_e( 'If you change this, rebuild the knowledge base.', 'ozami-ai-chatbot' ); ?></p>
									</div>
									<div class="ozami-ai-field-input">
										<?php self::model_select( 'voyage', ozami_ai_voyage_models(), $s['voyage_model'] ); ?>
									</div>
								</div>
							</div><!-- /voyage -->
						</div>
					</div>

					<!-- Chatbot -->
					<div class="ozami-ai-card" id="ozami-ai-sec-chatbot">
						<div class="ozami-ai-card-head">
							<div>
								<h2><?php esc_html_e( 'Chatbot', 'ozami-ai-chatbot' ); ?></h2>
								<p><?php esc_html_e( 'How the chat window looks and where unanswered questions go.', 'ozami-ai-chatbot' ); ?></p>
							</div>
						</div>
						<div class="ozami-ai-fields">
							<div class="ozami-ai-field">
								<div class="ozami-ai-field-label">
									<label for="ozami-ai-enabled"><?php esc_html_e( 'Show chatbot on site', 'ozami-ai-chatbot' ); ?></label>
									<p><?php esc_html_e( 'Show or hide the chat bubble. It appears once the knowledge base is built.', 'ozami-ai-chatbot' ); ?></p>
								</div>
								<div class="ozami-ai-field-input">
									<label class="ozami-ai-switch">
										<input type="checkbox" id="ozami-ai-enabled" name="<?php echo esc_attr( $name ); ?>[enabled]" value="1" <?php checked( $s['enabled'] ); ?>>
										<span class="ozami-ai-switch-ui" aria-hidden="true"></span>
										<span><?php esc_html_e( 'Enabled', 'ozami-ai-chatbot' ); ?></span>
									</label>
								</div>
							</div>

							<div class="ozami-ai-field">
								<div class="ozami-ai-field-label">
									<label for="ozami-ai-email"><?php esc_html_e( 'Support emails', 'ozami-ai-chatbot' ); ?></label>
									<p><?php esc_html_e( 'Unanswered questions are sent to all of these addresses (up to 10).', 'ozami-ai-chatbot' ); ?></p>
								</div>
								<div class="ozami-ai-field-input">
									<textarea id="ozami-ai-email" rows="2" name="<?php echo esc_attr( $name ); ?>[support_email]" placeholder="support@example.com, sales@example.com"><?php echo esc_textarea( $s['support_email'] ); ?></textarea>
									<p class="description"><?php esc_html_e( 'Separate multiple emails with commas.', 'ozami-ai-chatbot' ); ?></p>
								</div>
							</div>

							<div class="ozami-ai-field">
								<div class="ozami-ai-field-label">
									<label for="ozami-ai-bot-name"><?php esc_html_e( 'Bot name', 'ozami-ai-chatbot' ); ?></label>
									<p><?php esc_html_e( 'Shown at the top of the chat window.', 'ozami-ai-chatbot' ); ?></p>
								</div>
								<div class="ozami-ai-field-input">
									<input type="text" id="ozami-ai-bot-name" name="<?php echo esc_attr( $name ); ?>[bot_name]" value="<?php echo esc_attr( $s['bot_name'] ); ?>" placeholder="<?php echo esc_attr( ozami_ai_default_settings()['bot_name'] ); ?>">
									<p class="description"><?php esc_html_e( 'Leave empty to use your site name plus "Assistant".', 'ozami-ai-chatbot' ); ?></p>
								</div>
							</div>

							<div class="ozami-ai-field">
								<div class="ozami-ai-field-label">
									<label for="ozami-ai-welcome"><?php esc_html_e( 'Welcome message', 'ozami-ai-chatbot' ); ?></label>
									<p><?php esc_html_e( 'The first message visitors see.', 'ozami-ai-chatbot' ); ?></p>
								</div>
								<div class="ozami-ai-field-input">
									<input type="text" id="ozami-ai-welcome" name="<?php echo esc_attr( $name ); ?>[welcome]" value="<?php echo esc_attr( $s['welcome'] ); ?>">
								</div>
							</div>

							<div class="ozami-ai-field">
								<div class="ozami-ai-field-label">
									<span class="ozami-ai-label-text"><?php esc_html_e( 'Suggested questions', 'ozami-ai-chatbot' ); ?></span>
									<?php /* translators: %d: how many suggested questions can be shown */ ?>
									<p><?php printf( esc_html__( 'Buttons under the welcome message so visitors can start with one click. Up to %d.', 'ozami-ai-chatbot' ), (int) ozami_ai_starter_limit() ); ?></p>
								</div>
								<div class="ozami-ai-field-input">
									<input type="hidden" name="<?php echo esc_attr( $name ); ?>[starters_present]" value="1">
									<div class="ozami-ai-starter-list" id="ozami-ai-starter-list" data-max="<?php echo (int) ozami_ai_starter_limit(); ?>" data-name="<?php echo esc_attr( $name ); ?>" data-placeholder="<?php esc_attr_e( 'e.g. How much does it cost?', 'ozami-ai-chatbot' ); ?>" data-remove="<?php esc_attr_e( 'Remove', 'ozami-ai-chatbot' ); ?>">
										<?php foreach ( array_values( array_filter( array_map( 'trim', explode( "\n", (string) $s['starters'] ) ) ) ) as $starter ) : ?>
											<div class="ozami-ai-starter-row">
												<input type="text" maxlength="80" name="<?php echo esc_attr( $name ); ?>[starters_list][]" value="<?php echo esc_attr( $starter ); ?>" placeholder="<?php esc_attr_e( 'e.g. How much does it cost?', 'ozami-ai-chatbot' ); ?>" aria-label="<?php esc_attr_e( 'Suggested question', 'ozami-ai-chatbot' ); ?>">
												<button type="button" class="ozami-ai-icon-btn ozami-ai-starter-remove" title="<?php esc_attr_e( 'Remove', 'ozami-ai-chatbot' ); ?>" aria-label="<?php esc_attr_e( 'Remove', 'ozami-ai-chatbot' ); ?>"><span class="dashicons dashicons-no-alt" aria-hidden="true"></span></button>
											</div>
										<?php endforeach; ?>
									</div>
									<button type="button" class="ozami-ai-btn" id="ozami-ai-starter-add"><?php esc_html_e( 'Add new question', 'ozami-ai-chatbot' ); ?></button>
								</div>
							</div>

							<div class="ozami-ai-field">
								<div class="ozami-ai-field-label">
									<label for="ozami-ai-color"><?php esc_html_e( 'Colour & position', 'ozami-ai-chatbot' ); ?></label>
									<p><?php esc_html_e( 'Main colour and the corner where the chat bubble appears.', 'ozami-ai-chatbot' ); ?></p>
								</div>
								<div class="ozami-ai-field-input ozami-ai-inline-fields">
									<input type="color" id="ozami-ai-color" name="<?php echo esc_attr( $name ); ?>[color]" value="<?php echo esc_attr( $s['color'] ); ?>" aria-label="<?php esc_attr_e( 'Colour', 'ozami-ai-chatbot' ); ?>">
									
									<select name="<?php echo esc_attr( $name ); ?>[position]" aria-label="<?php esc_attr_e( 'Position', 'ozami-ai-chatbot' ); ?>">
										<option value="right" <?php selected( $s['position'], 'right' ); ?>><?php esc_html_e( 'Bottom right', 'ozami-ai-chatbot' ); ?></option>
										<option value="left" <?php selected( $s['position'], 'left' ); ?>><?php esc_html_e( 'Bottom left', 'ozami-ai-chatbot' ); ?></option>
									</select>
								</div>
							</div>

							
							<div class="ozami-ai-field">
								<div class="ozami-ai-field-label">
									<label for="ozami-ai-logo"><?php esc_html_e( 'Ozami branding', 'ozami-ai-chatbot' ); ?></label>
									<p><?php esc_html_e( 'Both are optional and off by default. Thanks for supporting the plugin!', 'ozami-ai-chatbot' ); ?></p>
								</div>
								<div class="ozami-ai-field-input ozami-ai-switch-stack">
									<label class="ozami-ai-switch">
										<input type="checkbox" id="ozami-ai-logo" name="<?php echo esc_attr( $name ); ?>[show_logo]" value="1" <?php checked( $s['show_logo'] ); ?>>
										<span class="ozami-ai-switch-ui" aria-hidden="true"></span>
										<span><?php esc_html_e( 'Show the Ozami logo in the chat header', 'ozami-ai-chatbot' ); ?></span>
									</label>
									<label class="ozami-ai-switch">
										<input type="checkbox" id="ozami-ai-branding" name="<?php echo esc_attr( $name ); ?>[show_branding]" value="1" <?php checked( $s['show_branding'] ); ?>>
										<span class="ozami-ai-switch-ui" aria-hidden="true"></span>
										<span><?php esc_html_e( 'Show a small "Powered by Ozami" link at the bottom of the chat', 'ozami-ai-chatbot' ); ?></span>
									</label>
								</div>
							</div>

							<div class="ozami-ai-field">
								<div class="ozami-ai-field-label">
									<label for="ozami-ai-privacy"><?php esc_html_e( 'Privacy notice in chat', 'ozami-ai-chatbot' ); ?></label>
									<p><?php esc_html_e( 'Shown at the top of the chat, with a link to your privacy policy page (Settings → Privacy).', 'ozami-ai-chatbot' ); ?></p>
								</div>
								<div class="ozami-ai-field-input">
									<input type="text" id="ozami-ai-privacy" name="<?php echo esc_attr( $name ); ?>[privacy_notice]" value="<?php echo esc_attr( $s['privacy_notice'] ); ?>">
									<p class="description"><?php esc_html_e( 'Suggested policy text is available in the Privacy Policy Guide.', 'ozami-ai-chatbot' ); ?></p>
								</div>
							</div>
						</div>
					</div>

					<!-- Own answers -->
					<div class="ozami-ai-card" id="ozami-ai-sec-qa">
						<div class="ozami-ai-card-head">
							<div>
								<h2><?php esc_html_e( 'Your own answers', 'ozami-ai-chatbot' ); ?></h2>
								<?php /* translators: %d: how many answers can be saved */ ?>
								<p><?php printf( esc_html__( 'Write your own answers to questions visitors ask a lot. The chatbot uses these first. Up to %d answers.', 'ozami-ai-chatbot' ), (int) ozami_ai_qa_limit() ); ?></p>
							</div>
						</div>
						<div class="ozami-ai-fields">
							<div class="ozami-ai-field">
								<div class="ozami-ai-field-label">
									<label><?php esc_html_e( 'Questions and answers', 'ozami-ai-chatbot' ); ?></label>
									<p><?php esc_html_e( 'See the Questions page for what visitors asked that the chatbot couldn’t answer.', 'ozami-ai-chatbot' ); ?></p>
								</div>
								<div class="ozami-ai-field-input">
									<input type="hidden" name="<?php echo esc_attr( $name ); ?>[qa_present]" value="1">
									<?php
									$qa_rows = Ozami_AI_Indexer::qa_rows();
									if ( ! $qa_rows ) {
										$qa_rows = array( array( 'q' => '', 'a' => '' ) );
									}
									// Coming from "Write an answer" on the Questions page: make sure that question has a row, ready for the answer.
									// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only pre-fills a form, nothing is saved.
									$want   = isset( $_GET['ozami_ai_answer'] ) ? mb_substr( trim( sanitize_text_field( wp_unslash( $_GET['ozami_ai_answer'] ) ) ), 0, 200 ) : '';
									$target = -1;
									if ( '' !== $want ) {
										foreach ( $qa_rows as $i => $row ) {
											if ( 0 === strcasecmp( trim( $row['q'] ), $want ) ) {
												$target = $i;
											}
										}
										if ( $target < 0 ) {
											$last = count( $qa_rows ) - 1;
											if ( '' === trim( $qa_rows[ $last ]['q'] . $qa_rows[ $last ]['a'] ) ) {
												$qa_rows[ $last ]['q'] = $want; // Use the empty row.
												$target                = $last;
											} elseif ( count( $qa_rows ) < ozami_ai_qa_limit() ) {
												$qa_rows[] = array( 'q' => $want, 'a' => '' );
												$target    = count( $qa_rows ) - 1;
											}
										}
									}
									?>
									<?php if ( $target >= 0 ) : ?>
										<div class="notice notice-info inline ozami-ai-qa-note"><p>
											<?php
											/* translators: %s: the question a visitor asked */
											printf( esc_html__( 'Write the answer for “%s” below, then save. The chatbot will use it from then on.', 'ozami-ai-chatbot' ), esc_html( $want ) );
											?>
										</p></div>
									<?php elseif ( '' !== $want ) : ?>
										<div class="notice notice-warning inline ozami-ai-qa-note"><p><?php esc_html_e( 'You have reached the limit of saved answers. Remove one you no longer need to add this question.', 'ozami-ai-chatbot' ); ?></p></div>
									<?php endif; ?>
									<div class="ozami-ai-qa-list" id="ozami-ai-qa-list" data-max="<?php echo esc_attr( ozami_ai_qa_limit() ); ?>" data-name="<?php echo esc_attr( $name ); ?>">
										<?php foreach ( $qa_rows as $i => $row ) : ?>
											<div class="ozami-ai-qa-row<?php echo (int) $i === $target ? ' is-target' : ''; ?>">
												<input type="text" maxlength="200" name="<?php echo esc_attr( $name ); ?>[qa][<?php echo (int) $i; ?>][q]" value="<?php echo esc_attr( $row['q'] ); ?>" placeholder="<?php esc_attr_e( 'Question, e.g. Do you offer refunds?', 'ozami-ai-chatbot' ); ?>" aria-label="<?php esc_attr_e( 'Question', 'ozami-ai-chatbot' ); ?>">
												<textarea rows="2" maxlength="1500" name="<?php echo esc_attr( $name ); ?>[qa][<?php echo (int) $i; ?>][a]" placeholder="<?php esc_attr_e( 'Your answer', 'ozami-ai-chatbot' ); ?>" aria-label="<?php esc_attr_e( 'Answer', 'ozami-ai-chatbot' ); ?>"><?php echo esc_textarea( $row['a'] ); ?></textarea>
												<button type="button" class="ozami-ai-icon-btn ozami-ai-qa-remove" title="<?php esc_attr_e( 'Remove', 'ozami-ai-chatbot' ); ?>" aria-label="<?php esc_attr_e( 'Remove', 'ozami-ai-chatbot' ); ?>"><span class="dashicons dashicons-no-alt" aria-hidden="true"></span></button>
											</div>
										<?php endforeach; ?>
									</div>
									<button type="button" class="ozami-ai-btn" id="ozami-ai-qa-add"><?php esc_html_e( 'Add another answer', 'ozami-ai-chatbot' ); ?></button>
									<p class="description"><?php esc_html_e( 'The chatbot picks up your answers a few seconds after you save.', 'ozami-ai-chatbot' ); ?></p>
								</div>
							</div>
						</div>
					</div>

					<!-- Knowledge & answers -->
					<div class="ozami-ai-card" id="ozami-ai-sec-answers">
						<div class="ozami-ai-card-head">
							<div>
								<h2><?php esc_html_e( 'Knowledge & answers', 'ozami-ai-chatbot' ); ?></h2>
								<p><?php esc_html_e( 'What the chatbot learns from, and how it answers.', 'ozami-ai-chatbot' ); ?></p>
							</div>
						</div>
						<div class="ozami-ai-fields">
							<div class="ozami-ai-field">
								<div class="ozami-ai-field-label">
									<label><?php esc_html_e( 'Content to learn from', 'ozami-ai-chatbot' ); ?></label>
									<p><?php esc_html_e( 'Choose what the chatbot learns from: pages, posts, products, docs or FAQs. Only published content without a password is used.', 'ozami-ai-chatbot' ); ?></p>
								</div>
								<div class="ozami-ai-field-input">
									<div class="ozami-ai-checks">
										<?php foreach ( $types as $t ) : ?>
											<label class="ozami-ai-check"><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[post_types][]" value="<?php echo esc_attr( $t->name ); ?>" <?php checked( in_array( $t->name, (array) $s['post_types'], true ) ); ?>> <?php echo esc_html( $t->labels->name ); ?></label>
										<?php endforeach; ?>
									</div>
								</div>
							</div>

							<div class="ozami-ai-field">
								<div class="ozami-ai-field-label">
									<label for="ozami-ai-urls"><?php esc_html_e( 'Extra page URLs', 'ozami-ai-chatbot' ); ?></label>
									<p><?php esc_html_e( 'One per line, for pages not covered above (for example a separate documentation site).', 'ozami-ai-chatbot' ); ?></p>
								</div>
								<div class="ozami-ai-field-input">
									<textarea id="ozami-ai-urls" rows="4" name="<?php echo esc_attr( $name ); ?>[extra_urls]" placeholder="https://example.com/some-page/"><?php echo esc_textarea( $s['extra_urls'] ); ?></textarea>
								</div>
							</div>

							<div class="ozami-ai-field">
								<div class="ozami-ai-field-label">
									<label for="ozami-ai-exclude"><?php esc_html_e( 'Pages to leave out', 'ozami-ai-chatbot' ); ?></label>
									<p><?php esc_html_e( 'Pages to skip, such as login, cart or account. Until you choose, these are skipped automatically.', 'ozami-ai-chatbot' ); ?></p>
								</div>
								<div class="ozami-ai-field-input">
									<?php
									$all_pages = get_posts( array( 'post_type' => 'page', 'post_status' => 'publish', 'numberposts' => 500, 'orderby' => 'title', 'order' => 'ASC' ) );
									$excluded  = ozami_ai_excluded_ids();
									?>
									<input type="hidden" name="<?php echo esc_attr( $name ); ?>[exclude_ids_present]" value="1">
									<select id="ozami-ai-exclude" class="ozami-ai-multiselect" multiple size="8" name="<?php echo esc_attr( $name ); ?>[exclude_ids][]">
										<?php foreach ( $all_pages as $pg ) : ?>
											<option value="<?php echo (int) $pg->ID; ?>" <?php selected( in_array( (int) $pg->ID, $excluded, true ) ); ?>><?php echo esc_html( get_the_title( $pg ) ? get_the_title( $pg ) : '#' . $pg->ID ); ?></option>
										<?php endforeach; ?>
									</select>
									<p class="description"><?php esc_html_e( 'Hold Ctrl (Cmd on Mac) to select several pages.', 'ozami-ai-chatbot' ); ?></p>
								</div>
							</div>

							<div class="ozami-ai-field">
								<div class="ozami-ai-field-label">
									<label for="ozami-ai-instructions"><?php esc_html_e( 'Extra instructions', 'ozami-ai-chatbot' ); ?></label>
									<p><?php esc_html_e( 'Tell the chatbot about your business and how it should talk.', 'ozami-ai-chatbot' ); ?></p>
								</div>
								<div class="ozami-ai-field-input">
									<textarea id="ozami-ai-instructions" rows="3" name="<?php echo esc_attr( $name ); ?>[instructions]" placeholder="<?php esc_attr_e( 'e.g. Be friendly and keep answers short. We are an online store that sells handmade furniture.', 'ozami-ai-chatbot' ); ?>"><?php echo esc_textarea( $s['instructions'] ); ?></textarea>
								</div>
							</div>

							<?php
							$score_family  = ozami_ai_score_family();
							$score_presets = ozami_ai_score_presets();
							$score_preset  = $score_family ? $score_presets[$score_family] : array( '', 0.35, 0.30, 0.45 );
							$score_value   = $score_family ? ozami_ai_min_score( $score_family ) : 0.35;
							$score_pending = $score_family && ! Ozami_AI_Indexer::use_smart_search();
							?>
							<div class="ozami-ai-field<?php echo $score_family ? '' : ' ozami-ai-field-off'; ?>">
								<div class="ozami-ai-field-label">
									<label for="ozami-ai-score"><?php esc_html_e( 'Match strictness', 'ozami-ai-chatbot' ); ?></label>
									<p><?php esc_html_e( 'How closely your content has to match a question before the chatbot answers. Anything below goes straight to the contact form, without using the AI. Needs smart search (Voyage AI, OpenAI or Gemini).', 'ozami-ai-chatbot' ); ?></p>
								</div>
								<div class="ozami-ai-field-input">
									<?php if ( $score_family ) : ?>
										<input type="hidden" name="<?php echo esc_attr( $name ); ?>[min_score_family]" value="<?php echo esc_attr( $score_family ); ?>">
									<?php endif; ?>
									<div class="ozami-ai-range">
										<span class="ozami-ai-range-end"><?php esc_html_e( 'Answer more', 'ozami-ai-chatbot' ); ?><br><small>0</small></span>
										<input type="range" id="ozami-ai-score" min="0" max="1" step="0.05" name="<?php echo esc_attr( $name ); ?>[min_score]" value="<?php echo esc_attr( number_format( $score_value, 2, '.', '' ) ); ?>" data-low="<?php echo esc_attr( $score_preset[2] ); ?>" data-high="<?php echo esc_attr( $score_preset[3] ); ?>" data-default="<?php echo esc_attr( $score_preset[1] ); ?>" <?php disabled( ! $score_family ); ?>>
										<span class="ozami-ai-range-end"><?php esc_html_e( 'Stricter', 'ozami-ai-chatbot' ); ?><br><small>1</small></span>
										<output for="ozami-ai-score" id="ozami-ai-score-value"><?php echo esc_html( number_format( $score_value, 2 ) ); ?></output>
									</div>
									<?php if ( ! $score_family ) : ?>
										<p class="description ozami-ai-note"><?php esc_html_e( 'Not used right now, because the chatbot is on keyword search. To use it, add a Voyage AI key or switch to OpenAI or Gemini, save, then click "Build knowledge base".', 'ozami-ai-chatbot' ); ?></p>
									<?php else : ?>
										<p class="description" id="ozami-ai-score-label"></p>
										<p class="description">
											<?php
											/* translators: 1: search engine name, 2: low value, 3: high value, 4: default value */
											printf( esc_html__( 'Recommended for %1$s: %2$s – %3$s (default %4$s). Each provider scores matches differently, so each keeps its own setting.', 'ozami-ai-chatbot' ), esc_html( $score_preset[0] ), esc_html( number_format( $score_preset[2], 2 ) ), esc_html( number_format( $score_preset[3], 2 ) ), esc_html( number_format( $score_preset[1], 2 ) ) );
											?>
											<button type="button" class="button-link" id="ozami-ai-score-reset"><?php esc_html_e( 'Reset to default', 'ozami-ai-chatbot' ); ?></button>
										</p>
										<?php if ( $score_pending ) : ?>
											<p class="description ozami-ai-note"><?php esc_html_e( 'Takes effect after you click "Build knowledge base". Until then the chatbot uses keyword search and ignores this.', 'ozami-ai-chatbot' ); ?></p>
										<?php endif; ?>
									<?php endif; ?>
								</div>
							</div>

							<?php
							/**
							 * Add extra settings rows (add-ons). Use the `ozami_ai_settings[...]` field name
							 * and the .ozami-ai-field / .ozami-ai-field-label / .ozami-ai-field-input markup.
							 *
							 * @param array $s Current settings.
							 */
							do_action( 'ozami_ai_settings_rows', $s );
							?>
						</div>
					</div>

					<!-- Usage limits -->
					<div class="ozami-ai-card" id="ozami-ai-sec-limits">
						<div class="ozami-ai-card-head">
							<div>
								<h2><?php esc_html_e( 'Usage limits & alerts', 'ozami-ai-chatbot' ); ?></h2>
								<p><?php esc_html_e( 'Stops bots from running up your AI bill or flooding your inbox. Once a limit is hit, visitors see the contact form (chat) or are asked to try again tomorrow (support requests). Limits reset daily.', 'ozami-ai-chatbot' ); ?></p>
							</div>
						</div>
						<div class="ozami-ai-fields">
							<div class="ozami-ai-field">
								<div class="ozami-ai-field-label">
									<label for="ozami-ai-daily-chat"><?php esc_html_e( 'Chat messages per day', 'ozami-ai-chatbot' ); ?></label>
									<p><?php esc_html_e( 'Maximum AI answers per day for the whole site. 0 = no limit.', 'ozami-ai-chatbot' ); ?></p>
								</div>
								<div class="ozami-ai-field-input">
									<input type="number" id="ozami-ai-daily-chat" class="ozami-ai-small-input" min="0" step="1" name="<?php echo esc_attr( $name ); ?>[daily_chat_limit]" value="<?php echo esc_attr( $s['daily_chat_limit'] ); ?>">
									<?php /* translators: %s: number of messages used today */ ?>
									<p class="description"><?php printf( esc_html__( 'Used today: %s', 'ozami-ai-chatbot' ), esc_html( number_format_i18n( ozami_ai_daily_count( 'chat' ) ) ) ); ?></p>
								</div>
							</div>
							<div class="ozami-ai-field">
								<div class="ozami-ai-field-label">
									<label for="ozami-ai-daily-lead"><?php esc_html_e( 'Support requests per day', 'ozami-ai-chatbot' ); ?></label>
									<p><?php esc_html_e( 'Maximum contact-form requests per day for the whole site. 0 = no limit.', 'ozami-ai-chatbot' ); ?></p>
								</div>
								<div class="ozami-ai-field-input">
									<input type="number" id="ozami-ai-daily-lead" class="ozami-ai-small-input" min="0" step="1" name="<?php echo esc_attr( $name ); ?>[daily_lead_limit]" value="<?php echo esc_attr( $s['daily_lead_limit'] ); ?>">
									<?php /* translators: %s: number of requests received today */ ?>
									<p class="description"><?php printf( esc_html__( 'Received today: %s', 'ozami-ai-chatbot' ), esc_html( number_format_i18n( ozami_ai_daily_count( 'lead' ) ) ) ); ?></p>
								</div>
							</div>
							<div class="ozami-ai-field">
								<div class="ozami-ai-field-label">
									<label for="ozami-ai-log-questions"><?php esc_html_e( 'Question log', 'ozami-ai-chatbot' ); ?></label>
									<p><?php esc_html_e( 'Keep a list of what visitors ask for 90 days. It feeds the Questions page and the weekly summary. Turn it off if you’d rather not store questions.', 'ozami-ai-chatbot' ); ?></p>
								</div>
								<div class="ozami-ai-field-input">
									<label class="ozami-ai-switch">
										<input type="checkbox" id="ozami-ai-log-questions" name="<?php echo esc_attr( $name ); ?>[log_questions]" value="1" <?php checked( $s['log_questions'] ); ?>>
										<span class="ozami-ai-switch-ui" aria-hidden="true"></span>
										<span><?php esc_html_e( 'Keep a list of visitor questions', 'ozami-ai-chatbot' ); ?></span>
									</label>
								</div>
							</div>
							<div class="ozami-ai-field">
								<div class="ozami-ai-field-label">
									<label for="ozami-ai-weekly"><?php esc_html_e( 'Weekly summary', 'ozami-ai-chatbot' ); ?></label>
									<p><?php esc_html_e( 'A weekly email: how many questions came in, how many were answered, and what the chatbot missed.', 'ozami-ai-chatbot' ); ?></p>
								</div>
								<div class="ozami-ai-field-input">
									<label class="ozami-ai-switch">
										<input type="checkbox" id="ozami-ai-weekly" name="<?php echo esc_attr( $name ); ?>[weekly_summary]" value="1" <?php checked( $s['weekly_summary'] ); ?>>
										<span class="ozami-ai-switch-ui" aria-hidden="true"></span>
										<span><?php esc_html_e( 'Email me a weekly summary', 'ozami-ai-chatbot' ); ?></span>
									</label>
								</div>
							</div>
							<div class="ozami-ai-field">
								<div class="ozami-ai-field-label">
									<label for="ozami-ai-alert-emails"><?php esc_html_e( 'Email alerts', 'ozami-ai-chatbot' ); ?></label>
									<p><?php esc_html_e( 'Sent to your support emails when the chatbot stops answering (out of credit, bad API key) or a daily limit is hit. One email a day per problem at most.', 'ozami-ai-chatbot' ); ?></p>
								</div>
								<div class="ozami-ai-field-input">
									<label class="ozami-ai-switch">
										<input type="checkbox" id="ozami-ai-alert-emails" name="<?php echo esc_attr( $name ); ?>[alert_emails]" value="1" <?php checked( $s['alert_emails'] ); ?>>
										<span class="ozami-ai-switch-ui" aria-hidden="true"></span>
										<span><?php esc_html_e( 'Email me when the chatbot needs attention', 'ozami-ai-chatbot' ); ?></span>
									</label>
									<p class="description"><?php esc_html_e( 'Limits reset at midnight in your site\'s time zone (Settings → General).', 'ozami-ai-chatbot' ); ?></p>
								</div>
							</div>
						</div>
					</div>

					<!-- Danger zone -->
					<div class="ozami-ai-card is-danger" id="ozami-ai-sec-remove-keys">
						<div class="ozami-ai-fields">
							<div class="ozami-ai-field">
								<div class="ozami-ai-field-label">
									<label for="ozami-ai-clear-keys"><?php esc_html_e( 'Remove API keys', 'ozami-ai-chatbot' ); ?></label>
									<p><?php echo esc_html( ozami_ai_use_core() ? __( 'Deletes the keys saved in this plugin when you save. Keys in WordPress Connectors are not touched, so the chatbot keeps answering.', 'ozami-ai-chatbot' ) : __( 'Deletes the saved Claude and Voyage AI keys when you save. The chatbot stops answering until you add a key again.', 'ozami-ai-chatbot' ) ); ?></p>
								</div>
								<div class="ozami-ai-field-input">
									<label class="ozami-ai-check"><input type="checkbox" id="ozami-ai-clear-keys" name="<?php echo esc_attr( $name ); ?>[clear_keys]" value="1"> <?php esc_html_e( 'Delete saved API keys', 'ozami-ai-chatbot' ); ?></label>
								</div>
							</div>
						</div>
					</div>

					<div class="ozami-ai-form-footer">
						<button type="submit" class="ozami-ai-btn is-primary is-large"><span class="dashicons dashicons-saved" aria-hidden="true"></span><?php esc_html_e( 'Save Changes', 'ozami-ai-chatbot' ); ?></button>
					</div>
				</form>
			</div>
		</div>
	<?php
	}
}
