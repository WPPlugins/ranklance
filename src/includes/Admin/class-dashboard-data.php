<?php
/**
 * Dashboard data provider.
 *
 * Aggregates data from the crawler, AEO scorer, schema engine, and
 * GSC integration into a single data structure for the dashboard
 * template. Caches the aggregated result in a transient to avoid
 * expensive queries on every page load.
 *
 * @package Ranklance\Admin
 * @since   1.0.0
 */

declare( strict_types=1 );
namespace Ranklance\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Ranklance\Settings;

/**
 * Class Dashboard_Data
 *
 * Read-only data aggregator for the main Ranklance dashboard page.
 * Pulls from ranklance_page_scores, postmeta (AEO scores), and
 * ranklance_gsc_data to build a health overview.
 *
 * @since 1.0.0
 */
class Dashboard_Data {

	/**
	 * Cache transient key for dashboard data.
	 *
	 * @since 1.0.0
	 */
	const CACHE_KEY = 'ranklance_dashboard_data';

	/**
	 * Cache TTL in seconds (15 minutes).
	 *
	 * @since 1.0.0
	 */
	const CACHE_TTL = 900;

	/**
	 * Option key storing the rolling site-wide health-score history.
	 *
	 * Maps `Y-m-d` => composite score (int) for sparkline rendering and
	 * week-over-week drop detection. Capped to the most recent 30 days.
	 *
	 * @since 2.0.0
	 */
	const HEALTH_HISTORY_OPTION = 'ranklance_health_history';

	/**
	 * Settings instance.
	 *
	 * @since 1.0.0
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Constructs the data provider.
	 *
	 * @since 1.0.0
	 *
	 * @param Settings $settings Plugin settings instance.
	 */
	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Drops the cached dashboard data so the next load recomputes it.
	 *
	 * Called when what the cards show changes: an audit finishes, the
	 * coexistence mode changes, or settings are saved. Without it the
	 * dashboard could show up to CACHE_TTL-old numbers.
	 *
	 * @since 2.1.1
	 *
	 * @return void
	 */
	public static function flush_cache(): void {
		delete_transient( self::CACHE_KEY );
	}

	/**
	 * Returns all dashboard data, using cache when available.
	 *
	 * @since 1.0.0
	 *
	 * @param bool $force_refresh Skip cache and recalculate.
	 * @return array{
	 *     health: array,
	 *     aeo: array,
	 *     schema: array,
	 *     gsc: array,
	 *     queue: array
	 * }
	 */
	public function get_all( bool $force_refresh = false ): array {
		if ( ! $force_refresh ) {
			$cached = get_transient( self::CACHE_KEY );
			if ( false !== $cached && is_array( $cached ) ) {
				return $cached;
			}
		}

		$health = $this->get_health_summary();
		$aeo    = $this->get_aeo_summary();

		$data = array(
			'health'       => array_merge( $health, $this->build_composite_health( $health, $aeo ) ),
			'aeo'          => $aeo,
			'schema'       => $this->get_schema_summary(),
			'gsc'          => $this->get_gsc_summary(),
			'integrations' => $this->get_integrations_status(),
		);

		set_transient( self::CACHE_KEY, $data, self::CACHE_TTL );

		return $data;
	}

