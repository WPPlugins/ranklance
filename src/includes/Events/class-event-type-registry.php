<?php
/**
 * Defines all known event types with validation schemas.
 *
 * Centralises event type definitions so emitters and listeners agree on
 * payload shape. The Orchestrator Router uses this to validate events
 * before dispatching them.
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
 * Class Event_Type_Registry
 *
 * @since 1.1.0
 */
class Event_Type_Registry {

	/**
	 * Known event types with their required payload keys and priorities.
	 *
	 * @since 1.1.0
	 * @var array<string, array{required_keys: string[], priority: string, description: string}>
	 */
	private static array $types = array(
		'aeo_score_below_threshold'  => array(
			'required_keys' => array( 'post_id', 'score', 'threshold' ),
			'priority'      => 'high',
			'description'   => 'AEO score dropped below configured threshold',
		),
		'aeo_score_above_threshold'  => array(
			'required_keys' => array( 'post_id', 'score', 'threshold' ),
			'priority'      => 'low',
			'description'   => 'AEO score rose above configured threshold',
		),
		'title_tag_changed'          => array(
			'required_keys' => array( 'post_id', 'old_title', 'new_title' ),
			'priority'      => 'medium',
			'description'   => 'On-Page Advisor applied a title tag change',
		),
		'schema_injected'            => array(
			'required_keys' => array( 'post_id', 'schema_type' ),
			'priority'      => 'medium',
			'description'   => 'Schema Executor injected or updated structured data',
		),
		'new_post_published'         => array(
			'required_keys' => array( 'post_id', 'post_type' ),
			'priority'      => 'high',
			'description'   => 'A new post was published and needs agent processing',
		),
		'content_decay_detected'     => array(
			'required_keys' => array( 'post_id', 'decay_type', 'decline_pct' ),
			'priority'      => 'medium',
			'description'   => 'Content Refresh Detector flagged traffic or ranking decline',
		),
		'orphan_page_detected'       => array(
			'required_keys' => array( 'post_id' ),
			'priority'      => 'low',
			'description'   => 'Internal Linking Executor found a page with zero internal links',
		),
		'competitor_change_detected' => array(
			'required_keys' => array( 'keyword', 'competitor_domain' ),
			'priority'      => 'medium',
			'description'   => 'Competitor Intelligence Agent detected a ranking change',
		),
		'agent_run_completed'        => array(
			'required_keys' => array( 'agent_type', 'run_id', 'actions_proposed' ),
			'priority'      => 'low',
			'description'   => 'An agent run finished successfully',
		),
		'agent_run_failed'           => array(
			'required_keys' => array( 'agent_type', 'run_id', 'error_message' ),
			'priority'      => 'high',
			'description'   => 'An agent run failed with an error',
		),
		'queue_item_approved'        => array(
			'required_keys' => array( 'queue_id', 'action_type', 'post_id' ),
			'priority'      => 'medium',
			'description'   => 'An approval queue item was approved and applied',
		),
		'queue_item_rejected'        => array(
			'required_keys' => array( 'queue_id', 'action_type', 'post_id' ),
			'priority'      => 'low',
			'description'   => 'An approval queue item was rejected by the user',
		),
		'monthly_budget_warning'     => array(
			'required_keys' => array( 'current_spend', 'budget_limit', 'pct_consumed' ),
			'priority'      => 'high',
			'description'   => 'Monthly LLM budget exceeded warning threshold',
		),
		'content_refresh_proposed'   => array(
			'required_keys' => array( 'post_id', 'refresh_plan_id', 'items_count' ),
			'priority'      => 'medium',
			'description'   => 'Content Refresh Agent produced a refresh plan for the queue',
		),
	);

	/**
	 * Checks whether an event type is registered.
	 *
	 * @since 1.1.0
	 *
	 * @param string $type Event type identifier.
	 * @return bool
	 */
	public static function exists( string $type ): bool {
		return isset( self::$types[ $type ] );
	}

	/**
	 * Validates an event's payload against its type schema.
	 *
	 * Returns true if the event type is unknown (allow unregistered events
	 * for extensibility) or if all required keys are present.
	 *
	 * @since 1.1.0
	 *
	 * @param Event $event The event to validate.
	 * @return bool True if valid or unknown type.
	 */
	public static function validate( Event $event ): bool {
		if ( ! isset( self::$types[ $event->get_type() ] ) ) {
			return true;
		}

		$required = self::$types[ $event->get_type() ]['required_keys'];
		$payload  = $event->get_payload();

		foreach ( $required as $key ) {
			if ( ! array_key_exists( $key, $payload ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Returns the priority level for an event type.
	 *
	 * @since 1.1.0
	 *
	 * @param string $type Event type identifier.
	 * @return string Priority: 'high', 'medium', or 'low'. Defaults to 'medium'.
	 */
	public static function get_priority( string $type ): string {
		return self::$types[ $type ]['priority'] ?? 'medium';
	}

	/**
	 * Returns all registered event type definitions.
	 *
	 * @since 1.1.0
	 *
	 * @return array<string, array{required_keys: string[], priority: string, description: string}>
	 */
	public static function get_all(): array {
		return self::$types;
	}

	/**
	 * Registers a custom event type at runtime.
	 *
	 * Allows extensions to add their own event types without modifying core.
	 *
	 * @since 1.1.0
	 *
	 * @param string   $type          Event type identifier.
	 * @param string[] $required_keys Required payload keys.
	 * @param string   $priority      Priority: 'high', 'medium', or 'low'.
	 * @param string   $description   Human-readable description.
	 * @return void
	 */
	public static function register(
		string $type,
		array $required_keys,
		string $priority = 'medium',
		string $description = ''
	): void {
		self::$types[ $type ] = array(
			'required_keys' => $required_keys,
			'priority'      => $priority,
			'description'   => $description,
		);
	}
}
