<?php
/**
 * Reusable GSC OAuth setup-guide modal.
 *
 * Walks the user through creating their own Google Cloud OAuth client and
 * shows the exact redirect URI they must register. Included (hidden) on both
 * the onboarding wizard and the Settings → Integrations page; opened by any
 * element with the .ranklance-gsc-guide-open class.
 *
 * @package Ranklance
 * @since   2.0.0
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template partial; no true globals.

$ranklance_redirect_uri = admin_url( 'admin.php?page=ranklance-settings' );
?>
<div id="ranklance-gsc-guide" class="ranklance-modal" role="dialog" aria-modal="true" aria-labelledby="ranklance-gsc-guide-title" hidden>
	<div class="ranklance-modal-backdrop ranklance-gsc-guide-close"></div>
	<div class="ranklance-modal-panel">
		<button type="button" class="ranklance-modal-x ranklance-gsc-guide-close" aria-label="<?php esc_attr_e( 'Close', 'ranklance' ); ?>">&times;</button>

		<h2 id="ranklance-gsc-guide-title"><?php esc_html_e( 'Get your Google Search Console keys', 'ranklance' ); ?></h2>
		<p class="description"><?php esc_html_e( 'Ranklance connects with your own Google Cloud project. This is a one-time, ~5 minute setup.', 'ranklance' ); ?></p>

		<ol class="ranklance-gsc-steps">
			<li>
				<?php
				printf(
					/* translators: %s: Google Cloud Console link. */
					esc_html__( 'Open the %s and create a project (or pick an existing one).', 'ranklance' ),
					'<a href="https://console.cloud.google.com/" target="_blank" rel="noopener">' . esc_html__( 'Google Cloud Console', 'ranklance' ) . '</a>'
				);
				?>
			</li>
			<li>
				<?php
				printf(
					/* translators: %s: API library link. */
					esc_html__( 'Enable the %s for that project.', 'ranklance' ),
					'<a href="https://console.cloud.google.com/apis/library/searchconsole.googleapis.com" target="_blank" rel="noopener">' . esc_html__( 'Google Search Console API', 'ranklance' ) . '</a>'
				);
				?>
			</li>
			<li>
				<?php esc_html_e( 'Open APIs & Services → OAuth consent screen. Choose "External", fill the required app name/email, and add your own Google account under "Test users".', 'ranklance' ); ?>
			</li>
			<li>
				<?php esc_html_e( 'Go to APIs & Services → Credentials → Create Credentials → OAuth client ID. Choose application type "Web application".', 'ranklance' ); ?>
			</li>
			<li>
				<?php esc_html_e( 'Under "Authorized redirect URIs", add this exact URL:', 'ranklance' ); ?>
				<span class="ranklance-copy-field">
					<code id="ranklance-gsc-redirect-uri"><?php echo esc_html( $ranklance_redirect_uri ); ?></code>
					<button type="button" class="button button-small ranklance-copy-btn" data-copy-target="ranklance-gsc-redirect-uri"><?php esc_html_e( 'Copy', 'ranklance' ); ?></button>
				</span>
			</li>
			<li>
				<?php esc_html_e( 'Click Create, then copy the Client ID and Client secret it shows you into the fields here.', 'ranklance' ); ?>
			</li>
		</ol>

		<p>
			<button type="button" class="button button-primary ranklance-gsc-guide-close"><?php esc_html_e( 'Got it', 'ranklance' ); ?></button>
		</p>
	</div>
</div>
