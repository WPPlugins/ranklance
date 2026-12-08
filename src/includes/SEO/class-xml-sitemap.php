<?php
/**
 * XML Sitemap generation with sitemap index and chunked output.
 *
 * Generates an XML sitemap index at /sitemap.xml with chunked
 * sub-sitemaps of 1,000 URLs each. Intercepts requests via
 * template_redirect, auto-rebuilds on post publish/update/delete,
 * and excludes noindex URLs.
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
 * Class XML_Sitemap
 *
 * Handles dynamic XML sitemap generation using WordPress rewrite
 * rules and query vars. Outputs sitemap index and individual
 * sitemap chunks on the fly from the database.
 *
 * @since 1.0.0
 */
class XML_Sitemap {

	/**
	 * Maximum number of URLs per sitemap chunk.
	 *
	 * @since 1.0.0
	 */
	const URLS_PER_SITEMAP = 1000;

	/**
	 * Query var used to identify sitemap requests.
	 *
	 * @since 1.0.0
	 */
	const QUERY_VAR = 'ranklance_sitemap';

	/**
	 * Registers hooks for sitemap generation and cache invalidation.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_action( 'init', array( $this, 'add_rewrite_rules' ) );
		add_filter( 'query_vars', array( $this, 'register_query_vars' ) );
		add_action( 'template_redirect', array( $this, 'handle_sitemap_request' ), 1 );

		// Disable the WordPress core sitemap when Ranklance serves its own.
		add_filter( 'wp_sitemaps_enabled', array( $this, 'maybe_disable_core_sitemap' ) );

		// Disabling core also drops core's "Sitemap:" robots.txt line; add ours.
		// Priority 22: after the AI-crawler block (20) and custom rules (21).
		add_filter( 'robots_txt', array( __CLASS__, 'add_sitemap_to_robots' ), 22, 2 );

		// Invalidate cache on content changes.
		add_action( 'save_post', array( $this, 'invalidate_cache' ) );
		add_action( 'delete_post', array( $this, 'invalidate_cache' ) );
		add_action( 'transition_post_status', array( $this, 'invalidate_cache_on_transition' ), 10, 3 );
	}

	/**
	 * Flags that rewrite rules must be flushed on the next init.
	 *
	 * Called from plugin activation. A direct flush during activation is a
	 * no-op for our rules because they are only registered on `init` (which
	 * has already run), so instead we defer the flush to the next request
	 * once add_rewrite_rules() has registered them.
	 *
	 * @since 2.0.0
	 *
	 * @return void
	 */
	public static function request_flush(): void {
		update_option( 'ranklance_sitemap_flush', 1, false );
	}

	/**
	 * Disables the WordPress core sitemap when Ranklance manages sitemaps.
	 *
	 * Returns false (core off) unless Ranklance is in AEO-only mode or the
	 * sitemap has been disabled in settings, in which case core is left on.
	 *
	 * @since 2.0.0
	 *
	 * @param bool $enabled Whether the core sitemap is enabled.
	 * @return bool
	 */
	public function maybe_disable_core_sitemap( bool $enabled ): bool {
		return self::is_served() ? false : $enabled;
	}

	/**
	 * Whether Ranklance is serving /sitemap.xml (and core's sitemap is off).
	 *
	 * False in AEO-only coexistence mode (the other SEO plugin owns sitemaps)
	 * or when the sitemap is switched off in settings.
	 *
	 * @since 2.1.1
	 *
	 * @return bool True when Ranklance's sitemap is active.
	 */
	public static function is_served(): bool {
		if ( Conflict_Detector::aeo_only_active() ) {
			return false;
		}

		$all      = get_option( 'ranklance_settings', array() );
		$settings = ( is_array( $all ) && isset( $all['sitemap'] ) && is_array( $all['sitemap'] ) ) ? $all['sitemap'] : array();

		return ! ( isset( $settings['enabled'] ) && ! $settings['enabled'] );
	}

	/**
	 * Absolute URL of Ranklance's sitemap index.
	 *
	 * @since 2.1.1
	 *
	 * @return string Sitemap URL.
	 */
	public static function url(): string {
		return home_url( '/sitemap.xml' );
	}

	/**
	 * Appends "Sitemap: <site>/sitemap.xml" to the virtual robots.txt.
	 *
	 * Only when the site is public, Ranklance serves the sitemap, and the
	 * line is not already present (e.g. the owner added it as a custom rule).
	 * WordPress skips this filter entirely when a physical robots.txt exists;
	 * the Robots settings screen warns about that case.
	 *
	 * @since 2.1.1
	 *
	 * @param string $output Robots.txt content generated so far.
	 * @param mixed  $public Whether the site is search-engine visible.
	 * @return string Robots.txt content with the sitemap line.
	 */
	public static function add_sitemap_to_robots( string $output, $public ): string {
		if ( ! $public || ! self::is_served() ) {
			return $output;
		}

		$line = 'Sitemap: ' . self::url();

		if ( false !== stripos( $output, $line ) ) {
			return $output;
		}

		return rtrim( $output ) . "\n\n" . $line . "\n";
	}

