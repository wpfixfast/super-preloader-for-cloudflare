<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit();
}

class WPFF_SP_Preloader {

	const WORKER_STATUS_TRANSIENT    = 'wpff_sp_worker_status';
	const WORKER_ERROR_TRANSIENT     = 'wpff_sp_worker_status_error';
	const WORKER_LOGGED_ERROR_OPTION = 'wpff_sp_worker_logged_error';

	/**
	 * Resolve the currently active Worker URL and shared secret pair, based
	 * on the Manual/Auto mode switch. Manual and auto-deployed Workers are
	 * tracked as separate option pairs (see [[project-cloudflare-worker-auto-deploy]])
	 * so switching modes or disconnecting an auto-deployed Worker never
	 * touches a manually configured one. Manual is the default and
	 * unmodified read path.
	 *
	 * @return array{0: string, 1: string} [ $worker_url, $shared_secret ]
	 */
	private static function get_configured_worker() {
		if ( 'auto' === get_option( 'wpff_sp_worker_mode', 'manual' ) ) {
			return array(
				get_option( 'wpff_sp_auto_worker_url' ),
				sanitize_text_field( get_option( 'wpff_sp_auto_worker_secret', '' ) ),
			);
		}

		return array(
			get_option( 'wpff_sp_worker_url' ),
			sanitize_text_field( get_option( 'wpff_sp_shared_secret', '' ) ),
		);
	}

	/**
	 * Read the last known Worker status without making a live request —
	 * safe to call during page render. Returns null if it has never been
	 * checked yet, or the cache has expired/been invalidated.
	 *
	 * @return string|null 'working' | 'not_deployed' | 'not_responding' | null
	 */
	public static function get_cached_worker_status() {
		$status = get_transient( self::WORKER_STATUS_TRANSIENT );

		return false !== $status ? $status : null;
	}

	/**
	 * Read why the last live Worker check failed, without making a request.
	 * Only set while the cached status is 'not_responding'.
	 *
	 * @return array{short: string, full: string}|null
	 */
	public static function get_cached_worker_error() {
		$error = get_transient( self::WORKER_ERROR_TRANSIENT );

		return is_array( $error ) ? $error : null;
	}

	/**
	 * Get the Worker's status, using the cached value unless $force is true
	 * or nothing is cached yet. A live check sends a real signed request to
	 * the configured Worker (the same request shape a normal preload uses)
	 * and caches the result briefly so repeated calls (e.g. the sidebar
	 * status card polling on every page load) don't hammer the Worker.
	 *
	 * A failed live check also caches the reason (see describe_worker_failure())
	 * for the sidebar card. With $log_failure, the full reason is written to
	 * the log too — once per distinct reason, so an admin browsing the
	 * settings page doesn't add the same line every minute. The first
	 * successful check after a logged failure logs the recovery.
	 *
	 * @param bool $force       Bypass the cache and check live.
	 * @param bool $log_failure Log the full reason if a live check fails.
	 * @return string 'working' | 'not_deployed' | 'not_responding'
	 */
	public static function get_worker_status( $force = false, $log_failure = false ) {
		if ( ! $force ) {
			$cached = self::get_cached_worker_status();

			if ( null !== $cached ) {
				return $cached;
			}
		}

		list( $worker, $shared_secret ) = self::get_configured_worker();

		$error = null;

		if ( empty( $worker ) ) {
			$status = 'not_deployed';
		} else {
			$test_target = home_url( '/' );
			$token       = WPFF_SP_Helpers::generate_token( $test_target, $shared_secret );
			$test_url    = $worker . '?url=' . rawurlencode( $test_target ) . '&token=' . $token;

			$response = wp_remote_get(
				$test_url,
				array(
					'timeout'    => 10,
					'user-agent' => WPFF_SP_USER_AGENT,
				)
			);

			$status = ( ! is_wp_error( $response ) && 200 === wp_remote_retrieve_response_code( $response ) )
				? 'working'
				: 'not_responding';

			if ( 'working' === $status ) {
				WPFF_SP_Worker_Updater::set_detected_version( wp_remote_retrieve_header( $response, 'x-wpff-worker-version' ) );
			} else {
				$error = self::describe_worker_failure( $response );
			}
		}

		set_transient( self::WORKER_STATUS_TRANSIENT, $status, MINUTE_IN_SECONDS );

		if ( null === $error ) {
			delete_transient( self::WORKER_ERROR_TRANSIENT );

			// Close the loop on a failure that made it into the log, so the
			// log never leaves an error looking current after it's resolved.
			if ( 'working' === $status && get_option( self::WORKER_LOGGED_ERROR_OPTION ) ) {
				WPFF_SP_Helpers::log( esc_html__( 'Worker is responding again.', 'super-preloader-for-cloudflare' ) );
			}

			delete_option( self::WORKER_LOGGED_ERROR_OPTION );
		} else {
			set_transient( self::WORKER_ERROR_TRANSIENT, $error, MINUTE_IN_SECONDS );

			if ( $log_failure && get_option( self::WORKER_LOGGED_ERROR_OPTION ) !== $error['full'] ) {
				// translators: %s is the technical reason the Worker check failed (HTTP code and response, or connection error).
				WPFF_SP_Helpers::log( sprintf( esc_html__( 'Worker status check failed: %s', 'super-preloader-for-cloudflare' ), $error['full'] ) );
				update_option( self::WORKER_LOGGED_ERROR_OPTION, $error['full'], false );
			}
		}

		return $status;
	}

