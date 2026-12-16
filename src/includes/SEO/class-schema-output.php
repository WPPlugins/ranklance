<?php
/**
 * JSON-LD structured data output.
 *
 * Generates and outputs a single @graph array of JSON-LD schema
 * types via wp_head at priority 1. Phase 1 supports Article,
 * BlogPosting, Organization, WebPage, and BreadcrumbList.
 *
 * Includes duplicate detection to skip output when another
 * SEO plugin already handles schema. Pre-computes all data
 * server-side for sub-5ms render time.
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
 * Class Schema_Output
 *
 * Handles JSON-LD structured data generation and injection.
 * Builds a @graph array of schema nodes appropriate for the
 * current page context and outputs it in a single script tag.
 *
 * @since 1.0.0
 */
class Schema_Output {

	/**
	 * Settings instance for checking schema preferences.
	 *
	 * @since 1.0.0
	 * @var \Ranklance\Settings
	 */
	private \Ranklance\Settings $settings;

	/**
	 * Constructs Schema_Output with the settings manager.
	 *
	 * @since 1.0.0
	 *
	 * @param \Ranklance\Settings $settings Plugin settings instance.
	 */
	public function __construct( \Ranklance\Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Registers the wp_head hook for schema output at priority 1.
	 *
	 * Uses priority 1 to ensure schema appears early in the head
	 * before other plugin output. Only runs on the frontend.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		// Cache invalidation must run in admin too, where posts are saved.
		add_action( 'save_post', array( $this, 'clear_post_schema_cache' ) );
		add_action( 'deleted_post', array( $this, 'clear_post_schema_cache' ) );

		if ( is_admin() ) {
			return;
		}

		add_action( 'wp_head', array( $this, 'output_schema' ), 1 );

		if ( $this->is_full_mode() ) {
			$this->disable_competing_schema();
		}
	}

	/**
	 * Whether the site owner chose Full Mode in the coexistence chooser.
	 *
	 * Full Mode means Ranklance owns all SEO output, so its schema must be
	 * emitted even when Yoast, Rank Math or AIOSEO is also active.
	 *
	 * @since 2.1.0
	 *
	 * @return bool True when the `mode` setting is 'full'.
	 */
	private function is_full_mode(): bool {
		return 'full' === $this->settings->get( 'mode', '' );
	}

	/**
	 * Switches off the JSON-LD output of competing SEO plugins.
	 *
	 * Used in Full Mode so the page carries a single @graph (Ranklance's)
	 * instead of two overlapping ones. Each filter is the plugin's own
	 * documented switch; registering it is harmless when that plugin is
	 * not installed.
	 *
	 * @since 2.1.0
	 *
	 * @return void
	 */
	private function disable_competing_schema(): void {
		add_filter( 'wpseo_json_ld_output', '__return_false' );            // Yoast SEO.
		add_filter( 'rank_math/json_ld', '__return_empty_array', 99 );     // Rank Math.
		add_filter( 'aioseo_schema_disable', '__return_true' );            // All in One SEO.
	}

	/**
	 * Transient lifetime for pre-cached JSON-LD output, in seconds.
	 *
	 * Schema rarely changes between edits; a long TTL keeps wp_head
	 * injection within the 5 ms budget by serving cached JSON. Per-post
	 * edits invalidate the relevant transient immediately, and a global
	 * version salt (see get_cache_key) lets settings changes flush all.
	 *
	 * @since 2.0.0
	 */
	const CACHE_TTL = 43200; // 12 hours.

	/**
	 * Option holding the global schema-cache version salt.
	 *
	 * @since 2.0.0
	 */
	const CACHE_VERSION_OPTION = 'ranklance_schema_cache_ver';

