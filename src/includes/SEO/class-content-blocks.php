<?php
/**
 * Content blocks — registration + server-side rendering/schema for the
 * Ranklance Gutenberg content blocks (TOC, FAQ, HowTo, Schema).
 *
 * All blocks are build-free: their editor scripts drive the wp.* globals
 * directly, so the plugin ships without an npm build step. TOC is dynamic
 * (rendered here from the page's headings); FAQ/HowTo are static InnerBlocks
 * whose markup is parsed back into FAQPage/HowTo JSON-LD by Schema_Output; the
 * Schema block stores raw JSON-LD that Schema_Output merges into the @graph.
 *
 * @package Ranklance\SEO
 * @since   2.2.0
 */

declare( strict_types=1 );

namespace Ranklance\SEO;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Content_Blocks
 *
 * @since 2.2.0
 */
class Content_Blocks {

	/**
	 * Heading levels included in the table of contents.
	 *
	 * @since 2.2.0
	 * @var int[]
	 */
	private const TOC_LEVELS = array( 2, 3, 4 );

	/**
	 * Registers the blocks and the heading-anchor filter on init.
	 *
	 * @since 2.2.0
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'register_blocks' ) );
		// Ensure core headings carry an id so TOC anchor links resolve.
		add_filter( 'render_block', array( $this, 'ensure_heading_anchor' ), 10, 2 );
	}

	/**
	 * Registers every Ranklance content block from its block.json directory.
	 *
	 * Editor scripts are registered by handle (not file:) so each carries its
	 * dependencies without a generated *.asset.php from a build step.
	 *
	 * @since 2.2.0
	 *
	 * @return void
	 */
	public function register_blocks(): void {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}

		$editor_deps = array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-i18n' );

		$blocks = array(
			'toc'        => array(
				'handle' => 'ranklance-toc-editor',
				'deps'   => array_merge( $editor_deps, array( 'wp-server-side-render' ) ),
				'render' => array( self::class, 'render_toc' ),
			),
			// FAQ and HowTo are static InnerBlocks; their markup is parsed into
			// JSON-LD by get_block_schema(). Schema is a JSON-LD input block.
			'faq'        => array(
				'handle' => 'ranklance-faq-editor',
				'deps'   => $editor_deps,
			),
			'faq-item'   => array(
				'handle' => 'ranklance-faq-item-editor',
				'deps'   => $editor_deps,
			),
			'howto'      => array(
				'handle' => 'ranklance-howto-editor',
				'deps'   => $editor_deps,
			),
			'howto-item' => array(
				'handle' => 'ranklance-howto-item-editor',
				'deps'   => $editor_deps,
			),
			'schema'     => array(
				'handle' => 'ranklance-schema-editor',
				'deps'   => $editor_deps,
			),
		);

