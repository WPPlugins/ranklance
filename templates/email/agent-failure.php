<?php
/**
 * Agent failure notification email template.
 *
 * Sent when an AI agent run fails after all retries. Provides
 * the agent name, error details, and a link to the logs page.
 *
 * @package Ranklance
 * @since   1.2.0
 *
 * @var string $agent_name    Human-readable agent name.
 * @var string $error_message Error details from the failed run.
 * @var string $timestamp     Failure timestamp in site timezone.
 * @var string $logs_url      URL to the Ranklance dashboard/logs.
 * @var int    $run_id        The agent run ID.
 */

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template file; variables are passed in scope, not true globals.
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8" />
	<meta name="viewport" content="width=device-width, initial-scale=1.0" />
</head>
<body style="margin: 0; padding: 0; background-color: #f5f5f5; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;">
	<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color: #f5f5f5; padding: 24px;">
		<tr>
			<td align="center">
				<table role="presentation" width="560" cellpadding="0" cellspacing="0" style="background-color: #ffffff; border-radius: 6px; overflow: hidden;">
					<!-- Header -->
					<tr>
						<td style="background-color: #dc3545; padding: 20px 24px; color: #ffffff;">
							<h1 style="margin: 0; font-size: 18px; font-weight: 600;">
								&#x26A0; <?php esc_html_e( 'Agent Run Failed', 'ranklance' ); ?>
							</h1>
						</td>
					</tr>
					<!-- Body -->
					<tr>
						<td style="padding: 24px;">
							<table role="presentation" width="100%" cellpadding="0" cellspacing="0">
								<tr>
									<td style="padding-bottom: 16px;">
										<strong><?php esc_html_e( 'Agent:', 'ranklance' ); ?></strong>
										<?php echo esc_html( $agent_name ); ?>
									</td>
								</tr>
								<tr>
									<td style="padding-bottom: 16px;">
										<strong><?php esc_html_e( 'Run ID:', 'ranklance' ); ?></strong>
										#<?php echo esc_html( (string) $run_id ); ?>
									</td>
								</tr>
								<tr>
									<td style="padding-bottom: 16px;">
										<strong><?php esc_html_e( 'Time:', 'ranklance' ); ?></strong>
										<?php echo esc_html( $timestamp ); ?>
									</td>
								</tr>
								<tr>
									<td style="padding-bottom: 16px;">
										<strong><?php esc_html_e( 'Error Details:', 'ranklance' ); ?></strong>
										<div style="background-color: #f8f9fa; border: 1px solid #dee2e6; border-radius: 4px; padding: 12px; margin-top: 8px; font-family: monospace; font-size: 13px; white-space: pre-wrap; word-break: break-word;">
											<?php echo esc_html( $error_message ); ?>
										</div>
									</td>
								</tr>
							</table>
							<p style="margin: 24px 0 0;">
								<a href="<?php echo esc_url( $logs_url ); ?>" style="display: inline-block; background-color: #0073aa; color: #ffffff; text-decoration: none; padding: 10px 20px; border-radius: 4px; font-weight: 600;">
									<?php esc_html_e( 'View Dashboard', 'ranklance' ); ?>
								</a>
							</p>
						</td>
					</tr>
					<!-- Footer -->
					<tr>
						<td style="padding: 16px 24px; background-color: #f8f9fa; border-top: 1px solid #dee2e6; font-size: 12px; color: #6c757d;">
							<?php
							printf(
								/* translators: %s: site name. */
								esc_html__( 'Sent by Ranklance on %s', 'ranklance' ),
								esc_html( get_bloginfo( 'name' ) )
							);
							?>
						</td>
					</tr>
				</table>
			</td>
		</tr>
	</table>
</body>
</html>
