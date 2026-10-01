<?php
/**
 * Alert notification email template.
 *
 * Renders a clean HTML email for alert notifications sent by the
 * Automated Alert System when a rule threshold is breached.
 *
 * @package Ranklance
 * @since   1.1.0
 *
 * @var array  $alert_rule    Alert rule data from database.
 * @var array  $alert_data    Alert context: type, count, details.
 * @var string $site_name     Site name from get_bloginfo().
 * @var string $site_url      Site home URL.
 * @var string $dashboard_url Admin dashboard URL.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template file; variables are passed in scope, not true globals.
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
</head>
<body style="margin:0;padding:0;background-color:#f5f5f5;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;">
	<table width="100%" cellpadding="0" cellspacing="0" style="background-color:#f5f5f5;padding:20px 0;">
		<tr>
			<td align="center">
				<table width="600" cellpadding="0" cellspacing="0" style="background-color:#ffffff;border-radius:8px;overflow:hidden;">
					<!-- Header -->
					<tr>
						<td style="background-color:#1e3a5f;padding:24px 32px;color:#ffffff;">
							<h1 style="margin:0;font-size:20px;font-weight:600;">
								<?php echo esc_html( $alert_rule['rule_name'] ); ?>
							</h1>
							<p style="margin:8px 0 0;font-size:14px;opacity:0.85;">
								<?php echo esc_html( $site_name ); ?>
							</p>
						</td>
					</tr>

					<!-- Body -->
					<tr>
						<td style="padding:32px;">
							<p style="margin:0 0 16px;font-size:15px;color:#333333;">
								<?php
								printf(
									/* translators: 1: item count, 2: alert type */
									esc_html__( '%1$d item(s) triggered the %2$s alert.', 'ranklance' ),
									absint( $alert_data['count'] ?? 0 ),
									esc_html( $alert_rule['rule_name'] )
								);
								?>
							</p>

							<?php if ( ! empty( $alert_data['details'] ) && is_array( $alert_data['details'] ) ) : ?>
								<table width="100%" cellpadding="8" cellspacing="0" style="border:1px solid #e0e0e0;border-radius:4px;font-size:13px;margin:16px 0;">
									<?php foreach ( array_slice( $alert_data['details'], 0, 5 ) as $detail ) : ?>
										<tr style="border-bottom:1px solid #f0f0f0;">
											<?php foreach ( $detail as $key => $value ) : ?>
												<td style="padding:8px;color:#555555;">
													<?php echo esc_html( (string) $value ); ?>
												</td>
											<?php endforeach; ?>
										</tr>
									<?php endforeach; ?>
								</table>
							<?php endif; ?>

							<p style="margin:24px 0 0;">
								<a href="<?php echo esc_url( $dashboard_url ); ?>"
									style="display:inline-block;padding:10px 24px;background-color:#1e3a5f;color:#ffffff;text-decoration:none;border-radius:4px;font-size:14px;font-weight:500;">
									<?php esc_html_e( 'View Dashboard', 'ranklance' ); ?>
								</a>
							</p>
						</td>
					</tr>

					<!-- Footer -->
					<tr>
						<td style="padding:16px 32px;background-color:#f9f9f9;font-size:12px;color:#999999;border-top:1px solid #e0e0e0;">
							<p style="margin:0;">
								<?php
								printf(
									/* translators: %s: site URL */
									esc_html__( 'Sent by Ranklance on %s', 'ranklance' ),
									esc_html( $site_url )
								);
								?>
							</p>
							<p style="margin:4px 0 0;">
								<?php esc_html_e( 'Manage alerts in Settings > Alerts.', 'ranklance' ); ?>
							</p>
						</td>
					</tr>
				</table>
			</td>
		</tr>
	</table>
</body>
</html>
