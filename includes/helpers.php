<?php
/**
 * Helper functions.
 *
 * @package OzamiAIChatbot
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Default settings.
 *
 * @return array
 */
function ozami_ai_default_settings() {
	return array(
		'enabled'        => 1, // On by default; the bubble only shows once an API key is saved (see ozami_ai_is_ready()).
		'ai_source'      => function_exists( 'wp_ai_client_prompt' ) ? 'core' : 'own', // core = WordPress AI Client (WordPress 7.0+), own = the keys saved in this plugin.
		'core_provider'  => 'auto', // auto | anthropic | openai | google: which connected WordPress AI provider answers (ai_source 'core').
		'provider'       => 'claude', // claude | openai | gemini (used when ai_source is 'own')
		'claude_key'     => '',
		'claude_model'   => 'claude-haiku-5-5',
		'openai_key'     => '',
		'openai_model'   => 'gpt-6-luna',
		'gemini_key'     => '',
		'gemini_model'   => 'gemini-3.5-flash-lite',
		'voyage_key'     => '',
		'voyage_model'   => 'voyage-4',
		'support_email'  => get_option( 'admin_email' ),
		'bot_name'       => get_bloginfo( 'name' ) . ' Assistant',
		'welcome'        => __( 'Hi! How can I help you today?', 'ozami-ai-chatbot' ),
		'color'          => '#2563eb',
		'position'       => 'right',
		'min_score'      => 0.35,      // Legacy single value (Voyage). See ozami_ai_min_score().
		'min_scores'     => array(),   // Match strictness per smart search engine: voyage|openai|gemini => 0-1.
		'post_types'     => array( 'page', 'post' ),
		'extra_urls'     => '',
		'instructions'   => '',
		'privacy_notice' => __( 'This chat uses AI. Your messages are processed by third-party AI services.', 'ozami-ai-chatbot' ),
		'show_branding'  => 0, // Optional "Powered by Ozami" link: opt-in only (WordPress.org guideline 10).
		'show_logo'      => 0, // Optional Ozami logo in the chat header: opt-in only.
		'daily_chat_limit' => 1000, // Site-wide chat messages per day (0 = no limit). Protects the AI bill from abuse.
		'daily_lead_limit' => 50,   // Site-wide support requests per day (0 = no limit). Protects the inbox from floods.
		'log_questions'    => 1,    // Keep a list of visitor questions for 90 days (Questions page, weekly summary).
		'weekly_summary'   => 1,    // Email a weekly summary to the support address.
		'qa'               => array(), // The site's own questions and answers (array of q / a).
		'starters'         => '',   // Suggested questions shown as buttons in the chat, one per line.
		'exclude_ids'      => null, // Pages left out of the knowledge base (null = never chosen: utility pages are skipped).
		'alert_emails'     => 1,    // Email the support address when the AI stops working (max once a day per problem).
	);
}

/**
 * The standard privacy notice shown in the chat, with the name of the AI service.
 *
 * @param string $provider claude|openai|gemini.
 * @return string
 */
function ozami_ai_privacy_notice_for( $provider ) {
	$all = ozami_ai_providers();
	if ( ! isset( $all[ $provider ] ) ) {
		return ozami_ai_default_settings()['privacy_notice'];
	}
	/* translators: 1: AI product, for example Claude. 2: its company, for example Anthropic */
	return sprintf( __( 'This chat uses AI (%1$s by %2$s). Your messages are processed by third-party AI services.', 'ozami-ai-chatbot' ), $all[ $provider ][0], $all[ $provider ][1] );
}

/**
 * Current settings merged with defaults.
 *
 * @return array
 */
function ozami_ai_settings() {
	static $cache_raw = null, $cache = null;
	$raw = (array) get_option( 'ozami_ai_settings', array() );
	if ( null !== $cache && $raw === $cache_raw ) {
		return $cache;
	}
	$defaults = ozami_ai_default_settings();
	$s        = wp_parse_args( $raw, $defaults );
	// Before the logo had its own switch, one switch showed both: keep what those sites had.
	if ( ! array_key_exists( 'show_logo', $raw ) ) {
		$s['show_logo'] = $s['show_branding'];
	}
	// An empty bot name falls back to the default ("Site name Assistant").
	if ( '' === trim( (string) $s['bot_name'] ) ) {
		$s['bot_name'] = $defaults['bot_name'];
	}
	// The standard privacy notice names the AI service that is chosen. A notice the owner wrote is left alone.
	if ( $s['privacy_notice'] === $defaults['privacy_notice'] ) {
		$s['privacy_notice'] = ( 'core' === $s['ai_source'] && function_exists( 'wp_ai_client_prompt' ) ) ? $defaults['privacy_notice'] : ozami_ai_privacy_notice_for( $s['provider'] );
	}
	// API keys are stored encrypted; decrypt them for use.
	foreach ( ozami_ai_secret_fields() as $field ) {
		$s[ $field ] = ozami_ai_decrypt( (string) $s[ $field ] );
	}
	$cache_raw = $raw;
	$cache     = $s;
	return $s;
}

