<?php
/**
 * Tracks per-post-per-agent cooldowns to prevent event storms.
 *
 * When an event triggers an agent run for a specific post, the cooldown
 * manager prevents the same agent from being re-triggered for that post
 * until the cooldown period elapses. Uses WordPress transients for storage.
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
 * Class Cooldown_Manager
 *
 * @since 1.1.0
 */
class Cooldown_Manager {

	/**
	 * Transient key prefix for cooldown entries.
	 *
	 * @since 1.1.0
	 */
	const TRANSIENT_PREFIX = 'ranklance_cd_';

	/**
	 * Checks whether an agent is allowed to run for a given post.
	 *
	 * Returns false if the agent ran for this post within the cooldown window.
	 *
	 * @since 1.1.0
	 *
	 * @param string $agent_type Agent type identifier.
	 * @param int    $post_id    WordPress post ID (0 for site-wide).
	 * @param int    $cooldown   Cooldown duration in seconds.
	 * @return bool True if the agent can run, false if still in cooldown.
	 */
	public static function is_allowed( string $agent_type, int $post_id, int $cooldown ): bool {
		if ( 0 >= $cooldown ) {
			return true;
		}

		$key = self::build_key( $agent_type, $post_id );

		return false === get_transient( $key );
	}

	/**
	 * Records that an agent just ran for a post, starting the cooldown.
	 *
	 * @since 1.1.0
	 *
	 * @param string $agent_type Agent type identifier.
	 * @param int    $post_id    WordPress post ID (0 for site-wide).
	 * @param int    $cooldown   Cooldown duration in seconds.
	 * @return void
	 */
	public static function record( string $agent_type, int $post_id, int $cooldown ): void {
		if ( 0 >= $cooldown ) {
			return;
		}

		$key = self::build_key( $agent_type, $post_id );

		set_transient( $key, time(), $cooldown );
	}

	/**
	 * Clears the cooldown for an agent-post pair (for manual overrides).
	 *
	 * @since 1.1.0
	 *
	 * @param string $agent_type Agent type identifier.
	 * @param int    $post_id    WordPress post ID (0 for site-wide).
	 * @return void
	 */
	public static function clear( string $agent_type, int $post_id ): void {
		$key = self::build_key( $agent_type, $post_id );
		delete_transient( $key );
	}

	/**
	 * Returns seconds remaining in the cooldown, or 0 if expired.
	 *
	 * @since 1.1.0
	 *
	 * @param string $agent_type Agent type identifier.
	 * @param int    $post_id    WordPress post ID.
	 * @param int    $cooldown   Original cooldown duration in seconds.
	 * @return int Seconds remaining, or 0 if no active cooldown.
	 */
	public static function remaining( string $agent_type, int $post_id, int $cooldown ): int {
		$key    = self::build_key( $agent_type, $post_id );
		$set_at = get_transient( $key );

		if ( false === $set_at ) {
			return 0;
		}

		$elapsed = time() - (int) $set_at;
		$left    = $cooldown - $elapsed;

		return max( 0, $left );
	}

	/**
	 * Builds a transient key from agent type and post ID.
	 *
	 * Key length stays under the 172-character transient limit by using
	 * an MD5 hash of the combined identifier.
	 *
	 * @since 1.1.0
	 *
	 * @param string $agent_type Agent type identifier.
	 * @param int    $post_id    WordPress post ID.
	 * @return string Transient key.
	 */
	private static function build_key( string $agent_type, int $post_id ): string {
		return self::TRANSIENT_PREFIX . md5( $agent_type . '_' . $post_id );
	}
}