		foreach ( $blocks as $slug => $block ) {
			wp_register_script(
				$block['handle'],
				RANKLANCE_PLUGIN_URL . "assets/blocks/{$slug}/index.js",
				$block['deps'],
				RANKLANCE_VERSION,
				true
			);

			$args = isset( $block['render'] ) ? array( 'render_callback' => $block['render'] ) : array();
			register_block_type( RANKLANCE_PLUGIN_DIR . "assets/blocks/{$slug}", $args );
		}
	}

	/**
	 * Renders the table of contents for the current post.
	 *
	 * Resolves the post from the main query, falling back to the global post so
	 * the editor's ServerSideRender preview still works. Returns an empty string
	 * when there are fewer than two headings (a TOC would be noise).
	 *
	 * @since 2.2.0
	 *
	 * @param array<string, mixed> $attributes Block attributes (unused — no options).
	 * @param string               $content    Inner content (unused — dynamic block).
	 * @return string Table-of-contents HTML, or empty string.
	 */
	public static function render_toc( array $attributes = array(), string $content = '' ): string {
		$post = get_queried_object();
		if ( ! $post instanceof \WP_Post ) {
			$post = get_post();
		}
		if ( ! $post instanceof \WP_Post ) {
			return '';
		}

		$headings = self::collect_headings( $post->post_content );
		if ( count( $headings ) < 2 ) {
			return '';
		}

		$items = '';
		foreach ( $headings as $heading ) {
			$items .= sprintf(
				'<li class="ranklance-toc__item ranklance-toc__item--h%1$d"><a href="#%2$s">%3$s</a></li>',
				(int) $heading['level'],
				esc_attr( $heading['anchor'] ),
				esc_html( $heading['text'] )
			);
		}

		return sprintf(
			'<nav class="ranklance-toc" aria-label="%1$s"><ul class="ranklance-toc__list">%2$s</ul></nav>',
			esc_attr__( 'Table of contents', 'ranklance' ),
			$items
		);
	}

	/**
	 * Collects headings from post content for the table of contents.
	 *
	 * Reads core/heading blocks (levels 2–4) in document order. Each heading's
	 * anchor is its explicit `anchor` attribute when set, otherwise the slug of
	 * its text — matching the id injected by ensure_heading_anchor(), so links
	 * always resolve.
	 *
	 * @since 2.2.0
	 *
	 * @param string $post_content Raw post content (block markup).
	 * @return array<int, array{level:int, text:string, anchor:string}> Ordered headings.
	 */
	private static function collect_headings( string $post_content ): array {
		$headings = array();

		foreach ( parse_blocks( $post_content ) as $block ) {
			if ( 'core/heading' !== ( $block['blockName'] ?? '' ) ) {
				continue;
			}

			$level = (int) ( $block['attrs']['level'] ?? 2 );
			if ( ! in_array( $level, self::TOC_LEVELS, true ) ) {
				continue;
			}

			$text = trim( wp_strip_all_tags( (string) ( $block['innerHTML'] ?? '' ) ) );
			if ( '' === $text ) {
				continue;
			}

			$anchor = ! empty( $block['attrs']['anchor'] )
				? (string) $block['attrs']['anchor']
				: sanitize_title( $text );

			$headings[] = array(
				'level'  => $level,
				'text'   => $text,
				'anchor' => $anchor,
			);
		}

		return $headings;
	}

	/**
	 * Injects an id into a core/heading that lacks one, so TOC links resolve.
	 *
	 * Only touches core/heading blocks with no explicit anchor and no existing
	 * id attribute; the injected id is the slug of the heading text, matching
	 * collect_headings().
	 *
	 * @since 2.2.0
	 *
	 * @param string               $block_content Rendered block HTML.
	 * @param array<string, mixed> $block         Parsed block (blockName, attrs, …).
	 * @return string Block HTML, with an id added to the heading when needed.
	 */
	public function ensure_heading_anchor( string $block_content, array $block ): string {
		if ( 'core/heading' !== ( $block['blockName'] ?? '' ) ) {
			return $block_content;
		}
		if ( ! empty( $block['attrs']['anchor'] ) ) {
			return $block_content; // Core already output the id.
		}
		if ( preg_match( '/<h[1-6][^>]*\sid=/i', $block_content ) ) {
			return $block_content; // Already has an id from elsewhere.
		}

		$text = trim( wp_strip_all_tags( $block_content ) );
		if ( '' === $text ) {
			return $block_content;
		}

		$id = sanitize_title( $text );

		return preg_replace(
			'/(<h[1-6])(\s|>)/i',
			'$1 id="' . esc_attr( $id ) . '"$2',
			$block_content,
			1
		);
	}

	/**
	 * Builds JSON-LD nodes from the Ranklance content blocks in a post.
	 *
	 * Scans the post's blocks (recursively, so blocks nested in groups/columns
	 * are found) and turns ranklance/faq into FAQPage, ranklance/howto into
	 * HowTo, and ranklance/schema into whatever custom JSON-LD the author entered.
	 * Returns an empty array when the post has no such blocks. Consumed by
	 * Schema_Output::build_graph().
	 *
	 * @since 2.2.0
	 *
	 * @param \WP_Post $post Post to scan.
	 * @return array<int, array<string, mixed>> Schema nodes to merge into the @graph.
	 */
	public static function get_block_schema( \WP_Post $post ): array {
		$nodes = array();

		foreach ( self::flatten_blocks( parse_blocks( $post->post_content ) ) as $block ) {
			switch ( $block['blockName'] ?? '' ) {
				case 'ranklance/faq':
					$node = self::faq_node( $block );
					break;
				case 'ranklance/howto':
					$node = self::howto_node( $block, $post );
					break;
				case 'ranklance/schema':
					$node = self::custom_schema_node( $block );
					break;
				default:
					$node = null;
			}

			if ( ! empty( $node ) ) {
				$nodes[] = $node;
			}
		}

		return $nodes;
	}

	/**
	 * Flattens a parsed-block tree into a single depth-first list.
	 *
	 * @since 2.2.0
	 *
	 * @param array<int, array<string, mixed>> $blocks Parsed blocks.
	 * @return array<int, array<string, mixed>> Flat list including nested blocks.
	 */
	private static function flatten_blocks( array $blocks ): array {
		$flat = array();

		foreach ( $blocks as $block ) {
			$flat[] = $block;
			if ( ! empty( $block['innerBlocks'] ) ) {
				$flat = array_merge( $flat, self::flatten_blocks( $block['innerBlocks'] ) );
			}
		}

		return $flat;
	}

	/**
	 * Pairs each inner heading with the paragraph text that follows it.
	 *
	 * Shared by the FAQ (question/answer) and HowTo (step name/detail) blocks:
	 * both store a heading followed by one or more paragraphs per entry.
	 *
	 * @since 2.2.0
	 *
	 * @param array<string, mixed> $block Parsed FAQ/HowTo block with innerBlocks.
	 * @return array<int, array{heading:string, body:string}> Ordered pairs.
	 */
	private static function heading_body_pairs( array $block ): array {
		$pairs   = array();
		$current = null;

		foreach ( $block['innerBlocks'] ?? array() as $inner ) {
			$name = $inner['blockName'] ?? '';
			$text = trim( wp_strip_all_tags( (string) ( $inner['innerHTML'] ?? '' ) ) );

			if ( 'core/heading' === $name ) {
				if ( null !== $current ) {
					$pairs[] = $current;
				}
				$current = array(
					'heading' => $text,
					'body'    => '',
				);
			} elseif ( null !== $current && '' !== $text ) {
				$current['body'] = trim( $current['body'] . ' ' . $text );
			}
		}

		if ( null !== $current ) {
			$pairs[] = $current;
		}

		return $pairs;
	}

	/**
	 * Collects heading/body pairs from a FAQ or HowTo container block.
	 *
	 * Handles both layouts: item children (current — each faq-item/howto-item
	 * wraps a heading + paragraph) and a flat heading+paragraph sequence (content
	 * authored before the item blocks existed). Either way it returns the same
	 * {heading, body} pairs, so the schema output is unchanged.
	 *
	 * @since 2.2.0
	 *
	 * @param array<string, mixed> $block      Parsed ranklance/faq or /howto block.
	 * @param string               $item_block Child item block name to unwrap.
	 * @return array<int, array{heading:string, body:string}> Ordered pairs.
	 */
	private static function container_pairs( array $block, string $item_block ): array {
		$pairs = array();

		foreach ( $block['innerBlocks'] ?? array() as $inner ) {
			if ( $item_block === ( $inner['blockName'] ?? '' ) ) {
				$pairs = array_merge( $pairs, self::heading_body_pairs( $inner ) );
			}
		}

		// Back-compat: flat heading/paragraph pairs directly inside the container.
		return array_merge( $pairs, self::heading_body_pairs( $block ) );
	}

	/**
	 * Builds a FAQPage node from an FAQ block, or null when it has no Q&A.
	 *
	 * @since 2.2.0
	 *
	 * @param array<string, mixed> $block Parsed ranklance/faq block.
	 * @return array<string, mixed>|null FAQPage node, or null.
	 */
	private static function faq_node( array $block ): ?array {
		$entities = array();

		foreach ( self::container_pairs( $block, 'ranklance/faq-item' ) as $pair ) {
			if ( '' === $pair['heading'] || '' === $pair['body'] ) {
				continue; // Both the question and an answer are required.
			}

			$entities[] = array(
				'@type'          => 'Question',
				'name'           => $pair['heading'],
				'acceptedAnswer' => array(
					'@type' => 'Answer',
					'text'  => $pair['body'],
				),
			);
		}

		if ( empty( $entities ) ) {
			return null;
		}

		return array(
			'@type'      => 'FAQPage',
			'mainEntity' => $entities,
		);
	}

	/**
	 * Builds a HowTo node from a HowTo block, or null when it has too few steps.
	 *
	 * @since 2.2.0
	 *
	 * @param array<string, mixed> $block Parsed ranklance/howto block.
	 * @param \WP_Post             $post  Post (used for the HowTo name).
	 * @return array<string, mixed>|null HowTo node, or null.
	 */
	private static function howto_node( array $block, \WP_Post $post ): ?array {
		$steps = array();

		foreach ( self::container_pairs( $block, 'ranklance/howto-item' ) as $pair ) {
			if ( '' === $pair['heading'] ) {
				continue;
			}

			$step = array(
				'@type' => 'HowToStep',
				'name'  => $pair['heading'],
			);
			if ( '' !== $pair['body'] ) {
				$step['text'] = $pair['body'];
			}

			$steps[] = $step;
		}

		if ( count( $steps ) < 2 ) {
			return null; // A how-to with one step is not worth emitting.
		}

		return array(
			'@type' => 'HowTo',
			'name'  => get_the_title( $post ),
			'step'  => $steps,
		);
	}

	/**
	 * Decodes the custom Schema block's JSON-LD, or null when invalid.
	 *
	 * Requires a JSON object carrying an @type so malformed or empty input never
	 * reaches the page. The author is at least an editor (block editing is
	 * capability-gated), and the value is re-encoded by Schema_Output via
	 * wp_json_encode(), so it cannot break out of the script tag.
	 *
	 * @since 2.2.0
	 *
	 * @param array<string, mixed> $block Parsed ranklance/schema block.
	 * @return array<string, mixed>|null Decoded JSON-LD, or null.
	 */
	private static function custom_schema_node( array $block ): ?array {
		$json = $block['attrs']['json'] ?? '';
		if ( ! is_string( $json ) || '' === trim( $json ) ) {
			return null;
		}

		$data = json_decode( $json, true );
		if ( ! is_array( $data ) || empty( $data['@type'] ) ) {
			return null;
		}

		return $data;
	}
}