	/**
	 * Builds the composite SEO+AEO health score, colour band, history, and drop.
	 *
	 * The composite blends the technical (SEO) average with the AEO average;
	 * when only one has data, that score stands alone. Colour bands follow the
	 * dashboard spec (green >= 70, amber 40-69, red < 40). Also records a daily
	 * snapshot for the 7-day sparkline and computes the week-over-week drop.
	 *
	 * @since 2.0.0
	 *
	 * @param array<string, mixed> $health Technical health summary.
	 * @param array<string, mixed> $aeo    AEO summary.
	 * @return array{composite_score: int, composite_color: string, seo_score: int, aeo_score: int, has_data: bool, history: array<int, array{date: string, score: int}>, score_drop: int}
	 */
	private function build_composite_health( array $health, array $aeo ): array {
		$seo       = (int) ( $health['score'] ?? 0 );
		$aeo_score = (int) ( $aeo['avg_score'] ?? 0 );
		$has_seo   = ( (int) ( $health['total_pages'] ?? 0 ) ) > 0;
		$has_aeo   = ( (int) ( $aeo['scored_posts'] ?? 0 ) ) > 0;

		if ( $has_seo && $has_aeo ) {
			$composite = (int) round( ( $seo + $aeo_score ) / 2 );
		} elseif ( $has_seo ) {
			$composite = $seo;
		} elseif ( $has_aeo ) {
			$composite = $aeo_score;
		} else {
			$composite = 0;
		}

		$has_data = ( $has_seo || $has_aeo );
		$history  = $this->record_health_snapshot( $composite, $has_data );

		return array(
			'composite_score' => $composite,
			'composite_color' => $this->health_color( $composite ),
			'seo_score'       => $seo,
			'aeo_score'       => $aeo_score,
			'has_data'        => $has_data,
			'history'         => $history,
			'score_drop'      => $this->calculate_week_drop( $history, $composite ),
		);
	}

	/**
	 * Maps a 0-100 score to its dashboard colour band.
	 *
	 * @since 2.0.0
	 *
	 * @param int $score Composite health score.
	 * @return string 'green', 'amber', or 'red'.
	 */
	private function health_color( int $score ): string {
		if ( $score >= 70 ) {
			return 'green';
		}

		if ( $score >= 40 ) {
			return 'amber';
		}

		return 'red';
	}

	/**
	 * Records today's composite score and returns the last 7 days of history.
	 *
	 * Snapshots are only written when the site has data, so an unaudited site
	 * does not pollute the history with zeroes. Today's value is overwritten
	 * with the latest reading; history is capped at 30 days.
	 *
	 * @since 2.0.0
	 *
	 * @param int  $score    Composite score to record.
	 * @param bool $has_data Whether the site has any audited/scored content.
	 * @return array<int, array{date: string, score: int}> Ordered last-7-days history.
	 */
	private function record_health_snapshot( int $score, bool $has_data ): array {
		$history = get_option( self::HEALTH_HISTORY_OPTION, array() );
		if ( ! is_array( $history ) ) {
			$history = array();
		}

		if ( $has_data ) {
			$history[ gmdate( 'Y-m-d' ) ] = $score;

			ksort( $history );
			if ( count( $history ) > 30 ) {
				$history = array_slice( $history, -30, null, true );
			}

			update_option( self::HEALTH_HISTORY_OPTION, $history, false );
		}

		ksort( $history );
		$recent = array_slice( $history, -7, null, true );

		$out = array();
		foreach ( $recent as $date => $value ) {
			$out[] = array(
				'date'  => (string) $date,
				'score' => (int) $value,
			);
		}

		return $out;
	}

	/**
	 * Computes the week-over-week health drop, if it exceeds the alert threshold.
	 *
	 * Compares the current composite against the oldest snapshot in the last
	 * 7 days. Returns the drop magnitude only when it exceeds 15 points;
	 * otherwise 0 (no banner).
	 *
	 * @since 2.0.0
	 *
	 * @param array<int, array{date: string, score: int}> $history Recent history.
	 * @param int                                          $current Current composite score.
	 * @return int Drop in points (> 15), or 0.
	 */
	private function calculate_week_drop( array $history, int $current ): int {
		if ( count( $history ) < 2 ) {
			return 0;
		}

		$earliest = (int) ( $history[0]['score'] ?? 0 );
		$drop     = $earliest - $current;

		return $drop > 15 ? $drop : 0;
	}

