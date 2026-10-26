<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit();
}

/**
 * Keeps deployed Workers in step with the bundled data/worker-script.js.
 *
 * Auto-deployed Workers are redeployed silently (same script name, same
 * secret, so the Worker URL and settings never change) whenever the stored
 * version is behind WPFF_SP_WORKER_VERSION. Manually deployed Workers can't
 * be touched, so their version is read from the x-wpff-worker-version
 * header during the regular Worker Status check instead, and an admin
 * notice asks the user to paste the new script.
 */
class WPFF_SP_Worker_Updater {

	/**
	 * Option holding the Worker script version last deployed automatically.
	 * Missing on installs that deployed before versioning existed (1.2.0–1.3.1),
	 * which therefore count as version 1.
	 */
	const DEPLOYED_VERSION_OPTION = 'wpff_sp_auto_worker_version';

	/**
	 * Option holding the error message of the last failed silent redeploy.
	 */
	const ERROR_OPTION = 'wpff_sp_worker_update_error';

	/**
	 * Option holding the version the configured Worker reported in its last
	 * live status check. Cleared together with the Worker status cache.
	 */
	const DETECTED_VERSION_OPTION = 'wpff_sp_worker_detected_version';

	/**
	 * Set before every redeploy attempt: doubles as a lock against concurrent
	 * attempts and as the back-off after a failure, so a revoked token doesn't
	 * hit the Cloudflare API on every page load.
	 */
	const RETRY_TRANSIENT = 'wpff_sp_worker_update_retry';

	/**
	 * Manual-setup Worker script shared publicly.
	 */
	const GIST_URL = 'https://gist.github.com/wpfixfast/1d8dc70931f9db5cbda4735227dbe065';

	/**
	 * Get the Worker script version last deployed automatically.
	 *
	 * @return int
	 */
	public static function get_deployed_version() {
		return (int) get_option( self::DEPLOYED_VERSION_OPTION, 1 );
	}

	/**
	 * Run the redeploy check on regular admin page loads. Skipped during AJAX
	 * so the settings page's polling requests stay fast.
	 */
	public static function on_admin_init() {
		if ( ! wp_doing_ajax() ) {
			self::maybe_redeploy();
		}
	}

	/**
	 * Redeploy the auto-deployed Worker if it's running an older script than
	 * the one bundled with this plugin version. Hooked to admin_init and
	 * called at the start of every fresh preload run, so cron-only sites
	 * nobody logs into are updated too.
	 */
	public static function maybe_redeploy() {
		if ( 'auto' !== get_option( 'wpff_sp_worker_mode', 'manual' ) ) {
			return;
		}

		if ( self::get_deployed_version() >= WPFF_SP_WORKER_VERSION ) {
			return;
		}

		$token       = get_option( 'wpff_sp_cf_api_token' );
		$account_id  = get_option( 'wpff_sp_cf_resolved_account_id' );
		$script_name = get_option( 'wpff_sp_cf_worker_script_name' );
		$secret      = get_option( 'wpff_sp_auto_worker_secret' );

		// Not connected — nothing deployed to update.
		if ( ! $token || ! $account_id || ! $script_name || ! $secret ) {
			return;
		}

		if ( get_transient( self::RETRY_TRANSIENT ) ) {
			return;
		}

		set_transient( self::RETRY_TRANSIENT, 1, DAY_IN_SECONDS );

		$error      = '';
		$worker_url = WPFF_SP_Cloudflare_Client::deploy_worker( $token, $account_id, $script_name, $secret, $error );

		if ( false === $worker_url ) {
			update_option( self::ERROR_OPTION, $error, false );

			WPFF_SP_Helpers::log(
				sprintf(
					/* translators: %s is the error message. */
					__( 'Failed to update the Worker script automatically: %s', 'super-preloader-for-cloudflare' ),
					$error
				)
			);
			return;
		}

		update_option( 'wpff_sp_auto_worker_url', esc_url_raw( $worker_url ) );
		self::record_deploy();
		WPFF_SP_Preloader::clear_worker_status_cache();

		WPFF_SP_Helpers::log(
			sprintf(
				/* translators: %d is the Worker script version. */
				__( 'Worker script updated automatically to version %d.', 'super-preloader-for-cloudflare' ),
				WPFF_SP_WORKER_VERSION
			)
		);
	}

