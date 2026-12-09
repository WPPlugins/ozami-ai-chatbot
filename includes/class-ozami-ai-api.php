<?php
/**
 * External AI services. The site owner chooses one provider for answers:
 * Anthropic Claude, OpenAI (ChatGPT) or Google Gemini. Smart search uses
 * embeddings from Voyage AI (with Claude, optional) or from OpenAI / Gemini.
 * All are disclosed in readme.txt under "External services".
 *
 * @package OzamiAIChatbot
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * API client.
 */
class Ozami_AI_API {

	/* =========================================================
	 * Embeddings (smart search)
	 * ========================================================= */

	/**
	 * Create embeddings with the provider's search model.
	 *
	 * @param string[] $texts      Texts.
	 * @param string   $input_type document|query.
	 * @return array|WP_Error list of vectors, in the same order as $texts.
	 */
	public static function embed( array $texts, $input_type = 'document' ) {
		$provider = ozami_ai_embed_provider();
		if ( 'openai' === $provider ) {
			return self::embed_openai( $texts );
		}
		if ( 'gemini' === $provider ) {
			return self::embed_gemini( $texts, $input_type );
		}
		return self::embed_voyage( $texts, $input_type );
	}

	/**
	 * Voyage AI embeddings (used with Claude).
	 *
	 * @param string[] $texts      Texts.
	 * @param string   $input_type document|query.
	 * @return array|WP_Error
	 */
	private static function embed_voyage( array $texts, $input_type ) {
		$s   = ozami_ai_settings();
		$out = array();
		foreach ( array_chunk( $texts, 64 ) as $batch ) {
			$json = self::post_json(
				'https://api.voyageai.com/v1/embeddings',
				array( 'Authorization' => 'Bearer ' . $s['voyage_key'] ),
				array(
					'input'      => array_values( $batch ),
					'model'      => $s['voyage_model'],
					'input_type' => $input_type,
				),
				'voyage'
			);
			if ( is_wp_error( $json ) ) {
				return $json;
			}
			if ( empty( $json['data'] ) ) {
				return new WP_Error( 'ozami_ai_voyage', 'Voyage AI returned no embeddings.' );
			}
			usort(
				$json['data'],
				function ( $a, $b ) {
					return $a['index'] - $b['index'];
				}
			);
			foreach ( $json['data'] as $d ) {
				$out[] = $d['embedding'];
			}
		}
		return $out;
	}

	/**
	 * OpenAI embeddings.
	 *
	 * @param string[] $texts Texts.
	 * @return array|WP_Error
	 */
	private static function embed_openai( array $texts ) {
		$s   = ozami_ai_settings();
		$out = array();
		foreach ( array_chunk( $texts, 64 ) as $batch ) {
			$json = self::post_json(
				'https://api.openai.com/v1/embeddings', // phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- uses the owner's own API key.
				array( 'Authorization' => 'Bearer ' . $s['openai_key'] ),
				array(
					'input'      => array_values( $batch ),
					'model'      => ozami_ai_embedding_models()['openai'],
					'dimensions' => 768, // Smaller vectors: faster search, same quality for support content.
				),
				'openai'
			);
			if ( is_wp_error( $json ) ) {
				return $json;
			}
			if ( empty( $json['data'] ) ) {
				return new WP_Error( 'ozami_ai_openai', 'OpenAI returned no embeddings.' );
			}
			usort(
				$json['data'],
				function ( $a, $b ) {
					return $a['index'] - $b['index'];
				}
			);
			foreach ( $json['data'] as $d ) {
				$out[] = $d['embedding'];
			}
		}
		return $out;
	}