	/**
	 * Outputs the JSON-LD script tag with the @graph array.
	 *
	 * Builds schema nodes for the current page, wraps them in
	 * a @graph array, and outputs a single script tag. Skips
	 * output if another SEO plugin is detected handling schema.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function output_schema(): void {
		// In AEO-only coexistence mode, defer schema output to the other SEO plugin.
		if ( Conflict_Detector::aeo_only_active() ) {
			return;
		}

		if ( $this->should_skip_schema() ) {
			return;
		}

		$json = $this->get_cached_json();

		if ( '' === $json ) {
			return;
		}

		echo "\n<!-- Ranklance JSON-LD -->\n";
		// The class lets the crawler tell Ranklance's block from other plugins' (coverage metric).
		// harness-ignore: wp-no-inline-script
		printf( '<script type="application/ld+json" class="ranklance-schema">%s</script>' . "\n", $json ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $json is wp_json_encode() output built in build_json() without JSON_UNESCAPED_SLASHES, so slashes are escaped and a "</script>" in content cannot break out; HTML-escaping here would corrupt valid JSON-LD.
	}

	/**
	 * Returns the JSON-LD string for the current page, using the cache.
	 *
	 * On a cache hit the pre-built JSON is returned directly, keeping the
	 * wp_head injection within the 5 ms budget. On a miss the graph is built
	 * synchronously and cached for subsequent loads. Archives and search
	 * results are not cached (no stable key) and are always built live.
	 *
	 * @since 2.0.0
	 *
	 * @return string JSON-LD string, or empty string when there is nothing to output.
	 */
	private function get_cached_json(): string {
		$cache_key = $this->get_cache_key();

		if ( '' !== $cache_key ) {
			$cached = get_transient( $cache_key );
			if ( is_string( $cached ) ) {
				return $cached;
			}
		}

		$json = $this->build_json();

		if ( '' !== $cache_key && '' !== $json ) {
			set_transient( $cache_key, $json, self::CACHE_TTL );
		}

		return $json;
	}

	/**
	 * Builds the encoded JSON-LD string for the current page.
	 *
	 * @since 2.0.0
	 *
	 * @return string Encoded JSON, or empty string when the graph is empty or encoding fails.
	 */
	private function build_json(): string {
		$graph = $this->build_graph();

		if ( empty( $graph ) ) {
			return '';
		}

		$schema = array(
			'@context' => 'https://schema.org',
			'@graph'   => $graph,
		);

		/**
		 * Filters the complete JSON-LD schema before output.
		 *
		 * Allows modification of the entire @graph array including
		 * adding custom schema types or modifying existing ones.
		 *
		 * @since 1.0.0
		 *
		 * @param array $schema The complete schema array with @context and @graph.
		 */
		$schema = apply_filters( 'ranklance_schema_output', $schema );

		// Guarantee @graph is always a JSON array, not an object. PHP encodes
		// non-sequential arrays (e.g. after merge_managed_schema uses
		// array_filter which preserves keys) as {} rather than []. This would
		// fail Google's Structured Data validator (T1-SCHEMA-004).
		if ( isset( $schema['@graph'] ) && is_array( $schema['@graph'] ) ) {
			$schema['@graph'] = array_values( $schema['@graph'] );
		}

		// Encode WITHOUT JSON_UNESCAPED_SLASHES so every forward slash is emitted
		// escaped (as backslash-slash). Google accepts escaped slashes in
		// JSON-LD, and this guarantees a closing script-tag sequence inside user
		// content is emitted with an escaped slash and therefore cannot terminate
		// the inline script element this JSON is printed into.
		$json = wp_json_encode( $schema, JSON_UNESCAPED_UNICODE );

		return false === $json ? '' : $json;
	}

	/**
	 * Returns the transient cache key for the current page context.
	 *
	 * Embeds a global version salt so a settings change can flush all
	 * cached schema at once via flush_cache(). Returns an empty string for
	 * contexts that should not be cached (archives, search).
	 *
	 * @since 2.0.0
	 * @since 2.2.0 Includes the plugin version, so an update does not serve schema built by the old version.
	 *
	 * @return string Cache key, or empty string when caching does not apply.
	 */
	private function get_cache_key(): string {
		if ( is_singular() ) {
			$post_id = get_queried_object_id();
			if ( $post_id > 0 ) {
				return self::cache_key( (string) $post_id );
			}
		} elseif ( is_front_page() ) {
			return self::cache_key( 'front' );
		}

		return '';
	}

