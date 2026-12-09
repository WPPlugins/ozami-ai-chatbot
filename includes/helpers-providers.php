<?php
/**
 * AI providers, models, search settings and text helpers.
 *
 * @package OzamiAIChatbot
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Claude models offered in the settings dropdown.
 * Second value = model supports the "effort" setting (used to keep answers fast and low-cost).
 *
 * @return array model id => array( label, supports_effort )
 */
function ozami_ai_claude_models() {
	$models = array(
		'claude-haiku-5-5'          => array( __( 'Claude Haiku 5.5: fastest, lowest cost (recommended)', 'ozami-ai-chatbot' ), true ),
		'claude-sonnet-5-5'         => array( __( 'Claude Sonnet 5.5: smarter, balanced cost', 'ozami-ai-chatbot' ), true ),
		'claude-opus-5-5'           => array( __( 'Claude Opus 5.5: most capable, higher cost', 'ozami-ai-chatbot' ), true ),
		'claude-fable-5-2'          => array( __( 'Claude Fable 5.2: premium, highest cost', 'ozami-ai-chatbot' ), true ),
		'claude-sonnet-5'           => array( __( 'Claude Sonnet 5 (legacy)', 'ozami-ai-chatbot' ), true ),
		'claude-opus-5'             => array( __( 'Claude Opus 5 (legacy)', 'ozami-ai-chatbot' ), true ),
		'claude-haiku-4-5-20251001' => array( __( 'Claude Haiku 4.5 (legacy)', 'ozami-ai-chatbot' ), false ),
	);
	/**
	 * Filter the Claude models list (add new models without a plugin update).
	 *
	 * @param array $models id => array( label, supports_effort ).
	 */
	return apply_filters( 'ozami_ai_claude_models', $models );
}

/**
 * OpenAI (ChatGPT) models offered in the settings dropdown.
 * Second value = lowest supported reasoning effort ("none" or "low").
 *
 * @return array model id => array( label, lowest effort )
 */
function ozami_ai_openai_models() {
	$models = array(
		'gpt-6-luna'    => array( __( 'GPT-6 Luna: fastest, lowest cost (recommended)', 'ozami-ai-chatbot' ), 'none' ),
		'gpt-6.1-terra' => array( __( 'GPT-6.1 Terra: smarter, low cost', 'ozami-ai-chatbot' ), 'none' ),
		'gpt-6.1-sol'   => array( __( 'GPT-6.1 Sol: balanced intelligence and cost', 'ozami-ai-chatbot' ), 'low' ),
		'gpt-6-astra'   => array( __( 'GPT-6 Astra: most capable, highest cost', 'ozami-ai-chatbot' ), 'low' ),
	);
	/**
	 * Filter the OpenAI models list.
	 *
	 * @param array $models id => array( label, lowest effort ).
	 */
	return apply_filters( 'ozami_ai_openai_models', $models );
}

/**
 * Google Gemini models offered in the settings dropdown.
 *
 * @return array model id => label
 */
function ozami_ai_gemini_models() {
	$models = array(
		'gemini-3.5-flash-lite' => __( 'Gemini 3.5 Flash-Lite: fastest, lowest cost (recommended)', 'ozami-ai-chatbot' ),
		'gemini-3.8-flash'      => __( 'Gemini 3.8 Flash: smarter, balanced cost', 'ozami-ai-chatbot' ),
		'gemini-3.6-flash'      => __( 'Gemini 3.6 Flash (previous generation)', 'ozami-ai-chatbot' ),
		'gemini-4-argon'        => __( 'Gemini 4 Argon: most capable, higher cost', 'ozami-ai-chatbot' ),
	);
	/**
	 * Filter the Gemini models list.
	 *
	 * @param array $models id => label.
	 */
	return apply_filters( 'ozami_ai_gemini_models', $models );
}

/**
 * Voyage AI text embedding models offered in the settings dropdown.
 *
 * @return array model id => label
 */
