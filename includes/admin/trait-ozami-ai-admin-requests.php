<?php
/**
 * Support Requests screen.
 *
 * @package OzamiAIChatbot
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Custom tables; direct queries are intentional.
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

/**
 * Support Requests screen.
 */
trait Ozami_AI_Admin_Requests {

	/**
	 * Delete one support request.
	 */
	public static function delete_lead() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'ozami-ai-chatbot' ), '', array( 'response' => 403 ) );
		}
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		check_admin_referer( 'ozami_ai_delete_lead_' . $id );
		global $wpdb;
		$wpdb->delete( $wpdb->prefix . 'ozami_ai_leads', array( 'id' => $id ), array( '%d' ) );
		do_action( 'ozami_ai_lead_deleted', $id );
		ozami_ai_flash_set( 'deleted', 1 );
		wp_safe_redirect( admin_url( 'admin.php?page=ozami-ai-leads' ) );
		exit;
	}

	/**
	 * Keep the "per page" screen option.
	 *
	 * @param mixed  $status Default.
	 * @param string $option Option name.
	 * @param int    $value  Value.
	 * @return mixed
	 */
	public static function save_screen_option( $status, $option, $value ) {
		return 'ozami_ai_leads_per_page' === $option ? min( 200, max( 1, (int) $value ) ) : $status;
	}

	/**
	 * Before the Support Requests page loads: screen options and bulk delete.
	 */
	public static function load_leads_page() {
		require_once OZAMI_AI_DIR . 'includes/class-ozami-ai-leads-table.php';
		add_screen_option(
			'per_page',
			array(
				'label'   => __( 'Requests per page', 'ozami-ai-chatbot' ),
				'default' => 20,
				'option'  => 'ozami_ai_leads_per_page',
			)
		);

		$table  = new Ozami_AI_Leads_Table();
		$action = $table->current_action();
		if ( 'delete' === $action && ! empty( $_REQUEST['lead'] ) ) {
			check_admin_referer( 'bulk-ozami_ai_leads' );
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( esc_html__( 'Not allowed.', 'ozami-ai-chatbot' ), '', array( 'response' => 403 ) );
			}
			global $wpdb;
			$ids = array_filter( array_map( 'absint', (array) wp_unslash( $_REQUEST['lead'] ) ) );
			foreach ( $ids as $id ) {
				$wpdb->delete( $wpdb->prefix . 'ozami_ai_leads', array( 'id' => $id ), array( '%d' ) );
				do_action( 'ozami_ai_lead_deleted', $id ); // Add-ons (for example Pro status and notes) clean up their own data.
			}
			ozami_ai_flash_set( 'deleted', count( $ids ) );
			wp_safe_redirect( admin_url( 'admin.php?page=ozami-ai-leads' ) );
			exit;
		}
	}

	/**
	 * Support Requests page: list, or a single request.
	 */
	public static function page_leads() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only screen parameters.
		if ( isset( $_GET['action'], $_GET['lead'] ) && 'view' === $_GET['action'] ) {
			self::view_lead( absint( $_GET['lead'] ) );
			return;
		}
		$flash   = ozami_ai_flash_get();
		$deleted = ( isset( $flash['type'] ) && 'deleted' === $flash['type'] ) ? (int) $flash['count'] : 0;
		$status  = ! empty( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
		// phpcs:enable

		$table = new Ozami_AI_Leads_Table();
		$table->prepare_items();
		$total = (int) $table->get_pagination_arg( 'total_items' );
	?>
		<div class="wrap ozami-ai-wrap">
			<?php
			self::header(
				'leads',
				__( 'Support Requests', 'ozami-ai-chatbot' ),
				/* translators: %s: number of support requests */
				'<span class="ozami-ai-count">' . esc_html( sprintf( _n( '%s request', '%s requests', $total, 'ozami-ai-chatbot' ), number_format_i18n( $total ) ) ) . '</span>'
			);
			?>
			<div class="ozami-ai-body">
				<?php if ( $deleted ) : ?>
					<div class="notice notice-success is-dismissible">
						<p>
							<?php
							/* translators: %d: number of deleted requests */
							printf( esc_html( _n( '%d request deleted.', '%d requests deleted.', $deleted, 'ozami-ai-chatbot' ) ), (int) $deleted );
							?>
						</p>
					</div>
				<?php endif; ?>
				<p class="ozami-ai-intro"><?php esc_html_e( 'Visitors the chatbot couldn’t help. Each request is also emailed to your support addresses.', 'ozami-ai-chatbot' ); ?></p>
				<form method="get" class="ozami-ai-list">
					<input type="hidden" name="page" value="ozami-ai-leads">
					<?php if ( $status ) : ?>
						<input type="hidden" name="status" value="<?php echo esc_attr( $status ); ?>">
					<?php endif; ?>
					<div class="ozami-ai-list-top">
						<?php $table->views(); ?>
						<?php $table->search_box( __( 'Search requests', 'ozami-ai-chatbot' ), 'ozami-ai-lead' ); ?>
					</div>
					<div class="ozami-ai-card ozami-ai-table-card">
						<?php $table->display(); ?>
					</div>
				</form>
			</div>
		</div>
	<?php
	}

	/**
	 * Single request screen with the full chat transcript.
	 *
	 * @param int $id Lead ID.
	 */
	private static function view_lead( $id ) {
		global $wpdb;
		$r    = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $wpdb->prefix . 'ozami_ai_leads', $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table.
		$back = '<a class="ozami-ai-back" href="' . esc_url( admin_url( 'admin.php?page=ozami-ai-leads' ) ) . '"><span class="dashicons dashicons-arrow-left-alt2" aria-hidden="true"></span>' . esc_html__( 'Support Requests', 'ozami-ai-chatbot' ) . '</a>';
	?>
		<div class="wrap ozami-ai-wrap">
			<?php
			if ( ! $r ) {
				self::header( 'leads', __( 'Request not found', 'ozami-ai-chatbot' ), '', $back );
				echo '</div>';
				return;
			}
			$delete  = wp_nonce_url( admin_url( 'admin-post.php?action=ozami_ai_delete_lead&id=' . (int) $r->id ), 'ozami_ai_delete_lead_' . (int) $r->id );
			$actions = '<a class="ozami-ai-btn is-danger-outline ozami-ai-confirm" href="' . esc_url( $delete ) . '"><span class="dashicons dashicons-trash" aria-hidden="true"></span>' . esc_html__( 'Delete', 'ozami-ai-chatbot' ) . '</a>'
				. '<a class="ozami-ai-btn is-primary" href="' . esc_url( 'mailto:' . $r->email ) . '"><span class="dashicons dashicons-email" aria-hidden="true"></span>' . esc_html__( 'Reply by email', 'ozami-ai-chatbot' ) . '</a>';
			self::header( 'leads', $r->name, $actions, $back );
			?>
			<div class="ozami-ai-body">
				<div class="ozami-ai-columns">
					<div class="ozami-ai-card">
						<div class="ozami-ai-card-head">
							<div>
								<h2><?php esc_html_e( 'Requirement', 'ozami-ai-chatbot' ); ?></h2>
							</div>
						</div>
						<div class="ozami-ai-card-body">
							<p class="ozami-ai-requirement"><?php echo nl2br( esc_html( $r->requirement ) ); ?></p>
						</div>
						<div class="ozami-ai-card-head is-sub">
							<div>
								<h2><?php esc_html_e( 'Chat transcript', 'ozami-ai-chatbot' ); ?></h2>
							</div>
						</div>
						<div class="ozami-ai-card-body">
							<div class="ozami-ai-transcript">
								<?php
								$messages = (array) json_decode( $r->transcript, true );
								if ( ! $messages ) {
									echo '<p class="description">' . esc_html__( 'No chat messages were sent before the request.', 'ozami-ai-chatbot' ) . '</p>';
								}
								foreach ( $messages as $m ) {
									$role = isset( $m['role'] ) ? $m['role'] : '';
									printf(
										'<div class="ozami-ai-msg %1$s"><strong>%2$s</strong>%3$s</div>',
										'Visitor' === $role ? 'is-visitor' : 'is-bot',
										esc_html( 'Visitor' === $role ? __( 'Visitor', 'ozami-ai-chatbot' ) : __( 'Bot', 'ozami-ai-chatbot' ) ),
										// The bot's "More info" links are clickable; links typed by visitors stay plain text.
										wp_kses_post( 'Visitor' === $role ? nl2br( esc_html( isset( $m['content'] ) ? $m['content'] : '' ) ) : make_clickable( nl2br( esc_html( isset( $m['content'] ) ? $m['content'] : '' ) ) ) )
									);
								}
								?>
							</div>
						</div>
					</div>

					<div class="ozami-ai-card ozami-ai-side">
						<div class="ozami-ai-card-head">
							<div>
								<h2><?php esc_html_e( 'Details', 'ozami-ai-chatbot' ); ?></h2>
							</div>
						</div>
						<dl class="ozami-ai-details">
							<dt><?php esc_html_e( 'Date', 'ozami-ai-chatbot' ); ?></dt>
							<dd><?php echo esc_html( mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $r->created ) ); ?></dd>
							<dt><?php esc_html_e( 'Email', 'ozami-ai-chatbot' ); ?></dt>
							<dd><a href="<?php echo esc_url( 'mailto:' . $r->email ); ?>"><?php echo esc_html( $r->email ); ?></a></dd>
							<dt><?php esc_html_e( 'Phone', 'ozami-ai-chatbot' ); ?></dt>
							<dd><?php echo $r->phone ? esc_html( $r->phone ) : '—'; ?></dd>
							<dt><?php esc_html_e( 'Page', 'ozami-ai-chatbot' ); ?></dt>
							<dd><?php echo $r->page_url ? '<a href="' . esc_url( $r->page_url ) . '" target="_blank" rel="noopener">' . esc_html( $r->page_url ) . '</a>' : '—'; ?></dd>
							<dt><?php esc_html_e( 'Emailed to support', 'ozami-ai-chatbot' ); ?></dt>
							<dd>
								<?php if ( $r->emailed ) : ?>
									<span class="ozami-ai-tag is-free"><?php esc_html_e( 'Yes', 'ozami-ai-chatbot' ); ?></span>
								<?php else : ?>
									<span class="ozami-ai-tag is-required"><?php esc_html_e( 'Failed', 'ozami-ai-chatbot' ); ?></span>
									<small><?php esc_html_e( 'Check your site email settings.', 'ozami-ai-chatbot' ); ?></small>
								<?php endif; ?>
							</dd>
						</dl>
						<?php do_action( 'ozami_ai_lead_details', $r ); // Add-ons can add their own fields here. ?>
					</div>
				</div>
			</div>
		</div>
<?php
	}

	// ---------- WordPress privacy tools (Tools → Export / Erase Personal Data) ----------
}
