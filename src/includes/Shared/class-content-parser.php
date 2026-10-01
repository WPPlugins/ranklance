<?php
/**
 * Extracts structured data from HTML content for agent analysis.
 *
 * Multiple agents (AEO Scorer, On-Page Advisor, Content Refresh, Content Writer)
 * need to parse HTML into headings, paragraphs, lists, tables, and entities.
 * This shared utility prevents divergence between agent implementations.
 *
 * @package Ranklance\Shared
 * @since   1.1.0
 */

declare( strict_types=1 );
namespace Ranklance\Shared;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Content_Parser
 *
 * @since 1.1.0
 */
class Content_Parser {

	/**
	 * Parses HTML content into a structured analysis array.
	 *
	 * @since 1.1.0
	 *
	 * @param string $html Raw HTML content (post_content).
	 * @return array<string, mixed> Structured content analysis.
	 */
	public static function parse( string $html ): array {
		$text = wp_strip_all_tags( $html );

		return array(
			'headings'   => self::extract_headings( $html ),
			'paragraphs' => self::extract_paragraphs( $html ),
			'lists'      => self::count_lists( $html ),
			'tables'     => self::count_tables( $html ),
			'images'     => self::extract_images( $html ),
			'links'      => self::extract_links( $html ),
			'word_count' => self::count_words( $text ),
			'plain_text' => $text,
			'first_200'  => self::get_first_n_words( $text, 200 ),
			'has_faq'    => self::detect_faq( $html ),
			'has_howto'  => self::detect_howto( $html ),
		);
	}

	/**
	 * Extracts all heading tags with their level and text content.
	 *
	 * @since 1.1.0
	 *
	 * @param string $html Raw HTML.
	 * @return array<int, array{level: int, text: string}> Headings in document order.
	 */
	public static function extract_headings( string $html ): array {
		$headings = array();

		if ( preg_match_all( '/<h([1-6])[^>]*>(.*?)<\/h\1>/si', $html, $matches, PREG_SET_ORDER ) ) {
			foreach ( $matches as $match ) {
				$headings[] = array(
					'level' => (int) $match[1],
					'text'  => wp_strip_all_tags( $match[2] ),
				);
			}
		}

		return $headings;
	}

	/**
	 * Extracts paragraph text content.
	 *
	 * @since 1.1.0
	 *
	 * @param string $html Raw HTML.
	 * @return string[] Paragraph texts in document order.
	 */
	public static function extract_paragraphs( string $html ): array {
		$paragraphs = array();

		if ( preg_match_all( '/<p[^>]*>(.*?)<\/p>/si', $html, $matches ) ) {
			foreach ( $matches[1] as $content ) {
				$text = trim( wp_strip_all_tags( $content ) );
				if ( '' !== $text ) {
					$paragraphs[] = $text;
				}
			}
		}

		return $paragraphs;
	}

	/**
	 * Counts ordered and unordered lists.
	 *
	 * @since 1.1.0
	 *
	 * @param string $html Raw HTML.
	 * @return array{ordered: int, unordered: int, total: int}
	 */
	public static function count_lists( string $html ): array {
		$ordered   = preg_match_all( '/<ol[\s>]/i', $html );
		$unordered = preg_match_all( '/<ul[\s>]/i', $html );

		return array(
			'ordered'   => $ordered,
			'unordered' => $unordered,
			'total'     => $ordered + $unordered,
		);
	}

	/**
	 * Counts HTML tables.
	 *
	 * @since 1.1.0
	 *
	 * @param string $html Raw HTML.
	 * @return int Number of tables found.
	 */
	public static function count_tables( string $html ): int {
		return preg_match_all( '/<table[\s>]/i', $html );
	}

