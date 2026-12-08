<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit();
}

$wpff_sp_worker_mode_is_auto = ( 'auto' === $wpff_sp_worker_mode );
$wpff_sp_worker_connected    = (bool) get_option( 'wpff_sp_cf_worker_script_name' );
?>

<form method="post">
	<?php wp_nonce_field( 'wpff_sp_save_settings' ); ?>
	<input type="hidden" name="wpff_sp_settings" value="1">
	<input type="hidden" name="worker_mode" id="wpff_sp_worker_mode_input" value="<?php echo esc_attr( $wpff_sp_worker_mode ); ?>">

	<table class="form-table">
	<tbody>
		<tr id="wpff-sp-cf-connect-section">
		<th>
			<label><?php echo esc_html( __( 'Deploy Worker via Cloudflare API Token?', 'super-preloader-for-cloudflare' ) ); ?></label>
		</th>
		<td>
			<div class="wpff-sp-toggle-group">
				<button type="button" class="wpff-sp-toggle-btn<?php echo $wpff_sp_worker_mode_is_auto ? ' active' : ''; ?>" id="wpff-sp-worker-mode-yes" data-value="auto">
					<?php echo esc_html( __( 'Yes', 'super-preloader-for-cloudflare' ) ); ?>
				</button>
				<button type="button" class="wpff-sp-toggle-btn<?php echo $wpff_sp_worker_mode_is_auto ? '' : ' active'; ?>" id="wpff-sp-worker-mode-no" data-value="manual">
					<?php echo esc_html( __( 'No', 'super-preloader-for-cloudflare' ) ); ?>
				</button>
			</div>
			<p class="long-description">
				<?php
				echo wp_kses_post(
					sprintf(
					// translators: %1$s is a line break.
						__(
							'"Yes" deploys the Worker automatically using a Cloudflare API Token (Recommended).%1$s"No" lets you create and paste in your own Worker URL manually.',
							'super-preloader-for-cloudflare'
						),
						'<br>'
					)
				);
				?>
			</p>
		</td>
		</tr>
	</tbody>

	<tbody id="wpff-sp-manual-panel" style="<?php echo $wpff_sp_worker_mode_is_auto ? 'display: none;' : ''; ?>">
		<tr>
		<th>
			<label><?php echo esc_html( __( 'Cloudflare Worker URL', 'super-preloader-for-cloudflare' ) ); ?></label>
		</th>
		<td>
			<input
			type="text"
			name="worker_url"
			placeholder="<?php echo esc_attr( __( 'https://your-worker-name.username.workers.dev', 'super-preloader-for-cloudflare' ) ); ?>"
			value="<?php echo esc_attr( $worker_url ); ?>"
			class="long-url-field"
			/>
		<p class="long-description">
			<?php
			printf(
			// translators: %1$s is the opening anchor tag for Download, %2$s is the closing anchor tag, %3$s is the opening anchor tag for How to Use, %4$s is the closing anchor tag.
				esc_html__(
					'%1$sDownload%2$s and deploy this Cloudflare Worker code to create your Worker URL. More details and detailed guide at our %3$sHow to Use%4$s section.',
					'super-preloader-for-cloudflare'
				),
				'<a href="https://gist.github.com/wpfixfast/1d8dc70931f9db5cbda4735227dbe065" target="_blank" rel="noopener">',
				'</a>',
				'<a href="?page=super-preloader-for-cloudflare&tab=howto">',
				'</a>'
			);
			?>
		</p>
		</td>
		</tr>

		<tr>
		<th>
			<label><?php echo esc_html( __( 'Shared Secret', 'super-preloader-for-cloudflare' ) ); ?></label>
		</th>
		<td>
			<input
			type="text"
			name="shared_secret"
			placeholder="<?php echo esc_attr( __( 'Secret key defined in CF Worker', 'super-preloader-for-cloudflare' ) ); ?>"
			value="<?php echo esc_attr( $shared_secret ); ?>"
			class="regular-text"
			/>
			<p class="long-description">
			<?php echo esc_html( __( 'A secret key used to authenticate requests between your site and the Cloudflare Worker. This must match the value defined in your Worker code.', 'super-preloader-for-cloudflare' ) ); ?>
			</p>
		</td>
		</tr>
	</tbody>

	<tbody id="wpff-sp-auto-panel" style="<?php echo $wpff_sp_worker_mode_is_auto ? '' : 'display: none;'; ?>">
		<tr id="wpff-sp-auto-deploy-token-row" style="<?php echo $wpff_sp_worker_connected ? 'display: none;' : ''; ?>">
		<th>
			<label for="wpff_sp_cf_api_token"><?php echo esc_html( __( 'Cloudflare API Token', 'super-preloader-for-cloudflare' ) ); ?></label>
		</th>
		<td>
			<input
			type="password"
			name="cf_api_token"
			id="wpff_sp_cf_api_token"
			placeholder="<?php echo esc_attr( __( 'Required to deploy the Worker automatically', 'super-preloader-for-cloudflare' ) ); ?>"
			value="<?php echo esc_attr( $cf_api_token ); ?>"
			class="regular-text"
			autocomplete="off"
			/>
			<div class="long-description">
				<?php echo esc_html( __( 'To get your API token:', 'super-preloader-for-cloudflare' ) ); ?>
				<ol>
					<li>
					<?php
					printf(
					// translators: %1$s is the opening anchor tag, %2$s is the closing anchor tag.
						esc_html__( 'Log into your Cloudflare dashboard and go to %1$sMy Profile > API Tokens%2$s.', 'super-preloader-for-cloudflare' ),
						'<a href="https://dash.cloudflare.com/profile/api-tokens" target="_blank" rel="noopener">',
						'</a>'
					);
					?>
					</li>
					<li><?php echo esc_html( __( 'Click "Create Token", then click "Get Started" next to "Create Custom Token".', 'super-preloader-for-cloudflare' ) ); ?></li>
					<li>
					<?php
					printf(
					// translators: %1$s is the opening strong tag, %2$s is the closing strong tag.
						esc_html__( 'Add the %1$sAccount > Workers Scripts > Edit%2$s permission (deploys the Worker).', 'super-preloader-for-cloudflare' ),
						'<strong>',
						'</strong>'
					);
					?>
					</li>
					<li id="wpff-sp-analytics-permission-step">
					<?php
					printf(
					// translators: %1$s is the opening strong tag, %2$s is the closing strong tag.
						esc_html__( 'Add the %1$sZone > Analytics > Read%2$s permission (lets the plugin show which countries have the most cache misses, so you know where to add proxies).', 'super-preloader-for-cloudflare' ),
						'<strong>',
						'</strong>'
					);
					?>
					</li>
					<li><?php echo esc_html( __( 'Under "Account Resources", select the account that your domain is connected to.', 'super-preloader-for-cloudflare' ) ); ?></li>
					<li><?php echo esc_html( __( 'Click "Continue to summary", review the permissions, and click "Create Token".', 'super-preloader-for-cloudflare' ) ); ?></li>
					<li><?php echo esc_html( __( 'Copy the generated token and paste it above.', 'super-preloader-for-cloudflare' ) ); ?></li>
				</ol>
			</div>
		</td>
		</tr>

		<tr id="wpff-sp-auto-deploy-account-row" style="<?php echo ( $wpff_sp_worker_connected || empty( $cf_account_id ) ) ? 'display: none;' : ''; ?>">
		<th>
			<label for="wpff_sp_cf_account_id"><?php echo esc_html( __( 'Cloudflare Account ID', 'super-preloader-for-cloudflare' ) ); ?></label>
		</th>
		<td>
			<select id="wpff-sp-account-id-picker" class="regular-text" style="display: none;">
				<option value=""><?php echo esc_html( __( 'Select an account…', 'super-preloader-for-cloudflare' ) ); ?></option>
			</select>
			<input
			type="text"
			name="cf_account_id"
			id="wpff_sp_cf_account_id"
			placeholder="<?php echo esc_attr( __( 'Only needed if the token has access to more than one account', 'super-preloader-for-cloudflare' ) ); ?>"
			value="<?php echo esc_attr( $cf_account_id ); ?>"
			class="regular-text"
			/>
			<p class="long-description" id="wpff-sp-auto-deploy-account-hint">
				<?php echo esc_html( __( 'Only needed if your API Token has access to more than one Cloudflare account.', 'super-preloader-for-cloudflare' ) ); ?>
			</p>
		</td>
		</tr>

		<tr id="wpff-sp-auto-deploy-zone-row" style="<?php echo ( $wpff_sp_worker_connected || empty( $cf_zone_id ) ) ? 'display: none;' : ''; ?>">
		<th>
			<label for="wpff_sp_cf_zone_id"><?php echo esc_html( __( 'Cloudflare Zone ID', 'super-preloader-for-cloudflare' ) ); ?></label>
		</th>
		<td>
			<select id="wpff-sp-zone-id-picker" class="regular-text" style="display: none;">
				<option value=""><?php echo esc_html( __( 'Select a zone…', 'super-preloader-for-cloudflare' ) ); ?></option>
			</select>
			<input
			type="text"
			name="cf_zone_id"
			id="wpff_sp_cf_zone_id"
			placeholder="<?php echo esc_attr( __( 'Optional — needed for the Cache Coverage report', 'super-preloader-for-cloudflare' ) ); ?>"
			value="<?php echo esc_attr( $cf_zone_id ); ?>"
			class="regular-text"
			/>
			<p class="long-description">
			<?php echo esc_html( __( 'Pick a zone for the Cache Coverage report.', 'super-preloader-for-cloudflare' ) ); ?>
			</p>
		</td>
		</tr>

		<tr id="wpff-sp-auto-deploy-button-row" style="<?php echo $wpff_sp_worker_connected ? 'display: none;' : ''; ?>">
		<th></th>
		<td>
			<div class="d-flex items-center gap-10">
				<button
				type="button"
				class="button"
				id="wpff-sp-deploy-worker-button"
				>
				<?php echo esc_html( __( 'Connect & Deploy', 'super-preloader-for-cloudflare' ) ); ?>
				</button>
				<span class="spinner" id="wpff-sp-deploy-spinner"></span>
			</div>
			<div id="wpff-sp-deploy-result" class="long-description"></div>
		</td>
		</tr>

		<tr id="wpff-sp-connected-row" style="<?php echo $wpff_sp_worker_connected ? '' : 'display: none;'; ?>">
		<th>
			<label><?php echo esc_html( __( 'Cloudflare Connection', 'super-preloader-for-cloudflare' ) ); ?></label>
		</th>
		<td>
			<div class="wpff-sp-connection-card" id="wpff-sp-connection-card">
				<div class="wpff-sp-connection-card-header">
					<span class="wpff-sp-connection-card-title"><?php echo esc_html( __( 'Connected', 'super-preloader-for-cloudflare' ) ); ?></span>
					<button type="button" class="button wpff-sp-danger-button-outline" id="wpff-sp-disconnect-button">
						<?php echo esc_html( __( 'Disconnect', 'super-preloader-for-cloudflare' ) ); ?>
					</button>
				</div>
				<div class="wpff-sp-result-error" id="wpff-sp-connection-deleted-warning" style="display: none;">
					<?php
					printf(
					// translators: %s is a line break.
						esc_html__( '⚠ This Worker seems to be deleted from Cloudflare.%sClick Disconnect to reset and deploy again.', 'super-preloader-for-cloudflare' ),
						'<br>'
					);
					?>
				</div>
				<div class="wpff-sp-connection-card-row" id="wpff-sp-connection-account-row" style="<?php echo empty( $cf_account_name ) ? 'display: none;' : ''; ?>">
					<span class="wpff-sp-connection-card-label"><?php echo esc_html( __( 'Account', 'super-preloader-for-cloudflare' ) ); ?></span>
					<span class="wpff-sp-connection-card-value" id="wpff-sp-connection-account-name"><?php echo esc_html( $cf_account_name ); ?></span>
				</div>
				<div class="wpff-sp-connection-card-row">
					<span class="wpff-sp-connection-card-label"><?php echo esc_html( __( 'Worker URL', 'super-preloader-for-cloudflare' ) ); ?></span>
					<span class="wpff-sp-connection-card-value" id="wpff-sp-connection-worker-url"><?php echo esc_html( $cf_auto_worker_url ); ?></span>
				</div>
				<div class="wpff-sp-connection-card-row" id="wpff-sp-connection-zone-row" style="<?php echo empty( $cf_zone_name ) ? 'display: none;' : ''; ?>">
					<span class="wpff-sp-connection-card-label"><?php echo esc_html( __( 'Zone (Analytics)', 'super-preloader-for-cloudflare' ) ); ?></span>
					<span class="wpff-sp-connection-card-value" id="wpff-sp-connection-zone-name"><?php echo esc_html( $cf_zone_name ); ?></span>
				</div>
			</div>
			<span class="spinner" id="wpff-sp-disconnect-spinner"></span>
			<div id="wpff-sp-disconnect-result" class="long-description"></div>
		</td>
		</tr>
	</tbody>

	<script>
	(function () {
		var modeInput = document.getElementById('wpff_sp_worker_mode_input');
		var manualPanel = document.getElementById('wpff-sp-manual-panel');
		var autoPanel = document.getElementById('wpff-sp-auto-panel');
		var noBtn = document.getElementById('wpff-sp-worker-mode-no');
		var yesBtn = document.getElementById('wpff-sp-worker-mode-yes');

		function setMode(value) {
			modeInput.value = value;
			manualPanel.style.display = value === 'auto' ? 'none' : '';
			autoPanel.style.display = value === 'auto' ? '' : 'none';
			noBtn.classList.toggle('active', value !== 'auto');
			yesBtn.classList.toggle('active', value === 'auto');
		}

		noBtn.addEventListener('click', function () { setMode('manual'); });
		yesBtn.addEventListener('click', function () { setMode('auto'); });
	})();
	</script>

	<tbody>
		<tr>
		<th>
			<label><?php echo esc_html( __( 'Proxy List URL', 'super-preloader-for-cloudflare' ) ); ?></label>
		</th>
		<td>
			<input
			type="text"
			name="proxy_list_url"
			placeholder="<?php echo esc_attr( __( 'https://proxy.webshare.io/api/v2/proxy/list/download/...', 'super-preloader-for-cloudflare' ) ); ?>"
			value="<?php echo esc_url( $proxy_url ); ?>"
			class="long-url-field"
			/>
			<p class="long-description">
			<?php
			printf(
			// translators: %1$s is the opening anchor tag, %2$s is the closing anchor tag.
				esc_html__(
					'Optional. If not set, requests will go directly from your server and only warm cache at its nearest Cloudflare edge location. Sign up for %1$sWebshare%2$s to get started with 10 free rotating proxies, and upgrade anytime for more locations and wider Cloudflare edge coverage.',
					'super-preloader-for-cloudflare'
				),
				'<a href="https://www.webshare.io/?referral_code=vgg79pzfd876" target="_blank" rel="noopener">',
				'</a>'
			);
			?>
			</p>
		</td>
		</tr>

		<tr>
		<th>
			<label><?php echo esc_html( __( 'Sitemap URL', 'super-preloader-for-cloudflare' ) ); ?></label>
		</th>
		<td>
			<input
			type="text"
			name="sitemap_url"
			placeholder="<?php echo esc_attr( __( 'https://your-domain.com/sitemap.xml', 'super-preloader-for-cloudflare' ) ); ?>"
			value="<?php echo esc_url( $sitemap_url ); ?>"
			class="long-url-field"
			/>
		</td>
		</tr>

		<tr>
		<th>
			<label><?php echo esc_html( __( 'Auto Run Interval', 'super-preloader-for-cloudflare' ) ); ?></label>
		</th>
		<td>
			<select name="cron_interval" id="cron_interval">
