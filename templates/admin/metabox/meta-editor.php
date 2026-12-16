<?php
/**
 * Classic editor metabox template for SEO title and description.
 *
 * Provides text inputs for the custom SEO title and meta description
 * with a live SERP preview showing how the page appears in Google.
 *
 * @package Ranklance
 * @since   1.0.0
 *
 * @var string $ranklance_meta_title       Current custom SEO title.
 * @var string $ranklance_meta_description Current custom meta description.
 * @var string $ranklance_focus_keyword    Current focus keyword.
 * @var string $ranklance_post_title       Current post title.
 * @var string $ranklance_site_name        Site name from bloginfo.
 */

use Ranklance\SEO\Meta_Editor;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template file; variables are passed in scope, not true globals.
?>
<?php wp_nonce_field( Meta_Editor::NONCE_ACTION, Meta_Editor::NONCE_NAME ); ?>

<div class="ranklance-meta-editor-wrap">

	<label for="ranklance-meta-title">
		<?php esc_html_e( 'SEO Title', 'ranklance' ); ?>
	</label>
	<input
		type="text"
		id="ranklance-meta-title"
		name="ranklance_meta_title"
		value="<?php echo esc_attr( $ranklance_meta_title ); ?>"
		placeholder="<?php echo esc_attr( $ranklance_post_title ); ?>"
	/>
	<span id="ranklance-title-counter" class="ranklance-char-count"></span>
	<p class="ranklance-help-text">
		<?php esc_html_e( 'Leave blank to use the post title. Recommended: under 60 characters.', 'ranklance' ); ?>
	</p>

	<label for="ranklance-meta-description">
		<?php esc_html_e( 'Meta Description', 'ranklance' ); ?>
	</label>
	<textarea
		id="ranklance-meta-description"
		name="ranklance_meta_description"
		rows="3"
		placeholder="<?php esc_attr_e( 'Enter a meta description for search engines...', 'ranklance' ); ?>"
	><?php echo esc_textarea( $ranklance_meta_description ); ?></textarea>
	<span id="ranklance-desc-counter" class="ranklance-char-count"></span>
	<p class="ranklance-help-text">
		<?php esc_html_e( 'Recommended: 120-160 characters.', 'ranklance' ); ?>
	</p>

	<label for="ranklance-focus-keyword">
		<?php esc_html_e( 'Focus keyword', 'ranklance' ); ?>
	</label>
	<input
		type="text"
		id="ranklance-focus-keyword"
		name="ranklance_focus_keyword"
		value="<?php echo esc_attr( $ranklance_focus_keyword ); ?>"
	/>
	<p class="ranklance-help-text">
		<?php esc_html_e( 'The main search phrase this page should rank for. Used by the AEO score.', 'ranklance' ); ?>
	</p>

	<fieldset class="ranklance-robots-fieldset">
		<legend><?php esc_html_e( 'Search Engine Directives', 'ranklance' ); ?></legend>

		<?php
		$ranklance_noindex  = (bool) get_post_meta( $post->ID, \Ranklance\SEO\Robots_Meta::META_NOINDEX, true );
		$ranklance_nofollow = (bool) get_post_meta( $post->ID, \Ranklance\SEO\Robots_Meta::META_NOFOLLOW, true );
		?>

		<label for="ranklance-noindex">
			<input
				type="checkbox"
				id="ranklance-noindex"
				name="ranklance_noindex"
				value="1"
				<?php checked( $ranklance_noindex ); ?>
			/>
			<?php esc_html_e( 'Discourage search engines from indexing this page (noindex)', 'ranklance' ); ?>
		</label>

		<label for="ranklance-nofollow">
			<input
				type="checkbox"
				id="ranklance-nofollow"
				name="ranklance_nofollow"
				value="1"
				<?php checked( $ranklance_nofollow ); ?>
			/>
			<?php esc_html_e( 'Tell search engines not to follow links on this page (nofollow)', 'ranklance' ); ?>
		</label>
	</fieldset>

	<div class="ranklance-serp-section">
		<div class="ranklance-serp-header">
			<strong><?php esc_html_e( 'SERP Preview', 'ranklance' ); ?></strong>
			<div class="ranklance-serp-toggle-classic">
				<button type="button" class="ranklance-serp-toggle-btn active" data-mode="desktop">
					<?php esc_html_e( 'Desktop', 'ranklance' ); ?>
				</button>
				<button type="button" class="ranklance-serp-toggle-btn" data-mode="mobile">
					<?php esc_html_e( 'Mobile', 'ranklance' ); ?>
				</button>
			</div>
		</div>

		<?php
		$ranklance_display_title   = '' !== $ranklance_meta_title ? $ranklance_meta_title : $ranklance_post_title;
		$ranklance_title_with_site = $ranklance_display_title . ' — ' . $ranklance_site_name;
		?>
		<div class="ranklance-serp-preview ranklance-serp-desktop">
			<div class="ranklance-serp-url"><?php echo esc_html( get_permalink() ); ?></div>
			<div class="ranklance-serp-title"><?php echo esc_html( $ranklance_title_with_site ); ?></div>
			<div class="ranklance-serp-description">
				<?php
				if ( '' !== $ranklance_meta_description ) {
					echo esc_html( $ranklance_meta_description );
				} else {
					esc_html_e( 'No meta description set. Search engines will use content from your page.', 'ranklance' );
				}
				?>
			</div>
		</div>
	</div>

</div>