	/**
	 * Turn a failed Worker check response into a short, plain-language reason
	 * for the sidebar card and a full technical one for the log.
	 *
	 * @param array|WP_Error $response The wp_remote_get() result.
	 * @return array{short: string, full: string}
	 */
	private static function describe_worker_failure( $response ) {
		if ( is_wp_error( $response ) ) {
			$message = $response->get_error_message();

			if ( preg_match( '/cURL error 6:|resolve host/i', $message ) ) {
				$short = __( "The Worker's address could not be found.", 'super-preloader-for-cloudflare' );
			} elseif ( preg_match( '/cURL error 28:|timed out/i', $message ) ) {
				$short = __( 'The Worker took longer than 10 seconds to reply.', 'super-preloader-for-cloudflare' );
			} elseif ( preg_match( '/cURL error (35|60):|SSL/i', $message ) ) {
				$short = __( 'A secure connection to the Worker failed.', 'super-preloader-for-cloudflare' );
			} elseif ( preg_match( '/cURL error 7:|connect/i', $message ) ) {
				$short = __( 'Your server could not connect to the Worker.', 'super-preloader-for-cloudflare' );
			} else {
				$short = __( 'The request to the Worker failed.', 'super-preloader-for-cloudflare' );
			}

			return array(
				'short' => $short,
				'full'  => $message,
			);
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( wp_remote_retrieve_body( $response ) ) ) );

		if ( mb_strlen( $body ) > 300 ) {
			$body = mb_substr( $body, 0, 300 ) . '…';
		}

		// Cloudflare's own error responses carry a 4-digit code, e.g. "error code: 1101".
		$cf_code = preg_match( '/error\s*(?:code)?:?\s*(1\d{3})\b/i', $body, $matches ) ? (int) $matches[1] : 0;

		if ( 1101 === $cf_code ) {
			$short = __( 'The Worker crashed while fetching your site (Cloudflare error 1101).', 'super-preloader-for-cloudflare' );
		} elseif ( 1027 === $cf_code ) {
			$short = __( 'Daily Worker request limit reached (Cloudflare error 1027).', 'super-preloader-for-cloudflare' );
		} elseif ( $cf_code ) {
			// translators: %d is the Cloudflare error code, e.g. 1042.
			$short = sprintf( __( 'Cloudflare returned error %d.', 'super-preloader-for-cloudflare' ), $cf_code );
		} elseif ( 401 === $code ) {
			$short = __( "The Worker's secret doesn't match this site (HTTP 401).", 'super-preloader-for-cloudflare' );
		} elseif ( 404 === $code ) {
			$short = __( 'The Worker URL was not found (HTTP 404).', 'super-preloader-for-cloudflare' );
		} else {
			// translators: %d is the HTTP status code the Worker returned.
			$short = sprintf( __( 'The Worker returned HTTP %d.', 'super-preloader-for-cloudflare' ), $code );
		}

