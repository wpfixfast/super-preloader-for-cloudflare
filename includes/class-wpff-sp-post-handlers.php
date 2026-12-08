<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit();
}

class WPFF_SP_Post_Handlers {

	/**
	 * Handle the settings form POST request.
	 * Saves all plugin options and reschedules the cron event.
	 */
	public static function handle_settings() {
		if (
		isset( $_SERVER['REQUEST_METHOD'] ) &&
		'POST' === $_SERVER['REQUEST_METHOD'] &&
		isset( $_POST['wpff_sp_settings'] ) &&
		check_admin_referer( 'wpff_sp_save_settings' )
		) {
			if ( isset( $_POST['worker_url'] ) ) {
				update_option(
					'wpff_sp_worker_url',
					esc_url_raw( wp_unslash( $_POST['worker_url'] ) )
				);
			}

			if ( isset( $_POST['worker_mode'] ) ) {
				$wpff_sp_worker_mode = sanitize_text_field( wp_unslash( $_POST['worker_mode'] ) );

				if ( in_array( $wpff_sp_worker_mode, array( 'manual', 'auto' ), true ) ) {
					update_option( 'wpff_sp_worker_mode', $wpff_sp_worker_mode );
				}
			}

			if ( isset( $_POST['cf_api_token'] ) ) {
				update_option(
					'wpff_sp_cf_api_token',
					sanitize_text_field( wp_unslash( $_POST['cf_api_token'] ) )
				);
			}

			if ( isset( $_POST['cf_account_id'] ) ) {
				update_option(
					'wpff_sp_cf_account_id',
					sanitize_text_field( wp_unslash( $_POST['cf_account_id'] ) )
				);
			}

			if ( isset( $_POST['cf_zone_id'] ) ) {
				update_option(
					'wpff_sp_cf_zone_id',
					sanitize_text_field( wp_unslash( $_POST['cf_zone_id'] ) )
				);
			}

			if ( isset( $_POST['proxy_list_url'] ) ) {
				$wpff_sp_proxy_list_url = esc_url_raw( wp_unslash( $_POST['proxy_list_url'] ) );
				update_option( 'wpff_sp_proxy_list_url', $wpff_sp_proxy_list_url );
				WPFF_SP_Preloader::refresh_proxy_count( $wpff_sp_proxy_list_url );
			}

			if ( isset( $_POST['sitemap_url'] ) ) {
				update_option(
					'wpff_sp_sitemap_url',
					esc_url_raw( wp_unslash( $_POST['sitemap_url'] ) )
				);
			}

			if ( isset( $_POST['cron_interval'] ) ) {
				$interval = sanitize_text_field( wp_unslash( $_POST['cron_interval'] ) );
				update_option( 'wpff_sp_cron_interval', $interval );

				if ( 'wpff_sp_custom_interval' === $interval && isset( $_POST['custom_hours'] ) ) {
					$hours = floatval( $_POST['custom_hours'] );
					$hours = max( 0.25, min( 720, $hours ) ); // Min 15 minutes, max 30 days
					update_option( 'wpff_sp_custom_hours', $hours );
				}
			}

			if ( isset( $_POST['cron_start_hour'] ) ) {
				update_option(
					'wpff_sp_cron_start_hour',
					sanitize_text_field( wp_unslash( $_POST['cron_start_hour'] ) )
				);
			}

			if ( isset( $_POST['cron_start_minute'] ) ) {
				update_option(
					'wpff_sp_cron_start_minute',
					sanitize_text_field( wp_unslash( $_POST['cron_start_minute'] ) )
				);
			}

			if ( isset( $_POST['batch_size'] ) ) {
				update_option( 'wpff_sp_batch_size', absint( $_POST['batch_size'] ) );
			}

			if ( isset( $_POST['delay_between_urls'] ) ) {
				update_option( 'wpff_sp_delay_between_urls', absint( $_POST['delay_between_urls'] ) );
			}

			if ( isset( $_POST['shared_secret'] ) ) {
				update_option(
					'wpff_sp_shared_secret',
					sanitize_text_field( wp_unslash( $_POST['shared_secret'] ) )
				);
			}

			if ( isset( $_POST['wpff_sp_delete_data_on_uninstall'] ) ) {
				update_option( 'wpff_sp_delete_data_on_uninstall', '1' );
			} else {
				delete_option( 'wpff_sp_delete_data_on_uninstall' );
			}

			if ( isset( $_POST['wpff_sp_admin_bar_shortcut'] ) ) {
				update_option( 'wpff_sp_admin_bar_shortcut', '1' );
			} else {
				delete_option( 'wpff_sp_admin_bar_shortcut' );
			}

			// Handle the Full Proxy Pass mode toggle (which clears stats when changed)
			$wpff_sp_previous_mode = get_option( 'wpff_sp_full_proxy_pass', '' );
			$wpff_sp_new_mode      = isset( $_POST['wpff_sp_full_proxy_pass'] ) ? '1' : '';

			if ( $wpff_sp_previous_mode !== $wpff_sp_new_mode ) {
				delete_option( 'wpff_sp_preload_stats' );
				delete_option( 'wpff_sp_last_run_meta' );
				delete_transient( 'wpff_sp_preload_urls' );
			}

			if ( '1' === $wpff_sp_new_mode ) {
				update_option( 'wpff_sp_full_proxy_pass', '1' );
			} else {
				delete_option( 'wpff_sp_full_proxy_pass' );
			}

			// Proxies per URL (Full Proxy Pass). Empty, 0, negative or non-numeric
			// means "all proxies", stored as a missing option. (Not absint(): it
			// would turn -3 into 3.) A value above the proxy count is kept as-is
			// and capped when the queue is built, so it stays valid if the proxy
			// list changes later.
			if ( isset( $_POST['wpff_sp_proxies_per_url'] ) ) {
				$wpff_sp_proxies_per_url = max( 0, intval( sanitize_text_field( wp_unslash( $_POST['wpff_sp_proxies_per_url'] ) ) ) );

				if ( $wpff_sp_proxies_per_url > 0 ) {
					update_option( 'wpff_sp_proxies_per_url', $wpff_sp_proxies_per_url );
				} else {
					delete_option( 'wpff_sp_proxies_per_url' );
				}
			}

			// Random Proxy Selection defaults to on, so "off" must be stored as
			// '0' — deleting the option would make it fall back to on again.
			update_option( 'wpff_sp_random_proxies', isset( $_POST['wpff_sp_random_proxies'] ) ? '1' : '0' );

			WPFF_SP_Helpers::log( __( 'Settings updated.', 'super-preloader-for-cloudflare' ) );

			WPFF_SP_Cron::update_schedule();

			// The Worker URL/secret in effect may have just changed (manual
			// fields edited, or the mode switched) — force the status card
			// to re-check instead of showing a stale cached result.
			WPFF_SP_Preloader::clear_worker_status_cache();

			// The API Token/Zone ID in effect may have just changed — don't
			// keep showing a Cache Coverage result computed with the old one.
			WPFF_SP_Cloudflare_Analytics::clear_cache();

			/**
			 * Fires after all plugin settings have been saved.
			 * Useful for clearing external caches or syncing config to other services.
			 */
			do_action( 'wpff_sp_settings_saved' );

			echo '<div class="updated"><p>' . esc_html( __( 'Settings saved.', 'super-preloader-for-cloudflare' ) ) . '</p></div>';
		}
	}