	/**
	 * Google Gemini embeddings.
	 *
	 * @param string[] $texts      Texts.
	 * @param string   $input_type document|query.
	 * @return array|WP_Error
	 */
	private static function embed_gemini( array $texts, $input_type ) {
		$s     = ozami_ai_settings();
		$model = ozami_ai_embedding_models()['gemini'];
		$out   = array();
		// Google documents two request styles (task settings inside "embedContentConfig", or as fields of each
		// request). Try the newer one first and fall back to the older one; remember which one worked.
		$styles = get_transient( 'ozami_ai_gemini_style' ) === 'legacy' ? array( true ) : array( false, true );
		foreach ( array_chunk( $texts, 50 ) as $batch ) {
			$json = null;
			foreach ( $styles as $legacy ) {
				$requests = array();
				$task     = 'query' === $input_type ? 'RETRIEVAL_QUERY' : 'RETRIEVAL_DOCUMENT';
				foreach ( $batch as $text ) {
					$req = array(
						'model'   => 'models/' . $model,
						'content' => array( 'parts' => array( array( 'text' => $text ) ) ),
					);
					if ( $legacy ) {
						$req['taskType']             = $task;
						$req['outputDimensionality'] = 768;
					} else {
						$req['embedContentConfig'] = array(
							'taskType'             => $task,
							'outputDimensionality' => 768,
						);
					}
					$requests[] = $req;
				}
				$json = self::post_json(
					'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode( $model ) . ':batchEmbedContents', // phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- uses the owner's own API key.
					array( 'x-goog-api-key' => $s['gemini_key'] ),
					array( 'requests' => $requests ),
					'gemini'
				);
				if ( ! is_wp_error( $json ) ) {
					if ( $legacy ) {
						set_transient( 'ozami_ai_gemini_style', 'legacy', DAY_IN_SECONDS );
					}
					break;
				}
			}
			if ( is_wp_error( $json ) ) {
				return $json;
			}
			if ( empty( $json['embeddings'] ) || count( $json['embeddings'] ) !== count( $batch ) ) {
				return new WP_Error( 'ozami_ai_gemini', 'Gemini returned no embeddings.' );
			}
			foreach ( $json['embeddings'] as $e ) {
				$out[] = $e['values'];
			}
		}
		return $out;
	}

	/* =========================================================
	 * Answers
	 * ========================================================= */

	/**
	 * Ask the chosen AI to answer from the retrieved content.
	 *
	 * @param string $question Question.
	 * @param array  $chunks   Retrieved chunks.
	 * @param array  $history  Previous messages.
	 * @return string|WP_Error Answer, or OZAMI_AI_NO_ANSWER.
	 */
	public static function answer( $question, array $chunks, array $history = array() ) {
		$s       = ozami_ai_settings();
		$context = array();
		foreach ( $chunks as $i => $c ) {
			$context[] = '[Source ' . ( $i + 1 ) . '] ' . $c['title'] . "\nURL: " . $c['url'] . "\n" . $c['content'];
		}
		$system = 'You are "' . $s['bot_name'] . '", the support assistant for ' . get_bloginfo( 'name' ) . ' (' . home_url() . ').' . "\n"
			. $s['instructions'] . "\n\n"
			. "RULES:\n"
			. "- Answer ONLY using the information in <website_content>. Do not use outside knowledge or guess.\n"
			. '- If the content does not clearly answer the question, or it needs a human (custom quotes, refunds, account or order problems, bug reports), reply with exactly: ' . OZAMI_AI_NO_ANSWER . "\n"
			. "- Sources that start with \"Question:\" and \"Answer:\" are official answers written by the site owner. If they conflict with other sources, trust them.
"
			. "- Keep answers short (2-6 sentences or a short list). Plain text, no markdown headings.\n"
			. "- When helpful, end with one relevant page link from the sources, like: More info: <URL>\n"
			. "- Never invent prices, dates, features or policies.\n"
			. "- Reply in the same language the visitor writes in.\n\n"
			. "<website_content>\n" . implode( "\n\n---\n\n", $context ) . "\n</website_content>";

		/**
		 * Filter the system prompt sent to the AI.
		 *
		 * @param string $system   Prompt.
		 * @param string $question Visitor question.
		 * @param array  $chunks   Retrieved chunks.
		 */
		$system = apply_filters( 'ozami_ai_system_prompt', $system, $question, $chunks );

		$messages = array();
		foreach ( array_slice( $history, -6 ) as $m ) {
			if ( ! is_array( $m ) || empty( $m['content'] ) ) {
				continue;
			}
			$messages[] = array(
				'role'    => ( isset( $m['role'] ) && 'user' === $m['role'] ) ? 'user' : 'assistant',
				'content' => mb_substr( sanitize_textarea_field( (string) $m['content'] ), 0, 2000 ),
			);
		}
		$messages[] = array(
			'role'    => 'user',
			'content' => $question,
		);
		return self::chat( $system, $messages );
	}

