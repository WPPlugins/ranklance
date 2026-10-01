<?php
/**
 * Manages Action Scheduler integration for agent cron jobs.
 *
 * Registers recurring schedules for agents that have cron configurations,
 * and provides methods to trigger immediate one-off agent runs.
 *
 * @package Ranklance\Agents
 * @since   1.1.0
 */

declare( strict_types=1 );
namespace Ranklance\Agents;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Ranklance\Settings;
use Ranklance\Shared\Concurrent_Queue_Manager;

/**
 * Class Agent_Scheduler
 *
 * @since 1.1.0
 */
class Agent_Scheduler {

	/**
	 * Action Scheduler hook prefix for agent cron jobs.
	 *
	 * @since 1.1.0
	 */
	const HOOK_PREFIX = 'ranklance_agent_cron_';

	/**
	 * Action Scheduler group for all agent jobs.
	 *
	 * @since 1.1.0
	 */
	const GROUP = 'ranklance-agents';

	/**
	 * Plugin settings instance.
	 *
	 * @since 1.1.0
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Constructs the scheduler.
	 *
	 * @since 1.1.0
	 *
	 * @param Settings $settings Plugin settings.
	 */
	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Registers Action Scheduler hooks for all scheduled agents.
	 *
	 * Should be called on plugin init. Registers the callback for each
	 * agent's cron hook and ensures the schedule exists.
	 *
	 * @since 1.1.0
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_action( 'init', array( $this, 'ensure_schedules' ), 20 );

		foreach ( Agent_Registry::get_scheduled() as $type => $agent ) {
			$hook = self::HOOK_PREFIX . $type;
			add_action( $hook, $this->make_callback( $agent ) );
		}

		// Hook for immediate/reactive runs.
		add_action( 'ranklance_agent_run_immediate', array( $this, 'handle_immediate_run' ), 10, 2 );