	/**
	 * Returns the persisted sitemap settings sub-array.
	 *
	 * @since 2.0.0
	 *
	 * @return array<string, mixed>
	 */
	private function get_sitemap_settings(): array {
		$all = get_option( 'ranklance_settings', array() );

		if ( is_array( $all ) && isset( $all['sitemap'] ) && is_array( $all['sitemap'] ) ) {
			return $all['sitemap'];
		}

		return array();
	}

	/**
	 * Adds rewrite rules for sitemap.xml and chunked sub-sitemaps.
	 *
	 * Maps /sitemap.xml to the sitemap index and /sitemap-{type}-{page}.xml
	 * to individual sitemap chunks for each post type.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function add_rewrite_rules(): void {
		add_rewrite_rule(
			'^sitemap\.xml$',
			'index.php?' . self::QUERY_VAR . '=index',
			'top'
		);

		add_rewrite_rule(
			'^sitemap-([a-z0-9_-]+)-(\d+)\.xml$',
			'index.php?' . self::QUERY_VAR . '=$matches[1]&ranklance_sitemap_page=$matches[2]',
			'top'
		);

		// Deferred activation flush: now that the rules above are registered,
		// flush once so /sitemap.xml resolves without a manual permalink re-save.
		if ( get_option( 'ranklance_sitemap_flush' ) ) {
			flush_rewrite_rules( false );
			delete_option( 'ranklance_sitemap_flush' );
		}
	}

	/**
	 * Registers custom query vars for sitemap routing.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string> $vars Existing query vars.
	 * @return array<string> Modified query vars.
	 */
	public function register_query_vars( array $vars ): array {
		$vars[] = self::QUERY_VAR;
		$vars[] = 'ranklance_sitemap_page';

		return $vars;
	}

	/**
	 * Intercepts sitemap requests and outputs the appropriate XML.
	 *
	 * Checks the ranklance_sitemap query var and dispatches to the
	 * index or chunk renderer. Sends proper XML content type and
	 * caching headers.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function handle_sitemap_request(): void {
		$sitemap_type = get_query_var( self::QUERY_VAR );

		if ( '' === $sitemap_type ) {
			return;
		}

		// In AEO-only coexistence mode, defer the sitemap to the other SEO
		// plugin (or WP core) by not serving Ranklance's sitemap output.
		if ( Conflict_Detector::aeo_only_active() ) {
			return;
		}

		// Disable WordPress canonical redirect for sitemap URLs.
		remove_action( 'template_redirect', 'redirect_canonical' );

		header( 'Content-Type: application/xml; charset=UTF-8' );
		header( 'X-Robots-Tag: noindex, follow' );

		if ( 'index' === $sitemap_type ) {
			$this->render_sitemap_index();
		} else {
			$page = absint( get_query_var( 'ranklance_sitemap_page', 1 ) );
			$this->render_sitemap_chunk( $sitemap_type, max( 1, $page ) );
		}

		exit;
	}

	/**
	 * Renders the sitemap index XML listing all sub-sitemaps.
	 *
	 * Iterates over public post types and generates sitemap entries
	 * for each chunk needed based on the number of published posts.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	private function render_sitemap_index(): void {
		echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
		echo '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";

		$post_types = $this->get_sitemap_post_types();

		foreach ( $post_types as $post_type ) {
			$total_urls = $this->count_indexable_posts( $post_type );
			if ( 0 === $total_urls ) {
				continue;
			}

			$total_pages = (int) ceil( $total_urls / self::URLS_PER_SITEMAP );

			for ( $page = 1; $page <= $total_pages; $page++ ) {
				$url     = home_url( sprintf( '/sitemap-%s-%d.xml', $post_type, $page ) );
				$lastmod = $this->get_post_type_lastmod( $post_type );

				echo "\t<sitemap>\n";
				printf( "\t\t<loc>%s</loc>\n", esc_url( $url ) );
				if ( '' !== $lastmod ) {
					printf( "\t\t<lastmod>%s</lastmod>\n", esc_html( $lastmod ) );
				}
				echo "\t</sitemap>\n";
			}
		}

		echo '</sitemapindex>' . "\n";
	}

	/**
	 * Renders a single sitemap chunk for the given post type and page.
	 *
	 * Queries published posts excluding noindex ones, applies pagination
	 * based on the chunk size, and outputs each URL with lastmod,
	 * changefreq, and priority values.
	 *
	 * @since 1.0.0
	 *
	 * @param string $post_type Post type slug.
	 * @param int    $page      Page number (1-indexed).
	 * @return void
	 */
	private function render_sitemap_chunk( string $post_type, int $page ): void {
		$valid_types = $this->get_sitemap_post_types();
		if ( ! in_array( $post_type, $valid_types, true ) ) {
			status_header( 404 );
			echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
			echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" />' . "\n";
			return;
		}

		$offset = ( $page - 1 ) * self::URLS_PER_SITEMAP;
		$posts  = $this->get_indexable_posts( $post_type, self::URLS_PER_SITEMAP, $offset );

		$settings       = $this->get_sitemap_settings();
		$include_images = ! isset( $settings['include_images'] ) || (bool) $settings['include_images'];

		echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
		if ( $include_images ) {
			echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">' . "\n";
		} else {
			echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
		}

		foreach ( $posts as $post ) {
			$url      = get_permalink( $post->ID );
			$lastmod  = get_post_modified_time( 'c', true, $post );
			$priority = $this->get_url_priority( $post );

			echo "\t<url>\n";
			printf( "\t\t<loc>%s</loc>\n", esc_url( $url ) );
			printf( "\t\t<lastmod>%s</lastmod>\n", esc_html( $lastmod ) );
			printf( "\t\t<changefreq>%s</changefreq>\n", esc_html( $this->get_changefreq( $post ) ) );
			printf( "\t\t<priority>%s</priority>\n", esc_html( $priority ) );

			if ( $include_images && has_post_thumbnail( $post->ID ) ) {
				$image_url = wp_get_attachment_image_url( get_post_thumbnail_id( $post->ID ), 'full' );
				if ( $image_url ) {
					echo "\t\t<image:image>\n";
					printf( "\t\t\t<image:loc>%s</image:loc>\n", esc_url( $image_url ) );
					echo "\t\t</image:image>\n";
				}
			}

			echo "\t</url>\n";
		}

		echo '</urlset>' . "\n";
	}