	/**
	 * Keyword search helper (Claude without Voyage AI): turn the visitor's question into
	 * search keywords, including synonyms and the words a website would likely use.
	 *
	 * @param string $question Visitor question.
	 * @param array  $history  Previous messages (to understand follow-up questions).
	 * @return string[]|WP_Error Keywords.
	 */
	public static function keywords( $question, array $history = array() ) {
		$context = '';
		foreach ( array_slice( $history, -4 ) as $m ) {
			if ( is_array( $m ) && ! empty( $m['content'] ) ) {
				$context .= ( ( isset( $m['role'] ) && 'user' === $m['role'] ) ? 'Visitor: ' : 'Assistant: ' ) . mb_substr( sanitize_textarea_field( (string) $m['content'] ), 0, 500 ) . "\n";
			}
		}
		$system = 'You turn a website visitor\'s question into search keywords for the website of ' . get_bloginfo( 'name' ) . '. '
			. 'Output ONLY a comma-separated list of 8 to 20 keywords or short phrases: the important words from the question, '
			. 'synonyms, and the terms the website itself would likely use (product, feature or service names). '
			. 'If the question is not in English, include keywords in both the question\'s language and English. No other text.';
		// Keywords are a helper step: if the AI is slow, search with the visitor's own words instead.
		self::$call_cap = (int) apply_filters( 'ozami_ai_keywords_timeout', 12 );
		$text           = self::chat(
			$system,
			array(
				array(
					'role'    => 'user',
					'content' => ( $context ? "Earlier conversation:\n" . $context . "\n" : '' ) . 'Question: ' . $question,
				),
			),
			1024
		);
		self::$call_cap = 0;
		if ( is_wp_error( $text ) ) {
			return $text;
		}
		return array_values( array_filter( array_map( 'trim', preg_split( '/[,\n]+/', $text ) ) ) );
	}

	/**
	 * Send a system prompt + conversation to the selected provider and return the reply text.
	 *
	 * @param string $system     System instructions.
	 * @param array  $messages   array( array( role => user|assistant, content => text ) ).
	 * @param int    $max_tokens Output budget (includes the model's thinking on reasoning models).
	 * @return string|WP_Error
	 */
	public static function chat( $system, array $messages, $max_tokens = 2048 ) {
		$messages = self::alternate( $messages );
		if ( ozami_ai_use_core() ) {
			return self::chat_core( $system, $messages, $max_tokens );
		}
		$provider = ozami_ai_provider();
		if ( 'openai' === $provider ) {
			return self::chat_openai( $system, $messages, $max_tokens );
		}
		if ( 'gemini' === $provider ) {
			return self::chat_gemini( $system, $messages, $max_tokens );
		}
		return self::chat_claude( $system, $messages, $max_tokens );
	}

	/**
	 * Make roles alternate and start with "user" (required by Claude and Gemini).
	 *
	 * @param array $messages Messages.
	 * @return array
	 */
	private static function alternate( array $messages ) {
		$clean = array();
		foreach ( $messages as $m ) {
			if ( empty( $clean ) && 'user' !== $m['role'] ) {
				continue;
			}
			if ( ! empty( $clean ) && end( $clean )['role'] === $m['role'] ) {
				$clean[ count( $clean ) - 1 ]['content'] .= "\n" . $m['content'];
				continue;
			}
			$clean[] = $m;
		}
		return $clean;
	}

