<?php
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit();
}

if ( get_option( 'wpff_sp_delete_data_on_uninstall' ) !== '1' ) {
	return;
}

// Delete the Worker this plugin deployed automatically, if any — part of
// "Delete Data on Uninstall" rather than a separate opt-in. Best-effort
// only — no plugin classes or logging are available here, this file runs
// standalone, so a failed request is silently ignored; the Worker simply
// stays on the account for the user to remove by hand if this misses.
$wpff_sp_cf_token       = get_option( 'wpff_sp_cf_api_token' );
$wpff_sp_cf_account_id  = get_option( 'wpff_sp_cf_resolved_account_id' );
$wpff_sp_cf_script_name = get_option( 'wpff_sp_cf_worker_script_name' );

if ( $wpff_sp_cf_token && $wpff_sp_cf_account_id && $wpff_sp_cf_script_name ) {
	wp_remote_request(
		sprintf(
			'https://api.cloudflare.com/client/v4/accounts/%s/workers/scripts/%s',
			rawurlencode( $wpff_sp_cf_account_id ),
			rawurlencode( $wpff_sp_cf_script_name )
		),
		array(
			'method'  => 'DELETE',
			'timeout' => 30,
			'headers' => array(
				'Authorization' => 'Bearer ' . $wpff_sp_cf_token,
			),
		)
	);
}

// Recalculate log paths since main plugin is not loaded
$wpff_sp_upload_dir = wp_upload_dir();
$wpff_sp_log_dir    = trailingslashit( $wpff_sp_upload_dir['basedir'] ) . 'super-preloader-for-cloudflare';
$wpff_sp_log_file   = $wpff_sp_log_dir . '/super-preloader-for-cloudflare-log.php';

// Delete options
delete_option( 'wpff_sp_worker_url' );
delete_option( 'wpff_sp_worker_logged_error' );
delete_option( 'wpff_sp_cf_api_token' );
delete_option( 'wpff_sp_cf_account_id' );
delete_option( 'wpff_sp_cf_resolved_account_id' );
delete_option( 'wpff_sp_cf_worker_script_name' );
delete_option( 'wpff_sp_cf_account_name' );
delete_option( 'wpff_sp_cf_zone_id' );
delete_option( 'wpff_sp_cf_zone_name' );
delete_option( 'wpff_sp_auto_worker_url' );
delete_option( 'wpff_sp_auto_worker_secret' );
delete_option( 'wpff_sp_auto_worker_version' );
delete_option( 'wpff_sp_worker_update_error' );
delete_option( 'wpff_sp_worker_detected_version' );
delete_option( 'wpff_sp_worker_mode' );
delete_option( 'wpff_sp_delete_worker_on_uninstall' );
delete_option( 'wpff_sp_proxy_list_url' );
delete_option( 'wpff_sp_sitemap_url' );
delete_option( 'wpff_sp_cron_interval' );
delete_option( 'wpff_sp_custom_hours' );
delete_option( 'wpff_sp_cron_start_hour' );
delete_option( 'wpff_sp_cron_start_minute' );
delete_option( 'wpff_sp_batch_size' );
delete_option( 'wpff_sp_delay_between_urls' );
delete_option( 'wpff_sp_shared_secret' );
delete_option( 'wpff_sp_preload_stats' );
delete_option( 'wpff_sp_sitemap_url_count' );
delete_option( 'wpff_sp_proxy_count' );
delete_option( 'wpff_sp_delete_data_on_uninstall' );
delete_option( 'wpff_sp_log_migrated' );
delete_option( 'wpff_sp_last_run_meta' );
delete_option( 'wpff_sp_full_proxy_pass' );
delete_option( 'wpff_sp_proxies_per_url' );
delete_option( 'wpff_sp_random_proxies' );
delete_option( 'wpff_sp_admin_bar_shortcut' );
delete_option( 'wpff_sp_excluded_keywords' );
delete_option( 'wpff_sp_excluded_urls' );

// Delete transients
delete_transient( 'wpff_sp_preload_cursor' );
delete_transient( 'wpff_sp_preload_urls' );
delete_transient( 'wpff_sp_batch_stats' );
delete_transient( 'wpff_sp_stop_flag' );
delete_transient( 'wpff_sp_worker_update_retry' );
delete_transient( 'wpff_sp_worker_status' );
delete_transient( 'wpff_sp_worker_status_error' );
delete_transient( 'wpff_sp_urls_tab_cache' );
delete_transient( 'wpff_sp_cf_coverage_24h' );
delete_transient( 'wpff_sp_cf_coverage_7d' );
delete_transient( 'wpff_sp_cf_coverage_error' );

// Delete log file
if ( file_exists( $wpff_sp_log_file ) ) {
	wp_delete_file( $wpff_sp_log_file );
}

// Delete log directory if empty using WP_Filesystem
if ( is_dir( $wpff_sp_log_dir ) && count( glob( "$wpff_sp_log_dir/*" ) ) === 0 ) {
	if ( ! function_exists( 'WP_Filesystem' ) ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
	}

	global $wp_filesystem;
	WP_Filesystem();

	if ( $wp_filesystem && $wp_filesystem->is_dir( $wpff_sp_log_dir ) ) {
		$wp_filesystem->rmdir( $wpff_sp_log_dir );
	}
}
