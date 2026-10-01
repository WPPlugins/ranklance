<?php
/**
 * Concurrent Action Scheduler queue manager using a round-robin group pool.
 *
 * Maintains a pool of 5 named Action Scheduler groups (ranklance-q1 through
 * ranklance-q5) and selects the least-loaded group for each new job. This
 * prevents the single-queue bottleneck that appears on sites with large
 * post counts or heavy agent schedules.
 *
 * @package Ranklance\Shared
 * @since   1.5.0
 */

declare( strict_types=1 );
namespace Ranklance\Shared;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Concurrent_Queue_Manager
 *
 * Selects the Action Scheduler group with the fewest pending actions from
 * the configured pool. Falls back to the legacy 'ranklance' group when
 * as_get_scheduled_actions() is unavailable (e.g. Action Scheduler not yet loaded).
 *
 * @since 1.5.0
 */
class Concurrent_Queue_Manager {

	/**
	 * Pool of Action Scheduler group names used for concurrent dispatch.
	 *
	 * @since 1.5.0
	 * @var string[]
	 */
	const QUEUE_GROUPS = array(
		'ranklance-q1',
		'ranklance-q2',
		'ranklance-q3',
		'ranklance-q4',
		'ranklance-q5',
	);

	/**
	 * Fallback group used when Action Scheduler is unavailable.
	 *
	 * @since 1.5.0
	 * @var string
	 */
	const FALLBACK_GROUP = 'ranklance';

	/**
	 * Returns the group from the pool that has the fewest pending actions.
	 *
	 * Iterates all pool groups, counts pending AS actions in each, and
	 * returns the name of the group with the lowest count. If
	 * as_get_scheduled_actions() is not defined (Action Scheduler missing),
	 * the fallback group name is returned without querying the DB.
	 *
	 * @since 1.5.0
	 *
	 * @return string Action Scheduler group name to use for the next job.
	 */
	public static function next_group(): string {
		if ( ! function_exists( 'as_get_scheduled_actions' ) ) {
			return self::FALLBACK_GROUP;
		}

		$min_count = PHP_INT_MAX;
		$best      = self::QUEUE_GROUPS[0];

		foreach ( self::QUEUE_GROUPS as $group ) {
			// Use per_page=1 with count=true to fetch only the count, not full action objects.
			$actions = as_get_scheduled_actions(
				array(
					'group'    => $group,
					'status'   => \ActionScheduler_Store::STATUS_PENDING,
					'per_page' => 1,
					'count'    => true,
				)
			);

			$count = is_int( $actions ) ? $actions : ( is_array( $actions ) ? count( $actions ) : 0 );

			if ( $count < $min_count ) {
				$min_count = $count;
				$best      = $group;
			}

			// Short-circuit: an empty group is optimal.
			if ( 0 === $min_count ) {
				break;
			}
		}

		return $best;
	}
}