	/**
	 * Mark the bundled Worker script version as deployed. Called after any
	 * successful automatic deploy, whether silent or via Connect & Deploy.
	 */
	public static function record_deploy() {
		update_option( self::DEPLOYED_VERSION_OPTION, WPFF_SP_WORKER_VERSION );
		delete_option( self::ERROR_OPTION );
		delete_transient( self::RETRY_TRANSIENT );
	}

	/**
	 * Forget all auto-deploy version state. Called on Disconnect.
	 */
	public static function clear() {
		delete_option( self::DEPLOYED_VERSION_OPTION );
		delete_option( self::ERROR_OPTION );
		delete_transient( self::RETRY_TRANSIENT );
	}

	/**
	 * Store the version a Worker reported in a successful live status check.
	 * Workers older than version 2 don't send the header at all.
	 *
	 * @param string $header_value Raw x-wpff-worker-version header value.
	 */
	public static function set_detected_version( $header_value ) {
		$version = absint( $header_value );

		update_option( self::DETECTED_VERSION_OPTION, $version ? $version : 1, false );
	}

	/**
	 * Get the version the configured Worker reported in its last successful
	 * live status check.
	 *
	 * @return int Version number, or 0 if not checked since the last reset.
	 */
	public static function get_detected_version() {
		return (int) get_option( self::DETECTED_VERSION_OPTION, 0 );
	}

	/**
	 * Forget the detected Worker version (e.g. the configured Worker changed).
	 */
	public static function clear_detected_version() {
		delete_option( self::DETECTED_VERSION_OPTION );
	}

	/**
	 * Show an admin notice when the Worker in use is outdated and the plugin
	 * couldn't (auto) or can't (manual) update it. Limited to the Dashboard,
	 * Plugins screen and this plugin's settings page.
	 */
	public static function render_admin_notice() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$screen = get_current_screen();
		if ( ! $screen || ! in_array( $screen->id, array( 'dashboard', 'plugins', 'settings_page_super-preloader-for-cloudflare' ), true ) ) {
			return;
		}

		$settings_url = admin_url( 'options-general.php?page=super-preloader-for-cloudflare' );

		if ( 'auto' === get_option( 'wpff_sp_worker_mode', 'manual' ) ) {
			$error = get_option( self::ERROR_OPTION );

			if ( ! $error || self::get_deployed_version() >= WPFF_SP_WORKER_VERSION ) {
				return;
			}

			printf(
				'<div class="notice notice-error"><p><strong>%1$s</strong> %2$s</p><p>%3$s</p></div>',
				esc_html__( 'Super Preloader for Cloudflare:', 'super-preloader-for-cloudflare' ),
				sprintf(
					/* translators: %s is the error message returned by Cloudflare. */
					esc_html__( 'Your Cloudflare Worker could not be updated automatically (%s). Until it is updated, preloading may report pages as cached when they are not.', 'super-preloader-for-cloudflare' ),
					esc_html( $error )
				),
				sprintf(
					/* translators: %1$s and %2$s wrap a link to the plugin's settings page. */
					esc_html__( 'Go to %1$sSettings → Super Preloader%2$s, click Disconnect, then Connect & Deploy to update it.', 'super-preloader-for-cloudflare' ),
					'<a href="' . esc_url( $settings_url ) . '">',
					'</a>'
				)
			);
			return;
		}

		$detected = self::get_detected_version();

		if ( ! $detected || $detected >= WPFF_SP_WORKER_VERSION ) {
			return;
		}

		printf(
			'<div class="notice notice-warning"><p><strong>%1$s</strong> %2$s</p><p>%3$s</p></div>',
			esc_html__( 'Super Preloader for Cloudflare:', 'super-preloader-for-cloudflare' ),
			esc_html__( 'Your Cloudflare Worker script is outdated. Until it is updated, preloading may report pages as cached when they are not.', 'super-preloader-for-cloudflare' ),
			sprintf(
				/* translators: %1$s and %2$s wrap a link to the latest Worker script. */
				esc_html__( 'Copy the %1$slatest Worker script%2$s, replace your Worker\'s code with it in the Cloudflare dashboard, and set your existing Shared Secret in it.', 'super-preloader-for-cloudflare' ),
				'<a href="' . esc_url( self::GIST_URL ) . '" target="_blank" rel="noopener">',
				'</a>'
			)
		);
	}
}