	/**
	 * WordPress AI Client (WordPress 7.0+): the site owner connects the AI provider in WordPress itself.
	 *
	 * @param string $system     System.
	 * @param array  $messages   Messages.
	 * @param int    $max_tokens Max tokens.
	 * @return string|WP_Error
	 */
	private static function chat_core( $system, array $messages, $max_tokens ) {
		$last = array_pop( $messages );
		if ( ! $last ) {
			return new WP_Error( 'ozami_ai_empty', __( 'Nothing to send.', 'ozami-ai-chatbot' ) );
		}
		$context = '';
		foreach ( $messages as $m ) {
			$context .= ( 'user' === $m['role'] ? 'Visitor: ' : 'Assistant: ' ) . $m['content'] . "\n";
		}
		$prompt = ( '' !== $context ? "Conversation so far:\n" . $context . "\nVisitor's new message:\n" : '' ) . $last['content'];
		if ( ! function_exists( 'wp_ai_client_prompt' ) ) { // Only on WordPress 7.0 and newer.
			return new WP_Error( 'ozami_ai_core', __( 'The WordPress AI Client needs WordPress 7.0 or newer.', 'ozami-ai-chatbot' ) );
		}
		try {
			$builder = wp_ai_client_prompt( $prompt )
				->using_system_instruction( $system )
				->using_max_tokens( (int) $max_tokens );
			if ( '' !== ozami_ai_core_provider_id() ) {
				$builder = $builder->using_provider( ozami_ai_core_provider_id() );
			}
			$text = $builder->generate_text();
		} catch ( \Throwable $e ) {
			return new WP_Error( 'ozami_ai_core', $e->getMessage() );
		}
		if ( is_wp_error( $text ) ) {
			return $text;
		}
		return trim( (string) $text );
	}

	/**
	 * Anthropic Claude (Messages API).
	 *
	 * @param string $system     System.
	 * @param array  $messages   Messages.
	 * @param int    $max_tokens Max tokens.
	 * @return string|WP_Error
	 */
	private static function chat_claude( $system, array $messages, $max_tokens ) {
		$s    = ozami_ai_settings();
		$body = array(
			'model'      => $s['claude_model'],
			'max_tokens' => $max_tokens,
			'system'     => $system,
			'messages'   => $messages,
		);
		// Newer Claude models think before answering; low effort keeps support answers fast and cheap.
		$models = ozami_ai_claude_models();
		if ( ! isset( $models[ $s['claude_model'] ] ) || ! empty( $models[ $s['claude_model'] ][1] ) ) {
			$body['output_config'] = array( 'effort' => 'low' );
		}
		$json = self::post_json(
			'https://api.anthropic.com/v1/messages', // phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- uses the owner's own API key.
			array(
				'x-api-key'         => $s['claude_key'],
				'anthropic-version' => '2023-06-01',
			),
			apply_filters( 'ozami_ai_claude_request', $body ),
			'claude'
		);
		if ( is_wp_error( $json ) ) {
			return $json;
		}
		$text = '';
		foreach ( (array) ( isset( $json['content'] ) ? $json['content'] : array() ) as $block ) {
			if ( isset( $block['type'], $block['text'] ) && 'text' === $block['type'] ) {
				$text .= $block['text'];
			}
		}
		return trim( $text );
	}

	/**
	 * OpenAI (Responses API).
	 *
	 * @param string $system     System.
	 * @param array  $messages   Messages.
	 * @param int    $max_tokens Max tokens.
	 * @return string|WP_Error
	 */
	private static function chat_openai( $system, array $messages, $max_tokens ) {
		$s      = ozami_ai_settings();
		$models = ozami_ai_openai_models();
		$effort = isset( $models[ $s['openai_model'] ] ) ? $models[ $s['openai_model'] ][1] : 'low';
		$body   = array(
			'model'             => $s['openai_model'],
			'instructions'      => $system,
			'input'             => $messages,
			'max_output_tokens' => $max_tokens,
			'reasoning'         => array( 'effort' => $effort ), // Least thinking the model allows: fast, low-cost answers.
			'store'             => false, // Don't keep visitor conversations on OpenAI's side.
		);
		$json   = self::post_json(
			'https://api.openai.com/v1/responses', // phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- uses the owner's own API key.
			array( 'Authorization' => 'Bearer ' . $s['openai_key'] ),
			apply_filters( 'ozami_ai_openai_request', $body ),
			'openai'
		);
		if ( is_wp_error( $json ) ) {
			return $json;
		}
		$text = '';
		foreach ( (array) ( isset( $json['output'] ) ? $json['output'] : array() ) as $item ) {
			if ( isset( $item['type'] ) && 'message' === $item['type'] && ! empty( $item['content'] ) ) {
				foreach ( $item['content'] as $part ) {
					if ( isset( $part['type'], $part['text'] ) && 'output_text' === $part['type'] ) {
						$text .= $part['text'];
					}
				}
			}
		}
		return trim( $text );
	}

