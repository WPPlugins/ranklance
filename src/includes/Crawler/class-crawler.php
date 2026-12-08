<?php
/**
 * WordPress-native on-site SEO crawler.
 *
 * Discovers all published URLs, fetches them via wp_remote_get(),
 * and passes each page through the Page_Analyzer to detect SEO
 * issues. Runs in batches via Action Scheduler to stay within
 * hosting memory and rate limits. Results are stored in the
 * ranklance_page_scores table.
 *
 * @package Ranklance\Crawler
 * @since   1.0.0
 */

declare( strict_types=1 );
namespace Ranklance\Crawler;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Ranklance\Settings;

/**
 * Class Crawler
 *
 * Orchestrates the site crawl lifecycle: URL discovery, batch
 * scheduling, page fetching, analysis, and score persistence.
 * Respects configurable rate limits and a 90% memory ceiling.
 *
 * @since 1.0.0
 */
class Crawler {

	/**
	 * Action Scheduler hook for processing a crawl batch.
	 *
	 * @since 1.0.0
	 */
	const BATCH_HOOK = 'ranklance_crawl_batch';

	/**
	 * Transient key tracking the current crawl run.
	 *
	 * @since 1.0.0
	 */
	const RUN_TRANSIENT = 'ranklance_crawl_run';

	/**
	 * Seconds a crawl may go without progress before it is considered dead.
	 *
	 * Action Scheduler reschedules each batch immediately, so a healthy crawl
	 * advances every few seconds. If no batch has run within this window the
	 * crawl is treated as stale (e.g. Action Scheduler stopped processing) and
	 * is cleared so the UI and the Run Audit button can recover.
	 *
	 * @since 1.5.0
	 */
	const STALE_AFTER = 600;

	/**
	 * Maximum fraction of PHP memory_limit the crawler may consume.
	 *
	 * @since 1.0.0
	 */
	const MEMORY_CEILING = 0.9;

	/**
	 * Batch size defaults per hosting profile.
	 *
	 * @since 1.0.0
	 * @var array<string, int>
	 */
	const BATCH_SIZES = array(
		'shared'    => 25,
		'vps'       => 50,
		'dedicated' => 100,
		'managed'   => 50,
	);

	/**
	 * Rate limit defaults per hosting profile (seconds between requests).
	 *
	 * @since 1.0.0
	 * @var array<string, float>
	 */
	const RATE_LIMITS = array(
		'shared'    => 3.0,
		'vps'       => 1.0,
		'dedicated' => 0.5,
		'managed'   => 1.0,
	);

	/**
	 * Settings instance for reading crawler configuration.
	 *
	 * @since 1.0.0
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Page analyzer instance for SEO analysis.
	 *
	 * @since 1.0.0
	 * @var Page_Analyzer
	 */
	private Page_Analyzer $analyzer;

	/**
	 * Constructs the crawler with dependencies.
	 *
	 * @since 1.0.0
	 *
	 * @param Settings $settings Plugin settings instance.
	 */
	public function __construct( Settings $settings ) {
		$this->settings = $settings;
		$this->analyzer = new Page_Analyzer( home_url() );
	}

	/**
	 * Registers WordPress hooks for batch processing.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_action( self::BATCH_HOOK, array( $this, 'process_batch' ) );
	}

	/**
	 * Hooks the removal of a post's audit results when it stops being public.
	 *
	 * Registered in every request context (admin, REST, cron) so unpublishing
	 * or deleting a post from anywhere clears it from the Schema Coverage
	 * card and audit counts straight away, without waiting for the next crawl.
	 *
	 * @since 2.1.0
	 *
	 * @return void
	 */
	public static function register_cleanup_hooks(): void {
		add_action( 'deleted_post', array( static::class, 'forget_post' ) );
		add_action( 'transition_post_status', array( static::class, 'on_post_status_change' ), 10, 3 );
	}