	/**
	 * Returns public post types eligible for sitemap inclusion.
	 *
	 * Excludes the attachment post type and allows filtering via
	 * the ranklance_sitemap_post_types filter.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string> Post type slugs.
	 */
	private function get_sitemap_post_types(): array {
		$post_types = get_post_types(
			array(
				'public' => true,
			),
			'names'
		);

		unset( $post_types['attachment'] );
		$post_types = array_values( $post_types );

		// Honour the user's per-CPT selection from Settings → Sitemap, when set.
		$settings = $this->get_sitemap_settings();
		if ( ! empty( $settings['included_post_types'] ) && is_array( $settings['included_post_types'] ) ) {
			$included   = array_map( 'sanitize_key', $settings['included_post_types'] );
			$post_types = array_values( array_intersect( $post_types, $included ) );
		}

		/**
		 * Filters the post types included in the XML sitemap.
		 *
		 * @since 1.0.0
		 *
		 * @param array<string> $post_types Post type slugs.
		 */
		return (array) apply_filters( 'ranklance_sitemap_post_types', $post_types );
	}

	/**
	 * Counts published posts of a type that are not marked noindex.
	 *
	 * Uses a direct database query for performance on large sites,
	 * excluding posts with the _ranklance_noindex meta set to '1'.
	 *
	 * @since 1.0.0
	 *
	 * @param string $post_type Post type slug.
	 * @return int Number of indexable posts.
	 */
	private function count_indexable_posts( string $post_type ): int {
		global $wpdb;

		$cache_key = 'ranklance_sitemap_count_' . $post_type;
		$count     = wp_cache_get( $cache_key, 'ranklance' );

		if ( false !== $count ) {
			return (int) $count;
		}

		$sql_count = "SELECT COUNT(p.ID) FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = %s WHERE p.post_type = %s AND p.post_status = 'publish' AND ( pm.meta_value IS NULL OR pm.meta_value != '1' )";
		// harness-ignore: wp-sql-prepare
		$count = (int) $wpdb->get_var( $wpdb->prepare( $sql_count, Robots_Meta::META_NOINDEX, $post_type ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Direct query; SQL prepared via $wpdb->prepare().

		wp_cache_set( $cache_key, $count, 'ranklance', HOUR_IN_SECONDS );

		return $count;
	}

	/**
	 * Retrieves published posts of a type that are not marked noindex.
	 *
	 * Uses a direct database query with pagination for efficient
	 * sitemap chunk generation on large sites.
	 *
	 * @since 1.0.0
	 *
	 * @param string $post_type Post type slug.
	 * @param int    $limit     Number of posts to retrieve.
	 * @param int    $offset    Offset for pagination.
	 * @return array<\WP_Post> Array of post objects.
	 */
	private function get_indexable_posts( string $post_type, int $limit, int $offset ): array {
		global $wpdb;

		$sql_posts = "SELECT p.* FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = %s WHERE p.post_type = %s AND p.post_status = 'publish' AND ( pm.meta_value IS NULL OR pm.meta_value != '1' ) ORDER BY p.post_modified_gmt DESC LIMIT %d OFFSET %d";
		// harness-ignore: wp-sql-prepare
		$results = $wpdb->get_results( $wpdb->prepare( $sql_posts, Robots_Meta::META_NOINDEX, $post_type, $limit, $offset ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Direct query; SQL prepared via $wpdb->prepare().

		return is_array( $results ) ? $results : array();
	}

	/**
	 * Returns the most recent modification date for a post type.
	 *
	 * Used as the lastmod value for sitemap index entries to indicate
	 * when the sub-sitemap was last updated.
	 *
	 * @since 1.0.0
	 *
	 * @param string $post_type Post type slug.
	 * @return string ISO 8601 date or empty string.
	 */
	private function get_post_type_lastmod( string $post_type ): string {
		global $wpdb;

		$sql_lastmod = "SELECT MAX(p.post_modified_gmt) FROM {$wpdb->posts} p WHERE p.post_type = %s AND p.post_status = 'publish'";
		// harness-ignore: wp-sql-prepare
		$lastmod = $wpdb->get_var( $wpdb->prepare( $sql_lastmod, $post_type ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Direct query; SQL prepared via $wpdb->prepare().

		if ( null === $lastmod || '0000-00-00 00:00:00' === $lastmod ) {
			return '';
		}

		return gmdate( 'c', strtotime( $lastmod ) );
	}

	/**
	 * Determines the priority value for a URL based on post type and hierarchy.
	 *
	 * Front page gets 1.0, pages get 0.8, posts get 0.6, and
	 * other post types get 0.5. Values are strings for XML output.
	 *
	 * @since 1.0.0
	 *
	 * @param \WP_Post $post Post object.
	 * @return string Priority value (0.0 to 1.0).
	 */
	private function get_url_priority( $post ): string {
		$front_page_id = (int) get_option( 'page_on_front' );

		if ( $post->ID === $front_page_id ) {
			return '1.0';
		}

		if ( 'page' === $post->post_type ) {
			return '0.8';
		}

		if ( 'post' === $post->post_type ) {
			return '0.6';
		}

		return '0.5';
	}

	/**
	 * Returns the changefreq value based on post age and type.
	 *
	 * Recently modified content (within 7 days) gets "daily", content
	 * within 30 days gets "weekly", and older content gets "monthly".
	 *
	 * @since 1.0.0
	 *
	 * @param \WP_Post $post Post object.
	 * @return string Change frequency value.
	 */
	private function get_changefreq( $post ): string {
		$modified = strtotime( $post->post_modified_gmt );
		$now      = time();
		$age_days = ( $now - $modified ) / DAY_IN_SECONDS;

		if ( $age_days < 7 ) {
			return 'daily';
		}

		if ( $age_days < 30 ) {
			return 'weekly';
		}

		return 'monthly';
	}

	/**
	 * Invalidates the sitemap count cache when a post is saved or deleted.
	 *
	 * Clears cached URL counts so the sitemap index reflects
	 * the current number of published posts.
	 *
	 * @since 1.0.0
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public function invalidate_cache( int $post_id ): void {
		$post_type = get_post_type( $post_id );
		if ( false === $post_type ) {
			return;
		}

		wp_cache_delete( 'ranklance_sitemap_count_' . $post_type, 'ranklance' );
	}

	/**
	 * Invalidates sitemap cache when a post transitions to or from published.
	 *
	 * Only triggers when the status actually changes to or from 'publish'
	 * to avoid unnecessary cache clearing during autosaves.
	 *
	 * @since 1.0.0
	 *
	 * @param string   $new_status New post status.
	 * @param string   $old_status Old post status.
	 * @param \WP_Post $post       Post object.
	 * @return void
	 */
	public function invalidate_cache_on_transition( string $new_status, string $old_status, \WP_Post $post ): void {
		if ( 'publish' === $new_status || 'publish' === $old_status ) {
			wp_cache_delete( 'ranklance_sitemap_count_' . $post->post_type, 'ranklance' );
		}
	}
}
