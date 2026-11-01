<?php
/*
Plugin Name: Super Preloader for Cloudflare
Plugin URI: https://wpfixfast.com
Version: 1.3.3
Description: Preload pages into multiple Cloudflare Edge locations using proxies and a Cloudflare Worker.
Author: WP Fix Fast
Author URI: https://wpfixfast.com/
License: GPL-2.0+
License URI: http://www.gnu.org/licenses/gpl-2.0.txt
Text Domain: super-preloader-for-cloudflare
Domain Path: /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit();
}

// ============================================================
// Constants
// ============================================================

define( 'WPFF_SP_PLUGIN_PATH', plugin_dir_path( __FILE__ ) );
define( 'WPFF_SP_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

$wpff_sp_upload_dir = wp_upload_dir();
define(
	'WPFF_SP_LOG_DIR',
	trailingslashit( $wpff_sp_upload_dir['basedir'] ) . 'super-preloader-for-cloudflare'
);

// Log file path - changed to .php (after 1.0.3 update)
define( 'WPFF_SP_LOG_FILE', WPFF_SP_LOG_DIR . '/super-preloader-for-cloudflare-log.php' );

// Log file PHP header - defines how many lines to skip
define( 'WPFF_SP_LOG_HEADER', "<?php\nif (!defined('ABSPATH')) exit;\n?>\n// ==========================================\n// Super Preloader for Cloudflare Log File - Do not edit\n// ==========================================\n" );

// Number of header lines to skip when reading logs
define( 'WPFF_SP_LOG_HEADER_LINES', 6 );

// User-Agent string used by all preloader HTTP requests
define( 'WPFF_SP_USER_AGENT', 'WP Fix Fast Super Preloader/1.0' );

// Version of the bundled data/worker-script.js (its WORKER_VERSION). Bump
// only when the Worker script itself changes — auto-deployed Workers behind
// this version are redeployed silently, manual ones get an admin notice.
define( 'WPFF_SP_WORKER_VERSION', 2 );

// ============================================================
// Load classes (in dependency order)
// ============================================================

require_once WPFF_SP_PLUGIN_PATH . 'includes/class-wpff-sp-helpers.php';
require_once WPFF_SP_PLUGIN_PATH . 'includes/class-wpff-sp-http-request.php';
require_once WPFF_SP_PLUGIN_PATH . 'includes/class-wpff-sp-cron.php';
require_once WPFF_SP_PLUGIN_PATH . 'includes/class-wpff-sp-post-handlers.php';
require_once WPFF_SP_PLUGIN_PATH . 'includes/class-wpff-sp-preloader.php';
require_once WPFF_SP_PLUGIN_PATH . 'includes/class-wpff-sp-cloudflare-client.php';
require_once WPFF_SP_PLUGIN_PATH . 'includes/class-wpff-sp-worker-updater.php';
require_once WPFF_SP_PLUGIN_PATH . 'includes/class-wpff-sp-cloudflare-analytics.php';
require_once WPFF_SP_PLUGIN_PATH . 'includes/class-wpff-sp-ajax.php';
require_once WPFF_SP_PLUGIN_PATH . 'includes/class-wpff-sp-admin-ui.php';

// ============================================================
// Bootstrap
// ============================================================

// Migrate log file on plugin load (after 1.0.3 update)
WPFF_SP_Helpers::migrate_log_file();

// ============================================================
// Filters
// ============================================================

// Settings link in the plugins page
add_filter(
	'plugin_action_links_' . plugin_basename( __FILE__ ),
	array( 'WPFF_SP_Helpers', 'add_settings_link' )
);

// Custom cron intervals
add_filter( 'cron_schedules', array( 'WPFF_SP_Cron', 'add_custom_intervals' ) );

// Remove URLs matching a saved exclusion keyword before the preload queue is built.
add_filter( 'wpff_sp_preload_urls', array( 'WPFF_SP_Helpers', 'filter_excluded_urls' ) );

// Persist the URLs tab's "items per page" Screen Option.
add_filter( 'set_screen_option_wpff_sp_urls_per_page', array( 'WPFF_SP_Admin_UI', 'save_screen_options' ), 10, 3 );

// ============================================================
// Actions — Admin
// ============================================================

add_action( 'admin_menu', array( 'WPFF_SP_Admin_UI', 'register_menu' ) );
add_action( 'admin_enqueue_scripts', array( 'WPFF_SP_Admin_UI', 'enqueue_assets' ) );

// Admin bar "Start Preload" shortcut (optional, admin and front end)
add_action( 'admin_bar_menu', array( 'WPFF_SP_Admin_UI', 'add_admin_bar_shortcut' ), 100 );
add_action( 'admin_enqueue_scripts', array( 'WPFF_SP_Admin_UI', 'enqueue_admin_bar_assets' ) );
add_action( 'wp_enqueue_scripts', array( 'WPFF_SP_Admin_UI', 'enqueue_admin_bar_assets' ) );

// Keep the deployed Worker script up to date (silent redeploy in auto mode,
// notice when it couldn't be updated or is a manually deployed outdated one).
add_action( 'admin_init', array( 'WPFF_SP_Worker_Updater', 'on_admin_init' ) );
add_action( 'admin_notices', array( 'WPFF_SP_Worker_Updater', 'render_admin_notice' ) );

// ============================================================
// Actions — AJAX
// ============================================================

// AJAX hook for manual preload via button
add_action( 'wp_ajax_wpff_sp_run_preloader', array( 'WPFF_SP_Ajax', 'run_preloader' ) );

// AJAX hook for logs retrieval
add_action( 'wp_ajax_wpff_sp_get_logs', array( 'WPFF_SP_Ajax', 'get_logs' ) );
add_action( 'wp_ajax_wpff_sp_get_status', array( 'WPFF_SP_Ajax', 'get_status' ) );
add_action( 'wp_ajax_wpff_sp_get_urls_table', array( 'WPFF_SP_Ajax', 'get_urls_table' ) );
add_action( 'wp_ajax_wpff_sp_get_worker_status', array( 'WPFF_SP_Ajax', 'get_worker_status' ) );

// AJAX hooks for automated Worker deployment
add_action( 'wp_ajax_wpff_sp_deploy_worker', array( 'WPFF_SP_Ajax', 'deploy_worker' ) );
add_action( 'wp_ajax_wpff_sp_disconnect_worker', array( 'WPFF_SP_Ajax', 'disconnect_worker' ) );

// AJAX hook for the Cache Coverage cards (sidebar + Stats tab)
add_action( 'wp_ajax_wpff_sp_get_cache_coverage', array( 'WPFF_SP_Ajax', 'get_cache_coverage' ) );

// ============================================================
// Actions — Cron
// ============================================================

// Cron hook for scheduled preloading
add_action( 'wpff_sp_run_preloader', array( 'WPFF_SP_Preloader', 'run' ), 10, 1 );

// ============================================================
// Activation / Deactivation
// ============================================================

register_activation_hook( __FILE__, array( 'WPFF_SP_Cron', 'on_activation' ) );
register_deactivation_hook( __FILE__, array( 'WPFF_SP_Cron', 'on_deactivation' ) );