/**
 * Does the domain of an email address look like it does not exist (a typo such as gmial.com)?
 * Only reports a problem when DNS lookups work at all, so offline machines never get false warnings.
 *
 * @param string $email Email address.
 * @return bool True when the domain has no mail or web records.
 */
function ozami_ai_email_domain_missing( $email ) {
	$at = strrpos( (string) $email, '@' );
	if ( false === $at || ! function_exists( 'checkdnsrr' ) ) {
		return false;
	}
	$domain = substr( $email, $at + 1 );
	if ( '' === $domain ) {
		return false;
	}
	foreach ( array( 'MX', 'A', 'AAAA' ) as $type ) {
		if ( @checkdnsrr( $domain . '.', $type ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- DNS can be unavailable.
			return false;
		}
	}
	return (bool) @checkdnsrr( 'wordpress.org.', 'A' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- proves DNS works here.
}

/**
 * Is the separate Pro add-on active? Always false in this plugin; the Pro add-on returns true
 * with add_filter( 'ozami_ai_is_pro', '__return_true' ). Nothing in this plugin is locked by it:
 * it only changes what the "Pro" screen shows.
 *
 * @return bool
 */
function ozami_ai_is_pro() {
	return (bool) apply_filters( 'ozami_ai_is_pro', false );
}

/**
 * Tags and attributes allowed in the markup the plugin prints in its own admin screens
 * (WordPress post markup, form fields, and the small SVG icons).
 *
 * @return array
 */
function ozami_ai_allowed_html() {
	static $allowed = null;
	if ( null === $allowed ) {
		$global  = array(
			'class'       => true,
			'id'          => true,
			'style'       => true,
			'title'       => true,
			'role'        => true,
			'hidden'      => true,
			'aria-hidden' => true,
			'aria-label'  => true,
			'data-*'      => true,
		);
		$allowed = array_merge(
			wp_kses_allowed_html( 'post' ),
			array(
				'svg'      => array(
					'xmlns'       => true,
					'viewbox'     => true,
					'width'       => true,
					'height'      => true,
					'fill'        => true,
					'aria-hidden' => true,
					'focusable'   => true,
					'class'       => true,
				),
				'path'     => array(
					'd'               => true,
					'fill'            => true,
					'fill-rule'       => true,
					'clip-rule'       => true,
					'stroke'          => true,
					'stroke-width'    => true,
					'stroke-linecap'  => true,
					'stroke-linejoin' => true,
				),
				'form'     => $global + array( 'method' => true, 'action' => true ),
				'input'    => $global + array( 'type' => true, 'name' => true, 'value' => true, 'checked' => true, 'disabled' => true, 'placeholder' => true, 'form' => true ),
				'button'   => $global + array( 'type' => true, 'name' => true, 'value' => true, 'disabled' => true, 'form' => true ),
				'select'   => $global + array( 'name' => true, 'form' => true ),
				'option'   => array( 'value' => true, 'selected' => true ),
				'label'    => $global + array( 'for' => true ),
				'textarea' => $global + array( 'name' => true, 'rows' => true, 'cols' => true, 'form' => true ),
			)
		);
	}
	return $allowed;
}

/**
 * "Pro" badge (crown icon + label) shown next to features that need the Pro version.
 *
 * @return string HTML.
 */
function ozami_ai_pro_badge() {
	return '<span class="ozami-ai-pro"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="14" height="14" fill="none" aria-hidden="true">'
		. '<path fill-rule="evenodd" clip-rule="evenodd" d="M18.9999 20.25C19.4142 20.25 19.7499 20.5858 19.7499 21C19.7499 21.4142 19.4142 21.75 18.9999 21.75H4.99995C4.58573 21.75 4.24995 21.4142 4.24995 21C4.24995 20.5858 4.58573 20.25 4.99995 20.25H18.9999ZM11.9999 2.25C12.6979 2.25002 13.1487 2.72063 13.4589 3.16797C13.773 3.62085 14.0964 4.27689 14.4794 5.04785L15.5869 7.27734C15.8485 7.80395 16.0118 8.12848 16.1582 8.34375C16.2265 8.44429 16.2713 8.49094 16.2949 8.51074C16.3009 8.51578 16.3054 8.51811 16.3076 8.51953C16.3127 8.52077 16.318 8.52154 16.3232 8.52246C16.3238 8.52254 16.3291 8.52282 16.3398 8.51953C16.3686 8.51065 16.4272 8.48636 16.5283 8.4209C16.7458 8.27995 17.0214 8.04452 17.4658 7.66113C18.4651 6.79903 19.2683 6.10439 19.8994 5.67871C20.2149 5.46588 20.5408 5.28216 20.8681 5.18945C21.1718 5.10349 21.515 5.08689 21.8476 5.22656L21.9892 5.2959L22.0917 5.35938C22.1249 5.38126 22.1578 5.40462 22.1894 5.42871C22.5313 5.68959 22.681 6.05696 22.7294 6.41309C22.7753 6.75039 22.739 7.12382 22.6708 7.5C22.5347 8.25148 22.2219 9.26817 21.8349 10.5342L20.6689 14.3467C20.4624 15.022 20.2906 15.5906 20.0966 16.0352C19.895 16.4972 19.6405 16.8985 19.2294 17.2041C18.818 17.5099 18.3609 17.637 17.8613 17.6953C17.3813 17.7513 16.7904 17.75 16.0888 17.75H7.91108C7.20951 17.75 6.61859 17.7513 6.13862 17.6953C5.63899 17.637 5.18193 17.5099 4.77046 17.2041C4.35938 16.8985 4.10491 16.4972 3.90327 16.0352C3.70935 15.5908 3.53738 15.0227 3.331 14.3477L2.16499 10.5342C1.77796 9.26817 1.46518 8.25149 1.32905 7.5C1.26093 7.12382 1.2246 6.75039 1.27046 6.41309C1.31893 6.05695 1.4686 5.68959 1.8105 5.42871L1.90815 5.3584C1.94149 5.33639 1.9759 5.3156 2.01069 5.2959C2.38609 5.08342 2.78393 5.09139 3.13081 5.18945C3.45825 5.28214 3.78486 5.46581 4.10053 5.67871C4.73162 6.10439 5.53483 6.79903 6.53413 7.66113C6.97854 8.04453 7.25412 8.27996 7.47163 8.4209C7.57273 8.48638 7.63129 8.51066 7.6601 8.51953C7.66855 8.52212 7.67377 8.52215 7.67573 8.52246C7.68094 8.52156 7.6862 8.52076 7.69135 8.51953L7.69038 8.52051C7.69101 8.52032 7.69608 8.51824 7.70503 8.51074C7.72864 8.49093 7.77339 8.44426 7.84174 8.34375C7.98809 8.12848 8.15143 7.80394 8.41303 7.27734L9.52046 5.04785C9.90345 4.27689 10.2269 3.62085 10.541 3.16797C10.8512 2.72063 11.3019 2.25 11.9999 2.25ZM11.9999 3.76074C11.9625 3.78836 11.8889 3.85741 11.7744 4.02246C11.5379 4.36346 11.2699 4.89909 10.8642 5.71582L9.75678 7.94434C9.51484 8.43136 9.29976 8.86725 9.08198 9.1875C8.85502 9.5212 8.5462 9.85024 8.0644 9.97266C8.00985 9.98651 7.95402 9.99829 7.89839 10.0068C7.40655 10.0822 6.99379 9.89907 6.65522 9.67969C6.33064 9.46934 5.96428 9.15112 5.55366 8.79688C4.52155 7.90648 3.80038 7.28622 3.26167 6.92285C3.01894 6.75914 2.8565 6.67853 2.75385 6.64355C2.74389 6.75337 2.75231 6.93811 2.80561 7.23242C2.92203 7.87517 3.19991 8.78843 3.59956 10.0957L4.7646 13.9082C4.98124 14.6169 5.12687 15.0876 5.27827 15.4346C5.4219 15.7637 5.54094 15.9077 5.66499 16C5.78868 16.0919 5.95917 16.1639 6.31245 16.2051C6.68559 16.2486 7.17418 16.25 7.91108 16.25H16.0888C16.8257 16.25 17.3143 16.2486 17.6874 16.2051C18.0407 16.1639 18.2112 16.092 18.3349 16C18.459 15.9077 18.578 15.7638 18.7216 15.4346C18.873 15.0876 19.0186 14.6169 19.2353 13.9082L20.4003 10.0957C20.8 8.78843 21.0779 7.87517 21.1943 7.23242C21.2476 6.93803 21.255 6.75336 21.2451 6.64355C21.1424 6.67868 20.9803 6.75959 20.7382 6.92285C20.1995 7.28622 19.4783 7.90647 18.4462 8.79688C18.0356 9.15112 17.6693 9.46933 17.3447 9.67969C17.0061 9.89907 16.5933 10.0822 16.1015 10.0068C16.0459 9.99829 15.9901 9.98651 15.9355 9.97266C15.4537 9.85025 15.1449 9.52121 14.9179 9.1875C14.7001 8.86725 14.4851 8.43135 14.2431 7.94434L13.1357 5.71582C12.73 4.8991 12.462 4.36346 12.2255 4.02246C12.1111 3.85744 12.0374 3.78838 11.9999 3.76074ZM11.9999 11.75C12.5522 11.75 12.9999 12.1977 12.9999 12.75C12.9999 13.3023 12.5522 13.75 11.9999 13.75C11.4477 13.75 10.9999 13.3023 10.9999 12.75C10.9999 12.1977 11.4477 11.75 11.9999 11.75Z" fill="currentColor"></path>'
		. '</svg>' . esc_html__( 'Pro', 'ozami-ai-chatbot' ) . '</span>';
}

/**
 * Remember a one-time message (for example "3 records deleted") for the current admin, to show on the next screen.
 * It replaces a URL parameter, so the screen never has to read a message from the address.
 *
 * @param string $type  Message type.
 * @param int    $count Number to show.
 */
function ozami_ai_flash_set( $type, $count = 0 ) {
	set_transient( 'ozami_ai_flash_' . get_current_user_id(), array( 'type' => sanitize_key( $type ), 'count' => (int) $count ), MINUTE_IN_SECONDS );
}

/**
 * Read and clear the one-time message of the current admin.
 *
 * @return array array( 'type' => string, 'count' => int ), or an empty array.
 */
function ozami_ai_flash_get() {
	$key  = 'ozami_ai_flash_' . get_current_user_id();
	$flash = get_transient( $key );
	if ( false === $flash ) {
		return array();
	}
	delete_transient( $key );
	return is_array( $flash ) ? $flash : array();
}

/**
 * How many pages the chatbot may learn from. 0 (the default) means all pages; a site can set a
 * limit with the `ozami_ai_page_limit` filter.
 *
 * @return int
 */
function ozami_ai_page_limit() {
	return max( 0, (int) apply_filters( 'ozami_ai_page_limit', 0 ) );
}

/**
 * How many own Q&A answers can be saved.
 *
 * @return int
 */
function ozami_ai_qa_limit() {
	return max( 0, (int) apply_filters( 'ozami_ai_qa_limit', 500 ) );
}

/**
 * How many suggested-question buttons the chat can show.
 *
 * @return int
 */
function ozami_ai_starter_limit() {
	return max( 0, (int) apply_filters( 'ozami_ai_starter_limit', 8 ) );
}

/**
 * Page IDs left out of the knowledge base. Until the owner chooses, typical account and shop
 * pages (login, cart, checkout...) are skipped: they only use up the page limit.
 *
 * @return int[]
 */
function ozami_ai_excluded_ids() {
	static $default = null;
	$saved = ozami_ai_settings()['exclude_ids'];
	if ( is_array( $saved ) ) {
		return array_values( array_map( 'absint', $saved ) );
	}
	if ( null === $default ) {
		$default = get_posts(
			array(
				'post_type'        => 'page',
				'post_status'      => 'publish',
				'post_name__in'    => array( 'login', 'lost-password', 'cart', 'checkout', 'my-account', 'profile', 'register', 'purchase-confirmation', 'transaction-failed', 'purchase-history', 'thank-you', 'order-received', 'confirmation', 'download-page-thank-you', 'my-tickets', 'open-a-ticket' ),
				'numberposts'      => -1,
				'fields'           => 'ids',
			)
		);
		$default = array_values( array_unique( array_map( 'absint', (array) apply_filters( 'ozami_ai_default_excluded_ids', $default ) ) ) );
	}
	return $default;
}

/**
 * Logo shown in the chat header when the optional Ozami credit is on.
 *
 * @return string URL.
 */
function ozami_ai_brand_logo_url() {
	// Add-ons (for example Pro) can supply their own logo.
	return (string) apply_filters( 'ozami_ai_chat_logo', ozami_ai_logo_url() );
}

/**
 * Where the "Pro" screen sends people (the Pro add-on is sold separately).
 *
 * @return string URL.
 */
function ozami_ai_pro_url() {
	return (string) apply_filters( 'ozami_ai_pro_url', 'https://ozami.com.au/' );
}

/**
 * Parse a list of emails (separated by commas, semicolons, spaces or new lines).
 *
 * @param string $raw     Raw input.
 * @param array  $invalid Receives entries that are not valid emails.
 * @return string[] Valid, unique emails (max 10).
 */
function ozami_ai_parse_emails( $raw, &$invalid = array() ) {
	$valid   = array();
	$invalid = array();
	foreach ( preg_split( '/[\s,;]+/', (string) $raw, -1, PREG_SPLIT_NO_EMPTY ) as $part ) {
		$email = sanitize_email( $part );
		// An address that sanitizing had to change (stray characters such as < >) is reported, not quietly repaired.
		if ( $email && $email === $part && is_email( $email ) ) {
			$valid[ strtolower( $email ) ] = $email;
		} else {
			$invalid[] = $part;
		}
	}
	return array_slice( array_values( $valid ), 0, 10 );
}

/**
 * Support email recipients from settings.
 *
 * @return string[]
 */
function ozami_ai_support_emails() {
	$emails = ozami_ai_parse_emails( ozami_ai_settings()['support_email'] );
	return $emails ? $emails : array( get_option( 'admin_email' ) );
}

/**
 * URL of the Ozami AI Chatbot product logo (shown in the plugin's admin header).
 *
 * @return string
 */
function ozami_ai_product_logo_url() {
	return OZAMI_AI_URL . 'assets/images/ozami-ai-chatbot-logo.svg?ver=' . (int) filemtime( OZAMI_AI_DIR . 'assets/images/ozami-ai-chatbot-logo.svg' ); // The version in the address makes browsers fetch a changed logo.
}

/**
 * URL of the Ozami logo bundled with the plugin (fixed in the free version).
 *
 * @return string
 */
function ozami_ai_logo_url() {
	return OZAMI_AI_URL . 'assets/images/ozami-logo.png?ver=' . (int) filemtime( OZAMI_AI_DIR . 'assets/images/ozami-logo.png' );
}

/**
 * Ready to show to visitors: configured AND the knowledge base has been built at least once.
 *
 * @return bool
 */
function ozami_ai_is_live() {
	return ozami_ai_is_ready() && '' !== (string) get_option( 'ozami_ai_last_indexed', '' );
}

/**
 * Is the plugin configured enough to answer questions?
 *
 * @return bool
 */
function ozami_ai_is_ready() {
	if ( ozami_ai_use_core() ) {
		return ozami_ai_core_ready();
	}
	return '' !== ozami_ai_provider_key( ozami_ai_provider() );
}

/**
 * Is the WordPress AI Client (WordPress 7.0+) available on this site?
 *
 * @return bool
 */
function ozami_ai_core_available() {
	return function_exists( 'wp_ai_client_prompt' );
}

/**
 * Does the site owner use the WordPress AI Client (keys managed by WordPress) for answers?
 *
 * @return bool
 */
function ozami_ai_use_core() {
	return ozami_ai_core_available() && 'core' === ozami_ai_settings()['ai_source'];
}

/**
 * Has the site owner connected an AI provider in WordPress (so text generation works)?
 *
 * @return bool
 */
function ozami_ai_core_ready() {
	static $ready = null;
	if ( null === $ready ) {
		$ready = false;
		if ( ozami_ai_core_available() ) {
			try {
				$builder = wp_ai_client_prompt( 'test' );
				$id      = ozami_ai_core_provider_id();
				if ( '' !== $id ) {
					$builder = $builder->using_provider( $id );
				}
				$ready = (bool) $builder->is_supported_for_text_generation();
			} catch ( \Throwable $e ) {
				$ready = false;
			}
		}
	}
	return $ready;
}

/**
 * Is at least one AI provider connected in WordPress (whatever provider is preferred in this plugin)?
 *
 * @return bool
 */
function ozami_ai_core_connected() {
	static $connected = null;
	if ( null === $connected ) {
		$connected = false;
		if ( ozami_ai_core_available() ) {
			try {
				$connected = (bool) wp_ai_client_prompt( 'test' )->is_supported_for_text_generation();
			} catch ( \Throwable $e ) {
				$connected = false;
			}
		}
	}
	return $connected;
}

/**
 * The WordPress AI provider the site owner prefers ('' = let WordPress choose).
 *
 * @return string anthropic|openai|google or ''.
 */
function ozami_ai_core_provider_id() {
	$id = ozami_ai_settings()['core_provider'];
	return in_array( $id, array( 'anthropic', 'openai', 'google' ), true ) ? $id : '';
}

/**
 * Providers the owner can prefer when WordPress AI is used: Automatic, plus the providers that are
 * connected in WordPress (the saved choice is always kept in the list).
 *
 * @return array id => label ('' = automatic)
 */
function ozami_ai_core_providers() {
	$all = array(
		'anthropic' => 'Claude (Anthropic)',
		'openai'    => 'ChatGPT (OpenAI)',
		'google'    => 'Gemini (Google)',
	);
	$out = array( '' => __( 'Automatic (WordPress chooses)', 'ozami-ai-chatbot' ) );
	if ( ozami_ai_core_available() ) {
		$registry = class_exists( '\\WordPress\\AiClient\\AiClient' ) ? \WordPress\AiClient\AiClient::defaultRegistry() : null;
		if ( $registry && is_callable( array( $registry, 'isProviderConfigured' ) ) ) {
			foreach ( $all as $id => $label ) {
				try {
					$on = (bool) $registry->isProviderConfigured( $id );
				} catch ( \Throwable $e ) {
					$on = false;
				}
				if ( $on ) {
					$out[ $id ] = $label;
				}
			}
		} else { // Cannot tell which are connected: offer them all.
			$out += $all;
		}
	}
	$saved = ozami_ai_core_provider_id();
	if ( '' !== $saved && ! isset( $out[ $saved ] ) ) {
		/* translators: %s: provider name */
		$out[ $saved ] = sprintf( __( '%s (not connected)', 'ozami-ai-chatbot' ), $all[ $saved ] );
	}
	return $out;
}

/**
 * Log errors only when WP_DEBUG_LOG is on.
 *
 * @param string $message Message.
 */
function ozami_ai_log( $message ) {
	if ( defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
		error_log( '[Ozami AI Chatbot] ' . $message ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
	}
}

/**
 * Admin menu icon, drawn with CSS so it is coloured instantly like the built-in
 * icons (no JavaScript recolouring, so no flash), in every state and colour scheme.
 */
function ozami_ai_menu_icon_css() {
	$svg = file_get_contents( OZAMI_AI_DIR . 'assets/images/menu-icon.svg' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local plugin file.
	if ( ! $svg ) {
		return;
	}
	$url = 'url("data:image/svg+xml;base64,' . base64_encode( $svg ) . '")'; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- inline SVG icon.
	$css = '#adminmenu #toplevel_page_ozami-ai-chatbot div.wp-menu-image::before{'
		. 'content:"";background-color:currentColor;'
		. '-webkit-mask:' . $url . ' center / 20px 20px no-repeat;'
		. 'mask:' . $url . ' center / 20px 20px no-repeat;}';
	wp_add_inline_style( 'admin-menu', $css );
}
add_action( 'admin_enqueue_scripts', 'ozami_ai_menu_icon_css' );

/**
 * Last 4 characters of an API key, for display ("...a1B2").
 *
 * @param string $key API key.
 * @return string
 */
function ozami_ai_key_tail( $key ) {
	return mb_substr( (string) $key, -4 );
}

/* =========================================================
 * AI provider alerts: tell the site owner when the AI stops working
 * (invalid key, out of credit, model unavailable...), and why.
 * ========================================================= */

/**
 * Version string for a plugin asset: changes whenever the file changes, so browsers and
 * caching plugins never keep serving an old copy after an update.
 *
 * @param string $file Path relative to the plugin folder, e.g. assets/chat-widget.js.
 * @return string
 */
function ozami_ai_asset_version( $file ) {
	$path = OZAMI_AI_DIR . $file;
	return OZAMI_AI_VERSION . ( file_exists( $path ) ? '.' . filemtime( $path ) : '' );
}
