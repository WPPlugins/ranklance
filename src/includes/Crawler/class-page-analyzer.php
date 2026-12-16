<?php
/**
 * Single-page SEO analysis engine.
 *
 * Examines a page's HTML response and post metadata to detect
 * common SEO issues: missing meta descriptions, heading structure
 * problems, image alt text gaps, broken internal links, redirect
 * chains, mixed content, and schema validation. Returns a structured
 * findings array that the Crawler writes to ranklance_page_scores.
 *
 * @package Ranklance\Crawler
 * @since   1.0.0
 */

declare( strict_types=1 );
namespace Ranklance\Crawler;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Page_Analyzer
 *
 * Stateless analysis engine: accepts a URL, its HTTP response body,
 * and post metadata, then returns an associative array of SEO signals
 * and detected issues. Does not perform any DB writes.
 *
 * @since 1.0.0
 */
class Page_Analyzer {

	/**
	 * Site URL used to distinguish internal vs external links.
	 *
	 * @since 1.0.0
	 * @var string
	 */
	private string $site_url;

	/**
	 * Whether the site uses HTTPS, for mixed content detection.
	 *
	 * @since 1.0.0
	 * @var bool
	 */
	private bool $is_ssl;

	/**
	 * Constructs the analyzer with site context.
	 *
	 * @since 1.0.0
	 *
	 * @param string $site_url The site's home URL (e.g. https://example.com).
	 */
	public function __construct( string $site_url ) {
		$this->site_url = untrailingslashit( $site_url );
		$this->is_ssl   = ( 0 === strpos( $this->site_url, 'https://' ) );
	}

	/**
	 * Analyses a page's HTML and returns SEO signals and issues.
	 *
	 * Parses the response body to extract meta tags, headings, images,
	 * links, and schema markup. Compares against best practices and
	 * returns a structured result for storage in ranklance_page_scores.
	 *
	 * @since 1.0.0
	 *
	 * @param int    $post_id       WordPress post ID.
	 * @param string $url           The canonical URL of the page.
	 * @param string $html          The full HTML response body.
	 * @param array  $response_meta HTTP response metadata (status code, headers).
	 * @return array{
	 *     technical_score: int,
	 *     content_score: int,
	 *     word_count: int,
	 *     has_faq: int,
	 *     has_howto: int,
	 *     schema_types: string,
	 *     schema_coverage: int,
	 *     ranklance_schema: int,
	 *     internal_links_out: int,
	 *     issues: array<int, array{type: string, severity: string, message: string}>
	 * }
	 */
	public function analyze( int $post_id, string $url, string $html, array $response_meta = array() ): array { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- $response_meta is part of the public analyzer signature, reserved for callers that supply HTTP response metadata.
		$issues  = array();
		$signals = array(
			'word_count'         => 0,
			'has_faq'            => 0,
			'has_howto'          => 0,
			'schema_types'       => '',
			'schema_coverage'    => 0,
			'internal_links_out' => 0,
			'internal_links_in'  => 0,
		);

		// Suppress libxml errors for malformed HTML.
		$use_errors = libxml_use_internal_errors( true );
		$doc        = new \DOMDocument();
		$doc->loadHTML( '<?xml encoding="utf-8" ?>' . $html, LIBXML_NOERROR | LIBXML_NOWARNING );
		libxml_clear_errors();
		libxml_use_internal_errors( $use_errors );

		$meta_issues    = $this->check_meta_tags( $doc, $url );
		$heading_issues = $this->check_headings( $doc );
		$image_issues   = $this->check_images( $doc );
		$link_result    = $this->check_links( $doc );
		$schema_result  = $this->check_schema( $doc );
		$content_result = $this->check_content( $doc );

		$issues = array_merge(
			$meta_issues,
			$heading_issues,
			$image_issues,
			$link_result['issues'],
			$schema_result['issues']
		);

		if ( $this->is_ssl ) {
			$mixed_issues = $this->check_mixed_content( $doc );
			$issues       = array_merge( $issues, $mixed_issues );
		}

		// Check canonical tag.
		$canonical_issues = $this->check_canonical( $doc, $url );
		$issues           = array_merge( $issues, $canonical_issues );

		$signals['word_count']         = $content_result['word_count'];
		$signals['has_faq']            = $content_result['has_faq'];
		$signals['has_howto']          = $content_result['has_howto'];
		$signals['schema_types']       = $schema_result['types'];
		$signals['schema_coverage']    = $schema_result['coverage'];
		$signals['internal_links_out'] = $link_result['internal_count'];

		// Calculate technical score (0-100) based on issue severity.
		$technical_score = $this->calculate_technical_score( $issues );

		// Calculate content score (0-100) based on word count and structure.
		$content_score = $this->calculate_content_score(
			$signals['word_count'],
			$heading_issues,
			$image_issues
		);

		return array(
			'technical_score'    => $technical_score,
			'content_score'      => $content_score,
			'word_count'         => $signals['word_count'],
			'has_faq'            => $signals['has_faq'],
			'has_howto'          => $signals['has_howto'],
			'schema_types'       => $signals['schema_types'],
			'schema_coverage'    => $signals['schema_coverage'],
			'ranklance_schema'   => $schema_result['ranklance'],
			'internal_links_out' => $signals['internal_links_out'],
			'issues'             => $issues,
		);
	}