	/**
	 * Returns the connection status of each external integration.
	 *
	 * Powers the dashboard integration-status row: a coloured dot plus a
	 * connect/reconnect link per integration.
	 *
	 * @since 2.0.0
	 *
	 * @return array<int, array{key: string, label: string, status: string, last_synced: string|null, action_url: string}>
	 */
	private function get_integrations_status(): array {
		$gsc          = $this->get_gsc_summary();
		$settings_url = admin_url( 'admin.php?page=ranklance-settings&tab=integrations' );

		return array(
			array(
				'key'         => 'gsc',
				'label'       => __( 'Google Search Console', 'ranklance' ),
				'status'      => ! empty( $gsc['connected'] ) ? 'connected' : 'disconnected',
				'last_synced' => $gsc['last_synced'] ?? null,
				'action_url'  => $settings_url,
			),
		);
	}

	/**
	 * Returns the site-wide technical health summary.
	 *
	 * Aggregates from ranklance_page_scores: average technical/content
	 * scores, total pages audited, and page distribution.
	 *
	 * @since 1.0.0
	 *
	 * @return array{score: int, total_pages: int, pages_good: int, pages_needs_work: int, pages_poor: int, last_audited: string|null}
	 */
	private function get_health_summary(): array {
		global $wpdb;

		$table = esc_sql( $wpdb->prefix . 'ranklance_page_scores' );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom table with prefixed name.
		// harness-ignore: wp-sql-prepare
		$row = $wpdb->get_row(
			"SELECT
				COUNT(*) AS total_pages,
				COALESCE( AVG( technical_score ), 0 ) AS avg_score,
				SUM( CASE WHEN technical_score >= 80 THEN 1 ELSE 0 END ) AS pages_good,
				SUM( CASE WHEN technical_score >= 50 AND technical_score < 80 THEN 1 ELSE 0 END ) AS pages_needs_work,
				SUM( CASE WHEN technical_score < 50 THEN 1 ELSE 0 END ) AS pages_poor,
				MAX( last_audited_at ) AS last_audited
			FROM {$table}
			WHERE last_audited_at IS NOT NULL",
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

		if ( ! is_array( $row ) ) {
			return array(
				'score'            => 0,
				'total_pages'      => 0,
				'pages_good'       => 0,
				'pages_needs_work' => 0,
				'pages_poor'       => 0,
				'last_audited'     => null,
			);
		}

		return array(
			'score'            => (int) round( (float) ( $row['avg_score'] ?? 0 ) ),
			'total_pages'      => absint( $row['total_pages'] ?? 0 ),
			'pages_good'       => absint( $row['pages_good'] ?? 0 ),
			'pages_needs_work' => absint( $row['pages_needs_work'] ?? 0 ),
			'pages_poor'       => absint( $row['pages_poor'] ?? 0 ),
			'last_audited'     => $row['last_audited'] ?? null,
		);
	}

	/**
	 * Returns the site-wide AEO score summary.
	 *
	 * Aggregates _ranklance_aeo_score post meta across all published
	 * posts to calculate average AEO score and distribution.
	 *
	 * @since 1.0.0
	 *
	 * @return array{avg_score: int, scored_posts: int, posts_good: int, posts_needs_work: int, posts_poor: int}
	 */
	private function get_aeo_summary(): array {
		global $wpdb;

		// harness-ignore: wp-sql-prepare
		$row = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Dashboard aggregation query.
			$wpdb->prepare(
				"SELECT
					COUNT(*) AS scored_posts,
					COALESCE( AVG( CAST( pm.meta_value AS UNSIGNED ) ), 0 ) AS avg_score,
					SUM( CASE WHEN CAST( pm.meta_value AS UNSIGNED ) >= 70 THEN 1 ELSE 0 END ) AS posts_good,
					SUM( CASE WHEN CAST( pm.meta_value AS UNSIGNED ) >= 40 AND CAST( pm.meta_value AS UNSIGNED ) < 70 THEN 1 ELSE 0 END ) AS posts_needs_work,
					SUM( CASE WHEN CAST( pm.meta_value AS UNSIGNED ) < 40 THEN 1 ELSE 0 END ) AS posts_poor
				FROM {$wpdb->postmeta} pm
				INNER JOIN {$wpdb->posts} p ON pm.post_id = p.ID
				WHERE pm.meta_key = %s
				AND p.post_status = 'publish'",
				'_ranklance_aeo_score'
			),
			ARRAY_A
		);

		if ( ! is_array( $row ) ) {
			return array(
				'avg_score'        => 0,
				'scored_posts'     => 0,
				'posts_good'       => 0,
				'posts_needs_work' => 0,
				'posts_poor'       => 0,
			);
		}

		return array(
			'avg_score'        => (int) round( (float) ( $row['avg_score'] ?? 0 ) ),
			'scored_posts'     => absint( $row['scored_posts'] ?? 0 ),
			'posts_good'       => absint( $row['posts_good'] ?? 0 ),
			'posts_needs_work' => absint( $row['posts_needs_work'] ?? 0 ),
			'posts_poor'       => absint( $row['posts_poor'] ?? 0 ),
		);
	}