	/**
	 * Builds a schema cache key from the version salt, the plugin version and a page part.
	 *
	 * @since 2.2.0
	 *
	 * @param string $page Post ID, or "front" for the front page.
	 * @return string Transient name.
	 */
	private static function cache_key( string $page ): string {
		$version = (int) get_option( self::CACHE_VERSION_OPTION, 1 );
		return sprintf( 'ranklance_schema_%d_%s_%s', $version, RANKLANCE_VERSION, $page );
	}

	/**
	 * Invalidates the cached schema for a single post.
	 *
	 * Hooked to save_post and deleted_post so an edit refreshes that post's
	 * JSON-LD immediately. Also clears the front-page cache since the post
	 * may influence front-page output.
	 *
	 * @since 2.0.0
	 *
	 * @param int $post_id Post ID that changed.
	 * @return void
	 */
	public function clear_post_schema_cache( int $post_id ): void {
		delete_transient( self::cache_key( (string) $post_id ) );
		delete_transient( self::cache_key( 'front' ) );
	}

	/**
	 * Flushes all cached schema by bumping the global version salt.
	 *
	 * Called when site-wide schema inputs change (e.g. Organization
	 * settings), since those affect every page's @graph.
	 *
	 * @since 2.0.0
	 *
	 * @return void
	 */
	public static function flush_cache(): void {
		$version = (int) get_option( self::CACHE_VERSION_OPTION, 1 );
		update_option( self::CACHE_VERSION_OPTION, $version + 1, false );
	}

	/**
	 * Whether a string is usable as a schema logo/image URL.
	 *
	 * Requires an absolute http(s) URL whose host has a dot (so a bare word
	 * that sanitize_url() turned into "http://wisdmlabs" fails), and, when
	 * the path has a file extension, an image one. Extension-less URLs
	 * (CDNs, image services) are accepted.
	 *
	 * @since 2.1.1
	 *
	 * @param string $url Candidate URL.
	 * @return bool True when the URL can be emitted as an image.
	 */
	public static function is_valid_image_url( string $url ): bool {
		$parts = wp_parse_url( trim( $url ) );

		if ( ! is_array( $parts ) || empty( $parts['host'] ) || ! in_array( strtolower( $parts['scheme'] ?? '' ), array( 'http', 'https' ), true ) ) {
			return false;
		}

		if ( false === strpos( $parts['host'], '.' ) ) {
			return false;
		}

		$extension = strtolower( pathinfo( $parts['path'] ?? '', PATHINFO_EXTENSION ) );

		return '' === $extension || in_array( $extension, array( 'png', 'jpg', 'jpeg', 'gif', 'webp', 'svg', 'avif' ), true );
	}

	/**
	 * Builds the @graph array of schema nodes for the current page.
	 *
	 * Determines the page type and assembles the appropriate
	 * combination of schema nodes: Organization is always included,
	 * then page-specific types like Article or WebPage.
	 *
	 * @since 1.0.0
	 *
	 * @return array<array<string, mixed>> Array of schema node arrays.
	 */
	private function build_graph(): array {
		$graph = array();

		// Organization and WebSite are emitted on every page so that
		// WebPage.isPartOf and Article.mainEntityOfPage references to
		// #website / #organization always resolve (fixes T1-SCHEMA-001).
		$graph[] = $this->get_organization_schema();
		$graph[] = $this->get_website_schema();

		// Site-level LocalBusiness node, when business NAP info is configured.
		$local_business = \Ranklance\Schema\Local_Business_Node::build();
		if ( ! empty( $local_business ) ) {
			$graph[] = $local_business;
		}

		if ( is_singular() ) {
			$post = get_queried_object();
			if ( $post instanceof \WP_Post ) {
				$graph[] = $this->get_webpage_schema( $post );
				$graph[] = $this->get_article_schema( $post );
				if ( $this->settings->get( 'schema.breadcrumbs', true ) ) {
					$graph = array_merge( $graph, $this->get_breadcrumb_schema( $post ) );
				}

				// Merge agent-managed entities (FAQPage, HowTo, Product, etc.)
				// stored by the Schema Executor, skipping any @type already
				// produced programmatically above to avoid duplicates.
				$graph = $this->merge_managed_schema( $graph, $post );

				// Merge JSON-LD derived from Ranklance content blocks in the
				// post (FAQ -> FAQPage, HowTo -> HowTo, Schema -> custom JSON-LD).
				$graph = self::merge_block_schema( $graph, Content_Blocks::get_block_schema( $post ) );
			}
		}

		$graph = $this->suppress_conflicting_types( $graph );

		$graph = array_filter( $graph );

		return array_values( $graph );
	}

