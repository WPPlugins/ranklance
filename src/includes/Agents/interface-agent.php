<?php
/**
 * Agent contract that all Ranklance agents must implement.
 *
 * Defines the standard interface for autonomous agents that analyse content,
 * propose changes, and interact with the approval queue. Each agent runs
 * as a background job via Action Scheduler.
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
 * Interface Agent
 *
 * @since 1.1.0
 */
interface Agent {

	/**
	 * Returns the unique agent type identifier.
	 *
	 * Used as the `agent_type` value in the `ranklance_agent_runs` table
	 * and for Action Scheduler hook naming.
	 *
	 * @since 1.1.0
	 *
	 * @return string Snake_case identifier, e.g. 'content_refresh_executor'.
	 */
	public function get_type(): string;

	/**
	 * Returns the agent's cron schedule configuration, or null if event-only.
	 *
	 * @since 1.1.0
	 *
	 * @return array{recurrence: string, day: string, time: string}|null
	 */
	public function get_schedule(): ?array;

	/**
	 * Returns the WordPress hooks or event types that trigger this agent.
	 *
	 * @since 1.1.0
	 *
	 * @return string[] Array of hook names or event type strings.
	 */
	public function get_triggers(): array;

	/**
	 * Whether this agent can process the given post type.
	 *
	 * @since 1.1.0
	 *
	 * @param string $post_type WordPress post type slug.
	 * @return bool
	 */
	public function supports_post_type( string $post_type ): bool;

	/**
	 * Executes the agent's analysis and returns proposed actions.
	 *
	 * @since 1.1.0
	 *
	 * @param Agent_Context $context Execution context with input data and settings.
	 * @return Agent_Result Result containing proposals, metrics, and errors.
	 */
	public function run( Agent_Context $context ): Agent_Result;

	/**
	 * Returns the maximum combined token budget for a single run.
	 *
	 * The Agent_Runner will abort the run if accumulated tokens exceed this.
	 *
	 * @since 1.1.0
	 *
	 * @return int Maximum tokens (input + output combined).
	 */
	public function get_token_budget(): int;

	/**
	 * Returns the maximum wall-clock seconds allowed for a single run.
	 *
	 * @since 1.1.0
	 *
	 * @return int Timeout in seconds.
	 */
	public function get_timeout_seconds(): int;
}
