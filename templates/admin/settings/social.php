<?php
/**
 * Settings tab partial: Social (Open Graph & Twitter Cards).
 *
 * Controls the default Open Graph image fallback, Twitter card type and
 * handle, and whether Ranklance defers Open Graph output to the theme.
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

$ranklance_twitter_card = (string) $settings->get( 'social.twitter_card', 'summary_large_image' );
?>

<div class="ranklance-card">
	<h2><?php esc_html_e( 'Open Graph', 'ranklance' ); ?></h2>
	<table class="form-table">
		<tr>
			<th scope="row"><label for="social_default_og_image"><?php esc_html_e( 'Default OG Image', 'ranklance' ); ?></label></th>
			<td>
				<input type="url" id="social_default_og_image" name="default_og_image" class="large-text" value="<?php echo esc_url( $settings->get( 'social.default_og_image', '' ) ); ?>" placeholder="https://example.com/social-image.jpg" />
				<p class="description"><?php esc_html_e( 'Used as the social sharing image for posts without a featured image. Recommended size: 1200×630px.', 'ranklance' ); ?></p>
			</td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'Theme Compatibility', 'ranklance' ); ?></th>
			<td>
				<label>
					<input type="checkbox" name="disable_og_tags" value="1" <?php checked( (bool) $settings->get( 'social.disable_og_tags', false ) ); ?> />
					<?php esc_html_e( 'Let my theme handle Open Graph tags', 'ranklance' ); ?>
				</label>
				<p class="description"><?php esc_html_e( 'Disables Ranklance Open Graph and Twitter Card output entirely. Enable this only if your theme already outputs these tags.', 'ranklance' ); ?></p>
			</td>
		</tr>
	</table>
</div>

<div class="ranklance-card">
	<h2><?php esc_html_e( 'Twitter / X Cards', 'ranklance' ); ?></h2>
	<table class="form-table">
		<tr>
			<th scope="row"><label for="social_twitter_card"><?php esc_html_e( 'Card Type', 'ranklance' ); ?></label></th>
			<td>
				<select id="social_twitter_card" name="twitter_card">
					<option value="summary_large_image" <?php selected( $ranklance_twitter_card, 'summary_large_image' ); ?>><?php esc_html_e( 'Summary with Large Image', 'ranklance' ); ?></option>
					<option value="summary" <?php selected( $ranklance_twitter_card, 'summary' ); ?>><?php esc_html_e( 'Summary', 'ranklance' ); ?></option>
				</select>
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="social_twitter_handle"><?php esc_html_e( 'Site Twitter Handle', 'ranklance' ); ?></label></th>
			<td>
				<input type="text" id="social_twitter_handle" name="twitter_handle" class="regular-text" value="<?php echo esc_attr( $settings->get( 'social.twitter_handle', '' ) ); ?>" placeholder="@yourhandle" />
				<p class="description"><?php esc_html_e( 'Output as twitter:site. The leading @ is optional.', 'ranklance' ); ?></p>
			</td>
		</tr>
	</table>
</div>