function ozami_ai_voyage_models() {
	$models = array(
		'voyage-4'         => __( 'voyage-4, balanced quality and cost (recommended)', 'ozami-ai-chatbot' ),
		'voyage-4-large'   => __( 'voyage-4-large, best quality', 'ozami-ai-chatbot' ),
		'voyage-4-lite'    => __( 'voyage-4-lite, lowest latency and cost', 'ozami-ai-chatbot' ),
		'voyage-3-large'   => __( 'voyage-3-large (previous generation)', 'ozami-ai-chatbot' ),
		'voyage-3.5'       => __( 'voyage-3.5 (previous generation)', 'ozami-ai-chatbot' ),
		'voyage-3.5-lite'  => __( 'voyage-3.5-lite (previous generation)', 'ozami-ai-chatbot' ),
		'voyage-finance-2' => __( 'voyage-finance-2, for finance websites', 'ozami-ai-chatbot' ),
		'voyage-law-2'     => __( 'voyage-law-2, for legal websites', 'ozami-ai-chatbot' ),
	);
	/**
	 * Filter the Voyage models list.
	 *
	 * @param array $models id => label.
	 */
	return apply_filters( 'ozami_ai_voyage_models', $models );
}

/**
 * Clean a model ID typed by the user.
 *
 * @param string $id Model ID.
 * @return string
 */
function ozami_ai_sanitize_model_id( $id ) {
	return substr( preg_replace( '/[^a-z0-9.\-_]/', '', strtolower( trim( (string) $id ) ) ), 0, 100 );
}

/**
 * The AI providers the plugin supports.
 *
 * @return array id => array( name, company, signup URL, key placeholder )
 */
function ozami_ai_providers() {
	return array(
		'claude' => array( 'Claude', 'Anthropic', 'https://platform.claude.com/', 'sk-ant-...' ),
		'openai' => array( 'ChatGPT', 'OpenAI', 'https://platform.openai.com/api-keys', 'sk-...' ),
		'gemini' => array( 'Gemini', 'Google', 'https://aistudio.google.com/apikey', 'AIza...' ),
	);
}

/**
 * The selected AI provider.
 *
 * @return string claude|openai|gemini
 */
function ozami_ai_provider() {
	$p = ozami_ai_settings()['provider'];
	return isset( ozami_ai_providers()[ $p ] ) ? $p : 'claude';
}

/**
 * Saved API key of a provider ('' if none).
 *
 * @param string $provider claude|openai|gemini|voyage.
 * @return string
 */
function ozami_ai_provider_key( $provider ) {
	$s = ozami_ai_settings();
	return isset( $s[ $provider . '_key' ] ) ? (string) $s[ $provider . '_key' ] : '';
}

/**
 * Embedding ("search by meaning") model used by each provider.
 * Claude uses Voyage AI (optional); OpenAI and Gemini use their own, with the same key.
 *
 * @return array provider => model id
 */
function ozami_ai_embedding_models() {
	return apply_filters(
		'ozami_ai_embedding_models',
		array(
			'openai' => 'text-embedding-3-small',
			'gemini' => 'gemini-embedding-001',
		)
	);
}

/**
 * Is a Voyage AI key saved (only used with Claude)?
 *
 * @return bool
 */
function ozami_ai_has_voyage() {
	return 'claude' === ozami_ai_embed_provider() && '' !== ozami_ai_provider_key( 'voyage' );
}

/**
 * The provider whose search (embedding) service is used. The WordPress AI Client has no
 * embeddings, so with it the plugin behaves like Claude: keyword search, or Voyage AI if a key is saved.
 *
 * @return string claude|openai|gemini
 */
function ozami_ai_embed_provider() {
	return ozami_ai_use_core() ? 'claude' : ozami_ai_provider();
}

/**
 * Can smart search (embeddings) be used with the current settings?
 *
 * @return bool
 */
function ozami_ai_has_embeddings() {
	$p = ozami_ai_embed_provider();
	return 'claude' === $p ? ozami_ai_has_voyage() : '' !== ozami_ai_provider_key( $p );
}

/**
 * The search setup the knowledge base should be built for: "keyword", the Voyage
 * model (Claude + Voyage), or "openai:<model>" / "gemini:<model>".
 *
 * @return string
 */
