<?php
/**
 * Automatic data retention and cleanup manager.
 *
 * Schedules a daily Action Scheduler event to purge stale rows from
 * plugin tables (completed queue items, old agent runs and logs).
 * Retention period is configurable via plugin settings.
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
 * Class Data_Retention
 *
 * Handles scheduled cleanup of historical data that has exceeded its
 * configured retention window. Uses Action Scheduler for reliable
 * background processing, and respects the `advanced.retention_days`
 * setting (default 90 days).
 *
 * @since 1.0.0
 */
class Data_Retention {

	/**
	 * Action Scheduler hook name for the daily cleanup event.
	 *
	 * @since 1.0.0
	 */
	const CLEANUP_HOOK = 'ranklance_data_retention_cleanup';

	/**
	 * Action Scheduler group for retention jobs.
	 *
	 * @since 1.0.0
	 */
	const GROUP = 'ranklance-retention';

	/**
	 * Default retention period in days when no setting is configured.
	 *
	 * @since 1.0.0
	 */
	const DEFAULT_RETENTION_DAYS = 90;

	/**
	 * Plugin settings instance.
	 *
	 * @since 1.0.0
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Constructs the data retention manager.
	 *
	 * @since 1.0.0
	 *
	 * @param Settings $settings Plugin settings instance for reading
	 *                           the retention_days configuration.
	 */
	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Registers the cleanup callback and schedules the daily event.
	 *
	 * Hooks the cleanup method to the Action Scheduler event and
	 * schedules a recurring daily run if one is not already pending.
	 * Should be called during plugin initialization.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function init(): void {
		add_action( self::CLEANUP_HOOK, array( $this, 'cleanup' ) );
		add_action( 'init', array( $this, 'maybe_schedule' ), 20 );
	}

	/**
	 * Schedules the recurring cleanup action if not already pending.
	 *
	 * Deferred to the init hook so Action Scheduler functions are available.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function maybe_schedule(): void {
		if ( ! function_exists( 'as_has_scheduled_action' ) ) {
			return;
		}

		if ( false === as_has_scheduled_action( self::CLEANUP_HOOK, array(), self::GROUP ) ) {
			as_schedule_recurring_action(
				time(),
				DAY_IN_SECONDS,
				self::CLEANUP_HOOK,
				array(),
				self::GROUP
			);
		}
	}

	/**
	 * Chunk size for DELETE operations to avoid long table locks.
	 *
	 * @since 1.5.0
	 */
	const DELETE_CHUNK_SIZE = 1000;

	/**
	 * Hard cutoff in days for approved/rejected queue items (FR-704).
	 *
	 * Approved/rejected items are considered safe to archive earlier than the
	 * general retention window because they've already been acted on.
	 *
	 * @since 1.5.0
	 */
	const QUEUE_TERMINAL_RETENTION_DAYS = 90;

	/**
	 * Hard cutoff in days for agent run logs (FR-704).
	 *
	 * Run logs are high-volume; summaries in ranklance_agent_runs are kept longer.
	 *
	 * @since 1.5.0
	 */
	const LOG_RETENTION_DAYS = 30;

	/**
	 * Performs the data retention cleanup.
	 *
	 * Reads the configured retention window from `advanced.retention_days`
	 * (defaults to 90 days) and deletes rows older than the cutoff from:
	 *
	 * - `ranklance_action_queue` — terminal-status items (applied, rejected,
	 *   expired, failed) older than QUEUE_TERMINAL_RETENTION_DAYS, chunked
	 *   at DELETE_CHUNK_SIZE rows per query.
	 * - `ranklance_agent_run_logs` — rows older than LOG_RETENTION_DAYS, chunked.
	 * - `ranklance_agent_runs` — rows older than the configured retention_days, chunked.
	 *
	 * Records pruned counts and timestamp in a wp_option for get_stats().
	 * Logs deletion counts when `WP_DEBUG_LOG` is enabled.
	 *
	 * @since 1.0.0
	 * @since 1.5.0 Chunked deletes; proactive approved/rejected pruning; get_stats support.
	 *
	 * @return void
	 */
	public function cleanup(): void {
		global $wpdb;

		$retention_days = (int) $this->settings->get( 'advanced.retention_days', self::DEFAULT_RETENTION_DAYS );

		if ( $retention_days < 1 ) {
			$retention_days = self::DEFAULT_RETENTION_DAYS;
		}

		$queue_cutoff = gmdate( 'Y-m-d H:i:s', strtotime( '-' . self::QUEUE_TERMINAL_RETENTION_DAYS . ' days' ) );
		$log_cutoff   = gmdate( 'Y-m-d H:i:s', strtotime( '-' . self::LOG_RETENTION_DAYS . ' days' ) );
		$runs_cutoff  = gmdate( 'Y-m-d H:i:s', strtotime( "-{$retention_days} days" ) );

		$queue_table    = esc_sql( $wpdb->prefix . 'ranklance_action_queue' );
		$runs_table     = esc_sql( $wpdb->prefix . 'ranklance_agent_runs' );
		$run_logs_table = esc_sql( $wpdb->prefix . 'ranklance_agent_run_logs' );

		$queue_deleted = $this->chunked_delete_queue( $queue_table, $queue_cutoff );
		$logs_deleted  = $this->chunked_delete_logs( $run_logs_table, $log_cutoff );
		$runs_deleted  = $this->chunked_delete_runs( $runs_table, $runs_cutoff );

		update_option(
			'ranklance_retention_stats',
			array(
				'queue_rows'      => $queue_deleted,
				'log_rows'        => $logs_deleted,
				'runs_rows'       => $runs_deleted,
				'pruned_last_run' => current_time( 'mysql', true ),
			),
			false
		);

		if ( defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Only executes when WP_DEBUG_LOG is explicitly enabled; not present in production.
			error_log(
				sprintf(
					'[Ranklance] Data retention cleanup: queue=%d, logs=%d, runs=%d rows deleted.',
					$queue_deleted,
					$logs_deleted,
					$runs_deleted
				)
			);
		}
	}

