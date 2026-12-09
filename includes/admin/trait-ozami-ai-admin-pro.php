<?php
/**
 * Pro screen: free vs Pro comparison.
 *
 * @package OzamiAIChatbot
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Custom tables; direct queries are intentional.
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

/**
 * Pro screen: free vs Pro comparison.
 */
trait Ozami_AI_Admin_Pro {

	/**
	 * Free vs Pro comparison. The Pro add-on is a separate plugin sold on the Ozami website.
	 */
	public static function page_pro() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$is_pro = ozami_ai_is_pro();
		$url    = ozami_ai_pro_url();
		/*
		 * Rows: array( group title ) or array( label, free, pro ). free / pro are true, false or a short text.
		 * The Ozami website, add-ons and themes can change this with the ozami_ai_pro_comparison filter.
		 */
		$rows = apply_filters(
			'ozami_ai_pro_comparison',
			array(
				array( __( 'Included in the free plugin', 'ozami-ai-chatbot' ) ),
				array( __( 'Answers from your own website content', 'ozami-ai-chatbot' ), true, true ),
				array( __( 'Claude, ChatGPT or Gemini', 'ozami-ai-chatbot' ), true, true ),
				array( __( 'Contact form and support emails', 'ozami-ai-chatbot' ), true, true ),
				array( __( 'Your own answers and suggested questions', 'ozami-ai-chatbot' ), true, true ),
				array( __( 'Questions page, thumbs up/down and weekly summary', 'ozami-ai-chatbot' ), true, true ),
				array( __( 'Extra tools in Pro', 'ozami-ai-chatbot' ) ),
				array( __( 'Learn from PDF, Word, text, CSV and HTML files', 'ozami-ai-chatbot' ), false, true ),
				array( __( 'Analytics dashboard with trends and busiest hours', 'ozami-ai-chatbot' ), false, true ),
				array( __( 'Full chat history with search and CSV export', 'ozami-ai-chatbot' ), false, true ),
				array( __( 'Slack and Microsoft Teams alerts', 'ozami-ai-chatbot' ), false, true ),
				array( __( 'Your own chat logo', 'ozami-ai-chatbot' ), false, true ),
				array( __( 'Support request status and private notes', 'ozami-ai-chatbot' ), false, true ),
				array( __( 'Extra people emailed about requests and problems', 'ozami-ai-chatbot' ), false, true ),
				array( __( 'Greeting message above the chat bubble', 'ozami-ai-chatbot' ), false, true ),
				array( __( 'Show the chat only on chosen pages, roles or devices', 'ozami-ai-chatbot' ), false, true ),
				array( __( 'Updates from your Ozami account', 'ozami-ai-chatbot' ), false, true ),
			)
		);
		$cell = function ( $v ) {
			if ( true === $v ) {
				// Hugeicons (free, stroke rounded) "tick" icon, 20 px.
				return '<span class="ozami-ai-chk" aria-hidden="true"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="20" height="20" fill="none" aria-hidden="true" focusable="false"><path d="M5 14L8.5 17.5L19 6.5" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg></span><span class="screen-reader-text">' . esc_html__( 'Included', 'ozami-ai-chatbot' ) . '</span>';
			}
			if ( false === $v ) {
				// Hugeicons (free, stroke rounded) "minus" icon, 20 px.
				return '<span class="ozami-ai-chk is-no" aria-hidden="true"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="20" height="20" fill="none" aria-hidden="true" focusable="false"><path d="M20 12L4 12" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg></span><span class="screen-reader-text">' . esc_html__( 'Not included', 'ozami-ai-chatbot' ) . '</span>';
			}
			return '<span class="ozami-ai-val">' . esc_html( (string) $v ) . '</span>';
		};
		?>
		<div class="wrap ozami-ai-wrap">
			<?php self::header( 'pro', __( 'Pro', 'ozami-ai-chatbot' ) ); ?>
			<div class="ozami-ai-body">
				<div class="ozami-ai-compare-wrap">
					<div class="ozami-ai-compare-intro">
						<h2><?php esc_html_e( 'Free or Pro', 'ozami-ai-chatbot' ); ?></h2>
						<p>
							<?php
							echo $is_pro
								? esc_html__( 'You’re running Ozami AI Chatbot Pro. Thanks for your support!', 'ozami-ai-chatbot' )
								: esc_html__( 'This plugin is free. Pro is a separate add-on that adds more tools.', 'ozami-ai-chatbot' );
							?>
						</p>
					</div>
					<table class="ozami-ai-compare">
						<thead>
							<tr>
								<th class="ozami-ai-compare-feature"><span class="screen-reader-text"><?php esc_html_e( 'Feature', 'ozami-ai-chatbot' ); ?></span></th>
								<th class="ozami-ai-compare-col"><span class="ozami-ai-plan"><?php esc_html_e( 'Free', 'ozami-ai-chatbot' ); ?></span></th>
								<th class="ozami-ai-compare-col is-pro"><span class="ozami-ai-plan"><?php echo wp_kses( ozami_ai_pro_badge(), ozami_ai_allowed_html() ); ?></span></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $rows as $row ) : ?>
								<?php if ( 1 === count( $row ) ) : ?>
									<tr class="is-group"><th colspan="3" scope="colgroup"><?php echo esc_html( $row[0] ); ?></th></tr>
								<?php else : ?>
									<tr>
										<th scope="row" class="ozami-ai-compare-feature"><?php echo esc_html( $row[0] ); ?></th>
										<td class="ozami-ai-compare-col"><?php echo wp_kses( $cell( $row[1] ), ozami_ai_allowed_html() ); ?></td>
										<td class="ozami-ai-compare-col is-pro"><?php echo wp_kses( $cell( $row[2] ), ozami_ai_allowed_html() ); ?></td>
									</tr>
								<?php endif; ?>
							<?php endforeach; ?>
						</tbody>
						<?php if ( ! $is_pro ) : ?>
							<tfoot>
								<tr>
									<td class="ozami-ai-compare-feature"></td>
									<td class="ozami-ai-compare-col"><span class="ozami-ai-val is-muted"><?php esc_html_e( 'You are here', 'ozami-ai-chatbot' ); ?></span></td>
									<td class="ozami-ai-compare-col is-pro"><a class="ozami-ai-btn is-primary" href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Get Pro', 'ozami-ai-chatbot' ); ?></a></td>
								</tr>
							</tfoot>
						<?php endif; ?>
					</table>
				</div>
			</div>
		</div>
		<?php
	}
}
