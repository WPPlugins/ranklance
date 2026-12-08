<?php
/**
 * Technical SEO audit report data provider.
 *
 * Queries the ranklance_page_scores table and _ranklance_audit_issues
 * post meta to build structured audit report data for the admin UI.
 * Groups findings by severity, type, and affected URL count.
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
 * Class Audit_Report
 *
 * Read-only data provider for the audit admin page. Aggregates
 * crawler findings into severity-grouped summaries with affected
 * URL counts and per-page issue details.
 *
 * @since 1.0.0
 */
class Audit_Report {

	/**
	 * Maximum affected URLs listed per issue type.
	 *
	 * A display cap for readability and performance — the drill-down shows the
	 * top affected URLs for an issue rather than an unbounded list.
	 *
	 * @since 1.0.0
	 */
	const MAX_AFFECTED_URLS = 20;

	/**
	 * Returns the overall site health summary.
	 *
	 * Aggregates technical and content scores across all crawled pages,
	 * counts pages by score band (good/needs-work/poor), and returns
	 * totals for each issue severity level.
	 *
	 * @since 1.0.0
	 *
	 * @return array{
	 *     total_pages: int,
	 *     avg_technical_score: int,
	 *     avg_content_score: int,
	 *     pages_good: int,
	 *     pages_needs_work: int,
	 *     pages_poor: int,
	 *     issues_critical: int,
	 *     issues_warning: int,
	 *     issues_info: int,
	 *     last_crawled: string|null
	 * }
	 */
	public function get_summary(): array {
		global $wpdb;

		$table = esc_sql( $wpdb->prefix . 'ranklance_page_scores' );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom table with prefixed name.
		// harness-ignore: wp-sql-prepare
		$stats = $wpdb->get_row(
			"SELECT
				COUNT(*) AS total_pages,
				COALESCE( AVG( technical_score ), 0 ) AS avg_technical,
				COALESCE( AVG( content_score ), 0 ) AS avg_content,
				SUM( CASE WHEN technical_score >= 80 THEN 1 ELSE 0 END ) AS pages_good,
				SUM( CASE WHEN technical_score >= 50 AND technical_score < 80 THEN 1 ELSE 0 END ) AS pages_needs_work,
				SUM( CASE WHEN technical_score < 50 THEN 1 ELSE 0 END ) AS pages_poor,
				MAX( last_audited_at ) AS last_crawled
			FROM {$table}
			WHERE last_audited_at IS NOT NULL",
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

		$issue_counts = $this->count_issues_by_severity();

		if ( ! is_array( $stats ) ) {
			$stats = array();
		}

		return array(
			'total_pages'         => absint( $stats['total_pages'] ?? 0 ),
			'avg_technical_score' => (int) round( (float) ( $stats['avg_technical'] ?? 0 ) ),
			'avg_content_score'   => (int) round( (float) ( $stats['avg_content'] ?? 0 ) ),
			'pages_good'          => absint( $stats['pages_good'] ?? 0 ),
			'pages_needs_work'    => absint( $stats['pages_needs_work'] ?? 0 ),
			'pages_poor'          => absint( $stats['pages_poor'] ?? 0 ),
			'issues_critical'     => $issue_counts['critical'],
			'issues_warning'      => $issue_counts['warning'],
			'issues_info'         => $issue_counts['info'],
			'last_crawled'        => $stats['last_crawled'] ?? null,
		);
	}

	/**
	 * Returns the latest site-wide technical-check findings, read-only.
	 *
	 * These are produced by the Technical SEO Auditor agent (GSC crawl errors,
	 * Core Web Vitals, index coverage, redirect chains, duplicate meta, sitemap
	 * discrepancies) and persisted by Agent_Runner. Unlike the per-page crawl
	 * issues, they are site-level and displayed for information only — the free
	 * build does not apply fixes automatically.
	 *
	 * @since 2.1.0
	 *
	 * @return array{run_at: string, findings: array<int, array{action_type: string, human_summary: string, priority: string}>}
	 */
	public function get_site_check_findings(): array {
		$stored = get_option( 'ranklance_agent_findings_technical_seo_auditor', array() );

		if ( ! is_array( $stored ) ) {
			return array(
				'run_at'   => '',
				'findings' => array(),
			);
		}

		$findings = array();
		if ( isset( $stored['findings'] ) && is_array( $stored['findings'] ) ) {
			foreach ( $stored['findings'] as $finding ) {
				if ( ! is_array( $finding ) ) {
					continue;
				}
				$findings[] = array(
					'action_type'   => (string) ( $finding['action_type'] ?? '' ),
					'human_summary' => (string) ( $finding['human_summary'] ?? '' ),
					'priority'      => (string) ( $finding['priority'] ?? 'medium' ),
				);
			}
		}

		return array(
			'run_at'   => (string) ( $stored['run_at'] ?? '' ),
			'findings' => $findings,
		);
	}

	/**
	 * Returns all unique issue types grouped by severity with affected page counts.
	 *
	 * Scans _ranklance_audit_issues post meta across all crawled pages,
	 * aggregates by issue type and severity, and returns a sorted list
	 * (critical first, then warning, then info).
	 *
	 * @since 1.0.0
	 *
	 * @return array<int, array{type: string, severity: string, message: string, count: int}>
	 */
	public function get_issues_grouped(): array {
		global $wpdb;

		$table      = esc_sql( $wpdb->prefix . 'ranklance_page_scores' );
		$batch_size = 500;
		$offset     = 0;
		$grouped    = array();

		// Process in batches to avoid memory exhaustion on large sites.
		while ( true ) {
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom table with prefixed name.
			// harness-ignore: wp-sql-prepare
			$post_ids = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT post_id FROM {$table} WHERE last_audited_at IS NOT NULL ORDER BY post_id ASC LIMIT %d OFFSET %d",
					$batch_size,
					$offset
				)
			);
			// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

			if ( empty( $post_ids ) ) {
				break;
			}

			foreach ( $post_ids as $post_id ) {
				$raw = get_post_meta( absint( $post_id ), '_ranklance_audit_issues', true );
				if ( empty( $raw ) ) {
					continue;
				}

				$issues = json_decode( $raw, true );
				if ( ! is_array( $issues ) ) {
					continue;
				}

				foreach ( $issues as $issue ) {
					$type = $issue['type'] ?? 'unknown';

					if ( ! isset( $grouped[ $type ] ) ) {
						$grouped[ $type ] = array(
							'type'     => $type,
							'severity' => $issue['severity'] ?? 'info',
							'message'  => $issue['message'] ?? '',
							'count'    => 0,
						);
					}

					++$grouped[ $type ]['count'];
				}
			}

			// If we got fewer than batch size, we've reached the end.
			if ( count( $post_ids ) < $batch_size ) {
				break;
			}

			$offset += $batch_size;
		}