	/**
	 * Extracts image src and alt attributes.
	 *
	 * @since 1.1.0
	 *
	 * @param string $html Raw HTML.
	 * @return array<int, array{src: string, alt: string}> Images in document order.
	 */
	public static function extract_images( string $html ): array {
		$images = array();

		if ( preg_match_all( '/<img[^>]+>/i', $html, $matches ) ) {
			foreach ( $matches[0] as $img_tag ) {
				$src = '';
				$alt = '';

				if ( preg_match( '/src=["\']([^"\']+)["\']/i', $img_tag, $src_match ) ) {
					$src = $src_match[1];
				}

				if ( preg_match( '/alt=["\']([^"\']*?)["\']/i', $img_tag, $alt_match ) ) {
					$alt = $alt_match[1];
				}

				$images[] = array(
					'src' => $src,
					'alt' => $alt,
				);
			}
		}

		return $images;
	}

	/**
	 * Extracts internal and external links with anchor text.
	 *
	 * @since 1.1.0
	 *
	 * @param string $html Raw HTML.
	 * @return array<int, array{href: string, text: string, is_internal: bool}>
	 */
	public static function extract_links( string $html ): array {
		$links    = array();
		$site_url = wp_parse_url( home_url(), PHP_URL_HOST );

		if ( preg_match_all( '/<a[^>]+href=["\']([^"\']+)["\'][^>]*>(.*?)<\/a>/si', $html, $matches, PREG_SET_ORDER ) ) {
			foreach ( $matches as $match ) {
				$href        = $match[1];
				$link_host   = wp_parse_url( $href, PHP_URL_HOST );
				$is_internal = ( null === $link_host ) || ( $link_host === $site_url );

				$links[] = array(
					'href'        => $href,
					'text'        => wp_strip_all_tags( $match[2] ),
					'is_internal' => $is_internal,
				);
			}
		}

		return $links;
	}

	/**
	 * Counts words in plain text.
	 *
	 * @since 1.1.0
	 *
	 * @param string $text Plain text (no HTML).
	 * @return int Word count.
	 */
	public static function count_words( string $text ): int {
		$text = preg_replace( '/\s+/', ' ', trim( $text ) );
		if ( '' === $text ) {
			return 0;
		}
		return str_word_count( $text );
	}

	/**
	 * Returns the first N words of text.
	 *
	 * @since 1.1.0
	 *
	 * @param string $text Plain text.
	 * @param int    $n    Number of words.
	 * @return string First N words.
	 */
	public static function get_first_n_words( string $text, int $n ): string {
		$words = preg_split( '/\s+/', trim( $text ), $n + 1 );

		if ( false === $words ) {
			return $text;
		}

		return implode( ' ', array_slice( $words, 0, $n ) );
	}

	/**
	 * Detects whether content contains FAQ patterns.
	 *
	 * @since 1.1.0
	 *
	 * @param string $html Raw HTML.
	 * @return bool True if FAQ structure detected.
	 */
	public static function detect_faq( string $html ): bool {
		// Check for FAQ-related headings.
		$faq_pattern = '/<h[2-4][^>]*>[^<]*(FAQ|Frequently Asked|Common Questions)[^<]*<\/h[2-4]>/i';
		if ( preg_match( $faq_pattern, $html ) ) {
			return true;
		}

		// Check for question-patterned headings (3+ questions = FAQ).
		$question_headings = preg_match_all( '/<h[2-4][^>]*>[^<]*\?<\/h[2-4]>/i', $html );
		return $question_headings >= 3;
	}

	/**
	 * Detects whether content contains HowTo/step patterns.
	 *
	 * @since 1.1.0
	 *
	 * @param string $html Raw HTML.
	 * @return bool True if HowTo structure detected.
	 */
	public static function detect_howto( string $html ): bool {
		// Check for how-to headings.
		$howto_pattern = '/<h[1-4][^>]*>[^<]*(How to|Step[- ]by[- ]Step|Guide to)[^<]*<\/h[1-4]>/i';
		if ( preg_match( $howto_pattern, $html ) ) {
			return true;
		}

		// Check for numbered step headings (Step 1, Step 2, etc.).
		$step_headings = preg_match_all( '/<h[2-4][^>]*>[^<]*Step\s+\d/i', $html );
		return $step_headings >= 3;
	}
}
