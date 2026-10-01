<?php
/**
 * Settings tab partial: General.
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

$ranklance_post_types = get_post_types( array( 'public' => true ), 'objects' );

?>

<?php
/*
 * Site Verification section — removed because the meta tags are never output on the frontend.
 * GSC ownership is verified via OAuth; Bing via the Bing Webmaster Tools integration.
 * To restore: implement output in Meta_Frontend and uncomment below.
 *
 * <div class="ranklance-card">
 *     <h2><?php esc_html_e( 'Site Verification', 'ranklance' ); ?></h2>
 *     <table class="form-table">
 *         <tr>
 *             <th scope="row"><label for="verification_google"><?php esc_html_e( 'Google Verification Code', 'ranklance' ); ?></label></th>
 *             <td>
 *                 <input type="text" id="verification_google" name="verification_google" class="regular-text"
 *                     value="<?php echo esc_attr( $settings->get( 'general.verification_google', '' ) ); ?>"
 *                     placeholder="<?php esc_attr_e( 'e.g. google1234abcd', 'ranklance' ); ?>" />
 *                 <p class="description"><?php esc_html_e( 'Content value from the Google Search Console meta tag.', 'ranklance' ); ?></p>
 *             </td>
 *         </tr>
 *         <tr>
 *             <th scope="row"><label for="verification_bing"><?php esc_html_e( 'Bing Verification Code', 'ranklance' ); ?></label></th>
 *             <td>
 *                 <input type="text" id="verification_bing" name="verification_bing" class="regular-text"
 *                     value="<?php echo esc_attr( $settings->get( 'general.verification_bing', '' ) ); ?>" />
 *             </td>
 *         </tr>
 *     </table>
 * </div>
 */
?>

<div class="ranklance-card">
	<h2><?php esc_html_e( 'Title & Meta', 'ranklance' ); ?></h2>
	<table class="form-table">
		<tr>
			<th scope="row"><label for="title_separator"><?php esc_html_e( 'Title Separator', 'ranklance' ); ?></label></th>
			<td>
				<select id="title_separator" name="title_separator">
					<?php
					$separators = array( ' | ', ' - ', ' — ', ' · ', ' » ', ' : ' );
					$current    = $settings->get( 'general.title_separator', ' | ' );
					foreach ( $separators as $sep ) :
						?>
						<option value="<?php echo esc_attr( $sep ); ?>" <?php selected( $current, $sep ); ?>><?php echo esc_html( trim( $sep ) ); ?></option>
					<?php endforeach; ?>
				</select>
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="homepage_title"><?php esc_html_e( 'Homepage Title', 'ranklance' ); ?></label></th>
			<td>
				<input type="text" id="homepage_title" name="homepage_title" class="large-text"
					value="<?php echo esc_attr( $settings->get( 'general.homepage_title', '' ) ); ?>" />
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="homepage_description"><?php esc_html_e( 'Homepage Meta Description', 'ranklance' ); ?></label></th>
			<td>
				<textarea id="homepage_description" name="homepage_description" rows="3" class="large-text"><?php echo esc_textarea( $settings->get( 'general.homepage_description', '' ) ); ?></textarea>
			</td>
		</tr>
	</table>
</div>

<div class="ranklance-card">
	<h2><?php esc_html_e( 'Robots Defaults', 'ranklance' ); ?></h2>
	<table class="form-table">
		<tr>
			<th scope="row"><?php esc_html_e( 'Noindex', 'ranklance' ); ?></th>
			<td>
				<label><input type="checkbox" name="noindex_archives" value="1" <?php checked( $settings->get( 'general.noindex_archives' ) ); ?> /> <?php esc_html_e( 'Date archives', 'ranklance' ); ?></label><br />
				<label><input type="checkbox" name="noindex_categories" value="1" <?php checked( $settings->get( 'general.noindex_categories' ) ); ?> /> <?php esc_html_e( 'Category archives', 'ranklance' ); ?></label><br />
				<label><input type="checkbox" name="noindex_tags" value="1" <?php checked( $settings->get( 'general.noindex_tags' ) ); ?> /> <?php esc_html_e( 'Tag archives', 'ranklance' ); ?></label><br />
				<label><input type="checkbox" name="noindex_author" value="1" <?php checked( $settings->get( 'general.noindex_author' ) ); ?> /> <?php esc_html_e( 'Author archives', 'ranklance' ); ?></label>
			</td>
		</tr>
	</table>
</div>

<div class="ranklance-card">
	<h2><?php esc_html_e( 'Knowledge Graph', 'ranklance' ); ?></h2>
	<table class="form-table">
		<tr>
			<th scope="row"><label for="knowledge_type"><?php esc_html_e( 'Entity Type', 'ranklance' ); ?></label></th>
			<td>
				<select id="knowledge_type" name="knowledge_type">
					<option value="organization" <?php selected( $settings->get( 'general.knowledge_type', 'organization' ), 'organization' ); ?>><?php esc_html_e( 'Organization', 'ranklance' ); ?></option>
					<option value="person" <?php selected( $settings->get( 'general.knowledge_type' ), 'person' ); ?>><?php esc_html_e( 'Person', 'ranklance' ); ?></option>
				</select>
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="knowledge_name"><?php esc_html_e( 'Name', 'ranklance' ); ?></label></th>
			<td><input type="text" id="knowledge_name" name="knowledge_name" class="regular-text" value="<?php echo esc_attr( $settings->get( 'general.knowledge_name', '' ) ); ?>" /></td>
		</tr>
		<tr>
			<th scope="row"><label for="knowledge_logo"><?php esc_html_e( 'Logo URL', 'ranklance' ); ?></label></th>
			<td><input type="url" id="knowledge_logo" name="knowledge_logo" class="large-text" value="<?php echo esc_url( $settings->get( 'general.knowledge_logo', '' ) ); ?>" /></td>
		</tr>
	</table>
</div>

<?php
/*
 * "Include in SEO Analysis" (general.post_types) — removed because nothing reads this key.
 * The crawler uses crawler.post_types (Settings → Crawler → Post Types to Crawl) instead.
 * To restore: wire general.post_types into the relevant feature, then uncomment below.
 *
 * <div class="ranklance-card">
 *     <h2><?php esc_html_e( 'Post Types', 'ranklance' ); ?></h2>
 *     <table class="form-table">
 *         <tr>
 *             <th scope="row"><?php esc_html_e( 'Include in SEO Analysis', 'ranklance' ); ?></th>
 *             <td>
 *                 <?php
 *                 foreach ( $ranklance_post_types as $pt ) :
 *                     if ( 'attachment' === $pt->name ) { continue; }
 *                 ?>
 *                 <label>
 *                     <input type="checkbox" name="post_types[]" value="<?php echo esc_attr( $pt->name ); ?>"
 *                         <?php checked( in_array( $pt->name, $enabled_types, true ) ); ?> />
 *                     <?php echo esc_html( $pt->label ); ?>
 *                 </label><br />
 *                 <?php endforeach; ?>
 *             </td>
 *         </tr>
 *     </table>
 * </div>
 */
?>
