<?php
/**
 * Settings tab partial: Integrations.
 *
 * OAuth connections for GSC/GA4 and API key inputs for third-party
 * services. Keys are encrypted before storage via Encryption class.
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

$gsc_connected = (bool) $settings->get( 'integrations.gsc_connected', false );
$gsc_property  = $settings->get( 'integrations.gsc_property', '' );
$gsc_last_sync = $settings->get( 'integrations.gsc_last_sync', '' );

// Consecutive GSC sync errors drive the amber "token expired / Reconnect" state.
$gsc_client      = new \Ranklance\Integrations\GSC_Client( $settings );
$gsc_error_count = $gsc_connected ? $gsc_client->get_error_count() : 0;
$gsc_oauth_error = get_transient( 'ranklance_gsc_oauth_error' );
if ( false !== $gsc_oauth_error ) {
	delete_transient( 'ranklance_gsc_oauth_error' );
}
?>

<div class="ranklance-card ranklance-integration-card">
	<h2><?php esc_html_e( 'Google Search Console', 'ranklance' ); ?></h2>
	<p class="description">
		<?php esc_html_e( 'Connect with your own Google Cloud OAuth credentials.', 'ranklance' ); ?>
		<button type="button" class="button-link ranklance-gsc-guide-open"><?php esc_html_e( 'How do I get these keys?', 'ranklance' ); ?></button>
	</p>
	<div class="ranklance-integration-status" data-integration="gsc">
		<table class="form-table">
			<tr>
				<th scope="row"><label for="gsc_client_id"><?php esc_html_e( 'OAuth Client ID', 'ranklance' ); ?></label></th>
				<td>
					<input type="text" id="gsc_client_id" name="gsc_client_id" class="regular-text"
						value="<?php echo esc_attr( (string) $settings->get( 'integrations.gsc_client_id', '' ) ); ?>"
						placeholder="<?php esc_attr_e( 'Your Google OAuth Client ID', 'ranklance' ); ?>" autocomplete="off" />
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="gsc_client_secret"><?php esc_html_e( 'OAuth Client Secret', 'ranklance' ); ?></label></th>
				<td>
					<input type="password" id="gsc_client_secret" name="gsc_client_secret" class="regular-text"
						value="<?php echo $settings->get( 'integrations.gsc_client_secret', '' ) ? '••••••••' : ''; ?>"
						placeholder="<?php esc_attr_e( 'GOCSPX-...', 'ranklance' ); ?>" autocomplete="off" />
					<p class="description"><?php esc_html_e( 'From Google Cloud Console → APIs & Services → Credentials.', 'ranklance' ); ?></p>
				</td>
			</tr>
		</table>
		<?php if ( false !== $gsc_oauth_error ) : ?>
			<div class="notice notice-error inline">
				<p>
					<?php
					printf(
						/* translators: %s: error code returned by Google. */
						esc_html__( 'Connection failed. Google returned: %s', 'ranklance' ),
						esc_html( (string) $gsc_oauth_error )
					);
					?>
				</p>
				<p>
					<button type="button" id="ranklance-connect-gsc-retry" class="button button-primary" data-integration="gsc"><?php esc_html_e( 'Try Again', 'ranklance' ); ?></button>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=ranklance-dashboard' ) ); ?>" class="button"><?php esc_html_e( 'Skip for now', 'ranklance' ); ?></a>
				</p>
			</div>
		<?php endif; ?>

		<?php if ( $gsc_connected && $gsc_error_count > 0 ) : ?>
			<?php // Connected but recent syncs are failing — token likely expired. ?>
			<span class="ranklance-status-dot ranklance-status-dot-warning"></span>
			<span class="ranklance-status-text"><?php esc_html_e( 'Token expired — reconnect required', 'ranklance' ); ?></span>
			<button type="button" id="ranklance-connect-gsc-btn" class="button button-primary" data-integration="gsc"><?php esc_html_e( 'Reconnect', 'ranklance' ); ?></button>
			<button type="button" class="button ranklance-disconnect-btn" data-integration="gsc"><?php esc_html_e( 'Disconnect', 'ranklance' ); ?></button>
		<?php elseif ( $gsc_connected ) : ?>
			<span class="ranklance-status-dot ranklance-status-connected"></span>
			<span class="ranklance-status-text"><?php esc_html_e( 'Connected', 'ranklance' ); ?></span>
			<?php if ( $gsc_property ) : ?>
				<span class="ranklance-status-detail"><?php echo esc_html( $gsc_property ); ?></span>
			<?php endif; ?>
			<?php if ( $gsc_last_sync ) : ?>
				<?php /* translators: %s: human-readable time difference, e.g. "2 hours ago". */ ?>
				<span class="ranklance-status-sync"><?php printf( esc_html__( 'Last sync: %s', 'ranklance' ), esc_html( human_time_diff( strtotime( $gsc_last_sync ) ) . ' ago' ) ); ?></span>
			<?php endif; ?>
			<button type="button" class="button ranklance-disconnect-btn" data-integration="gsc"><?php esc_html_e( 'Disconnect', 'ranklance' ); ?></button>
		<?php else : ?>
			<span class="ranklance-status-dot ranklance-status-disconnected"></span>
			<span class="ranklance-status-text"><?php esc_html_e( 'Not connected', 'ranklance' ); ?></span>
			<button type="button" id="ranklance-connect-gsc-btn" class="button button-primary" data-integration="gsc"><?php esc_html_e( 'Connect GSC', 'ranklance' ); ?></button>
		<?php endif; ?>
	</div>
