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
	<h2><?php esc_html_e( 'Organization Schema', 'ranklance' ); ?></h2>
	<table class="form-table">
		<tr>
			<th scope="row"><label for="schema_org_name"><?php esc_html_e( 'Organization Name', 'ranklance' ); ?></label></th>
			<td><input type="text" id="schema_org_name" name="org_name" class="regular-text" value="<?php echo esc_attr( $settings->get( 'schema.org_name', '' ) ); ?>" /></td>
		</tr>
		<tr>
			<th scope="row"><label for="schema_org_logo"><?php esc_html_e( 'Logo URL', 'ranklance' ); ?></label></th>
			<td><input type="url" id="schema_org_logo" name="org_logo" class="large-text" value="<?php echo esc_url( $settings->get( 'schema.org_logo', '' ) ); ?>" /></td>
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
				<select id="schema_default_type" name="default_type">
					<option value="Article" <?php selected( $settings->get( 'schema.default_type', 'Article' ), 'Article' ); ?>><?php esc_html_e( 'Article', 'ranklance' ); ?></option>
					<option value="BlogPosting" <?php selected( $settings->get( 'schema.default_type' ), 'BlogPosting' ); ?>><?php esc_html_e( 'BlogPosting', 'ranklance' ); ?></option>
					<option value="" <?php selected( $settings->get( 'schema.default_type' ), '' ); ?>><?php esc_html_e( 'None', 'ranklance' ); ?></option>
				</select>
			</td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'Auto-generate', 'ranklance' ); ?></th>
			<td>
				<label><input type="checkbox" name="schema_breadcrumbs" value="1" <?php checked( $settings->get( 'schema.breadcrumbs', true ) ); ?> /> <?php esc_html_e( 'BreadcrumbList from page hierarchy', 'ranklance' ); ?></label><br />
				<label><input type="checkbox" name="schema_searchaction" value="1" <?php checked( $settings->get( 'schema.searchaction', true ) ); ?> /> <?php esc_html_e( 'WebSite + SearchAction (sitelinks search box)', 'ranklance' ); ?></label><br />
				<label><input type="checkbox" name="schema_validate_on_save" value="1" <?php checked( $settings->get( 'schema.validate_on_save', true ) ); ?> /> <?php esc_html_e( 'Validate schema on post save', 'ranklance' ); ?></label>
			</td>
		</tr>
	</table>
</div>