	/**
	 * Appends content-block schema nodes, letting a block node replace a node with the same @id.
	 *
	 * A Custom Schema block that reuses a generated @id (#organization, #website,
	 * <url>#webpage) is the author deliberately describing that entity in more
	 * detail, e.g. an AboutPage or an Organization with parentOrganization.
	 * Appending it would leave two nodes with one @id and conflicting data, so
	 * the block's node takes the generated node's place instead. Nodes without
	 * a matching @id are appended as before; among blocks, the later one wins.
	 *
	 * @since 2.2.0
	 *
	 * @param array<int, mixed>                $graph Graph built so far (may hold nulls).
	 * @param array<int, array<string, mixed>> $nodes Nodes from Content_Blocks::get_block_schema().
	 * @return array<int, mixed> Merged graph.
	 */
	private static function merge_block_schema( array $graph, array $nodes ): array {
		$index = array();
		foreach ( $graph as $i => $node ) {
			if ( is_array( $node ) && isset( $node['@id'] ) && is_string( $node['@id'] ) ) {
				$index[ $node['@id'] ] = $i;
			}
		}

		foreach ( $nodes as $node ) {
			$id = isset( $node['@id'] ) && is_string( $node['@id'] ) ? $node['@id'] : '';
			if ( '' !== $id && isset( $index[ $id ] ) ) {
				$graph[ $index[ $id ] ] = $node;
				continue;
			}
			$graph[] = $node;
			if ( '' !== $id ) {
				$index[ $id ] = array_key_last( $graph );
			}
		}

		return $graph;
	}

	/**
	 * Merges Schema-Executor-managed JSON-LD entities into the graph.
	 *
	 * Reads the `_ranklance_schema` post meta (written by the approval queue
	 * when a schema proposal is applied) and appends each entity whose @type
	 * is not already present in the programmatic graph. This is the single
	 * point where agent-managed schema reaches the frontend.
	 *
	 * @since 1.5.0
	 *
	 * @param array<int, array<string, mixed>> $graph Programmatic graph nodes.
	 * @param \WP_Post                         $post  Current post.
	 * @return array<int, array<string, mixed>> Graph with managed entities merged in.
	 */
	private function merge_managed_schema( array $graph, \WP_Post $post ): array {
		$stored = get_post_meta( $post->ID, '_ranklance_schema', true );

		if ( empty( $stored ) || ! is_array( $stored ) ) {
			return $graph;
		}

		// Normalize storage shape to a flat list of entity arrays.
		if ( isset( $stored['@graph'] ) && is_array( $stored['@graph'] ) ) {
			$entities = $stored['@graph'];
		} elseif ( isset( $stored['@type'] ) ) {
			$entities = array( $stored );
		} else {
			$entities = array_filter( $stored, 'is_array' );
		}

		// Collect @types already emitted so managed entities never duplicate them.
		$existing_types = array();
		foreach ( $graph as $node ) {
			if ( is_array( $node ) && isset( $node['@type'] ) ) {
				$existing_types[] = $node['@type'];
			}
		}

		foreach ( $entities as $entity ) {
			if ( ! is_array( $entity ) || empty( $entity['@type'] ) ) {
				continue;
			}
			if ( in_array( $entity['@type'], $existing_types, true ) ) {
				continue;
			}
			$graph[]          = $entity;
			$existing_types[] = $entity['@type'];
		}

		// Re-index to guarantee a sequential array so PHP encodes @graph as
		// a JSON array [] rather than an object {} (T1-SCHEMA-004).
		return array_values( $graph );
	}