		return array(
			'short' => $short,
			'full'  => '' !== $body ? sprintf( 'HTTP %d: %s', $code, $body ) : sprintf( 'HTTP %d', $code ),
		);
	}

	/**
	 * Invalidate the cached Worker status so the next check runs live
	 * instead of returning a stale result. Called whenever something that
	 * could change which Worker is in effect happens: settings saved, a
	 * Worker deployed, or a Worker disconnected.
	 */
	public static function clear_worker_status_cache() {
		delete_transient( self::WORKER_STATUS_TRANSIENT );
		delete_transient( self::WORKER_ERROR_TRANSIENT );
		WPFF_SP_Worker_Updater::clear_detected_version();
	}

	/**
	 * Get the number of items remaining in the current preload run.
	 * Derived from the existing cursor and queue transients — no separate
	 * counter is maintained.
	 *
	 * @return int|null Remaining item count, or null if no run is in progress.
	 */
	public static function get_remaining_count() {
		$cursor = get_transient( 'wpff_sp_preload_cursor' );
		$queue  = get_transient( 'wpff_sp_preload_urls' );

		if ( ! is_array( $cursor ) || ! is_array( $queue ) ) {
			return null;
		}

		return max( 0, count( $queue ) - (int) $cursor['index'] );
	}

	/**
	 * Check if the preloader has been asked to stop.
	 * Clears all related transients and logs if a stop flag is found.
	 *
	 * @return bool True if the preloader should stop, false otherwise.
	 */
	public static function should_stop() {
		if ( get_transient( 'wpff_sp_stop_flag' ) ) {
			delete_transient( 'wpff_sp_stop_flag' );
			delete_transient( 'wpff_sp_batch_stats' );
			delete_transient( 'wpff_sp_preload_cursor' );
			// Also cleared in handle_stop(); repeated here in case the first
			// batch saved the queue after the Stop button cleared it.
			delete_transient( 'wpff_sp_preload_urls' );
			WPFF_SP_Helpers::log( __( 'Preloader stopped by user.', 'super-preloader-for-cloudflare' ) );
			return true;
		}
		return false;
	}

	/**
	 * Parse a raw proxy list string into a clean indexed array.
	 * Keeps only lines in the ip:port:username:password format, so empty
	 * lines and anything else in the response (such as an error message from
	 * the proxy provider) are never counted or used as a proxy.
	 *
	 * @param string $raw Raw proxy list body (one proxy per line).
	 * @return array Indexed array of proxy strings.
	 */
	private static function parse_proxies( $raw ) {
		return array_values(
			array_filter(
				array_map( 'trim', preg_split( '/\r?\n/', $raw ) ),
				function ( $line ) {
					return substr_count( $line, ':' ) === 3;
				}
			)
		);
	}

	/**
	 * Download and parse the proxy list. Only an HTTP 200 response counts:
	 * an error page or rate-limit response from the provider is a failure,
	 * not a list.
	 *
	 * @param string $proxy_url Proxy list URL.
	 * @return array|WP_Error Indexed array of valid proxy strings, or WP_Error.
	 */
	private static function fetch_proxies( $proxy_url ) {
		$response = wp_remote_get( $proxy_url );

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );

		if ( 200 !== $code ) {
			return new WP_Error(
				'wpff_sp_proxy_list_http',
				// translators: %d is the HTTP status code returned by the proxy list URL.
				sprintf( __( 'HTTP %d', 'super-preloader-for-cloudflare' ), $code )
			);
		}

		return self::parse_proxies( wp_remote_retrieve_body( $response ) );
	}

	/**
	 * Fetch a proxy list URL, count the proxies in it, and store the result
	 * in the wpff_sp_proxy_count option so the dashboard can display it
	 * without re-fetching the list on every page load.
	 *
	 * @param string $proxy_url Proxy list URL. Empty clears the count.
	 * @return int Number of proxies found.
	 */
	public static function refresh_proxy_count( $proxy_url ) {
		$count = 0;

		if ( ! empty( $proxy_url ) ) {
			$proxies = self::fetch_proxies( $proxy_url );

			if ( ! is_wp_error( $proxies ) ) {
				$count = count( $proxies );
			}
		}

		update_option( 'wpff_sp_proxy_count', $count, false );

		return $count;
	}

	/**
	 * Build the preload queue depending on the active mode.
	 *
	 * Normal mode: returns a flat array of URLs. A random proxy is picked
	 * inside the loop for each URL.
	 *
	 * Full Proxy Pass mode: returns an expanded array of url+proxy pair arrays
	 * so that every URL is sent through every proxy, or through the number of
	 * proxies set in "Proxies per URL". When that limit is below the proxy
	 * count, each URL gets either its own random set of proxies (Random Proxy
	 * Selection, the default) or the first N proxies in the list. The main
	 * loop does not need to know which mode is active — it just processes
	 * the queue.
	 *
	 * @param array $urls    Flat array of URLs from the sitemap.
	 * @param array $proxies Indexed array of valid proxy strings (ip:port:user:pass), from parse_proxies().
	 * @param bool  $full_proxy_pass Whether Full Proxy Pass mode is enabled.
	 * @return array Queue of items to process.
	 */
	private static function build_queue( $urls, $proxies, $full_proxy_pass ) {
		if ( ! $full_proxy_pass || empty( $proxies ) ) {
			return $urls;
		}

		$per_url    = self::get_proxies_per_url( $proxies );
		$use_random = $per_url < count( $proxies ) && '1' === get_option( 'wpff_sp_random_proxies', '1' );

		$total     = count( $proxies );
		$positions = array_keys( $proxies );

		$queue = array();
		foreach ( $urls as $url ) {
			// Pick list positions rather than proxy strings, so the log can say
			// which proxy was used ("proxy 3 of 10") without showing credentials.
			if ( $use_random ) {
				$url_positions = $positions;
				shuffle( $url_positions );
				$url_positions = array_slice( $url_positions, 0, $per_url );
			} else {
				$url_positions = array_slice( $positions, 0, $per_url );
			}

			foreach ( $url_positions as $position ) {
				[$ip, $port, $user, $pass] = explode( ':', $proxies[ $position ] );
				$queue[]                   = array(
					'url'   => $url,
					'proxy' => "$ip:$port",
					'auth'  => "$user:$pass",
					'num'   => $position + 1,
					'total' => $total,
				);
			}
		}

		return $queue;
	}

	/**
	 * Number of proxies each URL is sent through in Full Proxy Pass mode:
	 * the "Proxies per URL" setting, capped at the number of proxies.
	 * An empty setting means all proxies.
	 *
	 * @param array $proxies Indexed array of valid proxy strings (from parse_proxies()).
	 * @return int Proxies per URL.
	 */
	private static function get_proxies_per_url( $proxies ) {
		$available = count( $proxies );
		$limit     = absint( get_option( 'wpff_sp_proxies_per_url', 0 ) );

		return ( $limit > 0 ) ? min( $limit, $available ) : $available;
	}

	/**
	 * Format a duration in seconds into a human-readable string.
	 *
	 * @param int $seconds Total seconds elapsed.
	 * @return string e.g. "4 minutes 32 seconds" or "45 seconds".
	 */
	private static function format_duration( $seconds ) {
		$minutes = (int) round( $seconds / 60 );

		if ( 1 === $minutes ) {
			/* translators: %d: Number of minutes */
			$format = __( '%d minute', 'super-preloader-for-cloudflare' );
		} else {
			/* translators: %d: Number of minutes */
			$format = __( '%d minutes', 'super-preloader-for-cloudflare' );
		}

		return sprintf( $format, $minutes );
	}

	/**
	 * Run the preloader. Processes one batch of URLs per call.
	 * Subsequent batches are scheduled as new single cron events.
	 * Called by both the manual AJAX trigger and the scheduled cron hook.
	 */
	public static function run( $is_continuation = false ) {
		if ( ! $is_continuation && get_transient( 'wpff_sp_preload_cursor' ) ) {
			WPFF_SP_Helpers::log( __( 'Preloader already running, skipping this cron event.', 'super-preloader-for-cloudflare' ) );
			return;
		}

		if ( self::should_stop() ) {
			return;
		}

		list( $worker, $shared_secret ) = self::get_configured_worker();

		$proxy_url = get_option( 'wpff_sp_proxy_list_url' );
		$sitemap   = get_option( 'wpff_sp_sitemap_url' );

		if ( empty( $worker ) || empty( $sitemap ) ) {
			WPFF_SP_Helpers::log( esc_html__( 'Missing required settings: worker or sitemap.', 'super-preloader-for-cloudflare' ) );
			return;
		}

		// Update an outdated auto-deployed Worker before testing it — covers
		// cron-only sites where nobody opens wp-admin to trigger admin_init.
		if ( ! get_transient( 'wpff_sp_preload_cursor' ) ) {
			WPFF_SP_Worker_Updater::maybe_redeploy();
		}

		// Test the Worker itself directly (no proxy involved — same request
		// the sidebar's Worker Status card uses) once at the start of a fresh
		// run, not on every batch continuation within it. This is a live
		// check, not the cache, so it reflects reality right now rather than
		// whatever a browser last saw. Deliberately does not use the per-URL
		// proxied requests for this: those go through rotating proxies, so a
		// failure there could just as easily mean one dead proxy as a broken
		// Worker — this check isolates the Worker's own reachability.
		if ( ! get_transient( 'wpff_sp_preload_cursor' ) && 'working' !== self::get_worker_status( true ) ) {
			$error = self::get_cached_worker_error();

			if ( $error ) {
				// translators: %s is the technical reason the Worker check failed (HTTP code and response, or connection error).
				WPFF_SP_Helpers::log( sprintf( esc_html__( 'Preloader stopped: the Worker is not accessible (%s).', 'super-preloader-for-cloudflare' ), $error['full'] ) );
				// Mark it logged so the next successful check logs the recovery.
				update_option( self::WORKER_LOGGED_ERROR_OPTION, $error['full'], false );
			} else {
				WPFF_SP_Helpers::log( esc_html__( 'Preloader stopped: the Worker is not accessible.', 'super-preloader-for-cloudflare' ) );
			}
			return;
		}

		$full_proxy_pass = (bool) get_option( 'wpff_sp_full_proxy_pass', false );
		$proxies         = array();

		if ( ! empty( $proxy_url ) ) {
			$proxy_list = self::fetch_proxies( $proxy_url );

			if ( is_wp_error( $proxy_list ) ) {
				// translators: %s is the error message from the proxy list request.
				WPFF_SP_Helpers::log( sprintf( esc_html__( 'Failed to download proxy list: %s', 'super-preloader-for-cloudflare' ), $proxy_list->get_error_message() ) );
			} else {
				$proxies = $proxy_list;
			}
		}

		$queue = get_transient( 'wpff_sp_preload_urls' );
		if ( ! is_array( $queue ) ) {
			// Full Proxy Pass is pointless without proxies: stop with a clear
			// reason instead of silently warming nothing (or warming without
			// proxies) and reporting "0 URLs x 0 proxies".
			if ( $full_proxy_pass && empty( $proxies ) ) {
				if ( empty( $proxy_url ) ) {
					WPFF_SP_Helpers::log( esc_html__( 'Preloader stopped: Full Proxy Pass Mode needs a proxy list, but no Proxy List URL is set.', 'super-preloader-for-cloudflare' ) );
				} else {
					WPFF_SP_Helpers::log( esc_html__( 'Preloader stopped: Full Proxy Pass Mode needs proxies, but no valid proxies were found in the proxy list (expected format: ip:port:username:password).', 'super-preloader-for-cloudflare' ) );
				}
				return;
			}

			$urls = WPFF_SP_Helpers::get_sitemap_urls( $sitemap );

			if ( is_wp_error( $urls ) ) {
				WPFF_SP_Helpers::log(
					esc_html__( 'Failed to download sitemap: ', 'super-preloader-for-cloudflare' ) .
					esc_html( $urls->get_error_message() )
				);
				return;
			}

			/**
			 * Filters the list of URLs before they are queued for preloading.
			 * Allows developers to add, remove, or reorder URLs before the run starts.
			 *
			 * @param array $urls Flat array of URLs parsed from the sitemap.
			 */
			$urls = apply_filters( 'wpff_sp_preload_urls', $urls );

			shuffle( $urls );
			update_option( 'wpff_sp_sitemap_url_count', count( $urls ), false );
			update_option( 'wpff_sp_proxy_count', count( $proxies ), false );

			$queue = self::build_queue( $urls, $proxies, $full_proxy_pass );
			set_transient( 'wpff_sp_preload_urls', $queue, 24 * HOUR_IN_SECONDS );
		}

		$stats = get_transient( 'wpff_sp_batch_stats' );
		if ( ! is_array( $stats ) ) {
			$stats = array();
		}

		$cursor = get_transient( 'wpff_sp_preload_cursor' );
		if ( ! is_array( $cursor ) ) {
			$cursor = array(
				'index'      => 0,
				'started_at' => time(),
			);
			set_transient( 'wpff_sp_preload_cursor', $cursor, 24 * HOUR_IN_SECONDS );
			/**
			 * Fires when a new preload run begins (first batch only).
			 *
			 * @param int $total Total number of items in the queue.
			 */
			do_action( 'wpff_sp_preloader_started', count( $queue ) );

			WPFF_SP_Helpers::log( __( 'Preloader started.', 'super-preloader-for-cloudflare' ) );
		}

		// Batch size and URL delay
		$batch_size         = (int) get_option( 'wpff_sp_batch_size', 10 );
		$batch              = array_slice( $queue, $cursor['index'], $batch_size );
		$delay_between_urls = (int) get_option( 'wpff_sp_delay_between_urls', 1 );

		foreach ( $batch as $item ) {
			// Normalise item — in normal mode item is a plain URL string,
			// in Full Proxy Pass mode it is an array with url, proxy, auth keys
			// plus the proxy's position in the list (num of total).
			if ( is_array( $item ) ) {
				$url         = $item['url'];
				$proxy       = $item['proxy'];
				$auth        = $item['auth'];
				$proxy_num   = isset( $item['num'] ) ? (int) $item['num'] : 0;
				$proxy_total = isset( $item['total'] ) ? (int) $item['total'] : 0;
				$use_proxy   = true;
			} else {
				$url         = $item;
				$use_proxy   = false;
				$proxy       = '';
				$auth        = '';
				$proxy_num   = 0;
				$proxy_total = 0;

				// Normal mode — pick a random proxy if available
				if ( ! empty( $proxies ) ) {
					$position                  = array_rand( $proxies );
					[$ip, $port, $user, $pass] = explode( ':', $proxies[ $position ] );
					$use_proxy                 = true;
					$proxy                     = "$ip:$port";
					$auth                      = "$user:$pass";
					$proxy_num                 = $position + 1;
					$proxy_total               = count( $proxies );
				}
			}

			$token      = WPFF_SP_Helpers::generate_token( $url, $shared_secret );
			$target_url = $worker . '?url=' . urlencode( $url ) . '&token=' . $token;

			if ( $use_proxy ) {
				if ( $proxy_num > 0 && $proxy_total > 0 ) {
					// translators: %1$s is the URL being warmed, %2$s is the proxy IP and port, %3$d is the proxy's position in the proxy list, %4$d is the number of proxies in the list.
					WPFF_SP_Helpers::log( sprintf( esc_html__( 'Warming: %1$s via %2$s (proxy %3$d of %4$d)', 'super-preloader-for-cloudflare' ), $url, $proxy, $proxy_num, $proxy_total ) );
				} else {
					// Queue built before 1.3.4 (no position stored).
					// translators: %1$s is the URL being warmed, %2$s is the proxy IP and port.
					WPFF_SP_Helpers::log( sprintf( esc_html__( 'Warming: %1$s via %2$s', 'super-preloader-for-cloudflare' ), $url, $proxy ) );
				}
				$response = WPFF_SP_Http_Request::request( $target_url, $proxy, $auth );
			} else {
				// translators: %s is the URL being warmed directly from the server.
				WPFF_SP_Helpers::log( sprintf( esc_html__( 'Warming: %s directly from server', 'super-preloader-for-cloudflare' ), $url ) );
				$response = WPFF_SP_Http_Request::request( $target_url );
			}

			// translators: %s is the HTTP response body returned from the preload request.
			WPFF_SP_Helpers::log( sprintf( esc_html__( 'Response: %s', 'super-preloader-for-cloudflare' ), trim( $response['body'] ) ) );

			if ( ! empty( $response['cf_ray'] ) ) {
				$parts = explode( '-', trim( $response['cf_ray'] ) );
				if ( count( $parts ) === 2 ) {
					$edge = strtoupper( trim( $parts[1] ) );
					if ( ! empty( $edge ) ) {
						$time = current_time( 'mysql' );

						if ( $full_proxy_pass ) {
							// Full Proxy Pass — accumulate unique edges only, no per-URL stats
							if ( ! isset( $stats['_edges'] ) ) {
								$stats['_edges'] = array();
							}
							if ( ! in_array( $edge, $stats['_edges'], true ) ) {
								$stats['_edges'][] = $edge;
							}
						} else {
							// Normal mode — track per-URL stats
							if ( ! isset( $stats[ $url ] ) ) {
								$stats[ $url ] = array();
							}
							$stats[ $url ][] = "$time@$edge";
							if ( count( $stats[ $url ] ) > 5 ) {
								array_shift( $stats[ $url ] );
							}
						}

						WPFF_SP_Helpers::log( "[OK] $url | CF Edge: $edge" );
					}
				}
			}

			sleep( $delay_between_urls );
		}

		set_transient( 'wpff_sp_batch_stats', $stats, 6 * HOUR_IN_SECONDS );

		$cursor['index'] += count( $batch );
		if ( $cursor['index'] >= count( $queue ) ) {
			// Run is complete — calculate duration
			$duration_seconds = isset( $cursor['started_at'] ) ? time() - $cursor['started_at'] : null;
			$duration_string  = null !== $duration_seconds ? self::format_duration( $duration_seconds ) : __( 'Unknown', 'super-preloader-for-cloudflare' );
			$completed_at     = current_time( 'Y-m-d H:i:s' );
			$started_at       = isset( $cursor['started_at'] )
			? wp_date( 'Y-m-d H:i:s', $cursor['started_at'] )
			: $completed_at;

			// Save run metadata for both modes
			update_option(
				'wpff_sp_last_run_meta',
				array(
					'started_at'   => $started_at,
					'completed_at' => $completed_at,
					'duration'     => $duration_string,
					'mode'         => $full_proxy_pass ? 'full_proxy_pass' : 'normal',
				),
				false
			);

			if ( $full_proxy_pass ) {
				// Full Proxy Pass — store simple summary stats
				$url_count   = count( array_unique( array_column( array_filter( $queue, 'is_array' ), 'url' ) ) );
				$proxy_count = self::get_proxies_per_url( $proxies );
				$edges       = isset( $stats['_edges'] ) ? $stats['_edges'] : array();

				update_option(
					'wpff_sp_preload_stats',
					array(
						'total_urls'     => $url_count,
						'total_proxies'  => $proxy_count,
						'total_requests' => $url_count * $proxy_count,
						'edges'          => $edges,
					),
					false
				);

					WPFF_SP_Helpers::log(
						sprintf(
						/* translators: 1: URL count, 2: proxy count, 3: total requests */
							esc_html__( 'Full Proxy Pass completed. %1$d URLs x %2$d proxies = %3$d requests processed.', 'super-preloader-for-cloudflare' ),
							$url_count,
							$proxy_count,
							$url_count * $proxy_count
						)
					);
					WPFF_SP_Helpers::log(
						sprintf(
						/* translators: %s: duration string */
							esc_html__( 'Time taken: %s.', 'super-preloader-for-cloudflare' ),
							$duration_string
						)
					);
				if ( ! empty( $edges ) ) {
						WPFF_SP_Helpers::log( esc_html__( 'CF Edge locations reached:', 'super-preloader-for-cloudflare' ) );
					foreach ( $edges as $edge ) {
						WPFF_SP_Helpers::log( '  - ' . $edge );
					}
				}
			} else {
				// Normal mode — merge batch stats into persistent stats
				$previous = get_option( 'wpff_sp_preload_stats', array() );

				foreach ( $stats as $url => $new_entries ) {
					if ( '_edges' === $url ) {
						continue;
					}
					if ( ! isset( $previous[ $url ] ) ) {
						$previous[ $url ] = array();
					}

					// Append the new run as a joined string of time+edge (or just the latest if multiple)
					$last               = end( $new_entries );
					$previous[ $url ][] = $last;

					if ( count( $previous[ $url ] ) > 5 ) {
							array_shift( $previous[ $url ] );
					}
				}

				update_option( 'wpff_sp_preload_stats', $previous, false ); // Avoid autoloading large data
				WPFF_SP_Helpers::log( esc_html__( 'Preload completed.', 'super-preloader-for-cloudflare' ) );
			}

			/**
			 * Fires when a preload run has fully completed.
			 *
			 * @param array $stats The final stats saved to wpff_sp_preload_stats.
			 */
			do_action( 'wpff_sp_preloader_completed', get_option( 'wpff_sp_preload_stats', array() ) );

			delete_transient( 'wpff_sp_batch_stats' );
			delete_transient( 'wpff_sp_preload_cursor' );
			delete_transient( 'wpff_sp_preload_urls' );
		} else {
			set_transient( 'wpff_sp_preload_cursor', $cursor, 24 * HOUR_IN_SECONDS );
			wp_schedule_single_event( time() + 2, 'wpff_sp_run_preloader', array( true ) );
			// translators: %d is the index of the next scheduled preload batch.
			WPFF_SP_Helpers::log( sprintf( esc_html__( 'Scheduled next batch at index %d', 'super-preloader-for-cloudflare' ), $cursor['index'] ) );
		}
	}
}