		if ( empty( $grouped ) ) {
			return array();
		}

		// Sort: critical first, then warning, then info. Within severity, by count descending.
		$severity_order = array(
			'critical' => 0,
			'warning'  => 1,
			'info'     => 2,
		);

		usort(
			$grouped,
			function ( $a, $b ) use ( $severity_order ) {
				$a_order = $severity_order[ $a['severity'] ] ?? 3;
				$b_order = $severity_order[ $b['severity'] ] ?? 3;

				if ( $a_order !== $b_order ) {
					return $a_order - $b_order;
				}

				return $b['count'] - $a['count'];
			}
		);

		return array_values( $grouped );
	}

	/**
	 * Returns pages affected by a specific issue type.
	 *
	 * Searches _ranklance_audit_issues post meta for the given issue type
	 * and returns matching pages with their titles, URLs, and scores.
	 * Limits results on the free tier.
	 *
	 * @since 1.0.0
	 *
	 * @param string $issue_type The issue type identifier.
	 * @param int    $limit      Maximum pages to return.
	 * @return array<int, array{post_id: int, title: string, url: string, technical_score: int}>
	 */
	public function get_pages_by_issue( string $issue_type, int $limit = 20 ): array {
		global $wpdb;

		$table = esc_sql( $wpdb->prefix . 'ranklance_page_scores' );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom table with prefixed name.
		// harness-ignore: wp-sql-prepare
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT ps.post_id, ps.url, ps.technical_score
				FROM {$table} AS ps
				INNER JOIN {$wpdb->postmeta} AS pm ON ps.post_id = pm.post_id
				WHERE pm.meta_key = '_ranklance_audit_issues'
				AND pm.meta_value LIKE %s
				ORDER BY ps.technical_score ASC
				LIMIT %d",
				'%' . $wpdb->esc_like( '"type":"' . $issue_type . '"' ) . '%',
				$limit
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

		if ( empty( $rows ) ) {
			return array();
		}

		$pages = array();
		foreach ( $rows as $row ) {
			$post_id = absint( $row['post_id'] );
			$pages[] = array(
				'post_id'         => $post_id,
				'title'           => get_the_title( $post_id ),
				'url'             => $row['url'],
				'technical_score' => absint( $row['technical_score'] ),
			);
		}

		return $pages;
	}

	/**
	 * Returns per-page audit detail for a single post.
	 *
	 * Retrieves scores from ranklance_page_scores and the full issue list
	 * from post meta for display in a page-level detail view.
	 *
	 * @since 1.0.0
	 *
	 * @param int $post_id WordPress post ID.
	 * @return array{
	 *     post_id: int,
	 *     title: string,
	 *     url: string,
	 *     technical_score: int,
	 *     content_score: int,
	 *     word_count: int,
	 *     schema_types: string,
	 *     issues: array
	 * }|null Page detail or null if not audited.
	 */
	public function get_page_detail( int $post_id ): ?array {
		global $wpdb;

		$table = esc_sql( $wpdb->prefix . 'ranklance_page_scores' );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom table with prefixed name.
		// harness-ignore: wp-sql-prepare
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE post_id = %d AND last_audited_at IS NOT NULL",
				$post_id
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

		if ( ! $row ) {
			return null;
		}

		$issues_raw = get_post_meta( $post_id, '_ranklance_audit_issues', true );
		$issues     = array();
		if ( ! empty( $issues_raw ) ) {
			$decoded = json_decode( $issues_raw, true );
			if ( is_array( $decoded ) ) {
				$issues = $decoded;
			}
		}

		return array(
			'post_id'         => $post_id,
			'title'           => get_the_title( $post_id ),
			'url'             => $row['url'],
			'technical_score' => absint( $row['technical_score'] ),
			'content_score'   => absint( $row['content_score'] ),
			'word_count'      => absint( $row['word_count'] ),
			'schema_types'    => $row['schema_types'] ?? '',
			'issues'          => $issues,
		);
	}

	/**
	 * Counts total issues across all pages by severity level.
	 *
	 * Scans all _ranklance_audit_issues post meta values and tallies
	 * issues by their severity classification.
	 *
	 * @since 1.0.0
	 *
	 * @return array{critical: int, warning: int, info: int}
	 */
	private function count_issues_by_severity(): array {
		global $wpdb;

		$counts = array(
			'critical' => 0,
			'warning'  => 0,
			'info'     => 0,
		);

		// harness-ignore: wp-sql-prepare
		$metas = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bulk read of audit issues for report.
			$wpdb->prepare(
				"SELECT meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value != ''",
				'_ranklance_audit_issues'
			)
		);

		foreach ( $metas as $raw ) {
			$issues = json_decode( $raw, true );
			if ( ! is_array( $issues ) ) {
				continue;
			}

			foreach ( $issues as $issue ) {
				$severity = $issue['severity'] ?? 'info';
				if ( isset( $counts[ $severity ] ) ) {
					++$counts[ $severity ];
				}
			}
		}

		return $counts;
	}

	/**
	 * Returns human-readable labels for issue type identifiers.
	 *
	 * Maps internal type slugs (e.g. 'missing_title') to display
	 * labels (e.g. 'Missing Title Tag') for the admin UI.
	 *
	 * @since 1.0.0
	 *
	 * @param string $type The issue type identifier.
	 * @return string Human-readable label.
	 */
	public static function get_issue_label( string $type ): string {
		$labels = array(
			'missing_title'              => __( 'Missing Title Tag', 'ranklance' ),
			'empty_title'                => __( 'Empty Title Tag', 'ranklance' ),
			'title_too_long'             => __( 'Title Tag Too Long', 'ranklance' ),
			'title_too_short'            => __( 'Title Tag Too Short', 'ranklance' ),
			'missing_meta_description'   => __( 'Missing Meta Description', 'ranklance' ),
			'empty_meta_description'     => __( 'Empty Meta Description', 'ranklance' ),
			'meta_description_too_long'  => __( 'Meta Description Too Long', 'ranklance' ),
			'meta_description_too_short' => __( 'Meta Description Too Short', 'ranklance' ),
			'missing_h1'                 => __( 'Missing H1 Heading', 'ranklance' ),
			'multiple_h1'                => __( 'Multiple H1 Headings', 'ranklance' ),
			'skipped_heading_level'      => __( 'Skipped Heading Level', 'ranklance' ),
			'missing_alt_text'           => __( 'Images Missing Alt Text', 'ranklance' ),
			'missing_schema'             => __( 'No JSON-LD Structured Data', 'ranklance' ),
			'invalid_schema_json'        => __( 'Invalid JSON-LD Markup', 'ranklance' ),
			'duplicate_schema_type'      => __( 'Duplicate Schema Type', 'ranklance' ),
			'mixed_content'              => __( 'Mixed Content (HTTP on HTTPS)', 'ranklance' ),
			'missing_canonical'          => __( 'Missing Canonical Tag', 'ranklance' ),
			'multiple_canonicals'        => __( 'Multiple Canonical Tags', 'ranklance' ),
			'canonical_mismatch'         => __( 'Canonical URL Mismatch', 'ranklance' ),
		);

		return $labels[ $type ] ?? ucwords( str_replace( '_', ' ', $type ) );
	}

	/**
	 * Returns plain-language remediation guidance for an issue type.
	 *
	 * Gives free-tier users an actionable "how to fix" tip for each issue
	 * the rule-based auditor can detect, so the report is useful without an
	 * LLM agent. Falls back to a generic message for unknown types.
	 *
	 * @since 1.5.0
	 *
	 * @param string $type The issue type identifier.
	 * @return string Human-readable remediation guidance.
	 */
	public static function get_issue_fix( string $type ): string {
		$fixes = array(
			'missing_title'              => __( 'Add a unique <title> tag. In the post editor, set the Ranklance SEO Title under the "Ranklance — SEO Title & Description" box.', 'ranklance' ),
			'empty_title'                => __( 'The title tag exists but is empty. Enter a descriptive SEO title (50–60 characters) in the Ranklance SEO box.', 'ranklance' ),
			'title_too_long'             => __( 'Shorten the title to under ~60 characters so it is not truncated in search results.', 'ranklance' ),
			'title_too_short'            => __( 'Expand the title to 50–60 characters with the primary keyword near the front.', 'ranklance' ),
			'missing_meta_description'   => __( 'Add a meta description in the Ranklance SEO box. Summarise the page in 120–158 characters to improve click-through.', 'ranklance' ),
			'empty_meta_description'     => __( 'The meta description is empty. Write a 120–158 character summary in the Ranklance SEO box.', 'ranklance' ),
			'meta_description_too_long'  => __( 'Trim the meta description to under ~158 characters so it is not cut off in search results.', 'ranklance' ),
			'meta_description_too_short' => __( 'Lengthen the meta description toward 120–158 characters to better describe the page.', 'ranklance' ),
			'missing_h1'                 => __( 'Add a single H1 heading that states the page topic. Most themes use the post title as the H1 — check your template.', 'ranklance' ),
			'multiple_h1'                => __( 'Keep only one H1 per page. Demote extra H1s to H2/H3 in the block editor so the heading hierarchy is clear.', 'ranklance' ),
			'skipped_heading_level'      => __( 'Do not skip heading levels (e.g. H2 → H4). Use headings in order so assistive tech and crawlers can follow the structure.', 'ranklance' ),
			'missing_alt_text'           => __( 'Add descriptive alt text to images. Select each image in the editor and fill the "Alternative Text" field.', 'ranklance' ),
			'missing_schema'             => __( 'Add JSON-LD structured data. Ranklance can generate Article/FAQ/Product schema for this page — see the Schema features.', 'ranklance' ),
			'invalid_schema_json'        => __( 'Existing JSON-LD has a syntax error. Validate it with Google\'s Rich Results Test and fix the markup, or let Ranklance regenerate it.', 'ranklance' ),
			'duplicate_schema_type'      => __( 'Two plugins describe the same thing on this page (for example Ranklance and WooCommerce both output Product). Keep one source: turn off the other plugin\'s structured data, or use the ranklance_suppress_schema_types filter to drop Ranklance\'s copy.', 'ranklance' ),
			'mixed_content'           => __( 'An HTTPS page is loading HTTP assets. Update image/script/stylesheet URLs to https:// to avoid browser warnings.', 'ranklance' ),
			'missing_canonical'          => __( 'Add a canonical tag pointing to the preferred URL for this content to prevent duplicate-content dilution.', 'ranklance' ),
			'multiple_canonicals'        => __( 'Multiple canonical tags conflict. Ensure only one canonical URL is output — check for a duplicate from your theme or another SEO plugin.', 'ranklance' ),
			'canonical_mismatch'         => __( 'The canonical URL does not match the page URL. Confirm this is intentional; otherwise set the canonical to this page\'s own URL.', 'ranklance' ),
		);

		return $fixes[ $type ] ?? __( 'Review the affected pages and correct the issue in the post editor.', 'ranklance' );
	}

	/**
	 * Returns severity badge CSS class for use in templates.
	 *
	 * @since 1.0.0
	 *
	 * @param string $severity The severity level (critical, warning, info).
	 * @return string CSS class name.
	 */
	public static function get_severity_class( string $severity ): string {
		$classes = array(
			'critical' => 'ranklance-badge-critical',
			'warning'  => 'ranklance-badge-warning',
			'info'     => 'ranklance-badge-info',
		);

		return $classes[ $severity ] ?? 'ranklance-badge-info';
	}

	/**
	 * Returns the donut-ring CSS modifier class for a 0–100 score.
	 *
	 * Maps a score into the same good/needs-work/poor bands used across the
	 * audit UI so score rings are coloured consistently with the page-health
	 * distribution (≥80 good, 50–79 warn, <50 poor).
	 *
	 * @since 1.5.0
	 *
	 * @param int $score Score from 0 to 100.
	 * @return string Ring arc modifier class.
	 */
	public static function get_score_band_class( int $score ): string {
		if ( $score >= 80 ) {
			return 'is-good';
		}
		if ( $score >= 50 ) {
			return 'is-warn';
		}
		return 'is-poor';
	}
}