	/**
	 * Google Gemini (generateContent).
	 *
	 * @param string $system     System.
	 * @param array  $messages   Messages.
	 * @param int    $max_tokens Max tokens.
	 * @return string|WP_Error
	 */
	private static function chat_gemini( $system, array $messages, $max_tokens ) {
		$s        = ozami_ai_settings();
		$contents = array();
		foreach ( $messages as $m ) {
			$contents[] = array(
				'role'  => 'user' === $m['role'] ? 'user' : 'model',
				'parts' => array( array( 'text' => $m['content'] ) ),
			);
		}
		$body = array(
			'systemInstruction' => array( 'parts' => array( array( 'text' => $system ) ) ),
			'contents'          => $contents,
			// Generous budget: on Gemini thinking models, thinking counts toward the output limit.
			'generationConfig'  => array( 'maxOutputTokens' => max( 4096, $max_tokens ) ),
		);
		$json = self::post_json(
			'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode( $s['gemini_model'] ) . ':generateContent', // phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- uses the owner's own API key.
			array( 'x-goog-api-key' => $s['gemini_key'] ),
			apply_filters( 'ozami_ai_gemini_request', $body ),
			'gemini'
		);
		if ( is_wp_error( $json ) ) {
			return $json;
		}
		$text  = '';
		$parts = isset( $json['candidates'][0]['content']['parts'] ) ? (array) $json['candidates'][0]['content']['parts'] : array();
		foreach ( $parts as $part ) {
			if ( isset( $part['text'] ) && empty( $part['thought'] ) ) {
				$text .= $part['text'];
			}
		}
		return trim( $text );
	}

	/**
	 * Unix time by which the current visitor request must finish (0 = no deadline).
	 *
	 * @var int
	 */
	private static $deadline = 0;

	/**
	 * Longest a single AI call may take right now, in seconds (0 = default).
	 *
	 * @var int
	 */
	private static $call_cap = 0;

	/**
	 * Give the current visitor request a time budget, so the chat never hangs.
	 *
	 * @param int $seconds Seconds from now (0 removes the deadline).
	 */
	public static function set_deadline( $seconds ) {
		self::$deadline = $seconds > 0 ? time() + (int) $seconds : 0;
	}

	/**
	 * Seconds a request may wait for the AI service.
	 *
	 * @return int|false False when the time budget is used up.
	 */
	private static function request_timeout() {
		$timeout = 60;
		if ( self::$call_cap ) {
			$timeout = min( $timeout, self::$call_cap );
		}
		if ( self::$deadline ) {
			$left = self::$deadline - time();
			if ( $left < 3 ) {
				return false;
			}
			$timeout = min( $timeout, $left );
		}
		return $timeout;
	}

