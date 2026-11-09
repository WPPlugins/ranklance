<?php
/**
 * LLMs.txt content generator.
 *
 * Formats site content into llms.txt and llms-full.txt files following
 * the llmstxt.org specification. Provides utility methods for diffing
 * and validating the generated output.
 *
 * @package Ranklance\Agents
 * @since   1.1.0
 */

declare( strict_types=1 );
namespace Ranklance\Agents;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Llms_Txt_Generator
 *
 * Static helper that builds llms.txt and llms-full.txt content from
 * structured entry arrays. Does not perform database queries or
 * side effects — pure transformation logic.
 *
 * @since 1.1.0
 */
class Llms_Txt_Generator {

	/**
	 * Generates the standard llms.txt content per llmstxt.org spec.
	 *
	 * Produces a Markdown document with site heading, tagline, description,
	 * and entries grouped by post type under ## sections.
	 *
	 * @since 1.1.0
	 *
	 * @param array  $entries          Ordered content entries with title, url, type, description keys.
	 * @param string $site_name        Site name for the # heading.
	 * @param string $site_description Site tagline for the > blockquote.
	 * @return string Formatted llms.txt content.
	 */
	public static function generate_llms_txt( array $entries, string $site_name, string $site_description ): string {
		$lines = array();

		// Site heading.
		$lines[] = '# ' . $site_name;
		$lines[] = '';

		// Site tagline as blockquote.
		if ( '' !== $site_description ) {
			$lines[] = '> ' . $site_description;
			$lines[] = '';
		}

		// Group entries by post type.
		$grouped = self::group_by_type( $entries );

		foreach ( $grouped as $type => $type_entries ) {
			$section_label = self::type_to_section_label( $type );
			$lines[]       = '## ' . $section_label;
			$lines[]       = '';

			foreach ( $type_entries as $entry ) {
				// Decode HTML entities: this is a plain-text file, so em dashes,
				// ellipses, and quotes must be real characters, not &mdash; / &hellip;.
				$title       = html_entity_decode( wp_strip_all_tags( (string) ( $entry['title'] ?? '' ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
				$description = isset( $entry['description'] ) && '' !== $entry['description']
					? ': ' . html_entity_decode( wp_strip_all_tags( (string) $entry['description'] ), ENT_QUOTES | ENT_HTML5, 'UTF-8' )
					: '';

				$lines[] = '- [' . $title . '](' . $entry['url'] . ')' . $description;
			}

			$lines[] = '';
		}

		return implode( "\n", $lines );
	}

	/**
	 * Generates the full-content llms-full.txt with complete Markdown bodies.
	 *
	 * Each entry includes the full post content converted from HTML to
	 * Markdown, separated by horizontal rules.
	 *
	 * @since 1.1.0
	 *
	 * @param array  $entries          Ordered content entries with title, url, type, description, content keys.
	 * @param string $site_name        Site name for the # heading.
	 * @param string $site_description Site tagline for the > blockquote.
	 * @return string Formatted llms-full.txt content.
	 */
	public static function generate_llms_full_txt( array $entries, string $site_name, string $site_description ): string {
		$lines = array();

		// Site heading.
		$lines[] = '# ' . $site_name;
		$lines[] = '';

		// Site tagline as blockquote.
		if ( '' !== $site_description ) {
			$lines[] = '> ' . $site_description;
			$lines[] = '';
		}

		foreach ( $entries as $entry ) {
			$lines[] = '---';
			$lines[] = '';
			$lines[] = '## ' . $entry['title'];
			$lines[] = '';
			$lines[] = 'URL: ' . $entry['url'];
			$lines[] = '';

			$content = isset( $entry['content'] ) ? $entry['content'] : '';

			if ( '' !== $content ) {
				$markdown = self::html_to_markdown( $content );
				$lines[]  = $markdown;
				$lines[]  = '';
			}
		}

		return implode( "\n", $lines );
	}

	/**
	 * Computes a simple line-by-line diff between old and new content.
	 *
	 * Produces output with - prefixes for removed lines and + prefixes
	 * for added lines. Unchanged lines are omitted for brevity.
	 *
	 * @since 1.1.0
	 *
	 * @param string $old Previous content.
	 * @param string $new Updated content.
	 * @return string Diff output with +/- prefixed lines.
	 */
	public static function compute_diff( string $old, string $new ): string {
		$old_lines = explode( "\n", $old );
		$new_lines = explode( "\n", $new );

		$old_set = array_flip( $old_lines );
		$new_set = array_flip( $new_lines );

		$diff_lines = array();

		// Lines removed from old content.
		foreach ( $old_lines as $line ) {
			if ( ! isset( $new_set[ $line ] ) ) {
				$diff_lines[] = '- ' . $line;
			}
		}

		// Lines added in new content.
		foreach ( $new_lines as $line ) {
			if ( ! isset( $old_set[ $line ] ) ) {
				$diff_lines[] = '+ ' . $line;
			}
		}

		return implode( "\n", $diff_lines );
	}

	/**
	 * Converts HTML content to simplified Markdown.
	 *
	 * Handles headings (h1-h6 to #), links to [text](url), images to
	 * alt text descriptions, and lists to dash-prefixed lines. Strips
	 * all remaining HTML tags after conversion.
	 *
	 * @since 1.1.0
	 *
	 * @param string $html Raw HTML content.
	 * @return string Simplified Markdown output.
	 */
	public static function html_to_markdown( string $html ): string {
		// Normalize line endings.
		$text = str_replace( array( "\r\n", "\r" ), "\n", $html );

		// Convert headings h1-h6 to Markdown heading syntax.
		for ( $i = 6; $i >= 1; $i-- ) {
			$prefix = str_repeat( '#', $i );
			$text   = preg_replace(
				'/<h' . $i . '[^>]*>(.*?)<\/h' . $i . '>/is',
				"\n" . $prefix . ' $1' . "\n",
				$text
			);
		}

		// Convert links to Markdown [text](url) format.
		$text = preg_replace(
			'/<a\s[^>]*href=["\']([^"\']*)["\'][^>]*>(.*?)<\/a>/is',
			'[$2]($1)',
			$text
		);

		// Convert images to alt text descriptions.
		$text = preg_replace(
			'/<img\s[^>]*alt=["\']([^"\']*)["\'][^>]*\/?>/is',
			'$1',
			$text
		);

		// Remove images without alt text.
		$text = preg_replace( '/<img[^>]*\/?>/is', '', $text );

		// Convert unordered list items.
		$text = preg_replace( '/<li[^>]*>(.*?)<\/li>/is', '- $1', $text );

		// Convert paragraphs to double newlines.
		$text = preg_replace( '/<p[^>]*>(.*?)<\/p>/is', "\n\n" . '$1' . "\n\n", $text );

		// Convert line breaks.
		$text = preg_replace( '/<br\s*\/?>/i', "\n", $text );

		// Strip all remaining HTML tags.
		$text = wp_strip_all_tags( $text );

		// Collapse multiple blank lines into a maximum of two.
		$text = preg_replace( '/\n{3,}/', "\n\n", $text );

		return trim( $text );
	}

	/**
	 * Validates that generated content follows the llmstxt.org structure.
	 *
	 * Checks for the required # heading and at least one ## section.
	 * Returns an empty array if the content is valid.
	 *
	 * @since 1.1.0
	 *
	 * @param string $content Generated llms.txt content to validate.
	 * @return string[] Array of validation error messages, empty if valid.
	 */
	public static function validate_format( string $content ): array {
		$errors = array();

		if ( '' === trim( $content ) ) {
			$errors[] = 'Content is empty.';
			return $errors;
		}

		// Must start with a # heading.
		if ( 1 !== preg_match( '/^# .+/m', $content ) ) {
			$errors[] = 'Missing required top-level # heading.';
		}

		// Must have at least one ## section.
		if ( 1 !== preg_match( '/^## .+/m', $content ) ) {
			$errors[] = 'Missing required ## section heading.';
		}

		return $errors;
	}

	/**
	 * Groups entries by their post type for section rendering.
	 *
	 * @since 1.1.0
	 *
	 * @param array<int, array{type: string}> $entries Content entries with type key.
	 * @return array<string, array<int, array>> Entries grouped by type string.
	 */
	private static function group_by_type( array $entries ): array {
		$grouped = array();

		foreach ( $entries as $entry ) {
			$type = $entry['type'] ?? 'page';

			if ( ! isset( $grouped[ $type ] ) ) {
				$grouped[ $type ] = array();
			}

			$grouped[ $type ][] = $entry;
		}

		// Ensure consistent ordering: pages first, posts second, products last.
		$order  = array( 'page', 'post', 'product' );
		$sorted = array();

		foreach ( $order as $type ) {
			if ( isset( $grouped[ $type ] ) ) {
				$sorted[ $type ] = $grouped[ $type ];
				unset( $grouped[ $type ] );
			}
		}

		// Append any remaining custom post types.
		foreach ( $grouped as $type => $type_entries ) {
			$sorted[ $type ] = $type_entries;
		}

		return $sorted;
	}

	/**
	 * Converts a post type slug to a human-readable section label.
	 *
	 * @since 1.1.0
	 *
	 * @param string $type WordPress post type slug.
	 * @return string Section heading label.
	 */
	private static function type_to_section_label( string $type ): string {
		return match ( $type ) {
			'page'    => 'Pages',
			'post'    => 'Posts',
			'product' => 'Products',
			default   => ucfirst( str_replace( array( '_', '-' ), ' ', $type ) ),
		};
	}
}
