<?php
/**
 * Frontend meta tag output for SEO title and description.
 *
 * Overrides the document title and injects a meta description tag
 * on the frontend when custom values are set via the meta editor.
 *
 * @package Ranklance\SEO
 * @since   1.0.0
 */

declare( strict_types=1 );
namespace Ranklance\SEO;
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Meta_Frontend
 *
 * Hooks into WordPress title generation and wp_head to output
 * custom SEO titles and meta descriptions set by the editor.
 *
 * @since 1.0.0
 */
class Meta_Frontend {

	/**
	 * Registers frontend hooks for meta tag output.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_filter( 'document_title_parts', array( $this, 'filter_document_title' ) );
		add_filter( 'pre_get_document_title', array( $this, 'filter_homepage_title' ), 20 );
		add_action( 'wp_head', array( $this, 'output_meta_description' ), 1 );
	}

	/**
	 * Returns a General-tab setting for the homepage, or '' when not on it.
	 *
	 * Applies on the front page only (latest posts or a static page), not on
	 * a separate posts page. A static front page's own SEO field wins, so
	 * the setting is a fallback for it rather than an override.
	 *
	 * @since 2.1.1
	 *
	 * @param string $field    'title' or 'description'.
	 * @param string $meta_key Per-post meta key that takes precedence.
	 * @return string The homepage value to use, or ''.
	 */
	private function homepage_value( string $field, string $meta_key ): string {
		if ( Conflict_Detector::aeo_only_active() || ! is_front_page() ) {
			return '';
		}

		$post_id = is_singular() ? get_queried_object_id() : 0;
		if ( $post_id > 0 && '' !== (string) get_post_meta( $post_id, $meta_key, true ) ) {
			return '';
		}

		$settings = get_option( \Ranklance\Settings::OPTION_KEY, array() );

		return is_array( $settings ) ? trim( (string) ( $settings['general'][ 'homepage_' . $field ] ?? '' ) ) : '';
	}

	/**
	 * Uses the General-tab "Homepage Title" as the full homepage <title>.
	 *
	 * Hooked to pre_get_document_title so WordPress does not append the
	 * site tagline; returning '' leaves the normal title logic in place.
	 *
	 * @since 2.1.1
	 *
	 * @param string $title Title so far ('' unless another plugin set one).
	 * @return string Homepage title, or $title unchanged.
	 */
	public function filter_homepage_title( string $title ): string {
		$homepage_title = $this->homepage_value( 'title', Meta_Editor::META_TITLE );
		if ( '' !== $homepage_title ) {
			return $homepage_title;
		}

		// Another SEO plugin's early title would skip document_title_parts, where
		// the per-post title and template apply; clear it so ours wins in Full Mode.
		return '' !== $this->singular_title() ? '' : $title;
	}

	/**
	 * Ranklance's title for the current singular page: per-post SEO title,
	 * else the post-type template, else ''. Always '' in AEO-only mode.
	 *
	 * @since 2.2.0
	 *
	 * @return string Title part to use, or '' to leave the title alone.
	 */
	private function singular_title(): string {
		if ( Conflict_Detector::aeo_only_active() || ! is_singular() ) {
			return '';
		}

		$post_id = get_queried_object_id();
		if ( 0 === $post_id ) {
			return '';
		}

		$custom_title = (string) get_post_meta( $post_id, Meta_Editor::META_TITLE, true );
		if ( '' !== $custom_title ) {
			return $custom_title;
		}

		$post = get_post( $post_id );

		return $post instanceof \WP_Post ? Meta_Template_Resolver::resolve_title( $post ) : '';
	}

	/**
	 * Filters the document title parts to use the custom SEO title.
	 *
	 * Replaces the 'title' part of the document title array when a custom
	 * SEO title or a title template applies to the current singular post.
	 * That value is the complete title (use %sitename% to include the site
	 * name), so WordPress's own site name and tagline parts are dropped;
	 * otherwise a "%title% | %sitename%" template would show the site name
	 * twice. The "Page 2" part stays. Does not affect archive, search, or
	 * other non-singular pages.
	 *
	 * @since 1.0.0
	 * @since 2.1.0 Drops the site and tagline parts when it sets the title.
	 *
	 * @param array<string, string> $title_parts Document title parts.
	 * @return array<string, string> Modified title parts.
	 */
	public function filter_document_title( array $title_parts ): array {
		// WordPress's own default applies when neither a per-post title nor a template is set.
		$title = $this->singular_title();
		if ( '' !== $title ) {
			$title_parts['title'] = $title;
			unset( $title_parts['site'], $title_parts['tagline'] );
		}

		return $title_parts;
	}

	/**
	 * Outputs the meta description tag in wp_head when a custom value is set.
	 *
	 * Fires at priority 1 so it appears early in the head. Only outputs
	 * on singular pages with a custom description set via the meta editor.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function output_meta_description(): void {
		// In AEO-only coexistence mode, suppress Ranklance's meta description.
		if ( Conflict_Detector::aeo_only_active() ) {
			return;
		}

		// General-tab "Homepage Meta Description" (front page; the page's own value wins).
		$homepage_description = $this->homepage_value( 'description', Meta_Editor::META_DESCRIPTION );
		if ( '' !== $homepage_description ) {
			printf( '<meta name="description" content="%s" />' . "\n", esc_attr( $homepage_description ) );
			return;
		}

		if ( ! is_singular() ) {
			return;
		}

		$post_id = get_queried_object_id();
		if ( 0 === $post_id ) {
			return;
		}

		$description = (string) get_post_meta( $post_id, Meta_Editor::META_DESCRIPTION, true );

		if ( '' === $description ) {
			// No explicit per-post description: fall back to the post-type template.
			$post = get_post( $post_id );
			if ( $post instanceof \WP_Post ) {
				$description = Meta_Template_Resolver::resolve_description( $post );
			}
		}

		if ( '' === $description ) {
			return;
		}

		printf(
			'<meta name="description" content="%s" />' . "\n",
			esc_attr( $description )
		);
	}
}
