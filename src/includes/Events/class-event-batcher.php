<?php
/**
 * Accumulates events within a batch window before dispatching.
 *
 * When many events for the same agent accumulate quickly (e.g. bulk
 * post updates triggering 50 AEO re-scores), the batcher collects
 * them and dispatches a single batched agent run instead of 50
 * individual runs.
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
 * Class Event_Batcher
 *
 * @since 1.1.0
 */
class Event_Batcher {

	/**
	 * Transient key prefix for batch accumulation.
	 *
	 * @since 1.1.0
	 */
	const TRANSIENT_PREFIX = 'ranklance_batch_';

	/**
	 * Action Scheduler hook for processing accumulated batches.
	 *
	 * @since 1.1.0
	 */
	const PROCESS_HOOK = 'ranklance_process_event_batch';

	/**
	 * Action Scheduler group for batch processing.
	 *
	 * @since 1.1.0
	 */
	const GROUP = 'ranklance-event-batches';

	/**
	 * Adds an event to the accumulation buffer for a target agent.
	 *
	 * If this is the first event in the batch window, schedules a
	 * delayed Action Scheduler job to process the accumulated batch.
	 *
	 * @since 1.1.0
	 *
	 * @param string $agent_type   Target agent to receive the batch.
	 * @param Event  $event        The event to accumulate.
	 * @param int    $batch_window Seconds to wait before dispatching. Default 300.
	 * @return void
	 */
	public static function accumulate( string $agent_type, Event $event, int $batch_window = 300 ): void {
		$key   = self::build_key( $agent_type );
		$batch = get_transient( $key );

		if ( false === $batch ) {
			$batch = array();
		}

		$batch[] = $event->to_array();

		set_transient( $key, $batch, $batch_window + 60 );

		// Schedule processing if not already scheduled.
		if ( function_exists( 'as_next_scheduled_action' ) ) {
			$existing = as_next_scheduled_action(
				self::PROCESS_HOOK,
				array( $agent_type ),
				self::GROUP
			);

			if ( false === $existing ) {
				as_schedule_single_action(
					time() + $batch_window,
					self::PROCESS_HOOK,
					array( $agent_type ),
					self::GROUP
				);
			}
		}
	}

	/**
	 * Retrieves and clears the accumulated batch for an agent.
	 *
	 * Called by the Action Scheduler callback when the batch window expires.
	 * Returns the accumulated event payloads and deletes the transient.
	 *
	 * @since 1.1.0
	 *
	 * @param string $agent_type Target agent type.
	 * @return array<int, array<string, mixed>> Array of event data arrays.
	 */
	public static function flush( string $agent_type ): array {
		$key   = self::build_key( $agent_type );
		$batch = get_transient( $key );

		if ( false === $batch ) {
			return array();
		}

		delete_transient( $key );

		return (array) $batch;
	}

	/**
	 * Returns the current batch size for an agent without flushing.
	 *
	 * Useful for monitoring and deciding whether to force-flush early.
	 *
	 * @since 1.1.0
	 *
	 * @param string $agent_type Target agent type.
	 * @return int Number of accumulated events.
	 */
	public static function get_pending_count( string $agent_type ): int {
		$key   = self::build_key( $agent_type );
		$batch = get_transient( $key );

		if ( false === $batch ) {
			return 0;
		}

		return count( (array) $batch );
	}

	/**
	 * Extracts unique post IDs from an accumulated batch.
	 *
	 * Consolidates events into a deduplicated list of affected posts
	 * for the batched agent run context.
	 *
	 * @since 1.1.0
	 *
	 * @param array<int, array<string, mixed>> $batch Flushed batch data.
	 * @return int[] Unique post IDs referenced in the batch.
	 */
	public static function extract_post_ids( array $batch ): array {
		$post_ids = array();

		foreach ( $batch as $event_data ) {
			$payload = $event_data['payload'] ?? array();
			if ( isset( $payload['post_id'] ) ) {
				$post_ids[] = (int) $payload['post_id'];
			}
		}

		return array_values( array_unique( $post_ids ) );
	}

	/**
	 * Builds a transient key for a batch accumulation buffer.
	 *
	 * @since 1.1.0
	 *
	 * @param string $agent_type Agent type identifier.
	 * @return string Transient key.
	 */
	private static function build_key( string $agent_type ): string {
		return self::TRANSIENT_PREFIX . sanitize_key( $agent_type );
	}
}
