<?php
/**
 * Structured result returned by an agent after execution.
 *
 * Collects proposed approval queue actions, LLM token metrics,
 * and any errors encountered during the run.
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
 * Class Agent_Result
 *
 * @since 1.1.0
 */
class Agent_Result {

	/**
	 * Proposed actions for the approval queue.
	 *
	 * Each item is an associative array matching ranklance_action_queue columns:
	 * action_type, target_type, target_id, payload, human_summary, priority.
	 *
	 * @since 1.1.0
	 * @var array<int, array<string, mixed>>
	 */
	private array $proposals = array();

	/**
	 * Total input tokens consumed during this run.
	 *
	 * @since 1.1.0
	 * @var int
	 */
	private int $input_tokens = 0;

	/**
	 * Total output tokens consumed during this run.
	 *
	 * @since 1.1.0
	 * @var int
	 */
	private int $output_tokens = 0;

	/**
	 * LLM model identifier used, if any.
	 *
	 * @since 1.1.0
	 * @var string|null
	 */
	private ?string $model_id = null;

	/**
	 * Error messages collected during the run.
	 *
	 * @since 1.1.0
	 * @var string[]
	 */
	private array $errors = array();

	/**
	 * Changes applied directly without approval queue involvement.
	 *
	 * @since 2.0.0
	 * @var array<int, array<string, mixed>>
	 */
	private array $auto_applied = array();

	/**
	 * Adds a proposed action to the result set.
	 *
	 * @since 1.1.0
	 *
	 * @param array<string, mixed> $proposal Approval queue item data.
	 * @return self
	 */
	public function add_proposal( array $proposal ): self {
		$this->proposals[] = $proposal;
		return $this;
	}

	/**
	 * Returns all collected proposals.
	 *
	 * @since 1.1.0
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function get_proposals(): array {
		return $this->proposals;
	}

	/**
	 * Enriches a specific proposal's payload with an additional key-value pair.
	 *
	 * Used by post-collection validators (e.g. Rich Results) to annotate proposals
	 * with validation errors before they are inserted into the approval queue.
	 *
	 * @since 1.2.0
	 *
	 * @param int    $index Proposal index (from get_proposals()).
	 * @param string $key   Payload key to set.
	 * @param mixed  $value Value to store.
	 * @return self
	 */
	public function set_proposal_payload_field( int $index, string $key, mixed $value ): self {
		if ( isset( $this->proposals[ $index ] ) ) {
			$this->proposals[ $index ]['payload'][ $key ] = $value;
		}
		return $this;
	}

	/**
	 * Accumulates token usage from an LLM response.
	 *
	 * @since 1.1.0
	 *
	 * @param int         $input_tokens  Input tokens from this call.
	 * @param int         $output_tokens Output tokens from this call.
	 * @param string|null $model_id      Model identifier.
	 * @return self
	 */
	public function add_token_usage( int $input_tokens, int $output_tokens, ?string $model_id = null ): self {
		$this->input_tokens  += $input_tokens;
		$this->output_tokens += $output_tokens;

		if ( null !== $model_id ) {
			$this->model_id = $model_id;
		}

		return $this;
	}

	/**
	 * Returns total input tokens consumed.
	 *
	 * @since 1.1.0
	 *
	 * @return int
	 */
	public function get_input_tokens(): int {
		return $this->input_tokens;
	}

	/**
	 * Returns total output tokens consumed.
	 *
	 * @since 1.1.0
	 *
	 * @return int
	 */
	public function get_output_tokens(): int {
		return $this->output_tokens;
	}

	/**
	 * Returns the LLM model identifier, if set.
	 *
	 * @since 1.1.0
	 *
	 * @return string|null
	 */
	public function get_model_id(): ?string {
		return $this->model_id;
	}

	/**
	 * Records an error encountered during execution.
	 *
	 * @since 1.1.0
	 *
	 * @param string $message Error description.
	 * @return self
	 */
	public function add_error( string $message ): self {
		$this->errors[] = $message;
		return $this;
	}

	/**
	 * Returns all collected errors.
	 *
	 * @since 1.1.0
	 *
	 * @return string[]
	 */
	public function get_errors(): array {
		return $this->errors;
	}

	/**
	 * Whether the run completed without errors.
	 *
	 * @since 1.1.0
	 *
	 * @return bool
	 */
	public function is_success(): bool {
		return empty( $this->errors );
	}

	/**
	 * Returns the count of proposals.
	 *
	 * @since 1.1.0
	 *
	 * @return int
	 */
	public function get_proposal_count(): int {
		return count( $this->proposals );
	}

	/**
	 * Records a change that was applied directly without going to the approval queue.
	 *
	 * Used by agents that auto-apply safe, lossless changes (e.g. empty alt-text
	 * fill, meta description trim). Stored for audit trail visibility in the run log.
	 *
	 * @since 2.0.0
	 *
	 * @param array<string, mixed> $entry Descriptive data about what was applied.
	 * @return self
	 */
	public function add_auto_applied( array $entry ): self {
		$this->auto_applied[] = $entry;
		return $this;
	}

	/**
	 * Returns all auto-applied changes recorded during this run.
	 *
	 * @since 2.0.0
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function get_auto_applied(): array {
		return $this->auto_applied;
	}
}
