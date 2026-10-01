<?php
/**
 * Persists emitted events to the agent_run_logs table for debugging.
 *
 * Logs events with context data so developers can trace the event chain
 * that led to a specific agent run or approval queue item.
 *
 * @package Ranklance\Events
 * @since   1.1.0
 */

declare( strict_types=1 );
namespace Ranklance\Events;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Event_Log
 *
 * @since 1.1.0
 */
class Event_Log {

	/**
	 * Records an event to the agent_run_logs table.
	 *
	 * Uses the agent_run_id from the event payload if available,
	 * otherwise logs with agent_run_id = 0 for system-level events.
	 *
	 * @since 1.1.0
	 *
	 * @param Event $event The event to log.
	 * @return void
	 */
	public static function record( Event $event ): void {
		global $wpdb;

		$table = esc_sql( $wpdb->prefix . 'ranklance_agent_run_logs' );

		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Direct query required for custom plugin table access.
			$table,
			array(
				'agent_run_id' => absint( $event->get( 'run_id', 0 ) ),
				'log_level'    => 'info',
				'message'      => sprintf(
					'Event emitted: %s (source: %s)',
					$event->get_type(),
					$event->get_source_agent()
				),
				'context'      => wp_json_encode( $event->to_array() ),
				'created_at'   => current_time( 'mysql', true ),
			),
			array( '%d', '%s', '%s', '%s', '%s' )
		);
	}

	/**
	 * Retrieves recent events for a specific agent run.
	 *
	 * @since 1.1.0
	 *
	 * @param int $agent_run_id The agent run ID.
	 * @param int $limit        Maximum events to return.
	 * @return array<int, object> Log rows ordered by created_at DESC.
	 */
	public static function get_for_run( int $agent_run_id, int $limit = 50 ): array {
		global $wpdb;

		$table = esc_sql( $wpdb->prefix . 'ranklance_agent_run_logs' );

		$sql = $wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table is a hardcoded prefix.
			"SELECT * FROM {$table} WHERE agent_run_id = %d ORDER BY created_at DESC LIMIT %d",
			$agent_run_id,
			$limit
		);

		// harness-ignore: wp-sql-prepare
		return $wpdb->get_results( $sql ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Direct query; SQL prepared via $wpdb->prepare().
	}
}