function ozami_ai_index_mode() {
	if ( ! ozami_ai_has_embeddings() ) {
		return 'keyword';
	}
	$p = ozami_ai_embed_provider();
	if ( 'claude' === $p ) {
		return ozami_ai_settings()['voyage_model'];
	}
	return $p . ':' . ozami_ai_embedding_models()[ $p ];
}

/**
 * Human-readable name of the smart search engine in use.
 *
 * @return string
 */
function ozami_ai_search_engine_name() {
	$names = array(
		'claude' => 'Voyage AI',
		'openai' => 'OpenAI',
		'gemini' => 'Gemini',
	);
	return $names[ ozami_ai_embed_provider() ];
}

/**
 * Split text into lowercase search keys for keyword search.
 * Words of 5+ letters are cut to their first 5 letters so that related forms
 * match (refund/refunds, deliver/delivery, notify/notification).
 *
 * @param string $text Text.
 * @return string[]
 */
function ozami_ai_search_keys( $text ) {
	static $stop = null;
	if ( null === $stop ) {
		$stop = array_flip(
			explode(
				' ',
				'a an and are as at be but by can could do does did for from get got has have how i if in into is it its me my no not of on or our so than that the their them then there these they this to too us was we were what when where which who why will with would you your yours about also any just like need want please hi hello thanks thank'
			)
		);
	}
	$keys = array();
	foreach ( (array) preg_split( '/[^\p{L}\p{N}]+/u', mb_strtolower( wp_check_invalid_utf8( (string) $text, true ) ), -1, PREG_SPLIT_NO_EMPTY ) as $w ) { // Invalid UTF-8 is cleaned first: preg_split would return false for it.
		if ( mb_strlen( $w ) < 2 || isset( $stop[ $w ] ) ) {
			continue;
		}
		$keys[] = mb_strlen( $w ) >= 5 ? mb_substr( $w, 0, 5 ) : $w;
	}
	return $keys;
}

/**
 * Turn HTML into readable text (drops menus, footers, scripts).
 *
 * @param string $html       HTML.
 * @param bool   $whole_page True when $html is a full page (prefer <main>/<article>).
 * @return array{title:string,text:string}
 */
function ozami_ai_html_to_text( $html, $whole_page = false ) {
	$title = '';
	if ( preg_match( '/<title[^>]*>(.*?)<\/title>/is', $html, $m ) ) {
		$title = trim( html_entity_decode( $m[1], ENT_QUOTES, 'UTF-8' ) );
	}
	if ( $whole_page && ( preg_match( '/<main[\s\S]*?<\/main>/i', $html, $m ) || preg_match( '/<article[\s\S]*?<\/article>/i', $html, $m ) ) ) {
		$html = $m[0];
	}
	$html = preg_replace( '/<(script|style|noscript|svg|iframe|form|nav|footer|header|aside)\b[\s\S]*?<\/\1>/i', ' ', $html );
	$html = preg_replace( '/<!--[\s\S]*?-->/', ' ', $html );
	$html = preg_replace( '/<li[^>]*>/i', "\n• ", $html );
	$html = preg_replace( '/<br\s*\/?>|<\/(p|div|section|li|h[1-6]|tr|ul|ol|table)>/i', "\n", $html );
	$html = preg_replace( '/\[\/?[a-zA-Z0-9_\-]+[^\]]*\]/', ' ', $html ); // Leftover shortcode tags (inner text is kept).
	$text = html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' );

	$lines = array();
	foreach ( preg_split( '/\r?\n/', $text ) as $line ) {
		$line = trim( (string) preg_replace( '/\s+/u', ' ', wp_check_invalid_utf8( $line, true ) ) ); // Invalid UTF-8 bytes are dropped (preg_replace would return null for them).
		if ( mb_strlen( $line ) > 1 ) {
			$lines[] = $line;
		}
	}
	return array(
		'title' => $title,
		'text'  => implode( "\n", $lines ),
	);
}

/**
 * Split text into ~1000 character overlapping chunks.
 *
 * @param string $text    Text.
 * @param int    $size    Target size.
 * @param int    $overlap Overlap between chunks.
 * @return string[]
 */
