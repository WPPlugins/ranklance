<?php
/**
 * Routes events to agent scheduling based on configurable rules.
 *
 * The Orchestrator Router is the decision engine between event emission
 * and agent execution. It evaluates cooldowns, budget gates, batching
 * windows, and priority to decide whether an event should trigger an
 * immediate agent run, be batched, or be skipped.
 *
 * @package Ranklance\Events
 * @since   1.1.0
 */

declare( strict_types=1 );
namespace Ranklance\Events;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Ranklance\Agents\Agent_Scheduler;
use Ranklance\LLM\LLM_Cost_Calculator;
use Ranklance\Settings;

/**
 * Class Orchestrator_Router
 *
 * @since 1.1.0
 */
class Orchestrator_Router {

	/**
	 * Plugin settings for reading routing configuration.
	 *
	 * @since 1.1.0
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Default routing rules applied when no custom rule exists.
	 *
	 * @since 1.1.0
	 * @var array<string, array{target_agent: string, cooldown: int, priority: string, batch_window: int, budget_gate: float, enabled: bool}>
	 */
	private static array $default_rules = array(
		'aeo_score_below_threshold'  => array(
			'target_agent' => 'schema_executor',
			'cooldown'     => 3600,
			'priority'     => 'high',
			'batch_window' => 300,
			'budget_gate'  => 0.9,
			'enabled'      => true,
		),
		'content_decay_detected'     => array(
			'target_agent' => 'content_refresh_executor',
			'cooldown'     => 86400,
			'priority'     => 'medium',
			'batch_window' => 600,
			'budget_gate'  => 0.8,
			'enabled'      => true,
		),
		'title_tag_changed'          => array(
			'target_agent' => 'aeo_scorer',
			'cooldown'     => 3600,
			'priority'     => 'medium',
			'batch_window' => 300,
			'budget_gate'  => 0.95,
			'enabled'      => true,
		),
		'schema_injected'            => array(
			'target_agent' => 'aeo_scorer',
			'cooldown'     => 3600,
			'priority'     => 'medium',
			'batch_window' => 300,
			'budget_gate'  => 0.95,
			'enabled'      => true,
		),
		'new_post_published'         => array(
			'target_agent' => 'on_page_advisor',
			'cooldown'     => 60,
			'priority'     => 'high',
			'batch_window' => 0,
			'budget_gate'  => 0.95,
			'enabled'      => true,
		),
		'orphan_page_detected'       => array(
			'target_agent' => 'internal_linking_executor',
			'cooldown'     => 86400,
			'priority'     => 'low',
			'batch_window' => 600,
			'budget_gate'  => 0.8,
			'enabled'      => true,
		),
		'competitor_change_detected' => array(
			'target_agent' => 'on_page_advisor',
			'cooldown'     => 86400,
			'priority'     => 'medium',
			'batch_window' => 600,
			'budget_gate'  => 0.7,
			'enabled'      => true,
		),
		'agent_run_failed'           => array(
			'target_agent' => '',
			'cooldown'     => 300,
			'priority'     => 'high',
			'batch_window' => 0,
			'budget_gate'  => 1.0,
			'enabled'      => true,
		),
		'monthly_budget_warning'     => array(
			'target_agent' => '',
			'cooldown'     => 86400,
			'priority'     => 'high',
			'batch_window' => 0,
			'budget_gate'  => 1.0,
			'enabled'      => true,
		),
	);

	/**
	 * Constructs the orchestrator router.
	 *
	 * @since 1.1.0
	 *
	 * @param Settings $settings Plugin settings instance.
	 */
	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Registers the router as a listener on the Event Bus.
	 *
	 * Listens to all events and applies routing logic to each.
	 *
	 * @since 1.1.0
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		Event_Bus::on_any( array( $this, 'route' ), 5 );

