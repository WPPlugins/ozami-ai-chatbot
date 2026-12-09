<?php
/**
 * Visitor questions: what was asked, what could not be answered, thumbs up/down,
 * the "Questions" admin page and the weekly summary email.
 *
 * @package OzamiAIChatbot
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Question log and reports.
 */
class Ozami_AI_Insights {

	const KEEP_DAYS = 90;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'schedule' ) );
		add_action( 'ozami_ai_weekly_summary', array( __CLASS__, 'send_weekly_summary' ) );
		add_action( 'admin_post_ozami_ai_clear_questions', array( __CLASS__, 'clear_action' ) );
		add_action( 'admin_post_ozami_ai_delete_questions', array( __CLASS__, 'delete_action' ) );
	}

	/**
	 * Table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'ozami_ai_questions';
	}

	/**
	 * Site-local "now" as a timestamp that matches current_time( 'mysql' ).
	 *
	 * @return int
	 */
	private static function now() {
		return time() + (int) ( (float) get_option( 'gmt_offset', 0 ) * HOUR_IN_SECONDS );
	}

	/**
	 * MySQL date N days ago (site time).
	 *
	 * @param int $days Days.
	 * @return string
	 */
	private static function since( $days ) {
		return gmdate( 'Y-m-d H:i:s', self::now() - (int) $days * DAY_IN_SECONDS );
	}

	/**
	 * Is the question log on?
	 *
	 * @return bool
	 */
	public static function enabled() {
		return ! empty( ozami_ai_settings()['log_questions'] );
	}

	/**
	 * Record one visitor question.
	 *
	 * @param string $question Question.
	 * @param bool   $answered Was it answered (not sent to the contact form)?
	 * @return array|null { id, token } for the thumbs up/down buttons.
	 */
	public static function log( $question, $answered ) {
		global $wpdb;
		if ( ! self::enabled() ) {
			return null;
		}
		self::maybe_purge();
		$token = wp_generate_password( 12, false );
		$ok    = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- custom table.
			self::table(),
			array(
				'created'  => current_time( 'mysql' ),
				'question' => mb_substr( $question, 0, 300 ),
				'answered' => $answered ? 1 : 0,
				'token'    => $token,
			),
			array( '%s', '%s', '%d', '%s' )
		);
		return $ok ? array(
			'id'    => (int) $wpdb->insert_id,
			'token' => $token,
		) : null;
	}

	/**
	 * Delete questions older than KEEP_DAYS (checked once a day).
	 */
	private static function maybe_purge() {
		global $wpdb;
		if ( get_transient( 'ozami_ai_purged' ) ) {
			return;
		}
		set_transient( 'ozami_ai_purged', 1, DAY_IN_SECONDS );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE created < %s', self::table(), self::since( self::KEEP_DAYS ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Save a thumbs up (1) or down (-1) for an answer.
	 *
	 * @param int    $id    Row ID.
	 * @param string $token Secret from the chat response.
	 * @param int    $value 1 or -1.
	 * @return bool
	 */
	public static function feedback( $id, $token, $value ) {
		global $wpdb;
		$n = $wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			self::table(),
			array( 'feedback' => $value > 0 ? 1 : -1 ),
			array(
				'id'    => (int) $id,
				'token' => (string) $token,
			),
			array( '%d' ),
			array( '%d', '%s' )
		);
		return (bool) $n;
	}

	/**
	 * Totals for the last N days.
	 *
	 * @param int $days Days.
	 * @return array total, answered, unanswered, up, down
	 */
	public static function totals( $days ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT COUNT(*) AS total, COALESCE(SUM(answered),0) AS answered, COALESCE(SUM(feedback=1),0) AS up, COALESCE(SUM(feedback=-1),0) AS down FROM %i WHERE created >= %s', self::table(), self::since( $days ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$row = is_array( $row ) ? array_map( 'intval', $row ) : array(
			'total'    => 0,
			'answered' => 0,
			'up'       => 0,
			'down'     => 0,
		);
		$row['unanswered'] = $row['total'] - $row['answered'];
		return $row;
	}

	/**
	 * Most frequent questions (same question counted together).
	 *
	 * @param int      $days     Days.
	 * @param int      $limit    Rows.
	 * @param int|null $answered 1 answered, 0 unanswered, null all.
	 * @return array[] question, c
	 */
	public static function top( $days, $limit, $answered = null, $search = '', $offset = 0 ) {
		global $wpdb;
		$ans  = null === $answered ? -1 : (int) $answered; // -1 = both.
		$like = '%' . $wpdb->esc_like( (string) $search ) . '%';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table.
		return (array) $wpdb->get_results(
			$wpdb->prepare(
				'SELECT MIN(question) AS question, COUNT(*) AS c FROM %i WHERE created >= %s AND ( %d = -1 OR answered = %d ) AND question LIKE %s GROUP BY LOWER(question) ORDER BY c DESC, MAX(id) DESC LIMIT %d OFFSET %d',
				self::table(),
				self::since( $days ),
				$ans,
				$ans,
				$like,
				(int) $limit,
				(int) $offset
			),
			ARRAY_A
		);
	}

	/**
	 * How many different questions match (for the page numbers).
	 *
	 * @param int      $days     Days.
	 * @param int|null $answered 1 answered, 0 unanswered, null all.
	 * @param string   $search   Words to look for.
	 * @return int
	 */
	public static function top_total( $days, $answered = null, $search = '' ) {
		global $wpdb;
		$ans  = null === $answered ? -1 : (int) $answered;
		$like = '%' . $wpdb->esc_like( (string) $search ) . '%';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table.
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM (SELECT 1 FROM %i WHERE created >= %s AND ( %d = -1 OR answered = %d ) AND question LIKE %s GROUP BY LOWER(question)) t',
				self::table(),
				self::since( $days ),
				$ans,
				$ans,
				$like
			)
		);
	}

	/* =========================================================
	 * Search and page numbers for the lists
	 * ========================================================= */

	const PER_PAGE = array( 10, 20, 50, 100 );

	/**
	 * What the visitor asked for on one list: search words, rows per page, page number.
	 * Each list has its own key, so two lists on one screen do not affect each other.
	 *
	 * @param string $key  Short name of the list.
	 * @param string $what Placeholder of the search box, for example "Search questions".
	 * @return array
	 */
	public static function paging( $key, $what = '' ) {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- only changes what is shown.
		$user = get_current_user_id();
		$pp   = (int) get_user_meta( $user, 'ozami_ai_per_page', true );
		if ( isset( $_GET[ $key . '_pp' ] ) && in_array( (int) $_GET[ $key . '_pp' ], self::PER_PAGE, true ) ) {
			$new = (int) $_GET[ $key . '_pp' ];
			// The choice is remembered only when it comes from our own form (it carries a nonce); a bare link just shows it once.
			$nonce = isset( $_GET['_ozami_ai_list'] ) ? sanitize_text_field( wp_unslash( $_GET['_ozami_ai_list'] ) ) : '';
			if ( $new !== $pp && $nonce && wp_verify_nonce( $nonce, 'ozami_ai_list' ) && current_user_can( 'manage_options' ) ) {
				update_user_meta( $user, 'ozami_ai_per_page', $new );
			}
			$pp = $new;
		}
		$p = array(
			'key'    => $key,
			'what'   => $what ? $what : __( 'Search questions', 'ozami-ai-chatbot' ),
			'pp'     => in_array( $pp, self::PER_PAGE, true ) ? $pp : self::PER_PAGE[0],
			's'      => isset( $_GET[ $key . '_s' ] ) ? trim( sanitize_text_field( wp_unslash( $_GET[ $key . '_s' ] ) ) ) : '',
			'p'      => isset( $_GET[ $key . '_p' ] ) ? max( 1, (int) $_GET[ $key . '_p' ] ) : 1,
			'top'    => 0,
			'total'  => 0,
			'offset' => 0,
		);
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		return $p;
	}

	/**
	 * Add the number of matching rows and work out the page (never past the last one).
	 *
	 * @param array $p     From paging().
	 * @param int   $total Matching rows.
	 * @return array
	 */
	public static function fit( array $p, $total ) {
		$p['total']  = (int) $total;
		$p['pages']  = max( 1, (int) ceil( $total / $p['pp'] ) );
		$p['p']      = min( $p['p'], $p['pages'] );
		$p['offset'] = ( $p['p'] - 1 ) * $p['pp'];
		return $p;
	}

	/**
	 * The search box and "show N" choice above a list. Hidden only when the list is empty.
	 *
	 * @param array $p From paging() and fit().
	 */
	public static function list_tools( array $p ) {
		if ( ! $p['total'] && '' === $p['s'] ) {
			return;
		}
		$key = $p['key'];
		?>
		<form method="get" class="ozami-ai-listform" id="<?php echo esc_attr( 'ozami-ai-lt-' . $key ); ?>" action="<?php echo esc_url( admin_url( 'admin.php' ) . '#ozami-ai-l-' . $key ); ?>">
			<?php
			echo '<input type="hidden" name="_ozami_ai_list" value="' . esc_attr( wp_create_nonce( 'ozami_ai_list' ) ) . '">';
			// Keep the rest of the address (the screen, the date range, the other lists). Only a fixed
			// list of names is repeated, and each value is read and sanitized on its own.
			foreach ( self::kept_params( $key ) as $name ) {
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only repeats what is shown.
				$value = isset( $_GET[ $name ] ) && is_string( $_GET[ $name ] ) ? sanitize_text_field( wp_unslash( $_GET[ $name ] ) ) : '';
				if ( '' !== $value ) {
					echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '">';
				}
			}
			?>
		</form>
		<?php
		// With bulk delete, the search sits in the same bar as "Select all" (see ranked_list()).
		if ( empty( $p['deletable'] ) || ! $p['total'] ) {
			echo '<div class="ozami-ai-listtools">';
			self::search_fields( $p );
			echo '</div>';
		}
	}

	/**
	 * Address parameters a list's search form keeps, so searching one list does not reset the screen,
	 * the date range or the other lists on it. A fixed list: names never come from the request.
	 *
	 * @param string $key The list whose own search, page size and page number are left out.
	 * @return string[]
	 */
	private static function kept_params( $key ) {
		$names = array( 'page', 'days', 'outcome', 'chat' );
		/**
		 * Short names of the lists that can share a screen (each uses NAME_s, NAME_pp and NAME_p).
		 *
		 * @param string[] $lists List names.
		 */
		$lists = (array) apply_filters( 'ozami_ai_list_keys', array( 'un', 'top', 'files', 'tr', 'pg' ) );
		foreach ( $lists as $list ) {
			$list = sanitize_key( (string) $list );
			if ( '' === $list || $list === $key ) {
				continue;
			}
			foreach ( array( '_s', '_pp', '_p' ) as $suffix ) {
				$names[] = $list . $suffix;
			}
		}
		return $names;
	}

	/**
	 * The search box, Search button and Clear link. They belong to the list's own GET form, wherever they sit.
	 *
	 * @param array $p From paging() and fit().
	 */
	public static function search_fields( array $p ) {
		$key = $p['key'];
		$f   = 'ozami-ai-lt-' . $key;
		?>
		<span class="ozami-ai-listsearch">
			<input type="search" form="<?php echo esc_attr( $f ); ?>" name="<?php echo esc_attr( $key . '_s' ); ?>" value="<?php echo esc_attr( $p['s'] ); ?>" placeholder="<?php echo esc_attr( $p['what'] ); ?>" aria-label="<?php echo esc_attr( $p['what'] ); ?>">
			<button type="submit" form="<?php echo esc_attr( $f ); ?>" class="ozami-ai-btn"><?php esc_html_e( 'Search', 'ozami-ai-chatbot' ); ?></button>
			<?php if ( '' !== $p['s'] ) : ?>
				<a class="ozami-ai-btn" href="<?php echo esc_url( remove_query_arg( array( $key . '_s', $key . '_p' ) ) . '#ozami-ai-l-' . $key ); ?>"><?php esc_html_e( 'Clear', 'ozami-ai-chatbot' ); ?></a>
			<?php endif; ?>
		</span>
		<?php
	}

	/**
	 * "Showing 11-20 of 45" and the page numbers under a list.
	 *
	 * @param array $p From paging() and fit().
	 */
	public static function pager( array $p ) {
		if ( ! $p['total'] && '' === $p['s'] ) {
			return;
		}
		$links = $p['total'] > $p['pp'] ? paginate_links(
			array(
				'base'         => add_query_arg( $p['key'] . '_p', '%#%' ),
				'format'       => '',
				'total'        => $p['pages'],
				'current'      => $p['p'],
				'mid_size'     => 1,
				'end_size'     => 1,
				'prev_text'    => __( 'Previous', 'ozami-ai-chatbot' ),
				'next_text'    => __( 'Next', 'ozami-ai-chatbot' ),
				'add_fragment' => '#ozami-ai-l-' . $p['key'],
				'type'         => 'array',
			)
		) : array();
		?>
		<div class="ozami-ai-pager">
			<label class="ozami-ai-listtools-pp"><span><?php esc_html_e( 'Show', 'ozami-ai-chatbot' ); ?></span>
				<select name="<?php echo esc_attr( $p['key'] . '_pp' ); ?>" form="<?php echo esc_attr( 'ozami-ai-lt-' . $p['key'] ); ?>">
					<?php foreach ( self::PER_PAGE as $n ) : ?>
						<option value="<?php echo (int) $n; ?>"<?php selected( $n, $p['pp'] ); ?>><?php echo (int) $n; ?></option>
					<?php endforeach; ?>
				</select>
			</label>
			<?php if ( $links ) : ?>
			<span class="ozami-ai-pager-info">
				<?php
				/* translators: 1: first row number, 2: last row number, 3: total rows */
				echo esc_html( sprintf( __( 'Showing %1$s–%2$s of %3$s', 'ozami-ai-chatbot' ), number_format_i18n( $p['offset'] + 1 ), number_format_i18n( min( $p['offset'] + $p['pp'], $p['total'] ) ), number_format_i18n( $p['total'] ) ) );
				?>
			</span>
			<nav class="ozami-ai-pager-links" aria-label="<?php esc_attr_e( 'Pages', 'ozami-ai-chatbot' ); ?>"><?php echo wp_kses_post( implode( '', (array) $links ) ); ?></nav>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Questions whose answer got a thumbs down.
	 *
	 * @param int $limit Rows.
	 * @return array[]
	 */
	public static function unhelpful( $limit ) {
		global $wpdb;
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT question, created FROM %i WHERE feedback = -1 ORDER BY id DESC LIMIT %d', self::table(), (int) $limit ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Remove the whole log.
	 */
	public static function clear() {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'TRUNCATE TABLE %i', self::table() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * "Clear all" button.
	 */
	public static function clear_action() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'ozami-ai-chatbot' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'ozami_ai_clear_questions' );
		self::clear();
		ozami_ai_flash_set( 'cleared' );
		wp_safe_redirect( admin_url( 'admin.php?page=ozami-ai-questions' ) );
		exit;
	}

	/**
	 * Delete every record of the given questions (the same question typed in any capitals counts as one).
	 *
	 * @param string[] $questions Question texts.
	 * @return int Rows deleted.
	 */
	public static function delete_questions( array $questions ) {
		global $wpdb;
		$n = 0;
		foreach ( $questions as $q ) {
			$q = trim( str_replace( "\r\n", "\n", (string) $q ) );
			if ( '' !== $q ) {
				$n += (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE LOWER(question) = LOWER(%s)', self::table(), $q ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			}
		}
		return $n;
	}

	/**
	 * "Delete" on a question, or "Delete selected" on the lists.
	 */
	public static function delete_action() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'ozami-ai-chatbot' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'ozami_ai_delete_questions' );
		// A row's own Delete button sends "single"; the bulk button sends the ticked boxes.
		$list = array();
		if ( isset( $_POST['single'] ) && is_string( $_POST['single'] ) ) {
			$list = array( sanitize_textarea_field( wp_unslash( $_POST['single'] ) ) );
		} elseif ( isset( $_POST['q'] ) && is_array( $_POST['q'] ) ) {
			$list = array_filter( array_map( 'sanitize_textarea_field', wp_unslash( $_POST['q'] ) ), 'strlen' );
		}
		$n    = self::delete_questions( $list );
		ozami_ai_flash_set( 'removed', (int) $n );
		wp_safe_redirect( admin_url( 'admin.php?page=ozami-ai-questions' ) );
		exit;
	}

	/* =========================================================
	 * Weekly summary email
	 * ========================================================= */

	/**
	 * Keep the weekly event in step with the setting.
	 */
	public static function schedule() {
		$on   = ! empty( ozami_ai_settings()['weekly_summary'] );
		$next = wp_next_scheduled( 'ozami_ai_weekly_summary' );
		if ( $on && ! $next ) {
			wp_schedule_event( time() + DAY_IN_SECONDS, 'weekly', 'ozami_ai_weekly_summary' );
		} elseif ( ! $on && $next ) {
			wp_clear_scheduled_hook( 'ozami_ai_weekly_summary' );
		}
	}

	/**
	 * Email the week's numbers to the support team.
	 */
	public static function send_weekly_summary() {
		global $wpdb;
		$t     = self::totals( 7 );
		$leads = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE created >= %s', $wpdb->prefix . 'ozami_ai_leads', self::since( 7 ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( ! $t['total'] && ! $leads ) {
			return; // Nothing happened: no email.
		}
		$pct  = $t['total'] ? round( $t['answered'] / $t['total'] * 100 ) : 0;
		$rows = '';
		foreach ( self::top( 7, 5, 0 ) as $r ) {
			$rows .= '<li>' . esc_html( $r['question'] ) . ( $r['c'] > 1 ? ' <span style="color:#888">(&times;' . (int) $r['c'] . ')</span>' : '' ) . '</li>';
		}
		$body = '<h2>' . esc_html__( 'Your chatbot this week', 'ozami-ai-chatbot' ) . '</h2>'
			. '<p>' . sprintf(
				/* translators: 1: questions, 2: percent answered, 3: contact requests */
				esc_html__( '%1$d questions asked, %2$d%% answered by the chatbot, %3$d contact requests.', 'ozami-ai-chatbot' ),
				$t['total'],
				$pct,
				$leads
			) . '</p>';
		if ( $t['up'] || $t['down'] ) {
			/* translators: 1: thumbs up, 2: thumbs down */
			$body .= '<p>' . sprintf( esc_html__( 'Visitor ratings: %1$d helpful, %2$d not helpful.', 'ozami-ai-chatbot' ), $t['up'], $t['down'] ) . '</p>';
		}
		if ( $rows ) {
			$body .= '<h3>' . esc_html__( 'Questions it could not answer', 'ozami-ai-chatbot' ) . '</h3><ul>' . $rows . '</ul>'
				. '<p>' . esc_html__( 'Add a page on these topics, or write your own answer in Settings.', 'ozami-ai-chatbot' ) . '</p>';
		}
		$body .= '<p><a href="' . esc_url( admin_url( 'admin.php?page=ozami-ai-questions' ) ) . '">' . esc_html__( 'See all questions', 'ozami-ai-chatbot' ) . '</a></p>';
		/* translators: %s: site name */
		$subject = sprintf( __( '[%s] Your chatbot this week', 'ozami-ai-chatbot' ), get_bloginfo( 'name' ) );
		wp_mail( ozami_ai_support_emails(), $subject, $body, array( 'Content-Type: text/html; charset=UTF-8' ) );
	}

	/* =========================================================
	 * Admin page
	 * ========================================================= */

	/**
	 * "Questions" page.
	 */
	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$t       = self::totals( 30 );
		$pct     = $t['total'] ? round( $t['answered'] / $t['total'] * 100 ) : 0;
		$rated   = $t['up'] + $t['down'];
		$happy   = $rated ? round( $t['up'] / $rated * 100 ) . '%' : '—';
		$clear   = wp_nonce_url( admin_url( 'admin-post.php?action=ozami_ai_clear_questions' ), 'ozami_ai_clear_questions' );
		$actions = $t['total'] ? '<a class="ozami-ai-btn is-danger-outline ozami-ai-confirm" href="' . esc_url( $clear ) . '"><span class="dashicons dashicons-trash" aria-hidden="true"></span>' . esc_html__( 'Clear all', 'ozami-ai-chatbot' ) . '</a>' : '';
		?>
		<div class="wrap ozami-ai-wrap">
			<?php Ozami_AI_Admin::header( 'questions', __( 'Questions', 'ozami-ai-chatbot' ), $actions ); ?>
			<div class="ozami-ai-body">
					<?php
					$flash = ozami_ai_flash_get();
					if ( isset( $flash['type'] ) && 'removed' === $flash['type'] ) :
						$gone = (int) $flash['count'];
						?>
						<div class="notice notice-success is-dismissible"><p>
							<?php
							/* translators: %d: number of records deleted */
							echo esc_html( sprintf( _n( '%d record deleted.', '%d records deleted.', $gone, 'ozami-ai-chatbot' ), $gone ) );
							?>
						</p></div>
					<?php elseif ( isset( $flash['type'] ) && 'cleared' === $flash['type'] ) : ?>
						<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'All questions deleted.', 'ozami-ai-chatbot' ); ?></p></div>
					<?php endif; ?>
				<?php if ( ! self::enabled() ) : ?>
					<div class="notice notice-warning inline"><p><?php esc_html_e( 'The question log is off in Settings, so nothing new is recorded.', 'ozami-ai-chatbot' ); ?></p></div>
				<?php endif; ?>
				<div class="ozami-ai-card">
					<div class="ozami-ai-card-head"><div>
						<h2><?php esc_html_e( 'Last 30 days', 'ozami-ai-chatbot' ); ?></h2>
						<p><?php esc_html_e( 'What visitors ask and where the chatbot needs help. Questions are kept for 90 days.', 'ozami-ai-chatbot' ); ?></p>
					</div></div>
					<div class="ozami-ai-card-body">
						<div class="ozami-ai-stats">
							<div class="ozami-ai-stat"><span class="ozami-ai-stat-label"><?php esc_html_e( 'Questions', 'ozami-ai-chatbot' ); ?></span><strong><?php echo esc_html( number_format_i18n( $t['total'] ) ); ?></strong></div>
							<div class="ozami-ai-stat"><span class="ozami-ai-stat-label"><?php esc_html_e( 'Answered', 'ozami-ai-chatbot' ); ?></span><strong><?php echo esc_html( $pct . '%' ); ?></strong></div>
							<div class="ozami-ai-stat"><span class="ozami-ai-stat-label"><?php esc_html_e( 'Not answered', 'ozami-ai-chatbot' ); ?></span><strong><?php echo esc_html( number_format_i18n( $t['unanswered'] ) ); ?></strong></div>
							<div class="ozami-ai-stat"><span class="ozami-ai-stat-label"><?php esc_html_e( 'Rated helpful', 'ozami-ai-chatbot' ); ?></span><strong><?php echo esc_html( $happy ); ?></strong></div>
						</div>
					</div>
				</div>
				<?php
				$un        = self::paging( 'un' );
				$un        = self::fit( $un, self::top_total( 30, 0, $un['s'] ) );
				$first     = $un['offset'] ? self::top( 30, 1, 0, $un['s'] ) : array();
				$un['top'] = $first ? (int) $first[0]['c'] : 0;
					$un['deletable'] = true;
				self::table_card(
					__( 'Questions the chatbot could not answer', 'ozami-ai-chatbot' ),
					__( 'These visitors were sent to the contact form. Add a page about the topic, or write your own answer in Settings.', 'ozami-ai-chatbot' ),
					self::top( 30, $un['pp'], 0, $un['s'], $un['offset'] ),
					true,
					$un
				);
				$mo        = self::paging( 'top' );
				$mo        = self::fit( $mo, self::top_total( 30, null, $mo['s'] ) );
				$first     = $mo['offset'] ? self::top( 30, 1, null, $mo['s'] ) : array();
				$mo['top'] = $first ? (int) $first[0]['c'] : 0;
					$mo['deletable'] = true;
				self::table_card( __( 'Most asked questions', 'ozami-ai-chatbot' ), '', self::top( 30, $mo['pp'], null, $mo['s'], $mo['offset'] ), false, $mo );
				$bad = self::unhelpful( 15 );
				if ( $bad ) {
					self::table_card( __( 'Answers rated not helpful', 'ozami-ai-chatbot' ), __( 'Visitors clicked thumbs down after these questions.', 'ozami-ai-chatbot' ), $bad, true );
				}
				?>
			</div>
		</div>
		<?php
	}

	/**
	 * A ranked list of questions: a number, the question, a bar and a count (or a date).
	 * The Questions page and the Pro Analytics page both use it, so they look the same.
	 *
	 * @param array[] $rows        Rows with question and c (count) or created (date). Optional per row: url (links the text), extra (small note after the count), answer (show the answer link).
	 * @param bool    $answer_link Show a "Write an answer" link on each row.
	 * @param array   $p           Optional paging (offset for the numbers, top for the bar scale).
	 */
	public static function ranked_list( array $rows, $answer_link = false, array $p = array() ) {
		$top     = 1;
		$start   = isset( $p['offset'] ) ? (int) $p['offset'] : 0;
		$del     = ! empty( $p['deletable'] );
		$has_act = (bool) $answer_link || $del;
		$top     = max( $top, isset( $p['top'] ) ? (int) $p['top'] : 0 );
		foreach ( $rows as $r ) {
			$top     = max( $top, isset( $r['c'] ) ? (int) $r['c'] : 0 );
			$has_act = $has_act || ! empty( $r['answer'] );
		}
		if ( $del ) :
			?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ozami-ai-qform" data-pick-first="<?php esc_attr_e( 'Tick at least one question first.', 'ozami-ai-chatbot' ); ?>" data-confirm-one="<?php esc_attr_e( 'Delete this question? Every time it was asked is removed, so your totals change. This cannot be undone.', 'ozami-ai-chatbot' ); ?>" data-confirm-many="<?php esc_attr_e( 'Delete the selected questions? Every time they were asked is removed, so your totals change. This cannot be undone.', 'ozami-ai-chatbot' ); ?>">
				<input type="hidden" name="action" value="ozami_ai_delete_questions">
				<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( wp_create_nonce( 'ozami_ai_delete_questions' ) ); ?>">
				<div class="ozami-ai-bulkbar">
					<label class="ozami-ai-selectall"><input type="checkbox" class="ozami-ai-qall"> <?php esc_html_e( 'Select all', 'ozami-ai-chatbot' ); ?></label>
					<span class="ozami-ai-bulkbar-end">
						<button type="submit" class="ozami-ai-btn is-danger-outline ozami-ai-qbulk-btn" hidden><span class="dashicons dashicons-trash" aria-hidden="true"></span><?php esc_html_e( 'Delete selected', 'ozami-ai-chatbot' ); ?></button>
						<?php
						if ( ! empty( $p['key'] ) ) {
							self::search_fields( $p );
						}
						?>
					</span>
				</div>
			<?php
		endif;
		?>
		<ol class="ozami-ai-rank<?php echo $has_act ? ' has-act' : ''; ?><?php echo $del ? ' has-del' : ''; ?>">
			<?php foreach ( array_values( $rows ) as $i => $r ) : ?>
				<li>
					<span class="ozami-ai-rank-n"><?php echo (int) $i + 1 + $start; ?></span>
					<span class="ozami-ai-rank-q"><?php if ( $del ) : ?><input type="checkbox" class="ozami-ai-qpick" name="q[]" value="<?php echo esc_attr( $r['question'] ); ?>" aria-label="<?php echo esc_attr( $r['question'] ); ?>"><?php endif; ?><?php echo ! empty( $r['url'] ) ? '<a href="' . esc_url( $r['url'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $r['question'] ) . '</a>' : esc_html( $r['question'] ); ?></span>
					<?php if ( isset( $r['c'] ) ) : ?>
						<span class="ozami-ai-rank-meter" aria-hidden="true"><i style="width:<?php echo esc_attr( round( (int) $r['c'] / $top * 100 ) ); ?>%"></i></span>
						<span class="ozami-ai-rank-c"><?php echo esc_html( '×' . (int) $r['c'] ); ?><?php echo ! empty( $r['extra'] ) ? ' <b class="ozami-ai-rank-x">' . esc_html( $r['extra'] ) . '</b>' : ''; ?></span>
					<?php else : ?>
						<span class="ozami-ai-rank-d"><?php echo esc_html( mysql2date( get_option( 'date_format' ), $r['created'] ) ); ?></span>
					<?php endif; ?>
					<?php if ( $answer_link || $del || ! empty( $r['answer'] ) ) : ?>
						<span class="ozami-ai-rank-acts">
							<?php if ( $answer_link || ! empty( $r['answer'] ) ) : ?>
								<a class="ozami-ai-rank-act" href="<?php echo esc_url( add_query_arg( 'ozami_ai_answer', rawurlencode( $r['question'] ), admin_url( 'admin.php?page=ozami-ai-chatbot' ) ) . '#ozami-ai-sec-qa' ); ?>"><?php esc_html_e( 'Write an answer', 'ozami-ai-chatbot' ); ?></a>
							<?php endif; ?>
							<?php if ( $del ) : ?>
								<button type="submit" class="ozami-ai-rank-del" name="single" value="<?php echo esc_attr( $r['question'] ); ?>"><span class="dashicons dashicons-trash" aria-hidden="true"></span><?php esc_html_e( 'Delete', 'ozami-ai-chatbot' ); ?></button>
							<?php endif; ?>
						</span>
					<?php endif; ?>
				</li>
			<?php endforeach; ?>
		</ol>
		<?php
		if ( $del ) {
			echo '</form>';
		}
	}

	/**
	 * A card with a ranked list of questions.
	 *
	 * @param string  $title    Title.
	 * @param string  $intro    Text under the title.
	 * @param array[] $rows     Rows.
	 * @param bool    $add_link Show "Write an answer" links.
	 * @param array   $p        Optional paging (search, rows per page, page numbers).
	 */
	private static function table_card( $title, $intro, array $rows, $add_link, array $p = array() ) {
		?>
		<div class="ozami-ai-card"<?php echo $p ? ' id="ozami-ai-l-' . esc_attr( $p['key'] ) . '"' : ''; ?>>
			<div class="ozami-ai-card-head"><div>
				<h2><?php echo esc_html( $title ); ?></h2>
				<?php if ( $intro ) : ?><p><?php echo esc_html( $intro ); ?></p><?php endif; ?>
			</div></div>
			<div class="ozami-ai-card-body">
				<?php
				if ( $p ) {
					self::list_tools( $p );
				}
				?>
				<?php if ( ! $rows ) : ?>
					<p class="description"><?php echo ! empty( $p['s'] ) ? esc_html__( 'Nothing matches that search.', 'ozami-ai-chatbot' ) : esc_html__( 'Nothing yet.', 'ozami-ai-chatbot' ); ?></p>
				<?php else : ?>
					<?php self::ranked_list( $rows, $add_link, $p ); ?>
				<?php endif; ?>
				<?php
				if ( $p ) {
					self::pager( $p );
				}
				?>
			</div>
		</div>
		<?php
	}
}