function ozami_ai_chunk_text( $text, $size = 1000, $overlap = 150 ) {
	$chunks = array();
	$cur    = '';
	foreach ( explode( "\n", $text ) as $p ) {
		if ( mb_strlen( $cur . "\n" . $p ) > $size && mb_strlen( $cur ) > 200 ) {
			$chunks[] = trim( $cur );
			$cur      = mb_substr( $cur, -$overlap ) . "\n" . $p;
		} else {
			$cur .= "\n" . $p;
		}
	}
	if ( mb_strlen( trim( $cur ) ) > 50 ) {
		$chunks[] = trim( $cur );
	}
	$out = array();
	foreach ( $chunks as $c ) {
		while ( mb_strlen( $c ) > $size * 2 ) {
			$out[] = mb_substr( $c, 0, $size * 2 );
			$c     = mb_substr( $c, $size * 2 - $overlap );
		}
		$out[] = $c;
	}
	return $out;
}

/**
 * Store a vector compactly.
 *
 * @param float[] $v Vector.
 * @return string
 */
function ozami_ai_pack_vector( array $v ) {
	return base64_encode( pack( 'g*', ...$v ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- binary vector storage, not obfuscation.
}

/**
 * Read a stored vector.
 *
 * @param string $s Packed vector.
 * @return float[]
 */
function ozami_ai_unpack_vector( $s ) {
	return array_values( unpack( 'g*', base64_decode( $s ) ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- binary vector storage, not obfuscation.
}

/**
 * Cosine similarity.
 *
 * @param float[] $a Vector A.
 * @param float[] $b Vector B.
 * @return float
 */
function ozami_ai_cosine( array $a, array $b ) {
	$dot = 0.0;
	$na  = 0.0;
	$nb  = 0.0;
	$n   = min( count( $a ), count( $b ) );
	for ( $i = 0; $i < $n; $i++ ) {
		$dot += $a[ $i ] * $b[ $i ];
		$na  += $a[ $i ] * $a[ $i ];
		$nb  += $b[ $i ] * $b[ $i ];
	}
	return ( $na && $nb ) ? $dot / sqrt( $na * $nb ) : 0.0;
}

/**
 * Smart search engines and their strictness presets.
 *
 * @return array family => [ name, default, recommended low, recommended high ]
 */
function ozami_ai_score_presets() {
	return apply_filters(
		'ozami_ai_score_presets',
		array(
			'voyage' => array( 'Voyage AI', 0.35, 0.30, 0.45 ),
			'openai' => array( 'OpenAI', 0.30, 0.25, 0.40 ),
			'gemini' => array( 'Gemini', 0.60, 0.55, 0.70 ),
		)
	);
}

/**
 * Which engine family an index mode belongs to.
 *
 * @param string|null $mode Index mode (default: the configured one). 'keyword' => ''.
 * @return string voyage|openai|gemini|''
 */
function ozami_ai_score_family( $mode = null ) {
	$mode = null === $mode ? ozami_ai_index_mode() : (string) $mode;
	if ( '' === $mode || 'keyword' === $mode ) {
		return '';
	}
	if ( 0 === strpos( $mode, 'openai:' ) ) {
		return 'openai';
	}
	if ( 0 === strpos( $mode, 'gemini:' ) ) {
		return 'gemini';
	}
	return 'voyage';
}

/**
 * Match strictness for an engine family.
 *
 * @param string $family voyage|openai|gemini.
 * @return float 0-1.
 */
function ozami_ai_min_score( $family ) {
	$s       = ozami_ai_settings();
	$presets = ozami_ai_score_presets();
	if ( isset( $s['min_scores'][ $family ] ) && is_numeric( $s['min_scores'][ $family ] ) ) {
		$v = (float) $s['min_scores'][ $family ];
	} elseif ( 'voyage' === $family && isset( $s['min_score'] ) && empty( $s['min_scores'] ) ) {
		$v = (float) $s['min_score']; // Sites set up before per-engine values existed.
	} else {
		$v = isset( $presets[ $family ] ) ? (float) $presets[ $family ][1] : 0.35;
	}
	/**
	 * Filter the match strictness used for a search.
	 *
	 * @param float  $v      0-1.
	 * @param string $family voyage|openai|gemini.
	 */
	return (float) apply_filters( 'ozami_ai_min_score', max( 0.0, min( 1.0, $v ) ), $family );
}
