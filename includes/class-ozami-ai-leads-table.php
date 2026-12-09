<?php
/**
 * Support Requests list (WordPress list table: search, sorting, pagination, bulk delete).
 *
 * @package OzamiAIChatbot
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

// Custom table; direct queries are intentional.
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.Security.NonceVerification.Recommended

/**
 * Leads list table.
 */
class Ozami_AI_Leads_Table extends WP_List_Table {

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'ozami_ai_lead',
				'plural'   => 'ozami_ai_leads',
				'ajax'     => false,
			)
		);
	}

	/**
	 * Table name.
	 *
	 * @return string
	 */
	private function table() {
		global $wpdb;
		return $wpdb->prefix . 'ozami_ai_leads';
	}

	/**
	 * Columns.
	 *
	 * @return array
	 */
	public function get_columns() {
		$cols = array(
			'cb'          => '<input type="checkbox" />',
			'name'        => __( 'Name', 'ozami-ai-chatbot' ),
			'email'       => __( 'Email', 'ozami-ai-chatbot' ),
			'requirement' => __( 'Requirement', 'ozami-ai-chatbot' ),
			'page_url'    => __( 'Page', 'ozami-ai-chatbot' ),
			'emailed'     => __( 'Emailed', 'ozami-ai-chatbot' ),
			'created'     => __( 'Date', 'ozami-ai-chatbot' ),
		);
		/**
		 * Filter the columns. Add-ons can add their own and print them with the ozami_ai_leads_column action.
		 *
		 * @param array $cols Columns.
		 */
		return apply_filters( 'ozami_ai_leads_columns', $cols );
	}

	/**
	 * Sortable columns.
	 *
	 * @return array
	 */
	protected function get_sortable_columns() {
		return array(
			'name'    => array( 'name', false ),
			'email'   => array( 'email', false ),
			'emailed' => array( 'emailed', false ),
			'created' => array( 'created', true ),
		);
	}

	/**
	 * Bulk actions.
	 *
	 * @return array
	 */
	protected function get_bulk_actions() {
		return array( 'delete' => __( 'Delete', 'ozami-ai-chatbot' ) );
	}

	/**
	 * Filter links: All / Emailed / Not emailed.
	 *
	 * @return array
	 */
	protected function get_views() {
		global $wpdb;
		$counts  = $wpdb->get_results( $wpdb->prepare( 'SELECT emailed, COUNT(*) AS n FROM %i GROUP BY emailed', $this->table() ), OBJECT_K );
		$sent    = isset( $counts[1] ) ? (int) $counts[1]->n : 0;
		$failed  = isset( $counts[0] ) ? (int) $counts[0]->n : 0;
		$current = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
		$base    = admin_url( 'admin.php?page=ozami-ai-leads' );
		$link    = function ( $status, $label, $count ) use ( $current, $base ) {
			$url = $status ? add_query_arg( 'status', $status, $base ) : $base;
			return sprintf( '<a href="%s"%s>%s <span class="count">(%d)</span></a>', esc_url( $url ), $current === $status ? ' class="current" aria-current="page"' : '', esc_html( $label ), (int) $count );
		};
		return array(
			'all'     => $link( '', __( 'All', 'ozami-ai-chatbot' ), $sent + $failed ),
			'emailed' => $link( 'emailed', __( 'Emailed', 'ozami-ai-chatbot' ), $sent ),
			'failed'  => $link( 'failed', __( 'Email failed', 'ozami-ai-chatbot' ), $failed ),
		);
	}

	/**
	 * Load rows.
	 */
	public function prepare_items() {
		global $wpdb;
		$this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns(), 'name' );

		$per_page = $this->get_items_per_page( 'ozami_ai_leads_per_page', 20 );
		$paged    = $this->get_pagenum();
		$search   = isset( $_REQUEST['s'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['s'] ) ) : '';
		$status   = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
		$orderby  = isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : 'created';
		$orderby  = in_array( $orderby, array( 'name', 'email', 'emailed', 'created' ), true ) ? $orderby : 'created';
		$order    = ( isset( $_GET['order'] ) && 'asc' === strtolower( sanitize_key( wp_unslash( $_GET['order'] ) ) ) ) ? 'ASC' : 'DESC';

		$where = array( '1=1' );
		$args  = array( $this->table() );
		if ( '' !== $search ) {
			$like    = '%' . $wpdb->esc_like( $search ) . '%';
			$where[] = '(name LIKE %s OR email LIKE %s OR phone LIKE %s OR requirement LIKE %s)';
			array_push( $args, $like, $like, $like, $like );
		}
		if ( 'emailed' === $status ) {
			$where[] = 'emailed = 1';
		} elseif ( 'failed' === $status ) {
			$where[] = 'emailed = 0';
		}
		$where_sql = implode( ' AND ', $where );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $where_sql only contains fixed SQL with placeholders.
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE {$where_sql}", $args ) );

		$args[] = $orderby;
		$args[] = $per_page;
		$args[] = ( $paged - 1 ) * $per_page;
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $where_sql and $order are fixed values; the replacement list is built in $args.
		$this->items = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE {$where_sql} ORDER BY %i {$order} LIMIT %d OFFSET %d", $args ), ARRAY_A );

		$this->set_pagination_args(
			array(
				'total_items' => $total,
				'per_page'    => $per_page,
				'total_pages' => (int) ceil( $total / $per_page ),
			)
		);
	}

	/**
	 * Message when empty.
	 */
	public function no_items() {
		esc_html_e( 'No support requests found.', 'ozami-ai-chatbot' );
	}

	/**
	 * Checkbox column.
	 *
	 * @param array $item Row.
	 * @return string
	 */
	protected function column_cb( $item ) {
		return sprintf( '<input type="checkbox" name="lead[]" value="%d" />', (int) $item['id'] );
	}

	/**
	 * Name column with row actions.
	 *
	 * @param array $item Row.
	 * @return string
	 */
	protected function column_name( $item ) {
		$view    = add_query_arg(
			array(
				'page'   => 'ozami-ai-leads',
				'action' => 'view',
				'lead'   => (int) $item['id'],
			),
			admin_url( 'admin.php' )
		);
		$delete  = wp_nonce_url( admin_url( 'admin-post.php?action=ozami_ai_delete_lead&id=' . (int) $item['id'] ), 'ozami_ai_delete_lead_' . (int) $item['id'] );
		$actions = array(
			'view'   => '<a href="' . esc_url( $view ) . '">' . esc_html__( 'View', 'ozami-ai-chatbot' ) . '</a>',
			'reply'  => '<a href="' . esc_url( 'mailto:' . $item['email'] ) . '">' . esc_html__( 'Reply', 'ozami-ai-chatbot' ) . '</a>',
			'delete' => '<a href="' . esc_url( $delete ) . '" class="submitdelete ozami-ai-confirm">' . esc_html__( 'Delete', 'ozami-ai-chatbot' ) . '</a>',
		);
		$phone   = $item['phone'] ? '<br><small>' . esc_html( $item['phone'] ) . '</small>' : '';
		return '<strong><a class="row-title" href="' . esc_url( $view ) . '">' . esc_html( $item['name'] ) . '</a></strong>' . $phone . $this->row_actions( $actions );
	}

	/**
	 * Default columns.
	 *
	 * @param array  $item        Row.
	 * @param string $column_name Column.
	 * @return string
	 */
	protected function column_default( $item, $column_name ) {
		switch ( $column_name ) {
			case 'email':
				return '<a href="' . esc_url( 'mailto:' . $item['email'] ) . '">' . esc_html( $item['email'] ) . '</a>';
			case 'requirement':
				return esc_html( wp_trim_words( $item['requirement'], 20 ) );
			case 'page_url':
				if ( ! $item['page_url'] ) {
					return '—';
				}
				$path = wp_parse_url( $item['page_url'], PHP_URL_PATH );
				return '<a href="' . esc_url( $item['page_url'] ) . '" target="_blank" rel="noopener">' . esc_html( $path ? $path : $item['page_url'] ) . '</a>';
			case 'emailed':
				return $item['emailed']
					? '<span style="color:#008a20">' . esc_html__( 'Yes', 'ozami-ai-chatbot' ) . '</span>'
					: '<span style="color:#d63638">' . esc_html__( 'Failed', 'ozami-ai-chatbot' ) . '</span>';
			case 'created':
				return esc_html( mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $item['created'] ) );
		}
		// A column added by an add-on prints its own content.
		ob_start();
		do_action( 'ozami_ai_leads_column', $column_name, $item );
		return ob_get_clean();
	}
}
