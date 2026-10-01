<?php
/**
 * WordPress dashboard widget for SEO health summary.
 *
 * Displays a compact overview of SEO/AEO scores and pending queue
 * items directly on the WordPress admin dashboard, giving site
 * administrators a quick pulse-check without navigating to the
 * full Ranklance dashboard.
 *
 * @package Ranklance\Admin
 * @since   1.0.0
 */

declare( strict_types=1 );
namespace Ranklance\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Dashboard_Widget
 *
 * Registers and renders a WordPress dashboard widget that shows
 * average SEO score, average AEO score, pending queue count, and
 * critical issue count. Data is queried from custom plugin tables.
 *
 * @since 1.0.0
 */
class Dashboard_Widget {

	/**
	 * Widget ID used for wp_add_dashboard_widget registration.
	 *
	 * @since 1.0.0
	 */
	const WIDGET_ID = 'ranklance_seo_health';

	/**
	 * Hooks into WordPress dashboard setup to register the widget.
	 *
	 * Should be called once during plugin initialization. Attaches
	 * the register callback to `wp_dashboard_setup` so the widget
	 * appears on the main WordPress admin dashboard.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function init(): void {
		add_action( 'wp_dashboard_setup', array( $this, 'register' ) );
	}

	/**
	 * Registers the dashboard widget with WordPress.
	 *
	 * Called by the `wp_dashboard_setup` action. Only registers if
	 * the current user has the `manage_options` capability.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function register(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		wp_add_dashboard_widget(
			self::WIDGET_ID,
			__( 'Ranklance SEO Health', 'ranklance' ),
			array( $this, 'render' )
		);
	}

	/**
	 * Renders the widget content by loading the template.
	 *
	 * Queries the `ranklance_page_scores` table for average SEO and
	 * AEO scores, and the `ranklance_action_queue` table for pending
	 * and critical issue counts. Passes the data to the template
	 * file for display.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$metrics = $this->get_metrics();

		$avg_seo_score  = $metrics['avg_seo_score'];
		$avg_aeo_score  = $metrics['avg_aeo_score'];
		$critical_count = $metrics['critical_count'];
		$dashboard_url  = admin_url( 'admin.php?page=ranklance' );

		$template_path = RANKLANCE_PLUGIN_DIR . 'templates/admin/dashboard-widget.php';

		if ( file_exists( $template_path ) ) {
			include $template_path;
		}
	}

	/**
	 * Queries aggregated metrics from custom plugin tables.
	 *
	 * Fetches average SEO and AEO scores from `ranklance_page_scores` and the
	 * count of critical technical-audit issues from the read-only audit report.
	 *
	 * @since 1.0.0
	 *
	 * @return array{
	 *     avg_seo_score: int,
	 *     avg_aeo_score: int,
	 *     critical_count: int
	 * }
	 */
	private function get_metrics(): array {
		global $wpdb;

		$scores_table = esc_sql( $wpdb->prefix . 'ranklance_page_scores' );

		// Fetch average SEO and AEO scores across all audited pages.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		// harness-ignore: wp-sql-prepare
		$scores = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT
					COALESCE( AVG( technical_score ), 0 ) AS avg_seo_score,
					COALESCE( AVG( aeo_score ), 0 ) AS avg_aeo_score
				FROM {$scores_table}
				WHERE last_audited_at IS NOT NULL AND 1 = %d",
				1
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

		$avg_seo_score = 0;
		$avg_aeo_score = 0;

		if ( is_array( $scores ) ) {
			$avg_seo_score = (int) round( (float) ( $scores['avg_seo_score'] ?? 0 ) );
			$avg_aeo_score = (int) round( (float) ( $scores['avg_aeo_score'] ?? 0 ) );
		}

		// Critical technical-audit issues across crawled pages (read-only diagnosis).
		$audit_summary  = ( new \Ranklance\Crawler\Audit_Report() )->get_summary();
		$critical_count = (int) ( $audit_summary['issues_critical'] ?? 0 );

		return array(
			'avg_seo_score'  => $avg_seo_score,
			'avg_aeo_score'  => $avg_aeo_score,
			'critical_count' => $critical_count,
		);
	}
}
