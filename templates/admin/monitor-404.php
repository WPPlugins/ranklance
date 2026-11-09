<?php
/**
 * Admin page: 404 Monitor.
 *
 * Lists logged not-found URLs with hit counts and referrers. Each row can be
 * turned into a redirect (Solo+) or deleted. Standalone admin page — each row
 * carries its own form posting to admin-post.php (no nested settings form).
 *
 * @package Ranklance
 * @since   1.6.0
 *
 * @var \Ranklance\Settings $settings Plugin settings instance.
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$ranklance_logs      = \Ranklance\SEO\Not_Found_Monitor::get_logs();
$ranklance_can_write = class_exists( '\Ranklance\SEO\Redirect_Manager' );
$ranklance_notice    = isset( $_GET['ranklance_404_notice'] ) ? sanitize_key( wp_unslash( $_GET['ranklance_404_notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only notice flag after a redirect.
?>
<div class="wrap ranklance-wrap">
	<h1><?php esc_html_e( '404 Monitor', 'ranklance' ); ?></h1>

	<?php if ( 'created' === $ranklance_notice ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Redirect created and the 404 was cleared.', 'ranklance' ); ?></p></div>
	<?php elseif ( 'deleted' === $ranklance_notice ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( '404 entry deleted.', 'ranklance' ); ?></p></div>
	<?php elseif ( 'error' === $ranklance_notice ) : ?>
		<div class="notice notice-error is-dismissible"><p><?php esc_html_e( 'Could not create the redirect. Check the target URL and try again.', 'ranklance' ); ?></p></div>
	<?php endif; ?>

	<p class="description">
		<?php esc_html_e( 'URLs that returned a 404 on your site. Create a redirect to send visitors somewhere useful, or delete entries you do not care about.', 'ranklance' ); ?>
	</p>

	<?php if ( empty( $ranklance_logs ) ) : ?>
		<div class="ranklance-card">
			<p><?php esc_html_e( 'No 404s logged yet. As visitors hit missing URLs, they will appear here.', 'ranklance' ); ?></p>
		</div>
	<?php else : ?>
		<table id="ranklance-404-table" class="wp-list-table widefat fixed striped">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Path', 'ranklance' ); ?></th>
					<th scope="col" class="ranklance-num"><?php esc_html_e( 'Hits', 'ranklance' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Last seen', 'ranklance' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Last referrer', 'ranklance' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Actions', 'ranklance' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $ranklance_logs as $ranklance_log ) : ?>
					<tr>
						<td><code><?php echo esc_html( (string) $ranklance_log['path'] ); ?></code></td>
						<td class="ranklance-num"><?php echo esc_html( number_format_i18n( (int) $ranklance_log['hits'] ) ); ?></td>
						<td><?php echo esc_html( (string) $ranklance_log['last_seen'] ); ?></td>
						<td><?php echo '' !== (string) $ranklance_log['last_referrer'] ? esc_html( (string) $ranklance_log['last_referrer'] ) : '&mdash;'; ?></td>
						<td>
							<?php if ( $ranklance_can_write ) : ?>
								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ranklance-404-redirect-form">
									<?php wp_nonce_field( 'ranklance_404_action' ); ?>
									<input type="hidden" name="action" value="ranklance_404_create_redirect" />
									<input type="hidden" name="id" value="<?php echo esc_attr( (string) $ranklance_log['id'] ); ?>" />
									<input type="hidden" name="path" value="<?php echo esc_attr( (string) $ranklance_log['path'] ); ?>" />
									<input type="url" name="target" required placeholder="<?php esc_attr_e( 'https://example.com/new-page/', 'ranklance' ); ?>" class="regular-text" />
									<button type="submit" class="button button-secondary"><?php esc_html_e( 'Create 301', 'ranklance' ); ?></button>
								</form>
							<?php endif; ?>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ranklance-404-delete-form">
								<?php wp_nonce_field( 'ranklance_404_action' ); ?>
								<input type="hidden" name="action" value="ranklance_404_delete" />
								<input type="hidden" name="id" value="<?php echo esc_attr( (string) $ranklance_log['id'] ); ?>" />
								<button type="submit" class="button-link ranklance-404-delete"><?php esc_html_e( 'Delete', 'ranklance' ); ?></button>
							</form>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	<?php endif; ?>
</div>