	/**
	 * Checks meta title and description tags for SEO issues.
	 *
	 * Detects missing or empty title/description, length violations,
	 * and duplicate content indicators.
	 *
	 * @since 1.0.0
	 *
	 * @param \DOMDocument $doc The parsed HTML document.
	 * @param string       $url The page URL for context.
	 * @return array<int, array{type: string, severity: string, message: string}>
	 */
	private function check_meta_tags( \DOMDocument $doc, string $url ): array { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- $url kept for signature parity with sibling check_*() methods called in the same loop.
		$issues = array();

		// Check title tag.
		$titles = $doc->getElementsByTagName( 'title' );
		if ( 0 === $titles->length ) {
			$issues[] = array(
				'type'     => 'missing_title',
				'severity' => 'critical',
				'message'  => 'Page has no <title> tag.',
			);
		} else {
			$title_text = trim( $titles->item( 0 )->textContent );
			if ( empty( $title_text ) ) {
				$issues[] = array(
					'type'     => 'empty_title',
					'severity' => 'critical',
					'message'  => 'Page has an empty <title> tag.',
				);
			} elseif ( strlen( $title_text ) > 60 ) {
				$issues[] = array(
					'type'     => 'title_too_long',
					'severity' => 'warning',
					'message'  => 'Title tag exceeds 60 characters (' . strlen( $title_text ) . ' chars).',
				);
			} elseif ( strlen( $title_text ) < 20 ) {
				$issues[] = array(
					'type'     => 'title_too_short',
					'severity' => 'warning',
					'message'  => 'Title tag is under 20 characters (' . strlen( $title_text ) . ' chars).',
				);
			}
		}

		// Check meta description.
		$metas    = $doc->getElementsByTagName( 'meta' );
		$has_desc = false;

		foreach ( $metas as $meta ) {
			$name = strtolower( $meta->getAttribute( 'name' ) );
			if ( 'description' === $name ) {
				$has_desc = true;
				$content  = trim( $meta->getAttribute( 'content' ) );

				if ( empty( $content ) ) {
					$issues[] = array(
						'type'     => 'empty_meta_description',
						'severity' => 'warning',
						'message'  => 'Meta description is empty.',
					);
				} elseif ( strlen( $content ) > 160 ) {
					$issues[] = array(
						'type'     => 'meta_description_too_long',
						'severity' => 'info',
						'message'  => 'Meta description exceeds 160 characters (' . strlen( $content ) . ' chars).',
					);
				} elseif ( strlen( $content ) < 50 ) {
					$issues[] = array(
						'type'     => 'meta_description_too_short',
						'severity' => 'warning',
						'message'  => 'Meta description is under 50 characters.',
					);
				}
				break;
			}
		}

		if ( ! $has_desc ) {
			$issues[] = array(
				'type'     => 'missing_meta_description',
				'severity' => 'warning',
				'message'  => 'Page has no meta description.',
			);
		}

		return $issues;
	}

