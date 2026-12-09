<?php
/**
 * WordPress personal data export and erase.
 *
 * @package OzamiAIChatbot
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Custom tables; direct queries are intentional.
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

/**
 * WordPress personal data export and erase.
 */
trait Ozami_AI_Admin_Privacy {

	/**
	 * Register exporter.
	 *
	 * @param array $exporters Exporters.
	 * @return array
	 */
	public static function register_exporter( $exporters ) {
		$exporters['ozami-ai-chatbot'] = array(
			'exporter_friendly_name' => __( 'Ozami AI Chatbot support requests', 'ozami-ai-chatbot' ),
			'callback'               => array( __CLASS__, 'export_data' ),
		);
		return $exporters;
	}

	/**
	 * Export a person's support requests.
	 *
	 * @param string $email Email.
	 * @return array
	 */
	public static function export_data( $email ) {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE email = %s', $wpdb->prefix . 'ozami_ai_leads', $email ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table.
		$data = array();
		foreach ( $rows as $r ) {
			$data[] = array(
				'group_id'    => 'ozami-ai-chatbot',
				'group_label' => __( 'Chatbot support requests', 'ozami-ai-chatbot' ),
				'item_id'     => 'ozami-ai-lead-' . $r->id,
				'data'        => array(
					array(
						'name'  => __( 'Date', 'ozami-ai-chatbot' ),
						'value' => $r->created,
					),
					array(
						'name'  => __( 'Name', 'ozami-ai-chatbot' ),
						'value' => $r->name,
					),
					array(
						'name'  => __( 'Phone', 'ozami-ai-chatbot' ),
						'value' => $r->phone,
					),
					array(
						'name'  => __( 'Requirement', 'ozami-ai-chatbot' ),
						'value' => $r->requirement,
					),
					array(
						'name'  => __( 'Chat transcript', 'ozami-ai-chatbot' ),
						'value' => $r->transcript,
					),
				),
			);
		}
		return array(
			'data' => $data,
			'done' => true,
		);
	}

	/**
	 * Register eraser.
	 *
	 * @param array $erasers Erasers.
	 * @return array
	 */
	public static function register_eraser( $erasers ) {
		$erasers['ozami-ai-chatbot'] = array(
			'eraser_friendly_name' => __( 'Ozami AI Chatbot support requests', 'ozami-ai-chatbot' ),
			'callback'             => array( __CLASS__, 'erase_data' ),
		);
		return $erasers;
	}

	/**
	 * Erase a person's support requests.
	 *
	 * @param string $email Email.
	 * @return array
	 */
	public static function erase_data( $email ) {
		global $wpdb;
		$n = $wpdb->delete( $wpdb->prefix . 'ozami_ai_leads', array( 'email' => $email ), array( '%s' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table.
		return array(
			'items_removed'  => (bool) $n,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}
}