	/**
	 * POST JSON and decode the reply. Failures are recorded as an admin alert
	 * (out of credit, invalid key...) and cleared again after a successful call.
	 *
	 * @param string $url     URL.
	 * @param array  $headers Extra headers.
	 * @param array  $body    Body.
	 * @param string $service claude|openai|gemini|voyage.
	 * @return array|WP_Error
	 */
	private static function post_json( $url, array $headers, array $body, $service ) {
		$timeout = self::request_timeout();
		if ( false === $timeout ) {
			ozami_ai_log( ozami_ai_service_name( $service ) . ': skipped, the visitor request ran out of time.' );
			return new WP_Error( 'ozami_ai_api_timeout', 'Out of time', array( 'type' => 'timeout' ) );
		}
		$started = microtime( true );
		$res     = wp_remote_post(
			$url,
			array(
				'timeout' => $timeout,
				'headers' => array_merge( array( 'Content-Type' => 'application/json' ), $headers ),
				'body'    => wp_json_encode( $body ),
			)
		);
		$took = microtime( true ) - $started;
		if ( $took > 15 ) {
			ozami_ai_log( sprintf( '%s took %.1f seconds to reply.', ozami_ai_service_name( $service ), $took ) );
		}
		if ( is_wp_error( $res ) ) {
			ozami_ai_record_api_error( $service, 0, $res->get_error_message() );
			return $res;
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$raw  = wp_remote_retrieve_body( $res );
		$json = json_decode( $raw, true );
		if ( 200 !== $code || ! is_array( $json ) ) {
			$type = ozami_ai_record_api_error( $service, $code, $raw );
			return new WP_Error( 'ozami_ai_api_' . $type, ozami_ai_service_name( $service ) . ' error ' . $code . ': ' . $raw, array(
					'type'    => $type,
					'service' => $service,
				) );
		}
		ozami_ai_clear_api_alert( $service );
		return $json;
	}

	/* =========================================================
	 * Key checks (setup wizard)
	 * ========================================================= */

	/**
	 * Check an API key without using paid tokens where possible.
	 *
	 * @param string $provider claude|openai|gemini|voyage.
	 * @param string $key      API key.
	 * @return true|WP_Error
	 */
	public static function check_key( $provider, $key ) {
		switch ( $provider ) {
			case 'claude':
				$res = wp_remote_get(
					'https://api.anthropic.com/v1/models?limit=1', // phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- uses the owner's own API key.
					array(
						'timeout' => 20,
						'headers' => array(
							'x-api-key'         => $key,
							'anthropic-version' => '2023-06-01',
						),
					)
				);
				break;
			case 'openai':
				$res = wp_remote_get(
					'https://api.openai.com/v1/models', // phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- uses the owner's own API key.
					array(
						'timeout' => 20,
						'headers' => array( 'Authorization' => 'Bearer ' . $key ),
					)
				);
				break;
			case 'gemini':
				$res = wp_remote_get(
					'https://generativelanguage.googleapis.com/v1beta/models?pageSize=1', // phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- uses the owner's own API key.
					array(
						'timeout' => 20,
						'headers' => array( 'x-goog-api-key' => $key ),
					)
				);
				break;
			case 'voyage':
				// Embeds one word (a tiny request) to check that the key works.
				$res = wp_remote_post(
					'https://api.voyageai.com/v1/embeddings',
					array(
						'timeout' => 20,
						'headers' => array(
							'Content-Type'  => 'application/json',
							'Authorization' => 'Bearer ' . $key,
						),
						'body'    => wp_json_encode(
							array(
								'input' => array( 'test' ),
								'model' => ozami_ai_settings()['voyage_model'],
							)
						),
					)
				);
				break;
			default:
				return new WP_Error( 'ozami_ai_provider', __( 'Unknown provider.', 'ozami-ai-chatbot' ) );
		}
		$result = self::key_result( $res );
		if ( true === $result ) {
			ozami_ai_clear_api_alert( $provider );
		}
		return $result;
	}

	/**
	 * Turn a key-check response into a friendly result.
	 *
	 * @param array|WP_Error $res Response.
	 * @return true|WP_Error
	 */
	private static function key_result( $res ) {
		if ( is_wp_error( $res ) ) {
			return new WP_Error( 'ozami_ai_network', __( 'Couldn’t connect. Check your internet connection, or ask your host whether outgoing connections are blocked.', 'ozami-ai-chatbot' ) );
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		if ( 200 === $code ) {
			return true;
		}
		if ( 400 === $code || 401 === $code || 403 === $code ) {
			return new WP_Error( 'ozami_ai_key', __( 'This API key was rejected. Copy it again and make sure none of it is missing.', 'ozami-ai-chatbot' ) );
		}
		if ( 402 === $code || 429 === $code ) {
			return new WP_Error( 'ozami_ai_billing', __( 'The key works, but the account is out of credit or at a limit. Check billing in your dashboard.', 'ozami-ai-chatbot' ) );
		}
		/* translators: %d: HTTP status code */
		return new WP_Error( 'ozami_ai_other', sprintf( __( 'Unexpected response (code %d). Please try again.', 'ozami-ai-chatbot' ), $code ) );
	}
}