	/**
	 * Returns schema coverage summary, as verified on the rendered pages.
	 *
	 * Coverage is the share of audited pages where the crawler found
	 * Ranklance's own JSON-LD block, not just any plugin's or theme's.
	 * Pages audited before the crawler could tell the sources apart
	 * (ranklance_schema IS NULL) are reported as unverified and left out
	 * of the percentage, so an old audit cannot inflate it.
	 *
	 * @since 1.0.0
	 *
	 * @return array{coverage_percent: int, pages_with_schema: int, pages_other_schema: int, pages_without_schema: int, pages_unverified: int, last_audited_at: string|null, output_off: bool}
	 */
	private function get_schema_summary(): array {
		global $wpdb;

		$table = esc_sql( $wpdb->prefix . 'ranklance_page_scores' );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom table with prefixed name.
		// harness-ignore: wp-sql-prepare
		$row = $wpdb->get_row(
			"SELECT
				SUM( CASE WHEN ranklance_schema = 1 THEN 1 ELSE 0 END ) AS ranklance,
				SUM( CASE WHEN ranklance_schema = 0 AND schema_types != '' AND schema_types IS NOT NULL THEN 1 ELSE 0 END ) AS other_only,
				SUM( CASE WHEN ranklance_schema = 0 AND ( schema_types = '' OR schema_types IS NULL ) THEN 1 ELSE 0 END ) AS without_schema,
				SUM( CASE WHEN ranklance_schema IS NULL THEN 1 ELSE 0 END ) AS unverified,
				MAX( last_audited_at ) AS last_audited_at
			FROM {$table}
			WHERE last_audited_at IS NOT NULL",
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

		$row      = is_array( $row ) ? $row : array();
		$with     = absint( $row['ranklance'] ?? 0 );
		$other    = absint( $row['other_only'] ?? 0 );
		$without  = absint( $row['without_schema'] ?? 0 );
		$verified = $with + $other + $without;

		return array(
			'coverage_percent'     => $verified > 0 ? (int) round( ( $with / $verified ) * 100 ) : 0,
			'pages_with_schema'    => $with,
			'pages_other_schema'   => $other,
			'pages_without_schema' => $without,
			'pages_unverified'     => absint( $row['unverified'] ?? 0 ),
			'last_audited_at'      => isset( $row['last_audited_at'] ) ? (string) $row['last_audited_at'] : null,
			'output_off'           => \Ranklance\SEO\Conflict_Detector::aeo_only_active() || ! empty( $this->settings->get( 'disable_schema' ) ) || ! $this->settings->get( 'schema.enabled', true ),
		);
	}

	/**
	 * Returns GSC connection status and recent data summary.
	 *
	 * Checks whether GSC is connected and returns aggregate metrics
	 * from the last 28 days of cached data.
	 *
	 * @since 1.0.0
	 *
	 * @return array{connected: bool, impressions: int, clicks: int, avg_position: float, last_synced: string|null}
	 */
	private function get_gsc_summary(): array {
		global $wpdb;

		$integrations_table = esc_sql( $wpdb->prefix . 'ranklance_integrations' );
		$gsc_table          = esc_sql( $wpdb->prefix . 'ranklance_gsc_data' );

		// Check connection status.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom table with prefixed name.
		// harness-ignore: wp-sql-prepare
		$integration = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT is_active, last_synced_at FROM {$integrations_table} WHERE integration_type = %s",
				'google_search_console'
			),
			ARRAY_A
		);

