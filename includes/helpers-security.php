<?php
/**
 * Encryption, usage limits and visitor IP helpers.
 *
 * @package OzamiAIChatbot
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings that hold secrets (stored encrypted).
 *
 * @return string[]
 */
function ozami_ai_secret_fields() {
	return array( 'claude_key', 'openai_key', 'gemini_key', 'voyage_key' );
}

/* =========================================================
 * Encryption of API keys at rest
 * Keys are encrypted with AES-256-GCM using a key derived from this site's secret
 * keys in wp-config.php, so a leaked database backup does not reveal them.
 * ========================================================= */

/**
 * Encryption key derived from the site's wp-config.php secrets.
 *
 * @return string 32 raw bytes.
 */
function ozami_ai_crypto_key() {
	$secret = ( defined( 'AUTH_KEY' ) ? AUTH_KEY : '' ) . ( defined( 'SECURE_AUTH_SALT' ) ? SECURE_AUTH_SALT : '' ) . ( defined( 'LOGGED_IN_KEY' ) ? LOGGED_IN_KEY : '' );
	return hash( 'sha256', 'ozami-ai-chatbot|' . $secret, true );
}

/**
 * Can this server encrypt?
 *
 * @return bool
 */
function ozami_ai_can_encrypt() {
	return function_exists( 'openssl_encrypt' ) && in_array( 'aes-256-gcm', openssl_get_cipher_methods(), true );
}

/**
 * Encrypt a secret. Returns "enc:v1:...", or the plain value if encryption is unavailable.
 *
 * @param string $plain Secret.
 * @return string
 */
function ozami_ai_encrypt( $plain ) {
	$plain = (string) $plain;
	if ( '' === $plain || 0 === strpos( $plain, 'enc:v1:' ) || ! ozami_ai_can_encrypt() ) {
		return $plain;
	}
	$iv     = random_bytes( 12 );
	$tag    = '';
	$cipher = openssl_encrypt( $plain, 'aes-256-gcm', ozami_ai_crypto_key(), OPENSSL_RAW_DATA, $iv, $tag );
	if ( false === $cipher ) {
		return $plain;
	}
	return 'enc:v1:' . base64_encode( $iv . $tag . $cipher ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- encodes encrypted bytes for storage, not obfuscation.
}

/**
 * Decrypt a secret stored by ozami_ai_encrypt(). Plain (older) values are returned unchanged.
 * Returns '' if it cannot be decrypted (for example, after the site's wp-config.php keys changed).
 *
 * @param string $stored Stored value.
 * @return string
 */
function ozami_ai_decrypt( $stored ) {
	$stored = (string) $stored;
	if ( 0 !== strpos( $stored, 'enc:v1:' ) ) {
		return $stored;
	}
	if ( ! ozami_ai_can_encrypt() ) {
		return '';
	}
	$bin = base64_decode( substr( $stored, 7 ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- decodes encrypted bytes, not obfuscation.
	if ( false === $bin || strlen( $bin ) < 29 ) {
		return '';
	}
	$plain = openssl_decrypt( substr( $bin, 28 ), 'aes-256-gcm', ozami_ai_crypto_key(), OPENSSL_RAW_DATA, substr( $bin, 0, 12 ), substr( $bin, 12, 16 ) );
	return false === $plain ? '' : $plain;
}

/* =========================================================
 * Site-wide daily usage limits (protect the AI bill and the support inbox)
 * ========================================================= */

/**
 * Count one use of a daily-limited action. Returns false when today's limit is reached.
 *
 * @param string $what chat|lead.
 * @return bool True if allowed.
 */
function ozami_ai_daily_allow( $what ) {
	$limit = (int) ozami_ai_settings()[ 'daily_' . $what . '_limit' ];
	$key   = 'ozami_ai_day_' . $what . '_' . wp_date( 'Ymd' ); // Resets at midnight in the site's time zone.
	$count = (int) get_transient( $key );
	if ( $limit > 0 && $count >= $limit ) {
		if ( get_transient( 'ozami_ai_limit_hit_' . $what ) !== wp_date( 'Y-m-d' ) ) {
			set_transient( 'ozami_ai_limit_hit_' . $what, wp_date( 'Y-m-d' ), DAY_IN_SECONDS );
			ozami_ai_send_alert_email( 'limit_' . $what, '' );
		}
		return false;
	}
	set_transient( $key, $count + 1, DAY_IN_SECONDS + HOUR_IN_SECONDS );
	return true;
}

/**
 * Today's usage count.
 *
 * @param string $what chat|lead.
 * @return int
 */
function ozami_ai_daily_count( $what ) {
	return (int) get_transient( 'ozami_ai_day_' . $what . '_' . wp_date( 'Ymd' ) );
}

/**
 * Visitor IP used for per-visitor rate limiting. Only the address the web server reports is used:
 * forwarding headers (X-Forwarded-For and similar) can be set by anyone, so they are never trusted here.
 * Behind a proxy/CDN, make the server report the real IP (for example Cloudflare "Restore original
 * visitor IP"), or return it from the `ozami_ai_client_ip` filter.
 *
 * @return string
 */
function ozami_ai_client_ip() {
	$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	$ip = (string) apply_filters( 'ozami_ai_client_ip', $ip );
	return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : 'unknown';
}