<?php
$wpff_sp_intervals = array(
	'manual'                  => __( 'Manual Only', 'super-preloader-for-cloudflare' ),
	'hourly'                  => __( 'Hourly', 'super-preloader-for-cloudflare' ),
	'every_3_hours'           => __( 'Every 3 Hours', 'super-preloader-for-cloudflare' ),
	'every_6_hours'           => __( 'Every 6 Hours', 'super-preloader-for-cloudflare' ),
	'every_12_hours'          => __( 'Every 12 Hours', 'super-preloader-for-cloudflare' ),
	'daily'                   => __( 'Daily', 'super-preloader-for-cloudflare' ),
	'weekly'                  => __( 'Weekly', 'super-preloader-for-cloudflare' ),
	'wpff_sp_custom_interval' => __( 'Custom Interval...', 'super-preloader-for-cloudflare' ),
);
foreach ( $wpff_sp_intervals as $wpff_sp_key => $wpff_sp_label ) {
	printf(
		'<option value="%s"%s>%s</option>',
		esc_attr( $wpff_sp_key ),
		selected( $cron_interval, $wpff_sp_key, false ),
		esc_html( $wpff_sp_label )
	);
}
?>
</select>

<div id="custom_interval_field" style="display: none; margin-top: 10px;">
	<label for="custom_hours">
	<?php esc_html_e( 'Run every', 'super-preloader-for-cloudflare' ); ?>
	</label>
	<input type="number" name="custom_hours" id="custom_hours" 
		value="<?php echo esc_attr( get_option( 'wpff_sp_custom_hours', 1 ) ); ?>" 
		min="0.25" max="720" step="0.25" style="width: 80px;">
	<span><?php esc_html_e( 'hour(s)', 'super-preloader-for-cloudflare' ); ?></span>
	<small style="display: block; margin-top: 5px; color: #666;">
	<?php esc_html_e( 'Examples: 0.5 = 30 min, 1 = hourly, 24 = daily, 72 = every 3 days', 'super-preloader-for-cloudflare' ); ?>
	</small>