		if ( ! $integration || ! absint( $integration['is_active'] ) ) {
			// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Early return; re-disabled below for second query.
			return array(
				'connected'    => false,
				'impressions'  => 0,
				'clicks'       => 0,
				'avg_position' => 0.0,
				'last_synced'  => null,
			);
		}

		// Aggregate last 28 days.
		$from = gmdate( 'Y-m-d', strtotime( '-28 days' ) );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom table with prefixed name.
		// harness-ignore: wp-sql-prepare
		$metrics = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT
					COALESCE( SUM( impressions ), 0 ) AS impressions,
					COALESCE( SUM( clicks ), 0 ) AS clicks,
					COALESCE( AVG( position ), 0 ) AS avg_position
				FROM {$gsc_table}
				WHERE data_date >= %s",
				$from
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

		if ( ! is_array( $metrics ) ) {
			$metrics = array();
		}

		return array(
			'connected'    => true,
			'impressions'  => absint( $metrics['impressions'] ?? 0 ),
			'clicks'       => absint( $metrics['clicks'] ?? 0 ),
			'avg_position' => round( (float) ( $metrics['avg_position'] ?? 0 ), 1 ),
			'last_synced'  => $integration['last_synced_at'] ?? null,
		);
	}

	/**
	 * Returns decaying content summary for the dashboard widget.
	 *
	 * Uses the Refresh_Detector to find pages with declining traffic.
	 *
	 * @since 1.1.0
	 *
	 * @return array{count: int, pages: array} Decaying page count and top pages.
	 */
	public function get_decaying_content(): array {
		// Content-refresh detection is a paid feature; the free build reports none.
		return array(
			'count' => 0,
			'pages' => array(),
		);
	}

	/**
	 * Returns keywords ranking positions 4-20 with significant impressions.
	 *
	 * These are "quick win" keywords close to page 1 that could benefit
	 * from small on-page optimizations.
	 *
	 * @since 1.1.0
	 *
	 * @param int $limit Maximum keywords to return.
	 * @return array{count: int, keywords: array} Quick win count and keyword list.
	 */
	public function get_quick_win_keywords( int $limit = 10 ): array {
		global $wpdb;

		$table = esc_sql( $wpdb->prefix . 'ranklance_gsc_data' );
		$from  = gmdate( 'Y-m-d', strtotime( '-28 days' ) );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom table.
		// harness-ignore: wp-sql-prepare
		$results = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT
					MAX(query) AS query,
					AVG(position) AS avg_position,
					SUM(impressions) AS total_impressions,
					SUM(clicks) AS total_clicks
				FROM {$table}
				WHERE data_date >= %s
				GROUP BY query_hash
				HAVING avg_position >= 4 AND avg_position <= 20
				AND total_impressions >= 100
				ORDER BY total_impressions DESC
				LIMIT %d",
				$from,
				$limit
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

		if ( ! is_array( $results ) ) {
			$results = array();
		}

		return array(
			'count'    => count( $results ),
			'keywords' => array_map(
				function ( $row ) {
					return array(
						'query'       => $row['query'],
						'position'    => round( (float) $row['avg_position'], 1 ),
						'impressions' => absint( $row['total_impressions'] ),
						'clicks'      => absint( $row['total_clicks'] ),
					);
				},
				$results
			),
		);
	}

	/**
	 * Returns keyword position distribution across SERP buckets.
	 *
	 * Groups all tracked keywords into ranking position ranges
	 * for trend visualization: 1-3, 4-10, 11-20, 21-50, 50+.
	 *
	 * @since 1.1.0
	 *
	 * @return array{positions_1_3: int, positions_4_10: int, positions_11_20: int, positions_21_50: int, positions_50_plus: int} Keyword counts per position bucket.
	 */
	public function get_position_distribution(): array {
		global $wpdb;

		$table = esc_sql( $wpdb->prefix . 'ranklance_gsc_data' );
		$from  = gmdate( 'Y-m-d', strtotime( '-28 days' ) );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom table.
		// harness-ignore: wp-sql-prepare
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT
					SUM( CASE WHEN avg_pos <= 3 THEN 1 ELSE 0 END ) AS positions_1_3,
					SUM( CASE WHEN avg_pos > 3 AND avg_pos <= 10 THEN 1 ELSE 0 END ) AS positions_4_10,
					SUM( CASE WHEN avg_pos > 10 AND avg_pos <= 20 THEN 1 ELSE 0 END ) AS positions_11_20,
					SUM( CASE WHEN avg_pos > 20 AND avg_pos <= 50 THEN 1 ELSE 0 END ) AS positions_21_50,
					SUM( CASE WHEN avg_pos > 50 THEN 1 ELSE 0 END ) AS positions_50_plus
				FROM (
					SELECT query_hash, AVG(position) AS avg_pos
					FROM {$table}
					WHERE data_date >= %s
					GROUP BY query_hash
				) AS positions",
				$from
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

		if ( ! is_array( $row ) ) {
			return array(
				'positions_1_3'     => 0,
				'positions_4_10'    => 0,
				'positions_11_20'   => 0,
				'positions_21_50'   => 0,
				'positions_50_plus' => 0,
			);
		}

		return array(
			'positions_1_3'     => absint( $row['positions_1_3'] ?? 0 ),
			'positions_4_10'    => absint( $row['positions_4_10'] ?? 0 ),
			'positions_11_20'   => absint( $row['positions_11_20'] ?? 0 ),
			'positions_21_50'   => absint( $row['positions_21_50'] ?? 0 ),
			'positions_50_plus' => absint( $row['positions_50_plus'] ?? 0 ),
		);
	}

	/**
	 * AJAX handler: returns a 28-day trend + page breakdown for a single GSC query.
	 *
	 * Registered on wp_ajax_ranklance_gsc_query_detail.
	 * Powers the per-query drill-down modal on the dashboard (2.12.3).
	 *
	 * @since 1.6.0
	 *
	 * @return void Sends JSON and dies.
	 */
	public function handle_ajax_query_detail(): void {
		check_ajax_referer( 'ranklance_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'ranklance' ) ), 403 );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified above.
		$query = isset( $_POST['query'] ) ? sanitize_text_field( wp_unslash( $_POST['query'] ) ) : '';
		if ( '' === $query ) {
			wp_send_json_error( array( 'message' => __( 'Query is required.', 'ranklance' ) ), 400 );
		}

		global $wpdb;
		$table = esc_sql( $wpdb->prefix . 'ranklance_gsc_data' );
		$from  = gmdate( 'Y-m-d', strtotime( '-28 days' ) );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom table.
		// 28-day daily trend for this query (aggregated across all pages).
		// harness-ignore: wp-sql-prepare
		$trend = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT data_date, SUM(impressions) AS impressions, SUM(clicks) AS clicks,
				        ROUND( AVG(ctr) * 100, 1 ) AS ctr, ROUND( AVG(position), 1 ) AS position
				 FROM {$table}
				 WHERE query = %s AND data_date >= %s
				 GROUP BY data_date
				 ORDER BY data_date ASC",
				$query,
				$from
			),
			ARRAY_A
		);

		// Top pages for this query.
		// harness-ignore: wp-sql-prepare
		$pages = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT url, SUM(impressions) AS impressions, SUM(clicks) AS clicks,
				        ROUND( AVG(position), 1 ) AS position
				 FROM {$table}
				 WHERE query = %s AND data_date >= %s
				 GROUP BY url_hash, url
				 ORDER BY impressions DESC
				 LIMIT 10",
				$query,
				$from
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

		wp_send_json_success(
			array(
				'query' => $query,
				'trend' => is_array( $trend ) ? $trend : array(),
				'pages' => is_array( $pages ) ? $pages : array(),
			)
		);
	}
}
