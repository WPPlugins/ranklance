<?php
/**
 * Settings tab partial: Instant Indexing (IndexNow + Google Indexing API).
 *
 * IndexNow needs only an enable toggle; the key self-generates and is served at
 * /{key}.txt. Google Indexing stores a service-account JSON (encrypted) and an
 * enable toggle. Both auto-submit a URL when a public post is published/updated.
 *
 * @package Ranklance
 * @since   2.2.0
 *
 * @var \Ranklance\Settings $settings Plugin settings instance.
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$ranklance_indexnow_enabled = (bool) $settings->get( 'integrations.indexnow_enabled', false );
$ranklance_indexnow_key     = (string) $settings->get( 'integrations.indexnow_api_key', '' );
$ranklance_google_enabled   = (bool) $settings->get( 'integrations.google_indexing_enabled', false );
$ranklance_google_stored    = '' !== (string) $settings->get( 'integrations.google_indexing_service_account', '' );
?>

<div class="ranklance-card">
	<h2><?php esc_html_e( 'IndexNow', 'ranklance' ); ?></h2>
	<p class="description">
		<?php esc_html_e( 'Instantly notify Bing, Yandex and other IndexNow engines whenever you publish or update a post. A verification key is generated automatically and served from your site root.', 'ranklance' ); ?>
	</p>

	<table class="form-table">
		<tr>
			<th scope="row"><?php esc_html_e( 'Enable IndexNow', 'ranklance' ); ?></th>
			<td>
				<label>
					<input type="checkbox" name="indexnow_enabled" value="1" <?php checked( $ranklance_indexnow_enabled ); ?> />
					<?php esc_html_e( 'Submit new and updated URLs to IndexNow automatically.', 'ranklance' ); ?>
				</label>
			</td>
		</tr>
		<?php if ( '' !== $ranklance_indexnow_key ) : ?>
			<tr>
				<th scope="row"><?php esc_html_e( 'Key file', 'ranklance' ); ?></th>
				<td>
					<code><?php echo esc_html( home_url( '/' . $ranklance_indexnow_key . '.txt' ) ); ?></code>
					<p class="description"><?php esc_html_e( 'This file must stay reachable for IndexNow to trust your submissions.', 'ranklance' ); ?></p>
				</td>
			</tr>
		<?php endif; ?>
	</table>
</div>

<div class="ranklance-card">
	<h2><?php esc_html_e( 'Google Indexing API', 'ranklance' ); ?></h2>
	<p class="description">
		<?php esc_html_e( 'Notify Google directly when URLs change. Requires a Google Cloud service account with the Indexing API enabled, added as an owner of your Search Console property. Google officially supports this for JobPosting and BroadcastEvent content.', 'ranklance' ); ?>
	</p>

	<table class="form-table">
		<tr>
			<th scope="row"><?php esc_html_e( 'Enable Google Indexing', 'ranklance' ); ?></th>
			<td>
				<label>
					<input type="checkbox" name="google_indexing_enabled" value="1" <?php checked( $ranklance_google_enabled ); ?> />
					<?php esc_html_e( 'Send URL update / delete notifications to the Google Indexing API.', 'ranklance' ); ?>
				</label>
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="ranklance-google-sa"><?php esc_html_e( 'Service account JSON', 'ranklance' ); ?></label></th>
			<td>
				<textarea name="google_indexing_service_account" id="ranklance-google-sa" rows="8" class="large-text code" placeholder='{ "type": "service_account", "client_email": "...", "private_key": "..." }'></textarea>
				<p class="description">
					<?php
					if ( $ranklance_google_stored ) {
						esc_html_e( 'A service account is saved and encrypted. Paste a new one only to replace it; leave blank to keep the current one.', 'ranklance' );
					} else {
						esc_html_e( 'Paste the full service-account JSON key file. It is encrypted before it is stored.', 'ranklance' );
					}
					?>
				</p>
			</td>
		</tr>
	</table>
</div>