	/**
	 * Handle the reset stats form POST request.
	 * Deletes preload stats and clears the log file.
	 */
	public static function handle_reset() {
		if (
		isset( $_SERVER['REQUEST_METHOD'] ) &&
		'POST' === $_SERVER['REQUEST_METHOD'] &&
		isset( $_POST['wpff_sp_reset_state'] ) &&
		check_admin_referer( 'wpff_sp_reset_state' )
		) {
			delete_option( 'wpff_sp_preload_stats' );
			delete_option( 'wpff_sp_last_run_meta' );

			if ( file_exists( WPFF_SP_LOG_FILE ) ) {
				wp_delete_file( WPFF_SP_LOG_FILE );
			}

			WPFF_SP_Helpers::log( __( 'Reset Stats: Stats and logs cleared.', 'super-preloader-for-cloudflare' ) );

			/**
			 * Fires after plugin stats and logs have been reset.
			 * Useful for cleaning up related data in other plugins or services.
			 */
			do_action( 'wpff_sp_stats_reset' );

			echo '<div class="notice notice-warning"><p>' . esc_html( __( 'Stats and logs cleared.', 'super-preloader-for-cloudflare' ) ) . '</p></div>';
		}
	}

	/**
	 * Handle the stop preloader form POST request.
	 * Sets a transient flag that tells the preloader to stop after the current batch.
	 */
	public static function handle_stop() {
		if (
		isset( $_SERVER['REQUEST_METHOD'] ) &&
		'POST' === $_SERVER['REQUEST_METHOD'] &&
		isset( $_POST['wpff_sp_stop_preloader'] ) &&
		check_admin_referer( 'wpff_sp_stop_preloader' )
		) {
			// Set a stop flag to stop the preloader if it's running
			set_transient( 'wpff_sp_stop_flag', true, 5 * MINUTE_IN_SECONDS );
			// Clear the cursor so the overlapping run protection is reset
			delete_transient( 'wpff_sp_preload_cursor' );
			// Clear the queue too, so the next Start builds a fresh one with the
			// current settings (proxies per URL, mode, sitemap) instead of
			// replaying the stopped run's queue from the top.
			delete_transient( 'wpff_sp_preload_urls' );
			echo '<div class="notice notice-warning"><p>' . esc_html( __( 'Stop signal sent. Preloader will stop after the current batch.', 'super-preloader-for-cloudflare' ) ) . '</p></div>';
		}
	}

	/**
	 * Handle the URL exclusion keywords form POST request.
	 * Saves the textarea's lines as the wpff_sp_excluded_keywords option.
	 */
	public static function handle_url_exclusions() {
		if (
		isset( $_SERVER['REQUEST_METHOD'] ) &&
		'POST' === $_SERVER['REQUEST_METHOD'] &&
		isset( $_POST['wpff_sp_url_exclusions'] ) &&
		check_admin_referer( 'wpff_sp_save_url_exclusions' )
		) {
			$raw      = isset( $_POST['excluded_keywords'] ) ? sanitize_textarea_field( wp_unslash( $_POST['excluded_keywords'] ) ) : '';
			$keywords = array_values( array_filter( array_map( 'trim', preg_split( '/\r?\n/', $raw ) ) ) );

			update_option( 'wpff_sp_excluded_keywords', $keywords );

			WPFF_SP_Helpers::log( __( 'URL exclusion keywords updated.', 'super-preloader-for-cloudflare' ) );

			echo '<div class="updated"><p>' . esc_html( __( 'Exclusions saved.', 'super-preloader-for-cloudflare' ) ) . '</p></div>';
		}
	}
}
