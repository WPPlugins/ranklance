<?php
/**
 * Estimates LLM token counts without making an API call.
 *
 * Uses character-based heuristics calibrated against Claude's tokenizer.
 * Accurate within ~15% for English text, sufficient for pre-flight
 * budget checks before committing to an API call.
 *
 * @package Ranklance\Shared
 * @since   1.1.0
 */

declare( strict_types=1 );
namespace Ranklance\Shared;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Token_Estimator
 *
 * @since 1.1.0
 */
class Token_Estimator {

	/**
	 * Average characters per token for English text.
	 *
	 * Claude's tokenizer averages ~3.5-4 chars/token for natural language.
	 * Using 3.8 for a conservative (slightly over-counting) estimate.
	 *
	 * @since 1.1.0
	 */
	const CHARS_PER_TOKEN = 3.8;

	/**
	 * Overhead tokens for message framing (role tags, separators).
	 *
	 * @since 1.1.0
	 */
	const MESSAGE_OVERHEAD = 4;

	/**
	 * Estimates the token count for a plain text string.
	 *
	 * @since 1.1.0
	 *
	 * @param string $text The text to estimate.
	 * @return int Estimated token count.
	 */
	public static function estimate( string $text ): int {
		if ( '' === $text ) {
			return 0;
		}

		return (int) ceil( mb_strlen( $text ) / self::CHARS_PER_TOKEN );
	}

	/**
	 * Estimates total tokens for an LLM request (system + messages).
	 *
	 * @since 1.1.0
	 *
	 * @param string                                           $system_prompt System prompt text.
	 * @param array<int, array{role: string, content: string}> $messages      Conversation messages.
	 * @return int Total estimated input tokens.
	 */
	public static function estimate_request( string $system_prompt, array $messages ): int {
		$tokens = self::estimate( $system_prompt ) + self::MESSAGE_OVERHEAD;

		foreach ( $messages as $message ) {
			$tokens += self::estimate( $message['content'] ?? '' ) + self::MESSAGE_OVERHEAD;
		}

		return $tokens;
	}

	/**
	 * Checks if a request would exceed a token budget.
	 *
	 * Adds the estimated input tokens to the max_output_tokens to get
	 * the worst-case total, then compares against the budget.
	 *
	 * @since 1.1.0
	 *
	 * @param string $system_prompt    System prompt.
	 * @param array  $messages         Conversation messages.
	 * @param int    $max_output_tokens Maximum output tokens requested.
	 * @param int    $budget           Token budget to check against.
	 * @return bool True if the request would exceed the budget.
	 */
	public static function exceeds_budget(
		string $system_prompt,
		array $messages,
		int $max_output_tokens,
		int $budget
	): bool {
		$estimated_input = self::estimate_request( $system_prompt, $messages );
		return ( $estimated_input + $max_output_tokens ) > $budget;
	}
}
