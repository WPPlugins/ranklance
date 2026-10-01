<?php
/**
 * Structured LLM completion request.
 *
 * Encapsulates all parameters for an LLM API call: system prompt,
 * user messages, token limits, and temperature. Provider implementations
 * translate this into their specific API format.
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
 * Class LLM_Request
 *
 * @since 1.1.0
 */
class LLM_Request {

	/**
	 * System prompt that sets the LLM's role and constraints.
	 *
	 * @since 1.1.0
	 * @var string
	 */
	private string $system_prompt;

	/**
	 * Conversation messages in chronological order.
	 *
	 * Each message: ['role' => 'user'|'assistant', 'content' => '...']
	 *
	 * @since 1.1.0
	 * @var array<int, array{role: string, content: string}>
	 */
	private array $messages;

	/**
	 * Maximum output tokens the LLM may generate.
	 *
	 * @since 1.1.0
	 * @var int
	 */
	private int $max_tokens;

	/**
	 * Sampling temperature (0.0 = deterministic, 1.0 = creative).
	 *
	 * @since 1.1.0
	 * @var float
	 */
	private float $temperature;

	/**
	 * Constructs an LLM request.
	 *
	 * @since 1.1.0
	 *
	 * @param string                                           $system_prompt System instruction.
	 * @param array<int, array{role: string, content: string}> $messages      Conversation messages.
	 * @param int                                              $max_tokens    Max output tokens.
	 * @param float                                            $temperature   Sampling temperature.
	 */
	public function __construct(
		string $system_prompt,
		array $messages,
		int $max_tokens = 2048,
		float $temperature = 0.3
	) {
		$this->system_prompt = $system_prompt;
		$this->messages      = $messages;
		$this->max_tokens    = $max_tokens;
		$this->temperature   = $temperature;
	}

	/**
	 * Returns the system prompt.
	 *
	 * @since 1.1.0
	 *
	 * @return string
	 */
	public function get_system_prompt(): string {
		return $this->system_prompt;
	}

	/**
	 * Returns the conversation messages.
	 *
	 * @since 1.1.0
	 *
	 * @return array<int, array{role: string, content: string}>
	 */
	public function get_messages(): array {
		return $this->messages;
	}

	/**
	 * Returns the max output token limit.
	 *
	 * @since 1.1.0
	 *
	 * @return int
	 */
	public function get_max_tokens(): int {
		return $this->max_tokens;
	}

	/**
	 * Returns the sampling temperature.
	 *
	 * @since 1.1.0
	 *
	 * @return float
	 */
	public function get_temperature(): float {
		return $this->temperature;
	}

	/**
	 * Estimates input token count based on character length heuristic.
	 *
	 * Rough estimate: 1 token ≈ 4 characters for English text.
	 * Used for pre-flight budget checks before making the API call.
	 *
	 * @since 1.1.0
	 *
	 * @return int Estimated input tokens.
	 */
	public function estimate_input_tokens(): int {
		$chars = mb_strlen( $this->system_prompt );

		foreach ( $this->messages as $message ) {
			$chars += mb_strlen( $message['content'] ?? '' );
		}

		return (int) ceil( $chars / 4 );
	}
}