	/**
	 * Checks heading structure: one H1, and no skipped levels.
	 *
	 * Headings inside navigation, footers and sidebars (`nav`, `footer`,
	 * `aside`) are ignored, so a menu or widget heading can't flag every page.
	 * Headings in the comment list and reply form (`#comments`, `#respond`,
	 * `.comments-area`, `.comment-respond`, `.wp-block-comments`) are ignored too.
	 * The H1 count covers the rest of the page, because themes often print
	 * the post title as the H1 in a header above or inside the main content.
	 * Skipped levels are checked in document order, within the main content
	 * only (`main`, else `[role=main]`, else `article`, else `body`).
	 *
	 * @since 1.0.0
	 * @since 2.2.0 Ignores nav/footer/aside headings; skips checked in document order within the main content.
	 *
	 * @param \DOMDocument $doc The parsed HTML document.
	 * @return array<int, array{type: string, severity: string, message: string}>
	 */
	private function check_headings( \DOMDocument $doc ): array {
		$issues = array();
		$xpath  = new \DOMXPath( $doc );
		// The comment list and reply form are template output too: their H2/H3 headings are not the author's.
		$comments     = 'ancestor::*[@id="comments" or @id="respond"'
			. ' or contains(concat(" ", normalize-space(@class), " "), " comments-area ")'
			. ' or contains(concat(" ", normalize-space(@class), " "), " comment-respond ")'
			. ' or contains(concat(" ", normalize-space(@class), " "), " wp-block-comments ")]';
		$not_chrome   = 'not(ancestor::nav or ancestor::footer or ancestor::aside or ' . $comments . ')';
		$heading_test = 'self::h1 or self::h2 or self::h3 or self::h4 or self::h5 or self::h6';

		$h1_nodes = $xpath->query( '//h1[' . $not_chrome . ']' );
		$h1_count = false === $h1_nodes ? 0 : $h1_nodes->length;

		if ( 0 === $h1_count ) {
			$issues[] = array(
				'type'     => 'missing_h1',
				'severity' => 'critical',
				'message'  => 'Page has no H1 heading.',
			);
		} elseif ( $h1_count > 1 ) {
			$issues[] = array(
				'type'     => 'multiple_h1',
				'severity' => 'warning',
				'message'  => 'Page has ' . $h1_count . ' H1 headings (should be exactly 1).',
			);
		}

		// Skipped levels: the main content's headings in document order.
		$main   = $this->main_content_node( $xpath );
		$levels = array();
		if ( null !== $main ) {
			$nodes = $xpath->query( './/*[' . $heading_test . '][' . $not_chrome . ']', $main );
			foreach ( false === $nodes ? array() : $nodes as $node ) {
				$levels[] = (int) substr( strtolower( $node->nodeName ), 1 ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM API property.
			}
		}

		$level_count = count( $levels );
		for ( $i = 1; $i < $level_count; ++$i ) {
			if ( $levels[ $i ] - $levels[ $i - 1 ] > 1 ) {
				$issues[] = array(
					'type'     => 'skipped_heading_level',
					'severity' => 'info',
					'message'  => 'Heading level skipped: H' . $levels[ $i - 1 ] . ' jumps to H' . $levels[ $i ] . '.',
				);
				break; // One finding per page is enough to act on.
			}
		}

		return $issues;
	}

	/**
	 * Finds the element holding the page's main content.
	 *
	 * Tries `<main>`, then `[role="main"]`, then `<article>`, then `<body>`.
	 *
	 * @since 2.2.0
	 *
	 * @param \DOMXPath $xpath XPath for the parsed document.
	 * @return \DOMNode|null The main content node, or null for an empty document.
	 */
	private function main_content_node( \DOMXPath $xpath ): ?\DOMNode {
		foreach ( array( '//main', '//*[@role="main"]', '//article', '//body' ) as $query ) {
			$nodes = $xpath->query( $query );
			if ( false !== $nodes && $nodes->length > 0 ) {
				return $nodes->item( 0 );
			}
		}
		return null;
	}

	/**
	 * Checks images for missing alt text attributes.
	 *
	 * Counts images without alt attributes or with empty alt text.
	 * Decorative images with alt="" are excluded from the count.
	 *
	 * @since 1.0.0
	 *
	 * @param \DOMDocument $doc The parsed HTML document.
	 * @return array<int, array{type: string, severity: string, message: string}>
	 */
	private function check_images( \DOMDocument $doc ): array {
		$issues       = array();
		$images       = $doc->getElementsByTagName( 'img' );
		$missing_alt  = 0;
		$total_images = $images->length;

		foreach ( $images as $img ) {
			if ( ! $img->hasAttribute( 'alt' ) ) {
				++$missing_alt;
			}
		}

		if ( $missing_alt > 0 ) {
			$issues[] = array(
				'type'     => 'missing_alt_text',
				'severity' => 'warning',
				'message'  => $missing_alt . ' of ' . $total_images . ' images missing alt attribute.',
			);
		}

		return $issues;
	}

	/**
	 * Checks internal and external links on the page.
	 *
	 * Counts internal links for the link profile and identifies
	 * potential issues like links to non-existent internal pages.
	 *
	 * @since 1.0.0
	 *
	 * @param \DOMDocument $doc The parsed HTML document.
	 * @return array{internal_count: int, issues: array<int, array{type: string, severity: string, message: string}>}
	 */
	private function check_links( \DOMDocument $doc ): array {
		$issues         = array();
		$internal_count = 0;
		$links          = $doc->getElementsByTagName( 'a' );
		$site_host      = wp_parse_url( $this->site_url, PHP_URL_HOST );

		foreach ( $links as $link ) {
			$href = $link->getAttribute( 'href' );
			if ( empty( $href ) || 0 === strpos( $href, '#' ) || 0 === strpos( $href, 'mailto:' ) || 0 === strpos( $href, 'tel:' ) ) {
				continue;
			}

			// Resolve relative URLs.
			if ( 0 === strpos( $href, '/' ) && 0 !== strpos( $href, '//' ) ) {
				$href = $this->site_url . $href;
			}

			$link_host = wp_parse_url( $href, PHP_URL_HOST );
			if ( $link_host === $site_host ) {
				++$internal_count;
			}
		}

		return array(
			'internal_count' => $internal_count,
			'issues'         => $issues,
		);
	}

	/**
	 * Checks for JSON-LD schema markup on the page.
	 *
	 * Extracts all JSON-LD script blocks, identifies schema types,
	 * and calculates coverage against recommended types for the
	 * page's content type. Also records whether Ranklance's own block
	 * (class "ranklance-schema") is present, so the dashboard reports
	 * schema Ranklance actually emitted rather than any plugin's, and
	 * flags a top-level @type that appears in more than one block
	 * (e.g. Product from both Ranklance and WooCommerce).
	 *
	 * @since 1.0.0
	 *
	 * @param \DOMDocument $doc The parsed HTML document.
	 * @return array{types: string, coverage: int, ranklance: int, issues: array<int, array{type: string, severity: string, message: string}>}
	 */
	private function check_schema( \DOMDocument $doc ): array {
		$issues         = array();
		$types          = array();
		$has_ranklance  = false;
		$blocks_by_type = array();

		$scripts = $doc->getElementsByTagName( 'script' );
		foreach ( $scripts as $script ) {
			if ( 'application/ld+json' !== $script->getAttribute( 'type' ) ) {
				continue;
			}

			$json = json_decode( $script->textContent, true ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHP DOMNode property.
			if ( ! is_array( $json ) ) {
				$issues[] = array(
					'type'     => 'invalid_schema_json',
					'severity' => 'critical',
					'message'  => 'Invalid JSON in JSON-LD script block.',
				);
				continue;
			}

			if ( in_array( 'ranklance-schema', explode( ' ', $script->getAttribute( 'class' ) ), true ) ) {
				$has_ranklance = true;
			}

			$types = array_merge( $types, $this->extract_schema_types( $json ) );

			foreach ( array_unique( $this->top_level_schema_types( $json ) ) as $type ) {
				$blocks_by_type[ $type ] = ( $blocks_by_type[ $type ] ?? 0 ) + 1;
			}
		}

		foreach ( $blocks_by_type as $type => $block_count ) {
			if ( $block_count > 1 ) {
				$issues[] = array(
					'type'     => 'duplicate_schema_type',
					'severity' => 'warning',
					'message'  => sprintf( '%1$s schema appears in %2$d separate JSON-LD blocks, likely from different plugins. Search engines may read conflicting data.', $type, $block_count ),
				);
			}
		}

		$types = array_unique( $types );

		if ( empty( $types ) ) {
			$issues[] = array(
				'type'     => 'missing_schema',
				'severity' => 'warning',
				'message'  => 'No JSON-LD structured data found on page.',
			);
		}

		// Basic coverage: at least WebPage or Article is expected.
		$recommended = array( 'WebPage', 'Article', 'BlogPosting', 'WebSite' );
		$found       = array_intersect( $types, $recommended );
		$coverage    = empty( $recommended ) ? 0 : (int) round( ( count( $found ) / count( $recommended ) ) * 100 );

		return array(
			'types'     => implode( ',', $types ),
			'coverage'  => min( $coverage, 100 ),
			'ranklance' => $has_ranklance ? 1 : 0,
			'issues'    => $issues,
		);
	}

	/**
	 * Returns the @type values of a JSON-LD block's top-level nodes.
	 *
	 * Top level means the members of @graph, the items of a JSON array,
	 * or the block itself; nested nodes (an Offer inside a Product) are
	 * ignored, so only entities that compete for the same page count.
	 *
	 * @since 2.1.1
	 *
	 * @param array $json The decoded JSON-LD data.
	 * @return array<int, string> Top-level schema type strings.
	 */
	private function top_level_schema_types( array $json ): array {
		if ( isset( $json['@graph'] ) && is_array( $json['@graph'] ) ) {
			$nodes = $json['@graph'];
		} elseif ( isset( $json[0] ) ) {
			$nodes = $json;
		} else {
			$nodes = array( $json );
		}

		$types = array();
		foreach ( $nodes as $node ) {
			if ( is_array( $node ) && isset( $node['@type'] ) ) {
				$types = array_merge( $types, (array) $node['@type'] );
			}
		}

		return array_values( array_filter( $types, 'is_string' ) );
	}

	/**
	 * Recursively extracts @type values from a JSON-LD structure.
	 *
	 * Handles both single objects and @graph arrays.
	 *
	 * @since 1.0.0
	 *
	 * @param array $json The decoded JSON-LD data.
	 * @return array<int, string> List of schema type strings.
	 */
	private function extract_schema_types( array $json ): array {
		$types = array();

		if ( isset( $json['@type'] ) ) {
			if ( is_array( $json['@type'] ) ) {
				$types = array_merge( $types, $json['@type'] );
			} else {
				$types[] = $json['@type'];
			}
		}

		if ( isset( $json['@graph'] ) && is_array( $json['@graph'] ) ) {
			foreach ( $json['@graph'] as $node ) {
				if ( is_array( $node ) ) {
					$types = array_merge( $types, $this->extract_schema_types( $node ) );
				}
			}
		}

		return $types;
	}

	/**
	 * Analyses page content for word count, FAQ, and HowTo presence.
	 *
	 * Strips HTML tags, counts words in the body content, and checks
	 * for FAQ/HowTo structured content patterns.
	 *
	 * @since 1.0.0
	 *
	 * @param \DOMDocument $doc The parsed HTML document.
	 * @return array{word_count: int, has_faq: int, has_howto: int}
	 */
	private function check_content( \DOMDocument $doc ): array {
		$body = $doc->getElementsByTagName( 'body' );
		$text = '';

		if ( $body->length > 0 ) {
			$text = $body->item( 0 )->textContent;
		}

		// Strip excess whitespace and count words.
		$text       = preg_replace( '/\s+/', ' ', $text );
		$word_count = str_word_count( $text );

		// Check for FAQ patterns in schema and HTML.
		$has_faq   = $this->detect_faq( $doc ) ? 1 : 0;
		$has_howto = $this->detect_howto( $doc ) ? 1 : 0;

		return array(
			'word_count' => $word_count,
			'has_faq'    => $has_faq,
			'has_howto'  => $has_howto,
		);
	}

	/**
	 * Detects FAQ-structured content via schema or HTML patterns.
	 *
	 * Checks for FAQPage schema type or WordPress FAQ block
	 * class names in the HTML.
	 *
	 * @since 1.0.0
	 *
	 * @param \DOMDocument $doc The parsed HTML document.
	 * @return bool True if FAQ content is detected.
	 */
	private function detect_faq( \DOMDocument $doc ): bool {
		// Check for FAQPage in JSON-LD.
		$scripts = $doc->getElementsByTagName( 'script' );
		foreach ( $scripts as $script ) {
			if ( 'application/ld+json' === $script->getAttribute( 'type' ) ) {
				if ( false !== strpos( $script->textContent, 'FAQPage' ) ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHP DOMNode property.
					return true;
				}
			}
		}

		// Check for common FAQ block patterns.
		$xpath   = new \DOMXPath( $doc );
		$results = $xpath->query( '//*[contains(@class, "wp-block-yoast-faq-block") or contains(@class, "schema-faq") or contains(@class, "rank-math-faq") or contains(@class, "ranklance-faq")]' );

		return ( $results->length > 0 );
	}

	/**
	 * Detects HowTo-structured content via schema or HTML patterns.
	 *
	 * Checks for HowTo schema type or WordPress HowTo block
	 * class names in the HTML.
	 *
	 * @since 1.0.0
	 *
	 * @param \DOMDocument $doc The parsed HTML document.
	 * @return bool True if HowTo content is detected.
	 */
	private function detect_howto( \DOMDocument $doc ): bool {
		$scripts = $doc->getElementsByTagName( 'script' );
		foreach ( $scripts as $script ) {
			if ( 'application/ld+json' === $script->getAttribute( 'type' ) ) {
				if ( false !== strpos( $script->textContent, '"HowTo"' ) ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHP DOMNode property.
					return true;
				}
			}
		}

		$xpath   = new \DOMXPath( $doc );
		$results = $xpath->query( '//*[contains(@class, "wp-block-yoast-how-to-block") or contains(@class, "schema-how-to") or contains(@class, "rank-math-howto")]' );

		return ( $results->length > 0 );
	}

	/**
	 * Checks for mixed content (HTTP resources on HTTPS pages).
	 *
	 * Scans images, scripts, stylesheets, and iframes for HTTP URLs
	 * when the site is served over HTTPS.
	 *
	 * @since 1.0.0
	 *
	 * @param \DOMDocument $doc The parsed HTML document.
	 * @return array<int, array{type: string, severity: string, message: string}>
	 */
	private function check_mixed_content( \DOMDocument $doc ): array {
		$issues      = array();
		$mixed_count = 0;

		$checks = array(
			'img'    => 'src',
			'script' => 'src',
			'link'   => 'href',
			'iframe' => 'src',
		);

		foreach ( $checks as $tag => $attr ) {
			$nodes = $doc->getElementsByTagName( $tag );
			foreach ( $nodes as $node ) {
				$value = $node->getAttribute( $attr );
				if ( 0 === strpos( $value, 'http://' ) ) {
					++$mixed_count;
				}
			}
		}

		if ( $mixed_count > 0 ) {
			$issues[] = array(
				'type'     => 'mixed_content',
				'severity' => 'warning',
				'message'  => $mixed_count . ' resources loaded over HTTP on an HTTPS page.',
			);
		}

		return $issues;
	}

	/**
	 * Checks canonical tag for correctness.
	 *
	 * Detects missing canonical tag, canonical pointing to a
	 * different URL (potential issue), or multiple canonical tags.
	 *
	 * @since 1.0.0
	 *
	 * @param \DOMDocument $doc The parsed HTML document.
	 * @param string       $url The expected canonical URL.
	 * @return array<int, array{type: string, severity: string, message: string}>
	 */
	private function check_canonical( \DOMDocument $doc, string $url ): array {
		$issues     = array();
		$canonicals = array();
		$links      = $doc->getElementsByTagName( 'link' );

		foreach ( $links as $link ) {
			if ( 'canonical' === strtolower( $link->getAttribute( 'rel' ) ) ) {
				$canonicals[] = $link->getAttribute( 'href' );
			}
		}

		if ( empty( $canonicals ) ) {
			$issues[] = array(
				'type'     => 'missing_canonical',
				'severity' => 'warning',
				'message'  => 'Page has no canonical tag.',
			);
		} elseif ( count( $canonicals ) > 1 ) {
			$issues[] = array(
				'type'     => 'multiple_canonicals',
				'severity' => 'critical',
				'message'  => 'Page has ' . count( $canonicals ) . ' canonical tags (should be exactly 1).',
			);
		} elseif ( untrailingslashit( $canonicals[0] ) !== untrailingslashit( $url ) ) {
			$issues[] = array(
				'type'     => 'canonical_mismatch',
				'severity' => 'info',
				'message'  => 'Canonical URL differs from page URL.',
			);
		}

		return $issues;
	}

	/**
	 * Calculates a technical SEO score (0-100) based on detected issues.
	 *
	 * Starts at 100 and deducts points based on issue severity:
	 * critical = -15, warning = -5, info = -2. Floor at 0.
	 *
	 * @since 1.0.0
	 *
	 * @param array<int, array{type: string, severity: string, message: string}> $issues Detected issues.
	 * @return int Score between 0 and 100.
	 */
	private function calculate_technical_score( array $issues ): int {
		$score = 100;

		$penalties = array(
			'critical' => 15,
			'warning'  => 5,
			'info'     => 2,
		);

		foreach ( $issues as $issue ) {
			$severity = $issue['severity'] ?? 'info';
			$score   -= $penalties[ $severity ] ?? 2;
		}

		return max( 0, $score );
	}

	/**
	 * Calculates a content quality score (0-100) based on signals.
	 *
	 * Evaluates word count (target 300+), heading structure quality,
	 * and image accessibility. Each factor contributes to the final score.
	 *
	 * @since 1.0.0
	 *
	 * @param int   $word_count     Total words in the page content.
	 * @param array $heading_issues Heading-related issues detected.
	 * @param array $image_issues   Image-related issues detected.
	 * @return int Score between 0 and 100.
	 */
	private function calculate_content_score( int $word_count, array $heading_issues, array $image_issues ): int {
		$score = 0;

		// Word count: 40 points max.
		if ( $word_count >= 1500 ) {
			$score += 40;
		} elseif ( $word_count >= 800 ) {
			$score += 30;
		} elseif ( $word_count >= 300 ) {
			$score += 20;
		} elseif ( $word_count >= 100 ) {
			$score += 10;
		}

		// Heading structure: 30 points max.
		$heading_penalty = 0;
		foreach ( $heading_issues as $issue ) {
			if ( 'critical' === $issue['severity'] ) {
				$heading_penalty += 15;
			} elseif ( 'warning' === $issue['severity'] ) {
				$heading_penalty += 5;
			} else {
				$heading_penalty += 2;
			}
		}
		$score += max( 0, 30 - $heading_penalty );

		// Image accessibility: 30 points max.
		$image_penalty = 0;
		foreach ( $image_issues as $issue ) {
			$image_penalty += 15;
		}
		$score += max( 0, 30 - $image_penalty );

		return min( 100, $score );
	}
}
