<?php
/**
 * Title & meta-description template resolver.
 *
 * Provides per-post-type default title/description templates with token
 * substitution. Sits between an explicit per-post value and the WordPress
 * default in the precedence chain:
 *
 *   per-post explicit meta  >  post-type template (this class)  >  WP default
 *
 * Templates are stored under `meta.templates[<post_type>]` in the single
 * serialized `ranklance_settings` option. Callers (Meta_Frontend) only use the
 * resolved value when no explicit per-post value is set.
 *
 * @package Ranklance\SEO
 * @since   1.6.0
 */

declare( strict_types=1 );

namespace Ranklance\SEO;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Meta_Template_Resolver
 *
 * @since 1.6.0
 */
class Meta_Template_Resolver {

	/**
	 * Supported template tokens, for the settings UI help text.
	 *
	 * @since 1.6.0
	 * @var array<string, string>
	 */
	const TOKENS = array(
		'%title%'       => 'The post or page title',
		'%sitename%'    => 'The site name',
		'%tagline%'     => 'The site tagline',
		'%sep%'         => 'The title separator',
		'%category%'    => 'The primary category (posts)',
		'%excerpt%'     => 'The post excerpt',
		'%author%'      => 'The author display name',
		'%currentyear%' => 'The current year',
	);

	/**
	 * Resolves the title template for a post, or '' when none is configured.
	 *
	 * @since 1.6.0
	 *
	 * @param \WP_Post $post Post to resolve against.
	 * @return string Resolved title, or empty string when no template is set.
	 */
	public static function resolve_title( \WP_Post $post ): string {
		$template = self::get_template( $post->post_type, 'title' );

		return '' === $template ? '' : self::resolve( $template, $post );
	}

	/**
	 * Resolves the description template for a post, or '' when none is configured.
	 *
	 * @since 1.6.0
	 *
	 * @param \WP_Post $post Post to resolve against.
	 * @return string Resolved description, or empty string when no template is set.
	 */
	public static function resolve_description( \WP_Post $post ): string {
		$template = self::get_template( $post->post_type, 'description' );

		return '' === $template ? '' : self::resolve( $template, $post );
	}

	/**
	 * Data the editor needs to preview this post type's templates live.
	 *
	 * Returns the raw title/description templates plus every token except
	 * %title% and %excerpt%, resolved for the post being edited; the editor
	 * fills those two from what the author is typing (meta-template.js).
	 *
	 * @since 2.1.1
	 *
	 * @param \WP_Post|null $post      Post being edited (null on a blank screen).
	 * @param string        $post_type Post type slug.
	 * @return array{templates: array{title: string, description: string}, tokens: array<string, string>}
	 */
	public static function editor_data( ?\WP_Post $post, string $post_type ): array {
		return array(
			'templates' => array(
				'title'       => self::get_template( $post_type, 'title' ),
				'description' => self::get_template( $post_type, 'description' ),
			),
			'tokens'    => array(
				'sitename'    => get_bloginfo( 'name' ),
				'tagline'     => get_bloginfo( 'description' ),
				'sep'         => self::get_separator(),
				'category'    => null !== $post ? self::primary_category( $post ) : '',
				'author'      => null !== $post ? (string) get_the_author_meta( 'display_name', (int) $post->post_author ) : '',
				'currentyear' => gmdate( 'Y' ),
			),
		);
	}

	/**
	 * Reads a stored template string for a post type + field.
	 *
	 * @since 1.6.0
	 *
	 * @param string $post_type Post type slug.
	 * @param string $field     'title' or 'description'.
	 * @return string Template string, or '' when unset.
	 */
	public static function get_template( string $post_type, string $field ): string {
		$settings = get_option( \Ranklance\Settings::OPTION_KEY, array() );

		if ( ! is_array( $settings ) ) {
			return '';
		}

		return isset( $settings['meta']['templates'][ $post_type ][ $field ] )
			? (string) $settings['meta']['templates'][ $post_type ][ $field ]
			: '';
	}

	/**
	 * Substitutes tokens in a template against a post.
	 *
	 * Collapses whitespace and strips separator artifacts left by tokens that
	 * resolve to an empty string (e.g. a post with no category), so templates
	 * degrade cleanly.
	 *
	 * @since 1.6.0
	 *
	 * @param string   $template Raw template containing tokens.
	 * @param \WP_Post $post     Post to resolve against.
	 * @return string Resolved, cleaned string.
	 */
	public static function resolve( string $template, \WP_Post $post ): string {
		$separator = self::get_separator();

		$replacements = array(
			'%title%'       => get_the_title( $post ),
			'%sitename%'    => get_bloginfo( 'name' ),
			'%tagline%'     => get_bloginfo( 'description' ),
			'%sep%'         => $separator,
			'%category%'    => self::primary_category( $post ),
			'%excerpt%'     => self::excerpt( $post ),
			'%author%'      => get_the_author_meta( 'display_name', (int) $post->post_author ),
			'%currentyear%' => gmdate( 'Y' ),
		);

		$output = strtr( $template, $replacements );

		// Collapse runs of whitespace introduced by empty tokens.
		$output = (string) preg_replace( '/\s+/', ' ', $output );

		// Strip leading/trailing separator artifacts (e.g. "%category% %sep% %title%"
		// on a category-less post would otherwise leave a leading "| ").
		$sep_trim = trim( $separator );
		if ( '' !== $sep_trim ) {
			$quoted = preg_quote( $sep_trim, '/' );
			$output = (string) preg_replace( '/^(?:\s*' . $quoted . '\s*)+|(?:\s*' . $quoted . '\s*)+$/', '', $output );
		}

		return trim( $output );
	}

	/**
	 * Returns the configured title separator.
	 *
	 * @since 1.6.0
	 *
	 * @return string Separator string (default " | ").
	 */
	private static function get_separator(): string {
		$settings = get_option( \Ranklance\Settings::OPTION_KEY, array() );
		$sep      = is_array( $settings ) && isset( $settings['general']['title_separator'] )
			? (string) $settings['general']['title_separator']
			: ' | ';

		return '' === $sep ? ' | ' : $sep;
	}

	/**
	 * Returns the post's primary (first) category name, or ''.
	 *
	 * @since 1.6.0
	 *
	 * @param \WP_Post $post Post object.
	 * @return string Category name, or empty string.
	 */
	private static function primary_category( \WP_Post $post ): string {
		if ( 'post' !== $post->post_type ) {
			return '';
		}

		$categories = get_the_category( $post->ID );

		return empty( $categories ) ? '' : (string) $categories[0]->name;
	}

	/**
	 * Returns the post excerpt for the %excerpt% token, or ''.
	 *
	 * @since 1.6.0
	 *
	 * @param \WP_Post $post Post object.
	 * @return string Excerpt text, or empty string.
	 */
	private static function excerpt( \WP_Post $post ): string {
		$excerpt = get_the_excerpt( $post );

		return is_string( $excerpt ) ? trim( wp_strip_all_tags( $excerpt ) ) : '';
	}
}
