<?php
/**
 * Settings tab partial: Sitemap.
 *
 * Controls XML sitemap output: enable toggle, included post types, image
 * entries, and a manual URL exclusion list.
 *
 * @package Ranklance
 * @since   2.0.0
 *
 * @var \Ranklance\Settings $settings Plugin settings instance.
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template file; variables are passed in scope, not true globals.

$ranklance_included = (array) $settings->get( 'sitemap.included_post_types', array() );
$ranklance_pts      = get_post_types( array( 'public' => true ), 'objects' );
unset( $ranklance_pts['attachment'] );
?>

<div class="ranklance-card">
	<h2><?php esc_html_e( 'XML Sitemap', 'ranklance' ); ?></h2>
	<table class="form-table">
		<tr>
			<th scope="row"><?php esc_html_e( 'Enable Sitemap', 'ranklance' ); ?></th>
			<td>
				<label><input type="checkbox" name="sitemap_enabled" value="1" <?php checked( (bool) $settings->get( 'sitemap.enabled', true ) ); ?> /> <?php esc_html_e( 'Output an XML sitemap at /sitemap.xml', 'ranklance' ); ?></label>
				<p class="description"><?php esc_html_e( 'When enabled, Ranklance disables the WordPress core sitemap to avoid conflicts.', 'ranklance' ); ?></p>
			</td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'Included Post Types', 'ranklance' ); ?></th>
			<td>
				<?php foreach ( $ranklance_pts as $ranklance_pt ) : ?>
					<label style="display:block;">
						<input type="checkbox" name="sitemap_post_types[]" value="<?php echo esc_attr( $ranklance_pt->name ); ?>"
							<?php checked( empty( $ranklance_included ) || in_array( $ranklance_pt->name, $ranklance_included, true ) ); ?> />
						<?php echo esc_html( $ranklance_pt->labels->name ); ?>
					</label>
				<?php endforeach; ?>
				<p class="description"><?php esc_html_e( 'Leave all checked to include every public post type.', 'ranklance' ); ?></p>
			</td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'Images', 'ranklance' ); ?></th>
			<td>
				<label><input type="checkbox" name="sitemap_include_images" value="1" <?php checked( (bool) $settings->get( 'sitemap.include_images', true ) ); ?> /> <?php esc_html_e( 'Add featured-image entries (<image:image>)', 'ranklance' ); ?></label>
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="sitemap_excluded_urls"><?php esc_html_e( 'Excluded URLs', 'ranklance' ); ?></label></th>
			<td>
				<textarea id="sitemap_excluded_urls" name="sitemap_excluded_urls" rows="4" class="large-text"><?php echo esc_textarea( implode( "\n", (array) $settings->get( 'sitemap.excluded_urls', array() ) ) ); ?></textarea>
				<p class="description"><?php esc_html_e( 'One URL per line to exclude from the sitemap.', 'ranklance' ); ?></p>
			</td>
		</tr>
	</table>
	<p>
		<a href="<?php echo esc_url( home_url( '/sitemap.xml' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'View sitemap →', 'ranklance' ); ?></a>
	</p>
</div>
