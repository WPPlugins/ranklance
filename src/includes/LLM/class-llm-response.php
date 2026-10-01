<?php
/**
 * Structured LLM completion response.
 *
 * Wraps the API response with content, token usage, model ID,
 * and computed cost. Immutable after construction.
 *
 * @package Ranklance\LLM
 * @since   1.1.0
 */

declare( strict_types=1 );
namespace Ranklance\LLM;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class LLM_Response
 *
 * @since 1.1.0
 */
class LLM_Response {

	/**
	 * The generated text content.
	 *
	 * @since 1.1.0
	 * @var string
	 */
	private string $content;

	/**
	 * Number of input tokens consumed.
	 *
	 * @since 1.1.0
	 * @var int
	 */
	private int $input_tokens;

	/**
	 * Number of output tokens generated.
	 *
	 * @since 1.1.0
	 * @var int
	 */
	private int $output_tokens;

	/**
	 * Model identifier that processed this request.
	 *
	 * @since 1.1.0
	 * @var string
	 */
	private string $model_id;

	/**
	 * Computed cost in USD for this request.
	 *
	 * @since 1.1.0
	 * @var float
	 */
	private float $cost_usd;

	/**
	 * Constructs an LLM response.
	 *
	 * @since 1.1.0
	 *
	 * @param string $content       Generated text.
	 * @param int    $input_tokens  Input tokens consumed.
	 * @param int    $output_tokens Output tokens generated.
	 * @param string $model_id      Model identifier.
	 * @param float  $cost_usd      Computed USD cost.
	 */
	public function __construct(
		string $content,
		int $input_tokens,
		int $output_tokens,
		string $model_id,
		float $cost_usd
	) {
		$this->content       = $content;
		$this->input_tokens  = $input_tokens;
		$this->output_tokens = $output_tokens;
		$this->model_id      = $model_id;
		$this->cost_usd      = $cost_usd;
	}

	/**
	 * Returns the generated text.
	 *
	 * @since 1.1.0
	 *
	 * @return string
	 */
	public function get_content(): string {
		return $this->content;
	}

	/**
	 * Parses the response content as JSON.
	 *
	 * Many agent prompts request JSON output. Returns null if parsing fails.
	 *
	 * @since 1.1.0
	 *
	 * @return array<string, mixed>|null Decoded JSON or null.
	 */
	public function get_json(): ?array {
		$decoded = json_decode( $this->content, true );
		return is_array( $decoded ) ? $decoded : null;
	}

	/**
	 * Returns input tokens consumed.
	 *
	 * @since 1.1.0
	 *
	 * @return int
	 */
	public function get_input_tokens(): int {
		return $this->input_tokens;
	}

	/**
	 * Returns output tokens generated.
	 *
	 * @since 1.1.0
	 *
	 * @return int
	 */
	public function get_output_tokens(): int {
		return $this->output_tokens;
	}

	/**
	 * Returns the model identifier.
	 *
	 * @since 1.1.0
	 *
	 * @return string
	 */
	public function get_model_id(): string {
		return $this->model_id;
	}

	/**
	 * Returns the computed USD cost.
	 *
	 * @since 1.1.0
	 *
	 * @return float
	 */
	public function get_cost_usd(): float {
		return $this->cost_usd;
	}
}