	/**
	 * Forgets a post's audit results when it leaves the "publish" status.
	 *
	 * The crawler only audits published content, so a draft, private or
	 * trashed post's old row could never be refreshed.
	 *
	 * @since 2.1.0
	 *
	 * @param string   $new_status New post status.
	 * @param string   $old_status Previous post status.
	 * @param \WP_Post $post       The post being transitioned.
	 * @return void
	 */
	public static function on_post_status_change( $new_status, $old_status, $post ): void {
		if ( 'publish' === $old_status && 'publish' !== $new_status && $post instanceof \WP_Post ) {
			self::forget_post( (int) $post->ID );
		}
	}

	/**
	 * Deletes one post's audit row and stored audit issues.
	 *
	 * @since 2.1.0
	 *
	 * @param int $post_id WordPress post ID.
	 * @return void
	 */
	public static function forget_post( $post_id ): void {
		self::delete_scores( array( (int) $post_id ) );
	}

	/**
	 * Deletes audit rows for every post not in the given list.
	 *
	 * Called at the start of a crawl with the IDs it is about to visit, so
	 * the stored results always match what the latest audit covers.
	 *
	 * @since 2.1.0
	 *
	 * @param array<int, int> $keep_ids Post IDs whose rows stay.
	 * @return int Number of rows removed.
	 */
	public static function prune_scores_except( array $keep_ids ): int {
		global $wpdb;

		$table = esc_sql( $wpdb->prefix . 'ranklance_page_scores' );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom table with prefixed name.
		// harness-ignore: wp-sql-prepare
		$stored = $wpdb->get_col(
			$wpdb->prepare( "SELECT post_id FROM {$table} WHERE site_id = %d", get_current_blog_id() )
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

		$stale = array_diff( array_map( 'intval', (array) $stored ), array_map( 'intval', $keep_ids ) );

		return self::delete_scores( array_values( $stale ) );
	}

	/**
	 * Deletes audit rows for posts that are no longer published.
	 *
	 * One-time cleanup for sites updating from 2.0.0, whose tables kept rows
	 * for posts unpublished or deleted since they were audited.
	 *
	 * @since 2.1.0
	 *
	 * @return int Number of rows removed.
	 */
	public static function prune_unpublished_scores(): int {
		global $wpdb;

		$table = esc_sql( $wpdb->prefix . 'ranklance_page_scores' );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom table with prefixed name.
		// harness-ignore: wp-sql-prepare
		$stale = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT s.post_id FROM {$table} s
				LEFT JOIN {$wpdb->posts} p ON p.ID = s.post_id
				WHERE s.site_id = %d AND ( p.ID IS NULL OR p.post_status <> 'publish' )",
				get_current_blog_id()
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

		return self::delete_scores( array_map( 'intval', (array) $stale ) );
	}

	/**
	 * Deletes the audit rows and stored issues of the given posts.
	 *
	 * Works in chunks so a large cleanup stays within query size limits,
	 * and clears the dashboard cache so the cards reflect it at once.
	 *
	 * @since 2.1.0
	 *
	 * @param array<int, int> $post_ids Post IDs to forget.
	 * @return int Number of rows removed.
	 */
	private static function delete_scores( array $post_ids ): int {
		global $wpdb;

		$post_ids = array_filter( $post_ids );
		if ( empty( $post_ids ) ) {
			return 0;
		}

		$table   = esc_sql( $wpdb->prefix . 'ranklance_page_scores' );
		$site_id = get_current_blog_id();
		$removed = 0;

		foreach ( array_chunk( $post_ids, 500 ) as $chunk ) {
			$placeholders = implode( ', ', array_fill( 0, count( $chunk ), '%d' ) );

			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom table with prefixed name; placeholders built from the chunk size.
			// harness-ignore: wp-sql-prepare
			$removed += (int) $wpdb->query(
				$wpdb->prepare(
					"DELETE FROM {$table} WHERE site_id = %d AND post_id IN ( {$placeholders} )",
					array_merge( array( $site_id ), $chunk )
				)
			);
			// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter

			foreach ( $chunk as $post_id ) {
				delete_post_meta( $post_id, '_ranklance_audit_issues' );
			}
		}

		if ( $removed > 0 ) {
			\Ranklance\Admin\Dashboard_Data::flush_cache();
		}

		return $removed;
	}

	/**
	 * Starts a full site crawl by discovering URLs and scheduling batches.
	 *
	 * Queries all published posts/pages/CPTs configured in settings,
	 * stores the URL list in a transient, and enqueues the first batch
	 * via Action Scheduler.
	 *
	 * @since 1.0.0
	 *
	 * @return int Number of URLs queued for crawling.
	 */
	public function start_crawl(): int {
		// Make sure the hosting profile (batch size / rate limit) is detected.
		$this->ensure_hosting_profile();

		$post_types = $this->get_crawl_post_types();
		$urls       = $this->discover_urls( $post_types );
		$total      = count( $urls );

		// Rows for pages this crawl will not visit (unpublished, deleted, or a
		// post type no longer crawled) would otherwise stay "not re-checked" forever.
		self::prune_scores_except( array_column( $urls, 'post_id' ) );

		if ( 0 === $total ) {
			return 0;
		}

		// Store crawl state in a transient (24-hour TTL as safety).
		$run_data = array(
			'urls'       => $urls,
			'offset'     => 0,
			'total'      => $total,
			'status'     => 'running',
			'started_at' => current_time( 'mysql', true ),
			'updated_ts' => time(),
			'completed'  => 0,
			'errors'     => 0,
		);

		set_transient( self::RUN_TRANSIENT, $run_data, DAY_IN_SECONDS );

		// Schedule the first batch.
		if ( function_exists( 'as_enqueue_async_action' ) ) {
			as_enqueue_async_action( self::BATCH_HOOK );
		}

		return $total;
	}

	/**
	 * Processes one batch of URLs from the crawl queue.
	 *
	 * Reads the current crawl state from the transient, fetches and
	 * analyses the next N URLs (per hosting profile batch size),
	 * writes results to the DB, and schedules the next batch if
	 * more URLs remain. Stops early if memory ceiling is reached.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function process_batch(): void {
		$run_data = get_transient( self::RUN_TRANSIENT );

		if ( false === $run_data || ! is_array( $run_data ) ) {
			return;
		}

		// A cancelled run keeps its partial state for resume but must not
		// process further batches.
		if ( 'cancelled' === ( $run_data['status'] ?? 'running' ) ) {
			return;
		}

		$batch_size   = $this->get_batch_size();
		$rate_limit   = $this->get_rate_limit();
		$offset       = $run_data['offset'];
		$urls         = $run_data['urls'];
		$total        = $run_data['total'];
		$memory_limit = $this->get_memory_limit_bytes();
		$processed    = 0;

		while ( $processed < $batch_size && $offset < $total ) {
			// Check memory ceiling before each URL, but always process at least one:
			// a batch that stops before its first URL reschedules itself forever.
			if ( $processed > 0 && memory_get_usage( true ) > ( $memory_limit * self::MEMORY_CEILING ) ) {
				break;
			}

			$url_data = $urls[ $offset ];
			$post_id  = $url_data['post_id'];
			$url      = $url_data['url'];

			$result = $this->fetch_and_analyze( $post_id, $url );

			if ( null !== $result ) {
				$this->save_result( $post_id, $url, $result );
				++$run_data['completed'];
			} else {
				++$run_data['errors'];
			}

			++$offset;
			++$processed;

			// Rate limiting between requests.
			if ( $processed < $batch_size && $offset < $total && $rate_limit > 0 ) {
				usleep( (int) ( $rate_limit * 1000000 ) );
			}
		}

		$run_data['offset']     = $offset;
		$run_data['updated_ts'] = time();

		if ( $offset >= $total ) {
			// Crawl complete.
			delete_transient( self::RUN_TRANSIENT );
			\Ranklance\Admin\Dashboard_Data::flush_cache();

			/**
			 * Fires when a site crawl completes.
			 *
			 * @since 1.0.0
			 *
			 * @param int   $urls_crawled Total URLs processed.
			 * @param array $summary      Crawl summary with completed/errors counts.
			 */
			do_action(
				'ranklance_crawl_complete',
				$run_data['completed'],
				array(
					'total'     => $total,
					'completed' => $run_data['completed'],
					'errors'    => $run_data['errors'],
					'duration'  => current_time( 'mysql', true ),
				)
			);
		} else {
			// Save progress and schedule next batch.
			set_transient( self::RUN_TRANSIENT, $run_data, DAY_IN_SECONDS );

			if ( function_exists( 'as_enqueue_async_action' ) ) {
				as_enqueue_async_action( self::BATCH_HOOK );
			}
		}
	}

	/**
	 * Fetches a URL via wp_remote_get() and runs the page analyzer.
	 *
	 * Uses a short timeout and identifies itself as the Ranklance
	 * crawler via the User-Agent header. Skips analysis if the
	 * response is not a 200 OK.
	 *
	 * @since 1.0.0
	 *
	 * @param int    $post_id WordPress post ID.
	 * @param string $url     The URL to fetch.
	 * @return array|null Analysis result array, or null on fetch failure.
	 */
	private function fetch_and_analyze( int $post_id, string $url ): ?array {
		$response = wp_remote_get(
			$url,
			array(
				'timeout'    => 30,
				'user-agent' => 'Ranklance-Crawler/1.0 (internal)',
				'sslverify'  => false,
			)
		);

		if ( is_wp_error( $response ) ) {
			return null;
		}

		$status_code = wp_remote_retrieve_response_code( $response );
		if ( 200 !== $status_code ) {
			return null;
		}

		$body = wp_remote_retrieve_body( $response );
		if ( empty( $body ) ) {
			return null;
		}

		$response_meta = array(
			'status_code' => $status_code,
			'headers'     => wp_remote_retrieve_headers( $response ),
		);

		return $this->analyzer->analyze( $post_id, $url, $body, $response_meta );
	}

	/**
	 * Persists a page analysis result to the ranklance_page_scores table.
	 *
	 * Uses REPLACE INTO for upsert on the (site_id, post_id) unique key.
	 * Issues are stored as serialized JSON in post meta for the audit
	 * report to consume.
	 *
	 * @since 1.0.0
	 *
	 * @param int    $post_id WordPress post ID.
	 * @param string $url     The canonical URL of the page.
	 * @param array  $result  Analysis result from Page_Analyzer::analyze().
	 * @return void
	 */
	private function save_result( int $post_id, string $url, array $result ): void {
		global $wpdb;

		$table = esc_sql( $wpdb->prefix . 'ranklance_page_scores' );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom table with prefixed name.
		$wpdb->replace(
			$table,
			array(
				'site_id'            => get_current_blog_id(),
				'post_id'            => $post_id,
				'url'                => $url,
				'url_hash'           => hash( 'sha256', $url ),
				'technical_score'    => $result['technical_score'],
				'content_score'      => $result['content_score'],
				'word_count'         => $result['word_count'],
				'has_faq'            => $result['has_faq'],
				'has_howto'          => $result['has_howto'],
				'schema_types'       => $result['schema_types'],
				'schema_coverage'    => $result['schema_coverage'],
				'ranklance_schema'   => $result['ranklance_schema'],
				'internal_links_out' => $result['internal_links_out'],
				'last_audited_at'    => current_time( 'mysql', true ),
			),
			array( '%d', '%d', '%s', '%s', '%d', '%d', '%d', '%d', '%d', '%s', '%d', '%d', '%d', '%s' )
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

		// Store detailed issues in post meta for the audit report.
		if ( ! empty( $result['issues'] ) ) {
			update_post_meta( $post_id, '_ranklance_audit_issues', wp_json_encode( $result['issues'] ) );
		} else {
			delete_post_meta( $post_id, '_ranklance_audit_issues' );
		}
	}

	/**
	 * Discovers all published URLs for the configured post types.
	 *
	 * Uses a direct DB query for performance on large sites, selecting
	 * only post ID and permalink. Respects include/exclude path patterns
	 * from settings.
	 *
	 * @since 1.0.0
	 *
	 * @param array $post_types Post type slugs to crawl.
	 * @return array<int, array{post_id: int, url: string}> URL list with post IDs.
	 */
	private function discover_urls( array $post_types ): array {
		$urls = array();

		$query = new \WP_Query(
			array(
				'post_type'      => $post_types,
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'orderby'        => 'ID',
				'order'          => 'ASC',
			)
		);

		if ( ! empty( $query->posts ) ) {
			foreach ( $query->posts as $post_id ) {
				$permalink = get_permalink( $post_id );
				if ( $permalink ) {
					$urls[] = array(
						'post_id' => $post_id,
						'url'     => $permalink,
					);
				}
			}
		}

		return $urls;
	}

	/**
	 * Returns the post types configured for crawling.
	 *
	 * Defaults to post and page if no configuration is set.
	 *
	 * @since 1.0.0
	 *
	 * @return array<int, string> Post type slugs.
	 */
	private function get_crawl_post_types(): array {
		$types = $this->settings->get( 'crawler.post_types', self::default_post_types() );

		if ( ! is_array( $types ) || empty( $types ) ) {
			return self::default_post_types();
		}

		return $types;
	}

	/**
	 * Post types crawled until the site owner picks their own.
	 *
	 * Includes WooCommerce products when the `product` post type exists,
	 * so a store's schema coverage reflects its product pages too.
	 *
	 * @since 2.1.1
	 *
	 * @return array<int, string> Post type slugs.
	 */
	public static function default_post_types(): array {
		return post_type_exists( 'product' ) ? array( 'post', 'page', 'product' ) : array( 'post', 'page' );
	}

	/**
	 * Returns the batch size for the current hosting profile.
	 *
	 * Reads from settings, falls back to hosting profile default,
	 * then to 25 (shared hosting safe).
	 *
	 * @since 1.0.0
	 *
	 * @return int Number of URLs to process per batch.
	 */
	private function get_batch_size(): int {
		$configured = $this->settings->get( 'crawler.batch_size' );
		if ( null !== $configured ) {
			return absint( $configured );
		}

		$profile = $this->settings->get( 'crawler.hosting_profile', 'shared' );

		return self::BATCH_SIZES[ $profile ] ?? 25;
	}

	/**
	 * Returns the rate limit (seconds between requests) for the hosting profile.
	 *
	 * @since 1.0.0
	 *
	 * @return float Seconds to wait between HTTP requests.
	 */
	private function get_rate_limit(): float {
		$configured = $this->settings->get( 'crawler.rate_limit' );
		if ( null !== $configured ) {
			return (float) $configured;
		}

		$profile = $this->settings->get( 'crawler.hosting_profile', 'shared' );

		return self::RATE_LIMITS[ $profile ] ?? 3.0;
	}

	/**
	 * Returns the PHP memory limit in bytes.
	 *
	 * Parses the php.ini memory_limit value, handling K/M/G suffixes.
	 * Falls back to 128MB if the value cannot be determined.
	 *
	 * @since 1.0.0
	 *
	 * @return int Memory limit in bytes.
	 */
	private function get_memory_limit_bytes(): int {
		$limit = ini_get( 'memory_limit' );

		if ( '-1' === trim( (string) $limit ) ) {
			// Unlimited: no artificial ceiling (a 128 MB guess stalled crawls on busy sites).
			return PHP_INT_MAX;
		}

		if ( empty( $limit ) ) {
			// Unreadable — use a safe default.
			return 128 * 1024 * 1024;
		}

		$value = (int) $limit;
		$unit  = strtolower( substr( $limit, -1 ) );

		switch ( $unit ) {
			case 'g':
				$value *= 1024 * 1024 * 1024;
				break;
			case 'm':
				$value *= 1024 * 1024;
				break;
			case 'k':
				$value *= 1024;
				break;
		}

		return $value;
	}

	/**
	 * Returns the current crawl progress, or null if no crawl is active.
	 *
	 * Used by the admin UI to display crawl status and progress bars.
	 *
	 * @since 1.0.0
	 *
	 * @return array{total: int, completed: int, errors: int, percent: int}|null
	 */
	public function get_progress(): ?array {
		$run_data = $this->get_active_run();

		if ( null === $run_data ) {
			return null;
		}

		$total = max( 1, $run_data['total'] );

		return array(
			'total'     => $run_data['total'],
			'completed' => $run_data['completed'],
			'errors'    => $run_data['errors'],
			'percent'   => (int) round( ( $run_data['completed'] / $total ) * 100 ),
		);
	}

	/**
	 * Checks whether a crawl is currently in progress.
	 *
	 * @since 1.0.0
	 *
	 * @return bool True if a live (non-stale) crawl is active.
	 */
	public function is_crawling(): bool {
		return null !== $this->get_active_run();
	}

	/**
	 * Returns the active crawl's run data, or null if none is live.
	 *
	 * Self-heals stuck crawls: if a run exists but has not advanced within
	 * STALE_AFTER seconds (e.g. Action Scheduler stopped processing), the
	 * transient is deleted and null is returned so the UI and Run Audit
	 * recover instead of reporting an in-progress crawl forever.
	 *
	 * @since 1.5.0
	 *
	 * @return array<string, mixed>|null Run data for a live crawl, or null.
	 */
	private function get_active_run(): ?array {
		$run_data = get_transient( self::RUN_TRANSIENT );

		if ( false === $run_data || ! is_array( $run_data ) ) {
			return null;
		}

		// A cancelled run is not "active" — it is paused awaiting resume or
		// start-over. Return null without deleting so the partial state and
		// resume option survive.
		if ( 'cancelled' === ( $run_data['status'] ?? 'running' ) ) {
			return null;
		}

		// Determine the last-progress time, preferring the numeric updated_ts;
		// fall back to started_at (GMT) for runs created before this field existed.
		$last_progress = 0;
		if ( isset( $run_data['updated_ts'] ) ) {
			$last_progress = (int) $run_data['updated_ts'];
		} elseif ( isset( $run_data['started_at'] ) ) {
			$last_progress = (int) strtotime( $run_data['started_at'] . ' UTC' );
		}

		if ( $last_progress > 0 && ( time() - $last_progress ) > self::STALE_AFTER ) {
			delete_transient( self::RUN_TRANSIENT );
			return null;
		}

		return $run_data;
	}

	/**
	 * Cancels the in-progress crawl, preserving partial results for resume.
	 *
	 * Marks the run cancelled so the next scheduled batch stops, but keeps the
	 * transient so the admin can Resume from the last completed batch or Start
	 * Over. Already-scanned pages remain in ranklance_page_scores.
	 *
	 * @since 2.0.0
	 *
	 * @return bool True if a running crawl was cancelled.
	 */
	public function cancel_crawl(): bool {
		$run_data = get_transient( self::RUN_TRANSIENT );

		if ( false === $run_data || ! is_array( $run_data ) ) {
			return false;
		}

		if ( 'cancelled' === ( $run_data['status'] ?? 'running' ) ) {
			return false;
		}

		$run_data['status']     = 'cancelled';
		$run_data['updated_ts'] = time();
		set_transient( self::RUN_TRANSIENT, $run_data, DAY_IN_SECONDS );

		return true;
	}

	/**
	 * Resumes a cancelled crawl from the last completed batch.
	 *
	 * @since 2.0.0
	 *
	 * @return bool True if a cancelled crawl was resumed.
	 */
	public function resume_crawl(): bool {
		$run_data = get_transient( self::RUN_TRANSIENT );

		if ( false === $run_data || ! is_array( $run_data ) ) {
			return false;
		}

		if ( 'cancelled' !== ( $run_data['status'] ?? 'running' ) ) {
			return false;
		}

		if ( (int) $run_data['offset'] >= (int) $run_data['total'] ) {
			// Nothing left to do.
			delete_transient( self::RUN_TRANSIENT );
			return false;
		}

		$run_data['status']     = 'running';
		$run_data['updated_ts'] = time();
		set_transient( self::RUN_TRANSIENT, $run_data, DAY_IN_SECONDS );

		if ( function_exists( 'as_enqueue_async_action' ) ) {
			as_enqueue_async_action( self::BATCH_HOOK );
		}

		return true;
	}

	/**
	 * Returns the crawl state including cancelled runs awaiting resume.
	 *
	 * Unlike get_progress() (which reports only live crawls), this surfaces a
	 * cancelled run so the UI can offer Resume / Start Over with the partial
	 * scan count.
	 *
	 * @since 2.0.0
	 *
	 * @return array{status: string, total: int, completed: int, errors: int, percent: int}|null
	 */
	public function get_crawl_state(): ?array {
		$run_data = get_transient( self::RUN_TRANSIENT );

		if ( false === $run_data || ! is_array( $run_data ) ) {
			return null;
		}

		$total = max( 1, (int) $run_data['total'] );

		return array(
			'status'    => (string) ( $run_data['status'] ?? 'running' ),
			'total'     => (int) $run_data['total'],
			'completed' => (int) $run_data['completed'],
			'errors'    => (int) $run_data['errors'],
			'percent'   => (int) round( ( (int) $run_data['completed'] / $total ) * 100 ),
		);
	}

	/**
	 * Persists an auto-detected hosting profile when none is configured.
	 *
	 * @since 2.0.0
	 *
	 * @return void
	 */
	public function ensure_hosting_profile(): void {
		$profile = $this->settings->get( 'crawler.hosting_profile', '' );

		if ( is_string( $profile ) && array_key_exists( $profile, self::BATCH_SIZES ) ) {
			return;
		}

		$this->settings->set( 'crawler.hosting_profile', self::detect_hosting_profile() );
	}

	/**
	 * Heuristically detects the hosting profile from server resources.
	 *
	 * Uses the PHP memory limit and (when available) the CPU core count to
	 * classify the host as shared, vps, or dedicated. Conservative by design:
	 * unknown environments fall back to the safe "shared" profile.
	 *
	 * @since 2.0.0
	 *
	 * @return string One of 'shared', 'vps', 'dedicated'.
	 */
	public static function detect_hosting_profile(): string {
		$limit = ini_get( 'memory_limit' );
		$bytes = 134217728; // 128MB default.

		if ( is_string( $limit ) && '' !== $limit && '-1' !== $limit ) {
			$value = (int) $limit;
			$unit  = strtolower( substr( $limit, -1 ) );
			if ( 'g' === $unit ) {
				$value *= 1024 * 1024 * 1024;
			} elseif ( 'm' === $unit ) {
				$value *= 1024 * 1024;
			} elseif ( 'k' === $unit ) {
				$value *= 1024;
			}
			$bytes = $value;
		} elseif ( '-1' === $limit ) {
			$bytes = PHP_INT_MAX;
		}

		$cores = 1;
		if ( function_exists( 'shell_exec' ) && is_readable( '/proc/cpuinfo' ) ) {
			$cpuinfo = @file_get_contents( '/proc/cpuinfo' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading local CPU info for capacity heuristic.
			if ( is_string( $cpuinfo ) ) {
				$cores = max( 1, substr_count( $cpuinfo, 'processor' ) );
			}
		}

		$gb = $bytes / ( 1024 * 1024 * 1024 );

		if ( $gb >= 2 && $cores >= 4 ) {
			return 'dedicated';
		}

		if ( $bytes >= 512 * 1024 * 1024 || $cores >= 2 ) {
			return 'vps';
		}

		return 'shared';
	}
}