	/**
	 * Returns the Organization schema node for the site.
	 *
	 * Uses the site name, URL, and custom logo. Included on
	 * every page as the publisher/owner entity reference.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, mixed> Organization schema node.
	 */
	private function get_organization_schema(): array {
		$name = (string) $this->settings->get( 'schema.org_name', '' );
		if ( '' === $name ) {
			$name = get_bloginfo( 'name' );
		}

		$url = (string) $this->settings->get( 'schema.org_url', '' );
		if ( '' === $url ) {
			$url = home_url( '/' );
		}

		$is_person = 'person' === $this->settings->get( 'schema.org_type', 'organization' );

		// The @id stays "#organization" for a Person too: WebSite and Article
		// nodes reference it as publisher, and an @id is only an identifier.
		$schema = array(
			'@type' => $is_person ? 'Person' : 'Organization',
			'@id'   => home_url( '/#organization' ),
			'name'  => $name,
			'url'   => $url,
		);

		// Logo: prefer the configured logo, fall back to the theme's custom logo.
		// An invalid stored value (e.g. "http://wisdmlabs") is dropped, not emitted.
		$logo_url = (string) $this->settings->get( 'schema.org_logo', '' );
		if ( ! self::is_valid_image_url( $logo_url ) ) {
			$logo_url = '';
		}
		if ( '' === $logo_url ) {
			$custom_logo_id = get_theme_mod( 'custom_logo' );
			if ( $custom_logo_id ) {
				$maybe_logo = wp_get_attachment_image_url( (int) $custom_logo_id, 'full' );
				if ( false !== $maybe_logo ) {
					$logo_url = $maybe_logo;
				}
			}
		}

		if ( '' !== $logo_url ) {
			// schema.org Person has no "logo" property; a person's picture is "image".
			$schema[ $is_person ? 'image' : 'logo' ] = array(
				'@type' => 'ImageObject',
				'url'   => $logo_url,
			);
		}

		// Social profile URLs become the Organization sameAs array.
		$socials = $this->settings->get( 'schema.org_socials', array() );
		if ( is_array( $socials ) ) {
			$socials = array_values( array_filter( array_map( 'esc_url_raw', $socials ) ) );
			if ( ! empty( $socials ) ) {
				$schema['sameAs'] = $socials;
			}
		}

		return $schema;
	}

	/**
	 * Removes graph nodes whose @type a theme or other plugin already emits.
	 *
	 * Provides per-type duplicate suppression (Tier-1-Free §4.7): rather than
	 * dropping all Ranklance schema when a competitor is present, callers can
	 * declare specific @types to suppress via the filter below. Useful when a
	 * theme hard-codes, say, an Organization or BreadcrumbList block.
	 *
	 * @since 2.0.0
	 *
	 * @param array<int, array<string, mixed>> $graph Schema graph nodes.
	 * @return array<int, array<string, mixed>> Graph with suppressed @types removed.
	 */
	private function suppress_conflicting_types( array $graph ): array {
		/**
		 * Filters the list of schema @types Ranklance should NOT output.
		 *
		 * Return an array of @type strings (e.g. array( 'Article' )) that are
		 * already provided by the active theme or another plugin, so Ranklance
		 * suppresses only those types instead of its entire graph.
		 *
		 * @since 2.0.0
		 *
		 * @param array<int, string> $types Schema @types to suppress. Default empty.
		 */
		$suppressed = (array) apply_filters( 'ranklance_suppress_schema_types', array() );

		if ( empty( $suppressed ) ) {
			return $graph;
		}

		return array_filter(
			$graph,
			static function ( $node ) use ( $suppressed ) {
				return ! ( is_array( $node ) && isset( $node['@type'] ) && in_array( $node['@type'], $suppressed, true ) );
			}
		);
	}

