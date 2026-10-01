<?php
/**
 * Orchestrates a single agent run from start to finish.
 *
 * Creates the agent_runs audit row, enforces token budgets and timeouts,
 * collects proposals, bulk-inserts them into the approval queue, and
 * emits lifecycle events via the Event Bus.
 *
 * @package Ranklance\Agents
 * @since   1.1.0
 */

declare( strict_types=1 );
namespace Ranklance\Agents;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Ranklance\Events\Event;
use Ranklance\Events\Event_Bus;
use Ranklance\LLM\LLM_Cost_Calculator;

/**
 * Class Agent_Runner
 *
 * @since 1.1.0
 */
class Agent_Runner {

	/**
	 * The agent to execute.
	 *
	 * @since 1.1.0
	 * @var Agent
	 */
	private Agent $agent;

	/**
	 * Constructs a runner for the given agent.
	 *
	 * @since 1.1.0
	 *
	 * @param Agent $agent The agent instance to run.
	 */
	public function __construct( Agent $agent ) {
		$this->agent = $agent;
	}

	/**
	 * Executes the agent with the given context and persists results.
	 *
	 * Flow:
	 * 1. Insert ranklance_agent_runs row (status: running)
	 * 2. Check input_hash for deduplication
	 * 3. Run the agent within timeout
	 * 4. Bulk-insert proposals into ranklance_action_queue
	 * 5. Update ranklance_agent_runs with final metrics
	 * 6. Emit agent_run_completed or agent_run_failed event
	 *
	 * @since 1.1.0
	 *
	 * @param Agent_Context $context Execution context.
	 * @return Agent_Result The agent's result, including any errors.
	 */
	public function execute( Agent_Context $context ): Agent_Result {
		global $wpdb;

		$table_runs = esc_sql( $wpdb->prefix . 'ranklance_agent_runs' );
		$start_time = microtime( true );
		$input_hash = $context->compute_input_hash();

		// Step 1: Create audit row.
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Direct query required for custom plugin table access.
			$table_runs,
			array(
				'agent_type'   => $this->agent->get_type(),
				'trigger_type' => $context->get_trigger_type(),
				'triggered_by' => $context->get_triggered_by(),
				'started_at'   => current_time( 'mysql', true ),
				'status'       => 'running',
				'input_hash'   => $input_hash,
			),
			array( '%s', '%s', '%d', '%s', '%s', '%s' )
		);

		$run_id = (int) $wpdb->insert_id;

		// Step 2: Check for duplicate run on unchanged content.
		if ( $this->is_duplicate_run( $input_hash, $run_id ) ) {
			$this->update_run_status( $run_id, 'completed', $start_time, 0, 0, null, 'Skipped: identical input_hash from recent run.' );
			$result = new Agent_Result();
			$result->add_error( 'Skipped: duplicate input hash.' );
			return $result;
		}

		// Step 3: Execute the agent within timeout.
		$result = new Agent_Result();

		try {
			// phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- set_time_limit is necessary for long-running agent tasks; no WP alternative exists.
			set_time_limit( $this->agent->get_timeout_seconds() + 10 );
			$result = $this->agent->run( $context );
		} catch ( \Throwable $e ) {
			$result->add_error( $e->getMessage() );
		}

		// Step 4: Persist findings for read-only display.
		//
		// The free build is diagnosis-only: the agent generates proposals but
		// applying changes to the live site (the approval queue and its executor)
		// is a Ranklance Pro capability that does not ship here. Instead of
		// queuing the proposals we store them so the Audit page can surface them
		// read-only. Only overwrite on a successful run so a transient failure
		// doesn't wipe the last good results.
		if ( $result->is_success() ) {
			$this->store_findings( $this->agent->get_type(), $result );
		}

		// Step 5: Compute cost and update run record.
		$cost = LLM_Cost_Calculator::compute(
			$result->get_input_tokens(),
			$result->get_output_tokens(),
			$result->get_model_id()
		);

		$status = $result->is_success() ? 'completed' : 'failed';
		$error  = $result->is_success() ? null : implode( '; ', $result->get_errors() );

		$this->update_run_status(
			$run_id,
			$status,
			$start_time,
			$result->get_input_tokens(),
			$result->get_output_tokens(),
			$result->get_model_id(),
			$error,
			$result->get_proposal_count(),
			$cost
		);

		// Step 6: Emit lifecycle event.
		$event_type = $result->is_success() ? 'agent_run_completed' : 'agent_run_failed';

