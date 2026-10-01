<?php
/**
 * Settings tab partial: Notifications.
 *
 * Email digest frequency, recipients, and notification type toggles.
 *
 * @package Ranklance
 * @since   1.0.0
 *
 * @var \Ranklance\Settings $settings Plugin settings instance.
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template file; variables are passed in scope, not true globals.
?>

<div class="ranklance-card">
	<h2><?php esc_html_e( 'Email Notifications', 'ranklance' ); ?></h2>
	<table class="form-table">
		<tr>
			<th scope="row"><label for="digest_frequency"><?php esc_html_e( 'Digest Frequency', 'ranklance' ); ?></label></th>
			<td>
				<select id="digest_frequency" name="digest_frequency">
					<?php
					$frequencies  = array(
						'instant' => __( 'Instant (critical items only, max 1/hour)', 'ranklance' ),
						'daily'   => __( 'Daily (09:00 site time)', 'ranklance' ),
						'weekly'  => __( 'Weekly (Monday 09:00)', 'ranklance' ),
						'never'   => __( 'Never', 'ranklance' ),
					);
					$current_freq = $settings->get( 'notifications.digest_frequency', 'daily' );
					foreach ( $frequencies as $fval => $flabel ) :
						?>
						<option value="<?php echo esc_attr( $fval ); ?>" <?php selected( $current_freq, $fval ); ?>><?php echo esc_html( $flabel ); ?></option>
					<?php endforeach; ?>
				</select>
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="email_recipients"><?php esc_html_e( 'Email Recipients', 'ranklance' ); ?></label></th>
			<td>
				<input type="text" id="email_recipients" name="email_recipients" class="large-text"
					value="<?php echo esc_attr( $settings->get( 'notifications.email_recipients', get_option( 'admin_email' ) ) ); ?>" />
				<p class="description"><?php esc_html_e( 'Comma-separated email addresses.', 'ranklance' ); ?></p>
			</td>
		</tr>
	</table>
</div>

<div class="ranklance-card">
	<h2><?php esc_html_e( 'Notification Types', 'ranklance' ); ?></h2>
	<table class="form-table">
		<tr>
			<th scope="row"><?php esc_html_e( 'Send Notifications For', 'ranklance' ); ?></th>
			<td>
				<label><input type="checkbox" name="notify_queue_updates" value="1" <?php checked( $settings->get( 'notifications.queue_updates', true ) ); ?> /> <?php esc_html_e( 'Queue updates (new pending items)', 'ranklance' ); ?></label><br />
				<label><input type="checkbox" name="notify_agent_failures" value="1" <?php checked( $settings->get( 'notifications.agent_failures', true ) ); ?> /> <?php esc_html_e( 'Agent run failures', 'ranklance' ); ?></label><br />
				<label><input type="checkbox" name="notify_cwv_regressions" value="1" <?php checked( $settings->get( 'notifications.cwv_regressions', true ) ); ?> /> <?php esc_html_e( 'Core Web Vitals regressions', 'ranklance' ); ?></label><br />
				<label><input type="checkbox" name="notify_aeo_drops" value="1" <?php checked( $settings->get( 'notifications.aeo_drops', true ) ); ?> /> <?php esc_html_e( 'AEO score drops', 'ranklance' ); ?></label>
			</td>
		</tr>
	</table>
</div>
