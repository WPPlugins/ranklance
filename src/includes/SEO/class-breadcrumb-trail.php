<?php
/**
 * Breadcrumb trail — shared data source + accessible renderer.
 *
 * get_trail() is the single source of truth for the page hierarchy: it feeds
 * BOTH the emitted BreadcrumbList JSON-LD (Schema_Output) and the visible trail
 * rendered here, guaranteeing the two never diverge. The renderer emits an
 * accessible <nav aria-label="Breadcrumb"> with an ordered list and
 * aria-current="page" on the final crumb; separators are decorative CSS, not
 * announced. It never emits its own BreadcrumbList — the schema layer owns that.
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
 * Class Breadcrumb_Trail
 *
 * @since 1.6.0
 */
class Breadcrumb_Trail {

	/**
	 * Registers the shortcode and frontend stylesheet.
	 *
	 * @since 1.6.0
	 *
	 * @return void
	 */
	public function register(): void {
		add_shortcode( 'ranklance_breadcrumbs', array( $this, 'shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'init', array( $this, 'register_block' ) );
	}

	/**
	 * Builds the ordered crumb list for a post's hierarchy.
	 *
	 * Home > (ancestor pages | primary category) > current. This is the single
	 * source consumed by both the JSON-LD BreadcrumbList and the visible trail.
	 *
	 * @since 1.6.0
	 *
	 * @param \WP_Post $post Post whose trail to build.
	 * @return array<int, array{name: string, url: string}> Ordered crumbs.
	 */
	public static function get_trail( \WP_Post $post ): array {
		$trail = array();

		// Home is always the first crumb.
		$trail[] = array(
			'name' => get_bloginfo( 'name' ),
			'url'  => home_url( '/' ),
		);

		// A static front page IS Home: adding it again would give "Site > Home", both linking to "/".
		if ( 'page' === get_option( 'show_on_front' ) && (int) get_option( 'page_on_front' ) === $post->ID ) {
			return $trail;
		}

		if ( is_post_type_hierarchical( $post->post_type ) ) {
			// Ancestor pages, top-down.
			$ancestors = array_reverse( get_post_ancestors( $post ) );

			foreach ( $ancestors as $ancestor_id ) {
				$trail[] = array(
					'name' => self::plain_text( get_the_title( $ancestor_id ) ),
					'url'  => (string) get_permalink( $ancestor_id ),
				);
			}
		} elseif ( 'post' === $post->post_type ) {
			// Primary category for posts.
			$categories = get_the_category( $post->ID );

			if ( ! empty( $categories ) ) {
				$trail[] = array(
					'name' => self::plain_text( $categories[0]->name ),
					'url'  => (string) get_category_link( $categories[0]->term_id ),
				);
			}
		}

		// Current page is the last crumb.
		$trail[] = array(
			'name' => self::plain_text( get_the_title( $post ) ),
			'url'  => (string) get_permalink( $post ),
		);

		return $trail;
	}

	/**
	 * Decodes HTML entities in a title or term name.
	 *
	 * The get_the_title() filters (convert_chars, wptexturize) encode characters, and term
	 * names are stored HTML-encoded, so "Terms & Conditions" arrives as
	 * "Terms &#038; Conditions". JSON-LD needs plain text, and the visible trail
	 * re-escapes with esc_html(), so both consumers want the decoded form.
	 *
	 * @since 2.2.0
	 *
	 * @param string $text Possibly entity-encoded text.
	 * @return string Plain text.
	 */
	public static function plain_text( string $text ): string {
		return html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}

	/**
	 * Renders the accessible breadcrumb markup for a post.
	 *
	 * Resolves the current queried post when none is passed. Returns an empty
	 * string when there is no post context or the trail is trivial (just Home).
	 * Markup lives in a template partial (separation of concerns).
	 *
	 * @since 1.6.0
	 *
	 * @param \WP_Post|null $post Optional. Post to render; defaults to the queried object.
	 * @return string Escaped breadcrumb HTML, or empty string.
	 */
	public static function render( ?\WP_Post $post = null ): string {
		if ( null === $post ) {
			$queried = get_queried_object();

			if ( ! $queried instanceof \WP_Post ) {
				return '';
			}

			$post = $queried;
		}

		$ranklance_trail = self::get_trail( $post );

		// Need at least Home + current to be a meaningful trail.
		if ( count( $ranklance_trail ) < 2 ) {
			return '';
		}

		ob_start();
		include RANKLANCE_PLUGIN_DIR . 'templates/frontend/breadcrumbs.php';

		return (string) ob_get_clean();
	}

	/**
	 * Shortcode handler for [ranklance_breadcrumbs].
	 *
	 * @since 1.6.0
	 *
	 * @param array<string, mixed>|string $atts Shortcode attributes (unused).
	 * @return string Breadcrumb HTML.
	 */
	public function shortcode( $atts ): string {
		return self::render();
	}

	/**
	 * Enqueues the breadcrumb stylesheet on singular views.
	 *
	 * Versioned by RANKLANCE_VERSION; the mtime cache-bust filter refines the
	 * ?ver on deploy. Loaded only where a trail can appear.
	 *
	 * @since 1.6.0
	 *
	 * @return void
	 */
	public function enqueue_assets(): void {
		if ( ! is_singular() ) {
			return;
		}

		wp_enqueue_style(
			'ranklance-breadcrumbs',
			RANKLANCE_PLUGIN_URL . 'assets/css/breadcrumbs.css',
			array(),
			RANKLANCE_VERSION
		);
	}

	/**
	 * Registers the server-rendered Gutenberg block for the breadcrumb trail.
	 *
	 * The block carries no attributes and saves no markup: its front-end output is
	 * produced by render_block() (which delegates to render()), so the visible
	 * trail and the BreadcrumbList JSON-LD keep sharing get_trail() as their one
	 * source. The editor script is hand-written against the wp.* globals, so the
	 * block needs no npm build step.
	 *
	 * @since 2.1.0
	 *
	 * @return void
	 */
	public function register_block(): void {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}

		// Registered by handle (not file:) so the editor script carries its
		// dependencies without a generated *.asset.php from a build step.
		wp_register_script(
			'ranklance-breadcrumbs-editor',
			RANKLANCE_PLUGIN_URL . 'assets/blocks/breadcrumbs/index.js',
			array( 'wp-blocks', 'wp-element', 'wp-server-side-render', 'wp-block-editor', 'wp-i18n' ),
			RANKLANCE_VERSION,
			true
		);

		register_block_type(
			RANKLANCE_PLUGIN_DIR . 'assets/blocks/breadcrumbs',
			array( 'render_callback' => array( self::class, 'render_block' ) )
		);
	}

	/**
	 * Block render callback — adapts render() to the block-type signature.
	 *
	 * Resolves the post from the main query on the front end, then falls back to
	 * the global post so the editor's ServerSideRender preview (a REST request
	 * with no queried object) still shows the trail for the post being edited.
	 *
	 * @since 2.1.0
	 *
	 * @param array<string, mixed> $attributes Block attributes (unused — the block has none).
	 * @param string               $content    Inner block content (unused — dynamic block).
	 * @return string Breadcrumb HTML, or empty string when there is no post context.
	 */
	public static function render_block( array $attributes = array(), string $content = '' ): string {
		$post = get_queried_object();

		if ( ! $post instanceof \WP_Post ) {
			$post = get_post();
		}

		return self::render( $post instanceof \WP_Post ? $post : null );
	}
}