		// "Run Now" button on Settings → Agents.
		add_action( 'wp_ajax_ranklance_run_agent', array( $this, 'handle_ajax_run' ) );
	}

	/**
	 * AJAX handler for the "Run Now" button on the Agents settings tab.
	 *
	 * Validates the agent is registered for the current tier, then schedules
	 * an immediate one-off run via Action Scheduler. Returns a JSON result.
	 *
	 * @since 1.5.0
	 *
	 * @return void Sends JSON response and dies.
	 */
	public function handle_ajax_run(): void {
		check_ajax_referer( 'ranklance_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'ranklance' ) ), 403 );
		}

		$agent_type = isset( $_POST['agent'] ) ? sanitize_key( wp_unslash( $_POST['agent'] ) ) : '';

		if ( '' === $agent_type || null === Agent_Registry::get( $agent_type ) ) {
			wp_send_json_error(
				array( 'message' => __( 'That agent is not available.', 'ranklance' ) ),
				400
			);
		}

		// Respect the per-agent enabled toggle — "Run Now" must not execute a
		// disabled agent (matches the gating in ensure_schedules()).
		if ( ! (bool) $this->settings->get( 'agents.' . $agent_type . '.enabled', true ) ) {
			wp_send_json_error(
				array( 'message' => __( 'This agent is disabled. Enable it in Settings → Agents first.', 'ranklance' ) ),
				400
			);
		}

		// Consent gate: agents that send page content to Anthropic require the
		// owner's opt-in. The rule-based auditor needs no LLM and is exempt.
		// (Claude_Provider::complete() enforces the same gate as a backstop.)
		if ( 'technical_seo_auditor' !== $agent_type && ! Settings::anthropic_consent_granted() ) {
			wp_send_json_error(
				array( 'message' => __( 'Enable Anthropic data-sharing consent in Settings → Integrations before running AI agents.', 'ranklance' ) ),
				403
			);
		}

		// Optional single-post targeting — sent by the Gutenberg sidebar
		// "Fix this" button so the agent scans only the open post (2.U.1).
		$args        = array();
		$raw_post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified above via check_ajax_referer().
		if ( $raw_post_id > 0 ) {
			$args['post_ids'] = array( $raw_post_id );
		}

		$scheduled = self::schedule_immediate( $agent_type, $args );

		if ( false === $scheduled ) {
			wp_send_json_error(
				array( 'message' => __( 'Could not schedule the run — background processing is unavailable.', 'ranklance' ) )
			);
		}

		wp_send_json_success(
			array( 'message' => __( 'Agent run scheduled. Proposals will appear in the Approval Queue shortly.', 'ranklance' ) )
		);
	}

	/**
	 * Ensures Action Scheduler has the correct recurring schedules.
	 *
	 * Checks each scheduled agent and creates the cron action if missing.
	 * Uses as_next_scheduled_action to avoid duplicates.
	 *
	 * @since 1.1.0
	 *
	 * @return void
	 */
	public function ensure_schedules(): void {
		if ( ! function_exists( 'as_next_scheduled_action' ) ) {
			return;
		}

		foreach ( Agent_Registry::get_scheduled() as $type => $agent ) {
			$hook    = self::HOOK_PREFIX . $type;
			$enabled = (bool) $this->settings->get( 'agents.' . $type . '.enabled', true );

			// When an agent is disabled, unschedule any existing Action Scheduler job.
			if ( ! $enabled ) {
				if ( function_exists( 'as_unschedule_all_actions' ) ) {
					as_unschedule_all_actions( $hook, array(), self::GROUP );
				}
				continue;
			}

			$schedule = $agent->get_schedule();

			if ( null === $schedule ) {
				continue;
			}

			// Honour per-agent schedule override saved in settings (daily/weekly/monthly).
			$custom_recurrence = $this->settings->get( 'agents.' . $type . '.schedule', '' );
			if ( in_array( $custom_recurrence, array( 'daily', 'weekly', 'monthly' ), true ) ) {
				$schedule['recurrence'] = $custom_recurrence;
			}

			// Skip if already scheduled — avoids duplicate registrations on every init.
			if ( false !== as_next_scheduled_action( $hook, array(), self::GROUP ) ) {
				continue;
			}

			$timestamp = $this->compute_next_run_timestamp( $schedule );

			as_schedule_recurring_action(
				$timestamp,
				$this->recurrence_to_seconds( $schedule['recurrence'] ),
				$hook,
				array(),
				self::GROUP,
				true
			);
		}
	}

	/**
	 * Schedules an immediate one-off agent run via Action Scheduler.
	 *
	 * Used by the Event Bus for reactive agent triggers and by the
	 * admin dashboard for manual runs.
	 *
	 * @since 1.1.0
	 *
	 * @param string               $agent_type Agent type identifier.
	 * @param array<string, mixed> $args       Additional context (post_ids, reason, etc.).
	 * @return int|false The Action Scheduler action ID, or false on failure.
	 */
	public static function schedule_immediate( string $agent_type, array $args = array() ): int|false {
		if ( ! function_exists( 'as_enqueue_async_action' ) ) {
			return false;
		}

		return as_enqueue_async_action(
			'ranklance_agent_run_immediate',
			array( $agent_type, $args ),
			Concurrent_Queue_Manager::next_group()
		);
	}

	/**
	 * Handles an immediate agent run callback from Action Scheduler.
	 *
	 * @since 1.1.0
	 *
	 * @param string               $agent_type Agent type identifier.
	 * @param array<string, mixed> $args       Additional context data.
	 * @return void
	 */
	public function handle_immediate_run( string $agent_type, array $args = array() ): void {
		$agent = Agent_Registry::get( $agent_type );

		if ( null === $agent ) {
			return;
		}

		$context = new Agent_Context(
			'manual',
			null,
			isset( $args['post_ids'] ) ? (array) $args['post_ids'] : array(),
			$this->settings,
			$args
		);

		$runner = new Agent_Runner( $agent );
		$runner->execute( $context );
	}

	/**
	 * Creates a closure callback for a scheduled agent run.
	 *
	 * @since 1.1.0
	 *
	 * @param Agent $agent The agent to run.
	 * @return \Closure
	 */
	private function make_callback( Agent $agent ): \Closure {
		$settings = $this->settings;

		return static function () use ( $agent, $settings ): void {
			$context = new Agent_Context(
				'scheduled',
				null,
				array(),
				$settings
			);

			$runner = new Agent_Runner( $agent );
			$runner->execute( $context );
		};
	}

	/**
	 * Computes the next timestamp for a scheduled agent based on its config.
	 *
	 * @since 1.1.0
	 *
	 * @param array{recurrence: string, day: string, time: string} $schedule Schedule config.
	 * @return int Unix timestamp.
	 */
	private function compute_next_run_timestamp( array $schedule ): int {
		$day  = $schedule['day'] ?? 'monday';
		$time = $schedule['time'] ?? '03:00';

		$next = strtotime( "next {$day} {$time}" );

		// If the computed time is in the past (e.g., today is that day but time passed), add a week.
		if ( false === $next || $next < time() ) {
			$next = strtotime( "+1 week {$day} {$time}" );
		}

		return (int) $next;
	}

	/**
	 * Converts a recurrence string to seconds.
	 *
	 * @since 1.1.0
	 *
	 * @param string $recurrence One of 'daily', 'weekly', 'monthly'.
	 * @return int Interval in seconds.
	 */
	private function recurrence_to_seconds( string $recurrence ): int {
		return match ( $recurrence ) {
			'daily'   => DAY_IN_SECONDS,
			'weekly'  => WEEK_IN_SECONDS,
			'monthly' => 30 * DAY_IN_SECONDS,
			default   => WEEK_IN_SECONDS,
		};
	}
}