	/**
	 * Returns the WebSite schema node for the front page.
	 *
	 * Includes site name, URL, and SearchAction for sitelinks
	 * search box eligibility in Google results.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, mixed> WebSite schema node.
	 */
	private function get_website_schema(): array {
		$schema = array(
			'@type'     => 'WebSite',
			'@id'       => home_url( '/#website' ),
			'name'      => get_bloginfo( 'name' ),
			'url'       => home_url( '/' ),
			'publisher' => array(
				'@id' => home_url( '/#organization' ),
			),
		);

		// Sitelinks search box, unless switched off on the Schema tab.
		if ( $this->settings->get( 'schema.searchaction', true ) ) {
			$schema['potentialAction'] = array(
				'@type'       => 'SearchAction',
				'target'      => home_url( '/?s={search_term_string}' ),
				'query-input' => 'required name=search_term_string',
			);
		}

		return $schema;
	}

	/**
	 * Returns the WebPage schema node for a singular post or page.
	 *
	 * Links to the Organization as the publisher and provides
	 * the canonical URL, title, description, and modification dates.
	 *
	 * @since 1.0.0
	 *
	 * @param \WP_Post $post Post object.
	 * @return array<string, mixed> WebPage schema node.
	 */
	private function get_webpage_schema( \WP_Post $post ): array {
		$schema = array(
			'@type'         => 'WebPage',
			'@id'           => get_permalink( $post ) . '#webpage',
			'url'           => get_permalink( $post ),
			'name'          => Breadcrumb_Trail::plain_text( get_the_title( $post ) ),
			'datePublished' => get_the_date( 'c', $post ),
			'dateModified'  => get_the_modified_date( 'c', $post ),
			'isPartOf'      => array(
				'@id' => home_url( '/#website' ),
			),
		);

		$description = get_post_meta( $post->ID, Meta_Editor::META_DESCRIPTION, true );
		if ( is_string( $description ) && '' !== $description ) {
			$schema['description'] = $description;
		}

		return $schema;
	}

	/**
	 * Returns the Article or BlogPosting schema node for a post.
	 *
	 * Only generates for the 'post' post type. Uses BlogPosting
	 * for standard blog posts and Article as fallback. Includes
	 * author, headline, image, and word count.
	 *
	 * @since 1.0.0
	 *
	 * @param \WP_Post $post Post object.
	 * @return array<string, mixed>|null Article schema node or null for non-post types.
	 */
	private function get_article_schema( \WP_Post $post ): ?array {
		// "Default Post Schema" on the Schema tab: BlogPosting (default), Article, or none ('').
		$type = (string) $this->settings->get( 'schema.default_type', 'BlogPosting' );
		if ( 'post' !== $post->post_type || ! in_array( $type, array( 'BlogPosting', 'Article' ), true ) ) {
			return null;
		}

		$schema = array(
			'@type'            => $type,
			'@id'              => get_permalink( $post ) . '#article',
			'headline'         => Breadcrumb_Trail::plain_text( get_the_title( $post ) ),
			'datePublished'    => get_the_date( 'c', $post ),
			'dateModified'     => get_the_modified_date( 'c', $post ),
			'mainEntityOfPage' => array(
				'@id' => get_permalink( $post ) . '#webpage',
			),
			'publisher'        => array(
				'@id' => home_url( '/#organization' ),
			),
			'author'           => $this->get_author_schema( $post ),
			'wordCount'        => str_word_count( wp_strip_all_tags( $post->post_content ) ),
		);

		if ( has_post_thumbnail( $post ) ) {
			$image_url = wp_get_attachment_image_url( get_post_thumbnail_id( $post ), 'large' );
			if ( false !== $image_url ) {
				$schema['image'] = array(
					'@type' => 'ImageObject',
					'url'   => $image_url,
				);
			}
		}

		$description = get_post_meta( $post->ID, Meta_Editor::META_DESCRIPTION, true );
		if ( is_string( $description ) && '' !== $description ) {
			$schema['description'] = $description;
		}

		return $schema;
	}

