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
		add_action( 'wp_head', array( $this, 'output_meta_description' ), 1 );
	}

	/**
	 * Filters the document title parts to use the custom SEO title.
	 *
	 * Replaces the 'title' part of the document title array when a custom
	 * SEO title is set for the current singular post. Does not affect
	 * archive, search, or other non-singular pages.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, string> $title_parts Document title parts.
	 * @return array<string, string> Modified title parts.
	 */
	public function filter_document_title( array $title_parts ): array {
		// In AEO-only coexistence mode, defer title output to the other SEO plugin.
		if ( Conflict_Detector::aeo_only_active() ) {
			return $title_parts;
		}

		if ( ! is_singular() ) {
			return $title_parts;
		}

		$post_id = get_queried_object_id();
		if ( 0 === $post_id ) {
			return $title_parts;
		}

		$custom_title = (string) get_post_meta( $post_id, Meta_Editor::META_TITLE, true );
		if ( '' !== $custom_title ) {
			$title_parts['title'] = $custom_title;

			return $title_parts;
		}

		// No explicit per-post title: fall back to the post-type template, if one
		// is configured. WordPress's own default applies when neither is set.
		$post = get_post( $post_id );
		if ( $post instanceof \WP_Post ) {
			$template_title = Meta_Template_Resolver::resolve_title( $post );
			if ( '' !== $template_title ) {
				$title_parts['title'] = $template_title;
			}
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
