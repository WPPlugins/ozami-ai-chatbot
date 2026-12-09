<?php
/**
 * Plugin Name:       Ozami AI Chatbot
 * Description:       AI chatbot that answers visitors from your own website content and emails your support team when it can't answer.
 * Version:           1.0.0
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * Author:            Ozami Technologies
 * Author URI:        https://ozami.com.au/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       ozami-ai-chatbot
 * Domain Path:       /languages
 *
 * @package OzamiAIChatbot
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'OZAMI_AI_VERSION', '1.0.0' );
define( 'OZAMI_AI_FILE', __FILE__ );
define( 'OZAMI_AI_DIR', plugin_dir_path( __FILE__ ) );
define( 'OZAMI_AI_URL', plugin_dir_url( __FILE__ ) );
define( 'OZAMI_AI_NO_ANSWER', 'NO_ANSWER' );

require_once OZAMI_AI_DIR . 'includes/helpers.php';
require_once OZAMI_AI_DIR . 'includes/helpers-security.php';
require_once OZAMI_AI_DIR . 'includes/helpers-providers.php';
require_once OZAMI_AI_DIR . 'includes/helpers-alerts.php';
require_once OZAMI_AI_DIR . 'includes/class-ozami-ai-api.php';
require_once OZAMI_AI_DIR . 'includes/class-ozami-ai-indexer.php';
require_once OZAMI_AI_DIR . 'includes/class-ozami-ai-rest.php';
require_once OZAMI_AI_DIR . 'includes/class-ozami-ai-insights.php';
require_once OZAMI_AI_DIR . 'includes/admin/trait-ozami-ai-admin-pro.php';
require_once OZAMI_AI_DIR . 'includes/admin/trait-ozami-ai-admin-settings.php';
require_once OZAMI_AI_DIR . 'includes/admin/trait-ozami-ai-admin-ajax.php';
require_once OZAMI_AI_DIR . 'includes/admin/trait-ozami-ai-admin-requests.php';
require_once OZAMI_AI_DIR . 'includes/admin/trait-ozami-ai-admin-privacy.php';
require_once OZAMI_AI_DIR . 'includes/class-ozami-ai-admin.php';
require_once OZAMI_AI_DIR . 'includes/class-ozami-ai-wizard.php';
require_once OZAMI_AI_DIR . 'includes/class-ozami-ai-frontend.php';

register_activation_hook( __FILE__, 'ozami_ai_activate_plugin' );
register_deactivation_hook(
	__FILE__,
	function () {
		wp_clear_scheduled_hook( 'ozami_ai_weekly_summary' );
		wp_clear_scheduled_hook( 'ozami_ai_reindex_qa' );
	}
);

/**
 * Activation: on a multisite network-wide activation, set up every site.
 *
 * @param bool $network_wide Network-wide activation.
 */
function ozami_ai_activate_plugin( $network_wide = false ) {
	if ( is_multisite() && $network_wide ) {
		foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $site_id ) {
			switch_to_blog( $site_id );
			ozami_ai_activate();
			restore_current_blog();
		}
		return;
	}
	ozami_ai_activate();
}

/**
 * Create database tables and default settings.
 */
function ozami_ai_activate() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$charset = $wpdb->get_charset_collate();

	dbDelta(
		"CREATE TABLE {$wpdb->prefix}ozami_ai_chunks (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		source_key varchar(191) NOT NULL,
		url text NOT NULL,
		title text NOT NULL,
		content longtext NOT NULL,
		embedding longtext NOT NULL,
		PRIMARY KEY  (id),
		KEY source_key (source_key)
		) $charset;"
	);

	dbDelta(
		"CREATE TABLE {$wpdb->prefix}ozami_ai_leads (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		created datetime NOT NULL,
		name varchar(191) NOT NULL,
		email varchar(191) NOT NULL,
		phone varchar(64) NOT NULL DEFAULT '',
		requirement text NOT NULL,
		transcript longtext NOT NULL,
		page_url text NOT NULL,
		emailed tinyint(1) NOT NULL DEFAULT 0,
		PRIMARY KEY  (id)
		) $charset;"
	);

	dbDelta(
		"CREATE TABLE {$wpdb->prefix}ozami_ai_questions (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		created datetime NOT NULL,
		question varchar(300) NOT NULL,
		answered tinyint(1) NOT NULL DEFAULT 0,
		feedback tinyint(2) NOT NULL DEFAULT 0,
		token varchar(16) NOT NULL DEFAULT '',
		PRIMARY KEY  (id),
		KEY created (created)
		) $charset;"
	);

	if ( false === get_option( 'ozami_ai_settings' ) ) {
		add_option( 'ozami_ai_settings', ozami_ai_default_settings(), '', false );
	}
	update_option( 'ozami_ai_db_version', OZAMI_AI_VERSION, false );
}

add_action(
	'plugins_loaded',
	function () {
		// Create or upgrade this site's tables when needed (new multisite sites, plugin updates).
		if ( OZAMI_AI_VERSION !== get_option( 'ozami_ai_db_version' ) ) {
			ozami_ai_activate();
		}
		Ozami_AI_Indexer::init();
		Ozami_AI_REST::init();
		Ozami_AI_Insights::init();
		Ozami_AI_Frontend::init();
		if ( is_admin() ) {
			Ozami_AI_Admin::init();
			Ozami_AI_Wizard::init();
		}
		/**
		 * Fires when Ozami AI Chatbot is fully loaded. Add-ons (e.g. Pro) hook in here.
		 */
		do_action( 'ozami_ai_loaded' );
	}
);