</div>

<div class="ranklance-card ranklance-integration-card">
	<h2><?php esc_html_e( 'AI Analysis (Anthropic Claude)', 'ranklance' ); ?></h2>
	<p class="description">
		<?php esc_html_e( 'Add your own Anthropic API key to power AI-assisted AEO analysis (entity coverage and answer readiness). Analysis only — Ranklance does not modify your content.', 'ranklance' ); ?>
	</p>
	<table class="form-table">
		<tr>
			<th scope="row"><label for="claude_api_key"><?php esc_html_e( 'Anthropic API Key', 'ranklance' ); ?></label></th>
			<td>
				<input type="password" id="claude_api_key" name="claude_api_key" class="regular-text"
					value="<?php echo $settings->get( 'integrations.claude_api_key' ) ? '••••••••' : ''; ?>"
					placeholder="sk-ant-..." autocomplete="off" />
				<button type="button" class="button ranklance-test-connection" data-integration="claude"><?php esc_html_e( 'Test Connection', 'ranklance' ); ?></button>
				<span class="ranklance-test-result" data-integration="claude"></span>
				<p class="description"><?php esc_html_e( 'Get a key at console.anthropic.com. Stored encrypted; used only for your own analysis requests.', 'ranklance' ); ?></p>
			</td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'Data-Sharing Consent', 'ranklance' ); ?></th>
			<td>
				<label>
					<input type="checkbox" id="anthropic_consent" name="anthropic_consent" value="1"
						<?php checked( (bool) $settings->get( 'privacy.anthropic_consent', false ) ); ?> />
					<?php esc_html_e( 'I consent to sending page content to Anthropic (Claude) for AI analysis.', 'ranklance' ); ?>
				</label>
				<p class="description"><?php esc_html_e( 'Required before any content is sent. When unchecked, Ranklance uses rule-based analysis only and contacts no AI service.', 'ranklance' ); ?></p>
			</td>
		</tr>
	</table>
</div>

<div class="ranklance-card ranklance-integration-card">
	<h2><?php esc_html_e( 'PageSpeed Insights', 'ranklance' ); ?></h2>
	<table class="form-table">
		<tr>
			<th scope="row"><label for="pagespeed_api_key"><?php esc_html_e( 'API Key', 'ranklance' ); ?></label></th>
			<td>
				<input type="password" id="pagespeed_api_key" name="pagespeed_api_key" class="regular-text"
					value="<?php echo $settings->get( 'integrations.pagespeed_api_key' ) ? '••••••••' : ''; ?>" autocomplete="off" />
				<button type="button" class="button ranklance-test-connection" data-integration="pagespeed"><?php esc_html_e( 'Test Connection', 'ranklance' ); ?></button>
				<span class="ranklance-test-result" data-integration="pagespeed"></span>
			</td>
		</tr>
	</table>
</div>

<?php require RANKLANCE_PLUGIN_DIR . 'templates/admin/partials/gsc-setup-guide.php'; ?>