	/**
	 * Returns the author schema for a post's author.
	 *
	 * Builds a Person node with the author's display name,
	 * URL, and avatar if available.
	 *
	 * @since 1.0.0
	 *
	 * @param \WP_Post $post Post object.
	 * @return array<string, mixed> Person schema node.
	 */
	private function get_author_schema( \WP_Post $post ): array {
		$author_id = (int) $post->post_author;

		$schema = array(
			'@type' => 'Person',
			'name'  => get_the_author_meta( 'display_name', $author_id ),
		);

		$author_url = get_author_posts_url( $author_id );
		if ( '' !== $author_url ) {
			$schema['url'] = $author_url;
		}

		return $schema;
	}

	/**
	 * Builds BreadcrumbList schema nodes from the current page hierarchy.
	 *
	 * Generates breadcrumbs from Home > Parent Page > Current Page
	 * for hierarchical post types, or Home > Category > Post for
	 * posts with categories assigned.
	 *
	 * @since 1.0.0
	 *
	 * @param \WP_Post $post Post object.
	 * @return array<array<string, mixed>> Array containing the BreadcrumbList node, or empty.
	 */
	private function get_breadcrumb_schema( \WP_Post $post ): array {
		// Single source of truth: the same trail feeds the visible breadcrumb
		// renderer (Breadcrumb_Trail), so the emitted schema and the on-page
		// trail can never diverge.
		$trail = Breadcrumb_Trail::get_trail( $post );

		if ( count( $trail ) < 2 ) {
			return array();
		}

		$items    = array();
		$position = 0;

		foreach ( $trail as $crumb ) {
			++$position;
			$items[] = array(
				'@type'    => 'ListItem',
				'position' => $position,
				'name'     => $crumb['name'],
				'item'     => $crumb['url'],
			);
		}

		return array(
			array(
				'@type'           => 'BreadcrumbList',
				'@id'             => get_permalink( $post ) . '#breadcrumb',
				'itemListElement' => $items,
			),
		);
	}

	/**
	 * Checks whether schema output should be skipped.
	 *
	 * Detects competing SEO plugins that handle their own schema
	 * output (Yoast, Rank Math, AIOSEO) and skips our output
	 * to avoid duplicate structured data — except in Full Mode, where
	 * Ranklance's schema wins and the competitor's is switched off.
	 * While no mode is chosen yet, the admin chooser notice is shown.
	 *
	 * @since 1.0.0
	 *
	 * @return bool True if schema output should be skipped.
	 */
	private function should_skip_schema(): bool {
		$all_settings = $this->settings->get_all();
		// "Enable Schema" on the Schema tab (schema.enabled); disable_schema is the legacy key.
		if ( ! empty( $all_settings['disable_schema'] ) || ! $this->settings->get( 'schema.enabled', true ) ) {
			return true;
		}

		/**
		 * Filters whether to skip JSON-LD schema output.
		 *
		 * Return true to suppress all Ranklance schema output,
		 * for example when a theme or other plugin handles
		 * structured data independently.
		 *
		 * @since 1.0.0
		 *
		 * @param bool $skip Whether to skip schema output. Default false.
		 */
		if ( apply_filters( 'ranklance_skip_schema_output', false ) ) {
			return true;
		}

		if ( $this->is_full_mode() ) {
			return false;
		}

		return $this->detect_competing_schema_plugin();
	}

	/**
	 * Detects whether a competing SEO plugin is active and handling schema.
	 *
	 * Checks for Yoast SEO, Rank Math, and All in One SEO by their
	 * main class names. Uses class_exists() to avoid dependency on
	 * is_plugin_active() which requires admin context.
	 *
	 * @since 1.0.0
	 *
	 * @return bool True if a competing schema plugin is detected.
	 */
	private function detect_competing_schema_plugin(): bool {
		$competing_classes = array(
			'WPSEO_Schema',          // Yoast SEO schema handler.
			'RankMath',              // Rank Math main class.
			'AIOSEO\\Plugin\\AIOSEO', // All in One SEO main class.
		);

		foreach ( $competing_classes as $class ) {
			if ( class_exists( $class, false ) ) {
				return true;
			}
		}

		return false;
	}
}
