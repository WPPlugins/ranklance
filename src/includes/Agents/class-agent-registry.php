<?php
/**
 * Central registry for all available agents.
 *
 * Agents register themselves here. The scheduler and admin UI query
 * this registry to discover available agents, their schedules, and triggers.
 *
 * @package Ranklance\Agents
 * @since   1.1.0
 */

declare( strict_types=1 );
namespace Ranklance\Agents;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Agent_Registry
 *
 * @since 1.1.0
 */
class Agent_Registry {

	/**
	 * Registered agent instances keyed by type.
	 *
	 * @since 1.1.0
	 * @var array<string, Agent>
	 */
	private static array $agents = array();

	/**
	 * Registers an agent instance.
	 *
	 * @since 1.1.0
	 *
	 * @param Agent $agent The agent to register.
	 * @return void
	 */
	public static function register( Agent $agent ): void {
		self::$agents[ $agent->get_type() ] = $agent;
	}

	/**
	 * Retrieves a registered agent by type.
	 *
	 * @since 1.1.0
	 *
	 * @param string $type Agent type identifier.
	 * @return Agent|null The agent instance or null if not registered.
	 */
	public static function get( string $type ): ?Agent {
		return self::$agents[ $type ] ?? null;
	}

	/**
	 * Returns all registered agents.
	 *
	 * @since 1.1.0
	 *
	 * @return array<string, Agent> Agents keyed by type.
	 */
	public static function get_all(): array {
		return self::$agents;
	}

	/**
	 * Returns agents that have a cron schedule defined.
	 *
	 * @since 1.1.0
	 *
	 * @return array<string, Agent> Scheduled agents keyed by type.
	 */
	public static function get_scheduled(): array {
		return array_filter(
			self::$agents,
			static fn( Agent $agent ) => null !== $agent->get_schedule()
		);
	}

	/**
	 * Returns agents that respond to a specific trigger.
	 *
	 * @since 1.1.0
	 *
	 * @param string $trigger Hook name or event type.
	 * @return Agent[] Agents that list this trigger.
	 */
	public static function get_by_trigger( string $trigger ): array {
		return array_filter(
			self::$agents,
			static fn( Agent $agent ) => in_array( $trigger, $agent->get_triggers(), true )
		);
	}

	/**
	 * Returns all registered agent type identifiers.
	 *
	 * @since 1.1.0
	 *
	 * @return string[]
	 */
	public static function get_types(): array {
		return array_keys( self::$agents );
	}

	/**
	 * Clears all registrations. Primarily for testing.
	 *
	 * @since 1.1.0
	 *
	 * @return void
	 */
	public static function reset(): void {
		self::$agents = array();
	}
}