	/**
	 * Returns the last recorded retention stats for display in the Tools panel.
	 *
	 * @since 1.5.0
	 *
	 * @return array{ queue_rows: int, log_rows: int, runs_rows: int, pruned_last_run: string }
	 */
	public function get_stats(): array {
		$defaults = array(
			'queue_rows'      => 0,
			'log_rows'        => 0,
			'runs_rows'       => 0,
			'pruned_last_run' => '',
		);

		$stored = get_option( 'ranklance_retention_stats', array() );

		return array_merge( $defaults, is_array( $stored ) ? $stored : array() );
	}

	/**
	 * Deletes approved/rejected/expired/failed queue items in 1,000-row chunks.
	 *
	 * @since 1.5.0
	 *
	 * @param string $table  Fully-qualified table name.
	 * @param string $cutoff MySQL datetime cutoff string.
	 * @return int Total rows deleted.
	 */
	private function chunked_delete_queue( string $table, string $cutoff ): int {
		global $wpdb;

		$total = 0;

		do {
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
			// harness-ignore: wp-sql-prepare
			$deleted = (int) $wpdb->query(
				$wpdb->prepare(
					"DELETE FROM {$table}
					WHERE status IN ( 'approved', 'rejected', 'applied', 'expired', 'failed' )
					AND created_at < %s
					LIMIT %d",
					$cutoff,
					self::DELETE_CHUNK_SIZE
				)
			);
			// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

			$total += $deleted;
		} while ( $deleted >= self::DELETE_CHUNK_SIZE );

		return $total;
	}

	/**
	 * Deletes agent run log rows in 1,000-row chunks.
	 *
	 * @since 1.5.0
	 *
	 * @param string $table  Fully-qualified table name.
	 * @param string $cutoff MySQL datetime cutoff string.
	 * @return int Total rows deleted.
	 */
	private function chunked_delete_logs( string $table, string $cutoff ): int {
		global $wpdb;

		$total = 0;

		do {
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
			// harness-ignore: wp-sql-prepare
			$deleted = (int) $wpdb->query(
				$wpdb->prepare(
					"DELETE FROM {$table} WHERE created_at < %s LIMIT %d",
					$cutoff,
					self::DELETE_CHUNK_SIZE
				)
			);
			// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

			$total += $deleted;
		} while ( $deleted >= self::DELETE_CHUNK_SIZE );

		return $total;
	}

	/**
	 * Deletes agent run rows in 1,000-row chunks.
	 *
	 * @since 1.5.0
	 *
	 * @param string $table  Fully-qualified table name.
	 * @param string $cutoff MySQL datetime cutoff string.
	 * @return int Total rows deleted.
	 */
	private function chunked_delete_runs( string $table, string $cutoff ): int {
		global $wpdb;

		$total = 0;

		do {
			// agent_runs has no created_at column; a run's age is its started_at.
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
			// harness-ignore: wp-sql-prepare
			$deleted = (int) $wpdb->query(
				$wpdb->prepare(
					"DELETE FROM {$table} WHERE started_at < %s LIMIT %d",
					$cutoff,
					self::DELETE_CHUNK_SIZE
				)
			);
			// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

			$total += $deleted;
		} while ( $deleted >= self::DELETE_CHUNK_SIZE );

		return $total;
	}

	/**
	 * Removes the scheduled cleanup event.
	 *
	 * Should be called during plugin deactivation to prevent orphaned
	 * Action Scheduler events from running after the plugin is disabled.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function unschedule(): void {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( self::CLEANUP_HOOK, array(), self::GROUP );
		}
	}
}