</div>

<script>
document.getElementById('cron_interval').addEventListener('change', function() {
	document.getElementById('custom_interval_field').style.display = 
	this.value === 'wpff_sp_custom_interval' ? 'block' : 'none';
});
// Show on page load if custom is selected
if (document.getElementById('cron_interval').value === 'wpff_sp_custom_interval') {
	document.getElementById('custom_interval_field').style.display = 'block';
}
</script>

<?php
// Display next scheduled run time
if ( 'manual' !== $cron_interval ) {
	$wpff_sp_next_run = WPFF_SP_Cron::get_next_run();
	?>
	<p class="description" style="margin-top: 10px;">
	<strong><?php esc_html_e( 'Next scheduled run:', 'super-preloader-for-cloudflare' ); ?></strong>
	<?php echo esc_html( $wpff_sp_next_run ); ?>
	</p>
	<?php
}
?>
		</td>
		</tr>

		<tr id="wpff_time_row" style="display: none;">
		<th>
			<label><?php echo esc_html( __( 'Auto Run Start Time', 'super-preloader-for-cloudflare' ) ); ?></label>
		</th>
		<td>
			<select name="cron_start_hour" style="width: 60px;">
			<?php
			for ( $wpff_sp_hour = 0; $wpff_sp_hour < 24; $wpff_sp_hour++ ) :
				printf(
					'<option value="%s"%s>%s</option>',
					esc_attr( $wpff_sp_hour ),
					selected( get_option( 'wpff_sp_cron_start_hour' ), $wpff_sp_hour, false ),
					esc_html( sprintf( '%02d', $wpff_sp_hour ) )
				);
