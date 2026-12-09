<?php
/**
 * Removes all plugin data when the plugin is deleted from WordPress
 * (on multisite: from every site in the network).
 *
 * @package OzamiAIChatbot
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Remove this plugin's data from the current site.
 */
function ozami_ai_uninstall_site() {
	global $wpdb;
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'ozami_ai_chunks' ) );
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'ozami_ai_leads' ) );
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'ozami_ai_questions' ) );

	// Temporary data: spam-protection counters, daily usage counters, limit notices.
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
			$wpdb->esc_like( '_transient_ozami_ai_' ) . '%',
			$wpdb->esc_like( '_transient_timeout_ozami_ai_' ) . '%'
		)
	);
	// phpcs:enable

	foreach ( array( 'ozami_ai_settings', 'ozami_ai_last_indexed', 'ozami_ai_db_version', 'ozami_ai_index_model', 'ozami_ai_setup_skipped', 'ozami_ai_setup_done', 'ozami_ai_api_alert', 'ozami_ai_test_email_ok', 'ozami_ai_frontend_ok' ) as $option ) {
		delete_option( $option );
	}
	wp_clear_scheduled_hook( 'ozami_ai_reindex_post' );
	wp_clear_scheduled_hook( 'ozami_ai_reindex_qa' );
	wp_clear_scheduled_hook( 'ozami_ai_weekly_summary' );
}

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $ozami_ai_site_id ) {
		switch_to_blog( $ozami_ai_site_id );
		ozami_ai_uninstall_site();
		restore_current_blog();
	}
} else {
	ozami_ai_uninstall_site();
}

// "Requests per page" choice saved in each admin's profile (shared users table).
delete_metadata( 'user', 0, 'ozami_ai_leads_per_page', '', true );
// Rows per page chosen on the question lists.
delete_metadata( 'user', 0, 'ozami_ai_per_page', '', true );
