<?php
/**
 * Settings tab partial: Schema.
 *
 * JSON-LD schema output toggle, Organization fields, and feature toggles.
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
	<h2><?php esc_html_e( 'Schema Output', 'ranklance' ); ?></h2>
	<table class="form-table">
		<tr>
			<th scope="row"><?php esc_html_e( 'Enable Schema', 'ranklance' ); ?></th>
			<td><label><input type="checkbox" name="schema_enabled" value="1" <?php checked( $settings->get( 'schema.enabled', true ) ); ?> /> <?php esc_html_e( 'Output JSON-LD structured data', 'ranklance' ); ?></label></td>
		</tr>
	</table>
</div>

<div class="ranklance-card">
	<h2><?php esc_html_e( 'Knowledge Graph', 'ranklance' ); ?></h2>
	<p class="description"><?php esc_html_e( 'Who this site represents. Search engines and AI assistants use this to identify you.', 'ranklance' ); ?></p>
	<?php $ranklance_org_logo = (string) $settings->get( 'schema.org_logo', '' ); ?>
	<table class="form-table">
		<tr>
			<th scope="row"><label for="schema_org_type"><?php esc_html_e( 'Entity Type', 'ranklance' ); ?></label></th>
			<td>
				<select id="schema_org_type" name="org_type">
					<option value="organization" <?php selected( $settings->get( 'schema.org_type', 'organization' ), 'organization' ); ?>><?php esc_html_e( 'Organization', 'ranklance' ); ?></option>
					<option value="person" <?php selected( $settings->get( 'schema.org_type', 'organization' ), 'person' ); ?>><?php esc_html_e( 'Person', 'ranklance' ); ?></option>
				</select>
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="schema_org_name"><?php esc_html_e( 'Name', 'ranklance' ); ?></label></th>
			<td>
				<input type="text" id="schema_org_name" name="org_name" class="regular-text" value="<?php echo esc_attr( $settings->get( 'schema.org_name', '' ) ); ?>" placeholder="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>" />
				<p class="description"><?php esc_html_e( 'Leave empty to use the site title.', 'ranklance' ); ?></p>
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="schema_org_logo"><?php esc_html_e( 'Logo URL', 'ranklance' ); ?></label></th>
			<td>
				<?php // type="text": a browser URL check would block the whole tab; the server skips a bad logo and saves the rest. ?>
				<input type="text" inputmode="url" id="schema_org_logo" name="org_logo" class="large-text" value="<?php echo esc_attr( $ranklance_org_logo ); ?>" placeholder="https://example.com/logo.png" />
				<?php if ( '' !== $ranklance_org_logo && ! \Ranklance\SEO\Schema_Output::is_valid_image_url( $ranklance_org_logo ) ) : ?>
					<p class="description ranklance-field-error"><?php esc_html_e( 'This is not a full image address, so it is left out of your schema. Enter one like https://example.com/logo.png.', 'ranklance' ); ?></p>
				<?php else : ?>
					<p class="description"><?php esc_html_e( 'Full image address. Leave empty to use the logo set in your theme. For a person, use a photo.', 'ranklance' ); ?></p>
				<?php endif; ?>
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="schema_org_url"><?php esc_html_e( 'Website URL', 'ranklance' ); ?></label></th>
			<td><input type="url" id="schema_org_url" name="org_url" class="large-text" value="<?php echo esc_url( $settings->get( 'schema.org_url', home_url() ) ); ?>" /></td>
		</tr>
		<tr>
			<th scope="row"><label for="schema_org_socials"><?php esc_html_e( 'Social Profile URLs', 'ranklance' ); ?></label></th>
			<td>
				<textarea id="schema_org_socials" name="org_socials" rows="4" class="large-text"><?php echo esc_textarea( implode( "\n", (array) $settings->get( 'schema.org_socials', array() ) ) ); ?></textarea>
				<p class="description"><?php esc_html_e( 'One URL per line (Facebook, Twitter, LinkedIn, etc.)', 'ranklance' ); ?></p>
			</td>
		</tr>
	</table>
</div>

<div class="ranklance-card">
	<h2><?php esc_html_e( 'Schema Features', 'ranklance' ); ?></h2>
	<table class="form-table">
		<tr>
			<th scope="row"><label for="schema_default_type"><?php esc_html_e( 'Default Post Schema', 'ranklance' ); ?></label></th>
			<td>
				<?php $ranklance_default_type = (string) $settings->get( 'schema.default_type', 'BlogPosting' ); ?>
				<select id="schema_default_type" name="default_type">
					<option value="BlogPosting" <?php selected( $ranklance_default_type, 'BlogPosting' ); ?>><?php esc_html_e( 'BlogPosting', 'ranklance' ); ?></option>
					<option value="Article" <?php selected( $ranklance_default_type, 'Article' ); ?>><?php esc_html_e( 'Article', 'ranklance' ); ?></option>
					<option value="" <?php selected( $ranklance_default_type, '' ); ?>><?php esc_html_e( 'None', 'ranklance' ); ?></option>
				</select>
				<p class="description"><?php esc_html_e( 'Schema type for blog posts.', 'ranklance' ); ?></p>
			</td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'Auto-generate', 'ranklance' ); ?></th>
			<td>
				<label><input type="checkbox" name="schema_breadcrumbs" value="1" <?php checked( $settings->get( 'schema.breadcrumbs', true ) ); ?> /> <?php esc_html_e( 'BreadcrumbList from page hierarchy', 'ranklance' ); ?></label><br />
				<label><input type="checkbox" name="schema_searchaction" value="1" <?php checked( $settings->get( 'schema.searchaction', true ) ); ?> /> <?php esc_html_e( 'WebSite + SearchAction (sitelinks search box)', 'ranklance' ); ?></label>
			</td>
		</tr>
	</table>
</div>
