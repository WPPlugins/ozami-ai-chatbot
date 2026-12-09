<?php
/**
 * AI service errors, admin alerts and alert emails.
 *
 * @package OzamiAIChatbot
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Display name of an AI service.
 *
 * @param string $service claude|openai|gemini|voyage.
 * @return string
 */
function ozami_ai_service_name( $service ) {
	$names = array(
		'claude' => 'Claude (Anthropic)',
		'openai' => 'OpenAI',
		'gemini' => 'Gemini (Google)',
		'voyage' => 'Voyage AI',
	);
	return isset( $names[ $service ] ) ? $names[ $service ] : $service;
}

/**
 * Where the site owner manages billing and keys for a service.
 *
 * @param string $service Service.
 * @return string
 */
function ozami_ai_service_dashboard_url( $service ) {
	$urls = array(
		'claude' => 'https://platform.claude.com/',
		'openai' => 'https://platform.openai.com/',
		'gemini' => 'https://aistudio.google.com/',
		'voyage' => 'https://dash.voyageai.com/',
	);
	return isset( $urls[ $service ] ) ? $urls[ $service ] : '';
}

/**
 * Work out why a request failed.
 *
 * @param int    $code HTTP status (0 = could not connect).
 * @param string $body Response body.
 * @return string auth|payment_setup|billing|model|rate|outage|network|other
 */
function ozami_ai_classify_api_error( $code, $body ) {
	$b = strtolower( (string) $body );
	if ( 0 === $code ) {
		return 'network';
	}
	// No payment method on the account: Voyage answers 429 with very low limits.
	if ( 429 === $code && preg_match( '/payment method|reduced rate limit|billing page/', $b ) ) {
		return 'payment_setup';
	}
	if ( 401 === $code || 403 === $code || preg_match( '/invalid[ _-]?(x-)?api[ _-]?key|incorrect api key|api key not valid|api_key_invalid|authentication|permission/', $b ) ) {
		return 'auth';
	}
	if ( 402 === $code || preg_match( '/credit balance|insufficient[ _]quota|billing|exceeded your current quota|quota exceeded|payment|spend(ing)? limit|usage limit/', $b ) ) {
		return 'billing';
	}
	if ( 404 === $code || preg_match( '/model.{0,40}(not found|does not exist|not supported|unavailable|no access)|not_found_error/', $b ) ) {
		return 'model';
	}
	if ( 429 === $code ) {
		return 'rate';
	}
	if ( $code >= 500 ) {
		return 'outage';
	}
	return 'other';
}

/**
 * Problem types that need the site owner to act (these send an email).
 *
 * @return string[]
 */
function ozami_ai_urgent_alert_types() {
	return array( 'auth', 'billing', 'model' );
}

/**
 * Record a failed request as the current alert.
 *
 * @param string $service Service.
 * @param int    $code    HTTP status.
 * @param string $body    Response body or error message.
 * @return string Problem type.
 */
function ozami_ai_record_api_error( $service, $code, $body ) {
	$type     = ozami_ai_classify_api_error( (int) $code, $body );
	$existing = get_option( 'ozami_ai_api_alert' );
	$now      = time();
	// Avoid a database write on every failed request: refresh at most every 10 minutes.
	if ( ! is_array( $existing ) || $existing['service'] !== $service || $existing['type'] !== $type || $now - (int) $existing['time'] > 600 ) {
		update_option(
			'ozami_ai_api_alert',
			array(
				'service' => $service,
				'type'    => $type,
				'code'    => (int) $code,
				'time'    => $now,
				'first'   => ( is_array( $existing ) && $existing['service'] === $service && $existing['type'] === $type ) ? (int) $existing['first'] : $now,
				'detail'  => mb_substr( wp_strip_all_tags( (string) $body ), 0, 300 ),
			),
			false
		);
	}
	if ( in_array( $type, ozami_ai_urgent_alert_types(), true ) ) {
		ozami_ai_send_alert_email( $type, $service );
	}
	ozami_ai_log( ozami_ai_service_name( $service ) . " error ($type, HTTP $code)" );
	return $type;
}

/**
 * The service works again: clear its alert.
 *
 * @param string $service Service.
 */
function ozami_ai_clear_api_alert( $service ) {
	$alert = get_option( 'ozami_ai_api_alert' );
	if ( is_array( $alert ) && $alert['service'] === $service ) {
		delete_option( 'ozami_ai_api_alert' );
	}
}

/**
 * The current alert, if any. Short-lived problems (rate limits, outages, network) expire after an hour.
 *
 * @return array|null
 */
function ozami_ai_api_alert() {
	$alert = get_option( 'ozami_ai_api_alert' );
	if ( ! is_array( $alert ) || empty( $alert['type'] ) ) {
		return null;
	}
	if ( ! in_array( $alert['type'], ozami_ai_urgent_alert_types(), true ) && time() - (int) $alert['time'] > HOUR_IN_SECONDS ) {
		return null;
	}
	return $alert;
}

/**
 * Plain-language explanation of an alert.
 *
 * @param array $alert Alert.
 * @return string
 */