endfor;
			?>
			</select>
			:
			<select name="cron_start_minute" style="width: 60px;">
			<?php
			for ( $m = 0; $m < 60; $m++ ) :
				printf(
					'<option value="%s"%s>%s</option>',
					esc_attr( $m ),
					selected( get_option( 'wpff_sp_cron_start_minute' ), $m, false ),
					esc_html( sprintf( '%02d', $m ) )
				);
endfor;
			?>
			</select>
<?php
$wpff_sp_timezone = wp_timezone();
$wpff_sp_current  = new DateTime( 'now', $wpff_sp_timezone );
?>
			<span style="margin-left: 15px; color: #666;">
				<?php echo esc_html( __( 'Current time', 'super-preloader-for-cloudflare' ) ); ?>: <strong><?php echo esc_html( $wpff_sp_current->format( 'H:i' ) ); ?></strong>
			</span>          
			<script>
			// Condifional display based on cron interval
			const el_wpff_time_row = document.getElementById('wpff_time_row');
			const el_cron_interval = document.getElementById('cron_interval')
			el_cron_interval.addEventListener('change', function() {
				let displayTimeFields = (this.value !== 'manual');
				el_wpff_time_row.style.display = displayTimeFields ? 'table-row' : 'none';
			});
			// Trigger change event on page load to set initial visibility
			el_cron_interval.dispatchEvent(new Event('change'));
			</script>             
		</td>
		</tr>      

		<tr>
		<th>
			<label><?php echo esc_html( __( 'Batch Size (URLs per batch)', 'super-preloader-for-cloudflare' ) ); ?></label>
		</th>
		<td>
			<select name="batch_size" class="mr-5">
			<?php
			foreach ( array( 5, 10, 20, 50, 100, 500 ) as $wpff_sp_batch_size ) {
				printf(
					'<option value="%s"%s>%s</option>',
					esc_attr( $wpff_sp_batch_size ),
					selected( get_option( 'wpff_sp_batch_size', 10 ), $wpff_sp_batch_size, false ),
					esc_html( $wpff_sp_batch_size )
				);
			}
			?>
			</select>
			<span class="default-value-text">(<?php echo esc_html( __( 'Default', 'super-preloader-for-cloudflare' ) ); ?>: 10)</span>
		</td>
		</tr>

		<tr>
		<th>
			<label><?php echo esc_html( __( 'Delay Between URLs (seconds)', 'super-preloader-for-cloudflare' ) ); ?></label>
		</th>
		<td>
			<select name="delay_between_urls" class="mr-5">
			<?php
			foreach ( array( 1, 2, 3, 5, 10 ) as $wpff_sp_delay_between_urls ) {
				printf(
					'<option value="%s"%s>%s</option>',
					esc_attr( $wpff_sp_delay_between_urls ),
					selected( get_option( 'wpff_sp_delay_between_urls', 1 ), $wpff_sp_delay_between_urls, false ),
					esc_html( $wpff_sp_delay_between_urls )
				);
			}
			?>
			</select>
			<span class="default-value-text">(<?php echo esc_html( __( 'Default', 'super-preloader-for-cloudflare' ) ); ?>: 1)</span>
		</td>
		</tr>

		<tr>
		<th>
			<label for="wpff_sp_full_proxy_pass"><?php echo esc_html( __( 'Full Proxy Pass Mode', 'super-preloader-for-cloudflare' ) ); ?></label>
		</th>
		<td>
			<input
			type="checkbox"
			name="wpff_sp_full_proxy_pass"
			id="wpff_sp_full_proxy_pass"
			value="1"
			<?php checked( get_option( 'wpff_sp_full_proxy_pass' ), '1' ); ?>
			/>
			<label for="wpff_sp_full_proxy_pass">
			<?php echo esc_html( __( 'Send every URL through multiple proxies.', 'super-preloader-for-cloudflare' ) ); ?>
			<p class="long-description wpff-sp-warning-text">
				<img class="wpff-sp-settings-form-alert-icon" src="<?php echo esc_url( WPFF_SP_PLUGIN_URL . 'images/alert.svg' ); ?>" width="14" height="14" alt="Alert icon" />  
				<?php echo esc_html( __( 'Switching modes will clear existing stats.', 'super-preloader-for-cloudflare' ) ); ?>
			</p>
			</label>
		</td>
		</tr>

		<?php
		$wpff_sp_full_proxy_pass_on = ( '1' === get_option( 'wpff_sp_full_proxy_pass' ) );
		$wpff_sp_proxies_per_url    = absint( get_option( 'wpff_sp_proxies_per_url', 0 ) );
		$wpff_sp_known_proxy_count  = absint( get_option( 'wpff_sp_proxy_count', 0 ) );
		?>
		<tr id="wpff_sp_proxies_per_url_row"<?php echo $wpff_sp_full_proxy_pass_on ? '' : ' style="display: none;"'; ?>>
		<th>
			<label for="wpff_sp_proxies_per_url"><?php echo esc_html( __( 'Proxies per URL', 'super-preloader-for-cloudflare' ) ); ?></label>
		</th>
		<td>
			<input
			type="number"
			name="wpff_sp_proxies_per_url"
			id="wpff_sp_proxies_per_url"
			value="<?php echo $wpff_sp_proxies_per_url ? esc_attr( $wpff_sp_proxies_per_url ) : ''; ?>"
			min="1"
			step="1"
			placeholder="<?php echo esc_attr( __( 'All', 'super-preloader-for-cloudflare' ) ); ?>"
			style="width: 80px;"
			/>
			<?php if ( $wpff_sp_known_proxy_count > 0 ) : ?>
			<span class="default-value-text">
				<?php
				echo esc_html(
					sprintf(
						/* translators: %d: number of proxies in the proxy list */
						_n( 'Your proxy list has %d proxy.', 'Your proxy list has %d proxies.', $wpff_sp_known_proxy_count, 'super-preloader-for-cloudflare' ),
						$wpff_sp_known_proxy_count
					)
				);
				?>
			</span>
			<?php endif; ?>
			<p class="long-description">
				<?php echo esc_html( __( 'Maximum number of proxies each URL is sent through. Leave empty to use all proxies.', 'super-preloader-for-cloudflare' ) ); ?>
			</p>
		</td>
		</tr>

		<?php
		// Random selection only matters when the limit is below the proxy count
		// (otherwise every proxy is used anyway). A count of 0 means unknown, so
		// the row stays available. The number shown is capped at the count.
		$wpff_sp_random_matters = $wpff_sp_proxies_per_url > 0
			&& ( 0 === $wpff_sp_known_proxy_count || $wpff_sp_proxies_per_url < $wpff_sp_known_proxy_count );
		$wpff_sp_first_n        = $wpff_sp_known_proxy_count > 0 ? min( max( 1, $wpff_sp_proxies_per_url ), $wpff_sp_known_proxy_count ) : max( 1, $wpff_sp_proxies_per_url );
		/* translators: %d: number of proxies (the Proxies per URL value) */
		$wpff_sp_first_n_singular = __( 'Pick a different random set of proxies for each URL. When unchecked, the first %d proxy in your list is used.', 'super-preloader-for-cloudflare' );
		/* translators: %d: number of proxies (the Proxies per URL value) */
		$wpff_sp_first_n_plural = __( 'Pick a different random set of proxies for each URL. When unchecked, the first %d proxies in your list are used.', 'super-preloader-for-cloudflare' );
		?>
		<tr id="wpff_sp_random_proxies_row"<?php echo ( $wpff_sp_full_proxy_pass_on && $wpff_sp_random_matters ) ? '' : ' style="display: none;"'; ?>>
		<th>
			<label for="wpff_sp_random_proxies"><?php echo esc_html( __( 'Random Proxy Selection', 'super-preloader-for-cloudflare' ) ); ?></label>
		</th>
		<td>
			<input
			type="checkbox"
			name="wpff_sp_random_proxies"
			id="wpff_sp_random_proxies"
			value="1"
			<?php checked( get_option( 'wpff_sp_random_proxies', '1' ), '1' ); ?>
			/>
			<label
			for="wpff_sp_random_proxies"
			id="wpff_sp_random_proxies_text"
			data-singular="<?php echo esc_attr( $wpff_sp_first_n_singular ); ?>"
			data-plural="<?php echo esc_attr( $wpff_sp_first_n_plural ); ?>"
			data-proxy-count="<?php echo esc_attr( $wpff_sp_known_proxy_count ); ?>"
			>
			<?php echo esc_html( sprintf( 1 === $wpff_sp_first_n ? $wpff_sp_first_n_singular : $wpff_sp_first_n_plural, $wpff_sp_first_n ) ); ?>
			</label>
		</td>
		</tr>

		<script>
		// Proxies per URL and Random Proxy Selection only apply to Full Proxy Pass Mode.
		// Random Proxy Selection additionally needs a limit below the proxy count
		// (otherwise every proxy is used anyway), and its text shows that limit.
		( function () {
			const fullProxyPass = document.getElementById( 'wpff_sp_full_proxy_pass' );
			const limitInput    = document.getElementById( 'wpff_sp_proxies_per_url' );
			const limitRow      = document.getElementById( 'wpff_sp_proxies_per_url_row' );
			const randomRow     = document.getElementById( 'wpff_sp_random_proxies_row' );
			const randomText    = document.getElementById( 'wpff_sp_random_proxies_text' );

			if ( ! fullProxyPass || ! limitInput || ! limitRow || ! randomRow || ! randomText ) {
				return;
			}

			// 0 means the proxy count is unknown.
			const proxyCount = parseInt( randomText.dataset.proxyCount, 10 ) || 0;

			const update = function () {
				const limit         = parseInt( limitInput.value, 10 ) || 0;
				const randomMatters = limit > 0 && ( 0 === proxyCount || limit < proxyCount );

				limitRow.style.display  = fullProxyPass.checked ? '' : 'none';
				randomRow.style.display = ( fullProxyPass.checked && randomMatters ) ? '' : 'none';

				if ( randomMatters ) {
					const firstN = proxyCount > 0 ? Math.min( limit, proxyCount ) : limit;
					const text   = 1 === firstN ? randomText.dataset.singular : randomText.dataset.plural;

					randomText.textContent = text.replace( '%d', firstN );
				}
			};

			fullProxyPass.addEventListener( 'change', update );
			limitInput.addEventListener( 'input', update );
		}() );
		</script>

		<tr>
		<th>
			<label for="wpff_sp_admin_bar_shortcut"><?php echo esc_html( __( 'Admin Bar Shortcut', 'super-preloader-for-cloudflare' ) ); ?></label>
		</th>
		<td>
			<input
			type="checkbox"
			name="wpff_sp_admin_bar_shortcut"
			id="wpff_sp_admin_bar_shortcut"
			value="1"
			<?php checked( get_option( 'wpff_sp_admin_bar_shortcut' ), '1' ); ?>
			/>
			<label for="wpff_sp_admin_bar_shortcut"><?php echo esc_html( __( 'Show a "Super Preloader" shortcut in the admin bar.', 'super-preloader-for-cloudflare' ) ); ?></label>
		</td>
		</tr>

		<tr>
		<th>
			<label for="wpff_sp_delete_data_on_uninstall"><?php echo esc_html( __( 'Delete Data on Uninstall', 'super-preloader-for-cloudflare' ) ); ?></label>
		</th>
		<td>
			<input
			type="checkbox"
			name="wpff_sp_delete_data_on_uninstall"
			id="wpff_sp_delete_data_on_uninstall"
			value="1"
			<?php checked( get_option( 'wpff_sp_delete_data_on_uninstall' ), '1' ); ?>
			/>
			<label for="wpff_sp_delete_data_on_uninstall"><?php echo esc_html( __( 'Remove all plugin data, automatically deployed worker, and logs when the plugin is deleted.', 'super-preloader-for-cloudflare' ) ); ?></label>
		</td>
		</tr>
	</tbody>
	</table>

	<p>
	<input
		type="submit"
		class="button button-primary"
		value="<?php echo esc_attr( __( 'Save Settings', 'super-preloader-for-cloudflare' ) ); ?>"
	/>
	</p>
</form>