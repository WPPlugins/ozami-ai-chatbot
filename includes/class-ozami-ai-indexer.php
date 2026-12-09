<?php
/**
 * Knowledge base: builds and searches chunks of the site's content.
 *
 * @package OzamiAIChatbot
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Custom tables are used for the knowledge base; direct queries are intentional.
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

/**
 * Indexer.
 */
class Ozami_AI_Indexer {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'save_post', array( __CLASS__, 'on_save' ), 20, 2 );
		add_action( 'before_delete_post', array( __CLASS__, 'on_delete' ) );
		add_action( 'wp_trash_post', array( __CLASS__, 'on_delete' ) );
		add_action( 'ozami_ai_reindex_post', array( __CLASS__, 'reindex_post' ) );
		add_action( 'ozami_ai_reindex_qa', array( __CLASS__, 'reindex_qa' ) );
	}

	/**
	 * Chunks table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'ozami_ai_chunks';
	}

	/**
	 * Every source the bot should learn from.
	 *
	 * @return string[] Source keys like "post:12" or "url:https://...".
	 */
	public static function sources() {
		$s     = ozami_ai_settings();
		$types = array_values( array_intersect( (array) $s['post_types'], get_post_types( array( 'public' => true ) ) ) );
		$keys  = array();
		// Pages first (most important for support), then other content types, blog posts last.
		// Pages go first so new blog posts never push out Home, Features, Support...
		usort(
			$types,
			function ( $a, $b ) {
				$rank = function ( $t ) {
					return 'page' === $t ? 0 : ( 'post' === $t ? 2 : 1 );
				};
				return $rank( $a ) <=> $rank( $b );
			}
		);
		$limit = ozami_ai_page_limit(); // 0 = all pages.
		foreach ( $types as $type ) {
			$ids = get_posts(
				array(
					'post_type'        => $type,
					'post_status'      => 'publish',
					'has_password'     => false,
					'post__not_in'     => ozami_ai_excluded_ids(), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- a short, owner-chosen list.
					'numberposts'      => $limit ? $limit : -1,
					'orderby'          => 'page' === $type ? array( 'menu_order' => 'ASC', 'date' => 'ASC' ) : array( 'date' => 'DESC' ),
					'fields'           => 'ids',
				)
			);
			foreach ( $ids as $id ) {
				$keys[] = 'post:' . $id;
			}
			if ( $limit && count( $keys ) >= $limit ) {
				break;
			}
		}
		foreach ( preg_split( '/\r?\n/', (string) $s['extra_urls'] ) as $url ) {
			$url = esc_url_raw( trim( $url ) );
			if ( $url ) {
				$keys[] = 'url:' . $url;
			}
		}
		/**
		 * Filter the list of sources to learn from. Add-ons can add their own keys
		 * and provide content via the `ozami_ai_load_source` filter.
		 *
		 * @param string[] $keys Source keys.
		 */
		$keys = array_values( array_unique( (array) apply_filters( 'ozami_ai_sources', $keys ) ) );
		// Optional page limit (0 = all pages, the default).
		$keys = ozami_ai_page_limit() ? array_slice( $keys, 0, ozami_ai_page_limit() ) : $keys;
		// The site's own Q&A answers are always learned and don't count towards the page limit.
		$qa = array();
		foreach ( array_keys( self::qa_rows() ) as $i ) {
			$qa[] = 'qa:' . $i;
		}
		return array_merge( $qa, $keys );
	}

	/**
	 * The site's own Q&A answers (list of q / a), up to the limit.
	 *
	 * @return array[]
	 */
	public static function qa_rows() {
		$rows = array();
		foreach ( (array) ozami_ai_settings()['qa'] as $row ) {
			if ( is_array( $row ) && ! empty( $row['q'] ) && ! empty( $row['a'] ) ) {
				$rows[] = array(
					'q' => (string) $row['q'],
					'a' => (string) $row['a'],
				);
			}
		}
		return array_slice( $rows, 0, ozami_ai_qa_limit() );
	}

	/**
	 * Re-learn all own Q&A answers (scheduled after they are saved).
	 */
	public static function reindex_qa() {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE source_key LIKE %s', self::table(), $wpdb->esc_like( 'qa:' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		foreach ( array_keys( self::qa_rows() ) as $i ) {
			$n = self::index_source( 'qa:' . $i );
			if ( is_wp_error( $n ) ) {
				ozami_ai_log( $n->get_error_message() );
			}
		}
	}

	/**
	 * Load title, url and text for one source.
	 *
	 * @param string $key Source key.
	 * @return array|null
	 */
	private static function load( $key ) {
		$doc = null;
		if ( 0 === strpos( $key, 'qa:' ) ) {
			$rows = self::qa_rows();
			$row  = isset( $rows[ (int) substr( $key, 3 ) ] ) ? $rows[ (int) substr( $key, 3 ) ] : null;
			if ( $row ) {
				$doc = array(
					'title' => $row['q'],
					'url'   => home_url( '/' ),
					'text'  => 'Question: ' . $row['q'] . "\nAnswer: " . $row['a'],
				);
			}
		} elseif ( 0 === strpos( $key, 'post:' ) ) {
			$post = get_post( (int) substr( $key, 5 ) );
			if ( $post && 'publish' === $post->post_status && ! $post->post_password ) {
				$data = ozami_ai_html_to_text( do_blocks( $post->post_content ) );
				$text = $data['text'];
				// Page-builder pages often store little in post_content: read the live page instead.
				if ( mb_strlen( $text ) < 200 ) {
					$page = self::fetch( get_permalink( $post ) );
					if ( $page && mb_strlen( $page['text'] ) > mb_strlen( $text ) ) {
						$text = $page['text'];
					}
				}
				if ( $post->post_excerpt ) {
					$text = $post->post_excerpt . "\n" . $text;
				}
				$doc = array(
					'title' => get_the_title( $post ),
					'url'   => get_permalink( $post ),
					'text'  => $text,
				);
			}
		} elseif ( 0 === strpos( $key, 'url:' ) ) {
			$url  = substr( $key, 4 );
			$page = self::fetch( $url );
			if ( $page ) {
				$doc = array(
					'title' => $page['title'] ? $page['title'] : $url,
					'url'   => $url,
					'text'  => $page['text'],
				);
			}
		}
		/**
		 * Filter the document loaded for a source key (add-ons can supply PDFs, products, etc.).
		 *
		 * @param array|null $doc { title, url, text } or null.
		 * @param string     $key Source key.
		 */
		return apply_filters( 'ozami_ai_load_source', $doc, $key );
	}

	/**
	 * Fetch a page and extract its text.
	 *
	 * @param string $url URL.
	 * @return array|null
	 */
	private static function fetch( $url ) {
		$res = wp_safe_remote_get(
			$url,
			array(
				'timeout'    => 20,
				'user-agent' => 'OzamiAIChatbot/' . OZAMI_AI_VERSION . '; ' . home_url(),
			)
		);
		if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
			return null;
		}
		return ozami_ai_html_to_text( wp_remote_retrieve_body( $res ), true );
	}

	/**
	 * Index one source.
	 *
	 * @param string $key Source key.
	 * @return int|WP_Error Number of chunks.
	 */
	public static function index_source( $key ) {
		global $wpdb;
		$doc = self::load( $key );
		if ( ! $doc || ( mb_strlen( $doc['text'] ) < 50 && 0 !== strpos( $key, 'qa:' ) ) ) {
			$wpdb->delete( self::table(), array( 'source_key' => $key ) ); // The page has no content any more.
			return 0;
		}
		$chunks = array_values( array_unique( ozami_ai_chunk_text( $doc['text'] ) ) ); // No identical sections twice.
		if ( ! $chunks ) {
			$wpdb->delete( self::table(), array( 'source_key' => $key ) );
			return 0;
		}
		// With smart search available (Voyage AI with Claude, or OpenAI / Gemini), store meaning vectors.
		// Otherwise store the text only; keyword search reads it directly.
		$vectors = array();
		if ( ozami_ai_has_embeddings() ) {
			$inputs = array();
			foreach ( $chunks as $c ) {
				$inputs[] = $doc['title'] . "\n" . $c;
			}
			$vectors = Ozami_AI_API::embed( $inputs, 'document' );
			if ( is_wp_error( $vectors ) ) {
				return $vectors;
			}
		}
		// Only now replace the old sections: if the AI call above failed, the page keeps its previous content.
		$wpdb->delete( self::table(), array( 'source_key' => $key ) );
		foreach ( $chunks as $i => $c ) {
			$wpdb->insert(
				self::table(),
				array(
					'source_key' => $key,
					'url'        => $doc['url'],
					'title'      => $doc['title'],
					'content'    => $c,
					'embedding'  => isset( $vectors[ $i ] ) ? ozami_ai_pack_vector( $vectors[ $i ] ) : '',
				),
				array( '%s', '%s', '%s', '%s', '%s' )
			);
		}
		return count( $chunks );
	}

	/**
	 * Remove chunks for content that no longer exists.
	 */
	public static function cleanup() {
		global $wpdb;
		$valid = self::sources();
		$have  = $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT source_key FROM %i', self::table() ) );
		foreach ( array_diff( $have, $valid ) as $key ) {
			$wpdb->delete( self::table(), array( 'source_key' => $key ) );
		}
		update_option( 'ozami_ai_last_indexed', current_time( 'mysql' ), false );
		// Smart search only counts when every section has a vector.
		update_option( 'ozami_ai_index_model', ( 'keyword' === ozami_ai_index_mode() || self::all_embedded() ) ? ozami_ai_index_mode() : 'keyword', false );
	}

	/**
	 * True when the knowledge base was built for a different search setup than the current one
	 * (AI provider changed, a Voyage key was added or removed, or a search model changed).
	 *
	 * @return bool
	 */
	public static function needs_rebuild() {
		$built = get_option( 'ozami_ai_index_model', '' );
		return '' !== $built && ozami_ai_index_mode() !== $built && self::stats()['chunks'] > 0;
	}

	/**
	 * Can smart search (embeddings) be used right now?
	 * Needs a search engine for the current provider and a knowledge base built with it.
	 *
	 * @return bool
	 */
	public static function use_smart_search() {
		return ozami_ai_has_embeddings() && get_option( 'ozami_ai_index_model', '' ) === ozami_ai_index_mode() && self::all_embedded();
	}

	/**
	 * Does every learned section have its meaning vector? (False when a build was interrupted, for example when
	 * the search service refused requests: smart search would then miss pages, so keyword search is used.)
	 *
	 * @return bool
	 */
	public static function all_embedded() {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) AS total, COALESCE(SUM(embedding = ''), 0) AS empty_vectors FROM %i", self::table() ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return is_array( $row ) && (int) $row['total'] > 0 && 0 === (int) $row['empty_vectors'];
	}

	/**
	 * Knowledge base statistics.
	 *
	 * @return array
	 */
	public static function stats() {
		global $wpdb;
		return array(
			'chunks'  => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', self::table() ) ),
			'sources' => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(DISTINCT source_key) FROM %i WHERE source_key NOT LIKE %s', self::table(), $wpdb->esc_like( 'qa:' ) . '%' ) ),
			'last'    => get_option( 'ozami_ai_last_indexed', '' ),
		);
	}

	/**
	 * Find the best matching chunks for a question.
	 *
	 * Uses smart search (embeddings) when available, otherwise keyword search.
	 * Each result has a "mode" key: "smart" or "keyword".
	 *
	 * @param string $question Question.
	 * @param int    $k        Results.
	 * @param array  $history  Previous chat messages (keyword search uses them for follow-ups).
	 * @return array|WP_Error
	 */
	public static function search( $question, $k = 5, array $history = array() ) {
		global $wpdb;
		if ( ! self::use_smart_search() ) {
			return self::keyword_search( $question, $k + 1, $history );
		}
		$q = Ozami_AI_API::embed( array( $question ), 'query' );
		if ( is_wp_error( $q ) ) {
			// Embedding failed: fall back to keyword search (the admin still gets the alert).
			ozami_ai_log( $q->get_error_message() );
			return self::keyword_search( $question, $k + 1, $history );
		}
		$q    = $q[0];
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, source_key, url, title, content, embedding FROM %i', self::table() ), ARRAY_A );
		foreach ( $rows as &$r ) {
			$r['score'] = '' === $r['embedding'] ? 0.0 : ozami_ai_cosine( $q, ozami_ai_unpack_vector( $r['embedding'] ) );
			if ( 0 === strpos( $r['source_key'], 'qa:' ) ) {
				$r['score'] = min( 1.0, $r['score'] + 0.08 ); // The owner's own answers come first.
			}
			$r['mode']  = 'smart';
			unset( $r['embedding'] );
		}
		unset( $r );
		usort(
			$rows,
			function ( $a, $b ) {
				return $b['score'] <=> $a['score'];
			}
		);
		/**
		 * Filter search results before they are sent to Claude.
		 *
		 * @param array  $results  Top results with scores.
		 * @param string $question Question.
		 */
		return apply_filters( 'ozami_ai_search_results', array_slice( $rows, 0, $k ), $question );
	}

	/**
	 * Keyword search (Claude without Voyage AI). The AI first rewrites the question into
	 * keywords and synonyms; sections are then ranked with a BM25-style score.
	 *
	 * @param string $question Question.
	 * @param int    $k        Results.
	 * @param array  $history  Previous chat messages.
	 * @return array
	 */
	public static function keyword_search( $question, $k = 6, array $history = array() ) {
		global $wpdb;

		// 1) Search keys from Claude's keywords + the question itself.
		$phrases = Ozami_AI_API::keywords( $question, $history );
		if ( is_wp_error( $phrases ) ) {
			ozami_ai_log( $phrases->get_error_message() );
			$phrases = array(); // Fall back to the visitor's own words.
		}
		$terms = array_values( array_unique( array_merge( ozami_ai_search_keys( $question ), ozami_ai_search_keys( implode( ' ', $phrases ) ) ) ) );
		$terms = array_slice( $terms, 0, 25 );
		if ( ! $terms ) {
			return array();
		}

		// 2) Only load sections that contain at least one key (fast, done by the database), five keys per query.
		$total = max( 1, (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', self::table() ) ) );
		$rows  = array();
		foreach ( array_chunk( $terms, 5 ) as $group ) {
			$like = array();
			for ( $n = 0; $n < 5; $n++ ) {
				$like[] = '%' . $wpdb->esc_like( isset( $group[ $n ] ) ? $group[ $n ] : $group[0] ) . '%'; // A short last group repeats its first key.
			}
			$found = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table.
				$wpdb->prepare(
					'SELECT id, source_key, url, title, content FROM %i WHERE (content LIKE %s OR title LIKE %s) OR (content LIKE %s OR title LIKE %s) OR (content LIKE %s OR title LIKE %s) OR (content LIKE %s OR title LIKE %s) OR (content LIKE %s OR title LIKE %s) LIMIT 3000',
					self::table(),
					$like[0],
					$like[0],
					$like[1],
					$like[1],
					$like[2],
					$like[2],
					$like[3],
					$like[3],
					$like[4],
					$like[4]
				),
				ARRAY_A
			);
			foreach ( (array) $found as $f ) {
				$rows[ $f['id'] ] = $f;
			}
			if ( count( $rows ) >= 3000 ) {
				break;
			}
		}
		$rows = array_slice( array_values( $rows ), 0, 3000 );
		if ( ! $rows ) {
			return array();
		}

		// 3) Rank with BM25 (term frequency, rarity of the term, section length), plus a title bonus.
		$term_set = array_flip( $terms );
		$docs     = array();
		$df       = array();
		$sum_len  = 0;
		foreach ( $rows as $i => $r ) {
			$keys  = ozami_ai_search_keys( $r['content'] );
			$tf    = array_intersect_key( array_count_values( $keys ), $term_set );
			$title = array_intersect_key( array_flip( ozami_ai_search_keys( $r['title'] ) ), $term_set );
			$docs[ $i ] = array( $tf, $title, max( 1, count( $keys ) ) );
			$sum_len   += $docs[ $i ][2];
			foreach ( array_keys( $tf + $title ) as $t ) {
				$df[ $t ] = isset( $df[ $t ] ) ? $df[ $t ] + 1 : 1;
			}
		}
		$avg = $sum_len / count( $rows );
		foreach ( $rows as $i => &$r ) {
			list( $tf, $title, $len ) = $docs[ $i ];
			$score = 0.0;
			foreach ( $terms as $t ) {
				if ( ! isset( $df[ $t ] ) ) {
					continue;
				}
				$idf = log( 1 + ( $total - $df[ $t ] + 0.5 ) / ( $df[ $t ] + 0.5 ) );
				if ( isset( $tf[ $t ] ) ) {
					$score += $idf * ( $tf[ $t ] * 2.2 ) / ( $tf[ $t ] + 1.2 * ( 0.25 + 0.75 * $len / $avg ) );
				}
				if ( isset( $title[ $t ] ) ) {
					$score += $idf * 0.8;
				}
			}
			$r['score'] = 0 === strpos( $r['source_key'], 'qa:' ) ? $score * 2.5 : $score; // The owner's own answers come first.
			$r['mode']  = 'keyword';
		}
		unset( $r );
		usort(
			$rows,
			function ( $a, $b ) {
				return $b['score'] <=> $a['score'];
			}
		);
		// Keep results that are reasonably close to the best match; Claude decides if they answer the question.
		$best = $rows[0]['score'];
		$rows = array_filter(
			array_slice( $rows, 0, $k ),
			function ( $r ) use ( $best ) {
				return $r['score'] > 0 && $r['score'] >= $best * 0.25;
			}
		);
		/** This filter is documented in search(). */
		return apply_filters( 'ozami_ai_search_results', array_values( $rows ), $question );
	}

	/**
	 * Re-index a post shortly after it is saved.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post.
	 */
	public static function on_save( $post_id, $post ) {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) || ! ozami_ai_is_ready() ) {
			return;
		}
		$s = ozami_ai_settings();
		if ( ! in_array( $post->post_type, (array) $s['post_types'], true ) ) {
			return;
		}
		if ( 'publish' === $post->post_status && ! $post->post_password ) {
			wp_clear_scheduled_hook( 'ozami_ai_reindex_post', array( $post_id ) );
			wp_schedule_single_event( time() + 30, 'ozami_ai_reindex_post', array( $post_id ) );
		} else {
			self::on_delete( $post_id );
		}
	}

	/**
	 * Remove a post's chunks.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function on_delete( $post_id ) {
		global $wpdb;
		$wpdb->delete( self::table(), array( 'source_key' => 'post:' . (int) $post_id ) );
	}

	/**
	 * Cron callback.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function reindex_post( $post_id ) {
		// Only learn pages that are on the knowledge base list.
		if ( ! in_array( 'post:' . (int) $post_id, self::sources(), true ) ) {
			self::on_delete( $post_id );
			return;
		}
		self::index_source( 'post:' . (int) $post_id );
	}
}