function ozami_ai_alert_message( array $alert ) {
	$name = ozami_ai_service_name( $alert['service'] );
	switch ( $alert['type'] ) {
		case 'auth':
			/* translators: %s: AI service name */
			return sprintf( __( 'Your %s API key was rejected. It may be wrong, deleted or expired. The chatbot can’t answer until you add a working key, so visitors are seeing the contact form.', 'ozami-ai-chatbot' ), $name );
		case 'billing':
			/* translators: %s: AI service name */
			return sprintf( __( 'Your %s account is out of credit or at its spending limit. The chatbot can’t answer until you add credit or raise the limit, so visitors are seeing the contact form.', 'ozami-ai-chatbot' ), $name );
		case 'payment_setup':
			/* translators: %s: AI service name */
			return sprintf( __( '%1$s only allows a few requests a minute until you add a payment method, so the knowledge base can\'t be built. Add one in your %1$s account (free tokens still apply), or remove the key to use keyword search.', 'ozami-ai-chatbot' ), $name );
		case 'model':
			/* translators: %s: AI service name */
			return sprintf( __( 'The %s model you picked isn’t available to your account. Choose another one in Settings. Visitors are seeing the contact form meanwhile.', 'ozami-ai-chatbot' ), $name );
		case 'rate':
			/* translators: %s: AI service name */
			return sprintf( __( '%s is limiting how many requests your account can make per minute, so some visitors saw the contact form. This usually clears within a minute. If it keeps happening, check your rate limits.', 'ozami-ai-chatbot' ), $name );
		case 'outage':
			/* translators: %s: AI service name */
			return sprintf( __( '%s is having problems. Visitors will see the contact form until it recovers.', 'ozami-ai-chatbot' ), $name );
		case 'network':
			/* translators: %s: AI service name */
			return sprintf( __( 'Your site couldn’t connect to %s. If this keeps happening, ask your host whether outgoing connections are blocked.', 'ozami-ai-chatbot' ), $name );
		default:
			/* translators: 1: AI service name, 2: HTTP status code */
			return sprintf( __( '%1$s returned an unexpected error (code %2$d). Visitors are seeing the contact form.', 'ozami-ai-chatbot' ), $name, (int) $alert['code'] );
	}
}

/**
 * Email the support address about a problem, at most once a day per problem.
 *
 * @param string $type    auth|billing|model|limit_chat|limit_lead.
 * @param string $service Service ('' for usage limits).
 */
function ozami_ai_send_alert_email( $type, $service ) {
	if ( empty( ozami_ai_settings()['alert_emails'] ) ) {
		return;
	}
	$flag = 'ozami_ai_alert_mail_' . md5( $type . '|' . $service );
	if ( get_transient( $flag ) ) {
		return;
	}
	set_transient( $flag, 1, DAY_IN_SECONDS );

	$site     = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	$settings = admin_url( 'admin.php?page=ozami-ai-chatbot' );
	if ( 'limit_chat' === $type || 'limit_lead' === $type ) {
		$subject = 'limit_chat' === $type
			/* translators: %s: site name */
			? sprintf( __( '[%s] Chatbot daily message limit reached', 'ozami-ai-chatbot' ), $site )
			/* translators: %s: site name */
			: sprintf( __( '[%s] Chatbot daily support request limit reached', 'ozami-ai-chatbot' ), $site );
		$body    = __( "Your chatbot hit today’s usage limit. It will start answering again tomorrow.", 'ozami-ai-chatbot' ) . "\n\n"
			. __( 'If that’s normal traffic, raise the limit under "Usage limits & alerts". If not, someone may be hammering your chatbot, and the limit is protecting your AI bill and inbox.', 'ozami-ai-chatbot' ) . "\n\n"
			. $settings;
	} else {
		$alert   = array(
			'service' => $service,
			'type'    => $type,
			'code'    => 0,
		);
		/* translators: 1: site name, 2: AI service name */
		$subject = sprintf( __( '[%1$s] Your AI chatbot stopped answering (%2$s)', 'ozami-ai-chatbot' ), $site, ozami_ai_service_name( $service ) );
		$body    = ozami_ai_alert_message( $alert ) . "\n\n"
			/* translators: %s: URL */
			. sprintf( __( 'Fix it in your provider dashboard: %s', 'ozami-ai-chatbot' ), ozami_ai_service_dashboard_url( $service ) ) . "\n"
			/* translators: %s: URL */
			. sprintf( __( 'Chatbot settings: %s', 'ozami-ai-chatbot' ), $settings ) . "\n\n"
			. __( 'You’ll get one email a day about this at most. The alert clears itself once the chatbot works again.', 'ozami-ai-chatbot' );
	}
	/**
	 * Filter who receives chatbot alert emails.
	 *
	 * @param string[] $to   Recipients (default: the support emails).
	 * @param string   $type Problem type.
	 */
	$to = apply_filters( 'ozami_ai_alert_recipients', ozami_ai_support_emails(), $type );
	wp_mail( $to, $subject, $body );
}

/* =========================================================
 * Match strictness. Each embedding model scores similarity on its own scale,
 * so each smart search engine keeps its own value and recommended range.
 * ========================================================= */
