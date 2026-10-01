<?php
/**
 * Central publish/subscribe event dispatcher.
 *
 * Uses WordPress hooks internally (do_action / add_action) with a typed
 * wrapper. Events are fire-and-forget from the emitting agent's perspective.
 * The Orchestrator's routing rules decide whether to schedule reactive runs.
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
 * Class Event_Bus
 *
 * @since 1.1.0
 */
class Event_Bus {

	/**
	 * WordPress action prefix for event hooks.
	 *
	 * @since 1.1.0
	 */
	const HOOK_PREFIX = 'ranklance_event_';

	/**
	 * Emits an event to all registered listeners.
	 *
	 * Triggers a WordPress action hook prefixed with 'ranklance_event_'
	 * and logs the event via Event_Log for debugging.
	 *
	 * @since 1.1.0
	 *
	 * @param Event $event The event to emit.
	 * @return void
	 */
	public static function emit( Event $event ): void {
		Event_Log::record( $event );

		/**
		 * Fires when an agent event is emitted.
		 *
		 * @since 1.1.0
		 *
		 * @param Event $event The emitted event object.
		 */
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Hook names use HOOK_PREFIX constant; event types are internally defined strings, not user input.
		do_action( self::HOOK_PREFIX . $event->get_type(), $event );

		/**
		 * Fires for all events regardless of type, for global listeners.
		 *
		 * @since 1.1.0
		 *
		 * @param Event $event The emitted event object.
		 */
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Hook name uses HOOK_PREFIX constant ("ranklance_event_any").
		do_action( self::HOOK_PREFIX . 'any', $event );
	}

	/**
	 * Registers a listener for a specific event type.
	 *
	 * @since 1.1.0
	 *
	 * @param string   $event_type The event type to listen for.
	 * @param callable $callback   Callback receiving an Event parameter.
	 * @param int      $priority   WordPress hook priority. Default 10.
	 * @return void
	 */
	public static function on( string $event_type, callable $callback, int $priority = 10 ): void {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Hook names use HOOK_PREFIX constant; event types are internally defined strings.
		add_action( self::HOOK_PREFIX . $event_type, $callback, $priority, 1 );
	}

	/**
	 * Registers a listener for all events regardless of type.
	 *
	 * @since 1.1.0
	 *
	 * @param callable $callback Callback receiving an Event parameter.
	 * @param int      $priority WordPress hook priority. Default 10.
	 * @return void
	 */
	public static function on_any( callable $callback, int $priority = 10 ): void {
		add_action( self::HOOK_PREFIX . 'any', $callback, $priority, 1 );
	}

	/**
	 * Removes a listener for a specific event type.
	 *
	 * @since 1.1.0
	 *
	 * @param string   $event_type The event type.
	 * @param callable $callback   The callback to remove.
	 * @param int      $priority   The priority it was registered with.
	 * @return void
	 */
	public static function off( string $event_type, callable $callback, int $priority = 10 ): void {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Hook names use HOOK_PREFIX constant; event types are internally defined strings.
		remove_action( self::HOOK_PREFIX . $event_type, $callback, $priority );
	}
}