		$event = new Event(
			$event_type,
			$this->agent->get_type(),
			array(
				'run_id'          => $run_id,
				'proposals_count' => $result->get_proposal_count(),
				'input_tokens'    => $result->get_input_tokens(),
				'output_tokens'   => $result->get_output_tokens(),
				'errors'          => $result->get_errors(),
			)
		);
		Event_Bus::emit( $event );

		return $result;
	}

	/**
	 * Persists an agent run's proposals as read-only findings.
	 *
	 * The free build has no approval queue, so proposals are stored in a
	 * per-agent-type option and surfaced read-only on the Audit page rather
	 * than queued for execution. Overwrites the previous run's findings so the
	 * display always reflects the latest run (an empty list means "no issues").
	 *
	 * @since 2.1.0
	 *
	 * @param string       $agent_type Agent type slug; used as the option-key suffix.
	 * @param Agent_Result $result     Completed run result whose proposals are stored.
	 * @return void
	 */
	private function store_findings( string $agent_type, Agent_Result $result ): void {
		$findings = array();

		foreach ( $result->get_proposals() as $proposal ) {
			$findings[] = array(
				'action_type'   => (string) ( $proposal['action_type'] ?? '' ),
				'human_summary' => (string) ( $proposal['human_summary'] ?? '' ),
				'priority'      => (string) ( $proposal['priority'] ?? 'medium' ),
			);
		}

		update_option(
			'ranklance_agent_findings_' . sanitize_key( $agent_type ),
			array(
				'run_at'   => current_time( 'mysql', true ),
				'findings' => $findings,
			),
			false
		);
	}

	/**
	 * Checks if an identical run completed recently (within 1 hour).
	 *
	 * @since 1.1.0
	 *
	 * @param string $input_hash SHA-256 of the input.
	 * @param int    $current_id Current run ID to exclude.
	 * @return bool True if a recent run with the same hash exists.
	 */
	private function is_duplicate_run( string $input_hash, int $current_id ): bool {
		global $wpdb;

		$table        = esc_sql( $wpdb->prefix . 'ranklance_agent_runs' );
		$one_hour_ago = gmdate( 'Y-m-d H:i:s', time() - HOUR_IN_SECONDS );

		$sql = $wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table is a hardcoded prefix, not user input.
			"SELECT COUNT(*) FROM {$table} WHERE agent_type = %s AND input_hash = %s AND status = 'completed' AND started_at > %s AND id != %d",
			$this->agent->get_type(),
			$input_hash,
			$one_hour_ago,
			$current_id
		);

		// harness-ignore: wp-sql-prepare
		$count = (int) $wpdb->get_var( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Prepared above.

		return $count > 0;
	}

	/**
	 * Updates the agent run record with final status and metrics.
	 *
	 * @since 1.1.0
	 *
	 * @param int         $run_id        Run row ID.
	 * @param string      $status        Final status.
	 * @param float       $start_time    Microtime when run started.
	 * @param int         $input_tokens  Total input tokens.
	 * @param int         $output_tokens Total output tokens.
	 * @param string|null $model_id      LLM model used.
	 * @param string|null $error         Error message if failed.
	 * @param int         $proposals     Number of proposals generated.
	 * @param float       $cost          Computed USD cost.
	 * @return void
	 */
	private function update_run_status(
		int $run_id,
		string $status,
		float $start_time,
		int $input_tokens = 0,
		int $output_tokens = 0,
		?string $model_id = null,
		?string $error = null,
		int $proposals = 0,
		float $cost = 0.0
	): void {
		global $wpdb;

		$table       = esc_sql( $wpdb->prefix . 'ranklance_agent_runs' );
		$duration_ms = (int) ( ( microtime( true ) - $start_time ) * 1000 );

		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Direct query required for custom plugin table access.
			$table,
			array(
				'completed_at'     => current_time( 'mysql', true ),
				'status'           => $status,
				'input_tokens'     => $input_tokens,
				'output_tokens'    => $output_tokens,
				'api_cost_usd'     => $cost,
				'actions_proposed' => $proposals,
				'error_message'    => $error,
				'duration_ms'      => $duration_ms,
				'model_id'         => $model_id,
			),
			array( 'id' => $run_id ),
			array( '%s', '%s', '%d', '%d', '%f', '%d', '%s', '%d', '%s' ),
			array( '%d' )
		);
	}
}
