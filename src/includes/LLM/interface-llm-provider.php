<?php
/**
 * Contract for LLM provider implementations.
 *
 * Abstracts the LLM API so the plugin can swap providers (Claude, OpenAI, etc.)
 * without changing agent code. All agents interact with this interface only.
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
 * Interface LLM_Provider
 *
 * @since 1.1.0
 */
interface LLM_Provider {

	/**
	 * Sends a completion request to the LLM and returns a structured response.
	 *
	 * @since 1.1.0
	 *
	 * @param LLM_Request $request The structured request containing messages and parameters.
	 * @return LLM_Response The structured response with content, tokens, and cost.
	 *
	 * @throws \RuntimeException If the API call fails after retries.
	 */
	public function complete( LLM_Request $request ): LLM_Response;

	/**
	 * Returns the model identifier string for this provider.
	 *
	 * @since 1.1.0
	 *
	 * @return string Model ID, e.g. 'claude-sonnet-4-20250514'.
	 */
	public function get_model_id(): string;

	/**
	 * Returns the cost per 1,000 input tokens in USD.
	 *
	 * @since 1.1.0
	 *
	 * @return float
	 */
	public function get_input_cost_per_1k(): float;

	/**
	 * Returns the cost per 1,000 output tokens in USD.
	 *
	 * @since 1.1.0
	 *
	 * @return float
	 */
	public function get_output_cost_per_1k(): float;
}