		// Register the batch processing callback.
		add_action( Event_Batcher::PROCESS_HOOK, array( $this, 'process_batch' ), 10, 1 );
	}

	/**
	 * Routes an event based on the configured rules.
	 *
	 * Evaluates enabled state, budget gate, cooldown, and batch window
	 * to decide whether to schedule an agent run immediately, accumulate
	 * the event for batching, or skip entirely.
	 *
	 * @since 1.1.0
	 *
	 * @param Event $event The event to route.
	 * @return void
	 */
	public function route( Event $event ): void {
		$rule = $this->get_rule( $event->get_type() );

		if ( null === $rule ) {
			return;
		}

		if ( ! $rule['enabled'] ) {
			return;
		}

		if ( '' === $rule['target_agent'] ) {
			return;
		}

		// Budget gate check.
		if ( $this->is_budget_exceeded( $rule['budget_gate'] ) ) {
			return;
		}

		$post_id = (int) ( $event->get( 'post_id' ) ?? 0 );

		// Cooldown check.
		if ( ! Cooldown_Manager::is_allowed( $rule['target_agent'], $post_id, $rule['cooldown'] ) ) {
			return;
		}

		// High-priority events with no batch window dispatch immediately.
		if ( 'high' === $rule['priority'] && 0 >= $rule['batch_window'] ) {
			$this->dispatch_immediate( $rule['target_agent'], $event, $post_id, $rule['cooldown'] );
			return;
		}

		// If batch window is configured, accumulate.
		if ( 0 < $rule['batch_window'] ) {
			Event_Batcher::accumulate( $rule['target_agent'], $event, $rule['batch_window'] );
			return;
		}

		// Default: dispatch immediately.
		$this->dispatch_immediate( $rule['target_agent'], $event, $post_id, $rule['cooldown'] );
	}

	/**
	 * Processes an accumulated event batch for an agent.
	 *
	 * Called by Action Scheduler when the batch window expires.
	 * Flushes the batch, extracts unique post IDs, and schedules
	 * a single agent run for all affected posts.
	 *
	 * @since 1.1.0
	 *
	 * @param string $agent_type The target agent type.
	 * @return void
	 */
	public function process_batch( string $agent_type ): void {
		$batch = Event_Batcher::flush( $agent_type );

		if ( empty( $batch ) ) {
			return;
		}

		$post_ids = Event_Batcher::extract_post_ids( $batch );

		Agent_Scheduler::schedule_immediate(
			$agent_type,
			array(
				'post_ids' => $post_ids,
				'reason'   => sprintf( 'Batched: %d events accumulated', count( $batch ) ),
			)
		);
	}

	/**
	 * Returns the routing rule for an event type.
	 *
	 * Checks admin-configured overrides first, falls back to defaults.
	 *
	 * @since 1.1.0
	 *
	 * @param string $event_type Event type identifier.
	 * @return array{target_agent: string, cooldown: int, priority: string, batch_window: int, budget_gate: float, enabled: bool}|null
	 */
	private function get_rule( string $event_type ): ?array {
		$custom_rules = $this->settings->get( 'events.routing_rules', array() );

		if ( isset( $custom_rules[ $event_type ] ) ) {
			return wp_parse_args( $custom_rules[ $event_type ], self::$default_rules[ $event_type ] ?? array() );
		}

		return self::$default_rules[ $event_type ] ?? null;
	}

	/**
	 * Checks whether the monthly LLM budget exceeds the gate threshold.
	 *
	 * @since 1.1.0
	 *
	 * @param float $gate Budget consumption fraction (0.0-1.0) above which events are skipped.
	 * @return bool True if budget is exceeded.
	 */
	private function is_budget_exceeded( float $gate ): bool {
		if ( $gate >= 1.0 ) {
			return false;
		}

		$monthly_budget = (float) $this->settings->get( 'llm.monthly_budget', 50.0 );

		if ( 0.0 >= $monthly_budget ) {
			return false;
		}

		$current_spend = LLM_Cost_Calculator::get_monthly_spend();

		return ( $current_spend / $monthly_budget ) > $gate;
	}

	/**
	 * Dispatches an immediate agent run and records the cooldown.
	 *
	 * @since 1.1.0
	 *
	 * @param string $agent_type Target agent type.
	 * @param Event  $event      The triggering event.
	 * @param int    $post_id    Affected post ID (0 for site-wide).
	 * @param int    $cooldown   Cooldown seconds to record.
	 * @return void
	 */
	private function dispatch_immediate( string $agent_type, Event $event, int $post_id, int $cooldown ): void {
		$args = array(
			'reason' => sprintf(
				'Reactive: %s from %s',
				$event->get_type(),
				$event->get_source_agent()
			),
		);

		if ( 0 < $post_id ) {
			$args['post_ids'] = array( $post_id );
		}

		Agent_Scheduler::schedule_immediate( $agent_type, $args );
		Cooldown_Manager::record( $agent_type, $post_id, $cooldown );
	}

	/**
	 * Returns the default routing rules for reference and admin display.
	 *
	 * @since 1.1.0
	 *
	 * @return array<string, array{target_agent: string, cooldown: int, priority: string, batch_window: int, budget_gate: float, enabled: bool}>
	 */
	public static function get_default_rules(): array {
		return self::$default_rules;
	}
}
