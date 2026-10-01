<?php
/**
 * Claude API provider implementation.
 *
 * Sends completion requests to the Anthropic Messages API and returns
 * structured responses. Handles authentication, retries, and error mapping.
 *
 * @package Ranklance\LLM
 * @since   1.1.0
 */

declare( strict_types=1 );
namespace Ranklance\LLM;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Ranklance\Integrations\Encryption;

/**
 * Class Claude_Provider
 *
 * @since 1.1.0
 */
class Claude_Provider implements LLM_Provider {

	/**
	 * Anthropic Messages API endpoint.
	 *
	 * @since 1.1.0
	 */
	const API_URL = 'https://api.anthropic.com/v1/messages';

	/**
	 * API version header value.
	 *
	 * @since 1.1.0
	 */
	const API_VERSION = '2023-06-01';

	/**
	 * Default model identifier.
	 *
	 * @since 1.1.0
	 */
	const DEFAULT_MODEL = 'claude-sonnet-4-20250514';

	/**
	 * Pricing per 1K tokens (USD) keyed by model prefix.
	 *
	 * @since 1.1.0
	 * @var array<string, array{input: float, output: float}>
	 */
	const PRICING = array(
		'claude-opus'   => array(
			'input'  => 0.015,
			'output' => 0.075,
		),
		'claude-sonnet' => array(
			'input'  => 0.003,
			'output' => 0.015,
		),
		'claude-haiku'  => array(
			'input'  => 0.00025,
			'output' => 0.00125,
		),
	);

	/**
	 * Model identifier to use for requests.
	 *
	 * @since 1.1.0
	 * @var string
	 */
	private string $model_id;

	/**
	 * Encrypted API key retrieved from integrations table.
	 *
	 * @since 1.1.0
	 * @var string
	 */
	private string $api_key;

	/**
	 * Constructs the Claude provider.
	 *
	 * @since 1.1.0
	 *
	 * @param string $api_key  Decrypted API key.
	 * @param string $model_id Model identifier. Defaults to Sonnet.
	 */
	public function __construct( string $api_key, string $model_id = self::DEFAULT_MODEL ) {
		$this->api_key  = $api_key;
		$this->model_id = $model_id;
	}

	/**
	 * Builds a provider from plugin settings, reading and decrypting the key.
	 *
	 * Agents should use this rather than hand-rolling the settings read, which
	 * has been an error-prone source of bugs (wrong key path, missing
	 * decryption, passing the Settings object as the key). Returns a provider
	 * with an empty key when none is configured — callers handle the resulting
	 * RuntimeException from complete().
	 *
	 * @since 1.5.0
	 *
	 * @param \Ranklance\Settings $settings Plugin settings instance.
	 * @return self
	 */
	public static function from_settings( \Ranklance\Settings $settings ): self {
		$encrypted = $settings->get( 'integrations.claude_api_key', '' );
		$key       = '';

		if ( ! empty( $encrypted ) ) {
			$decrypted = Encryption::decrypt( $encrypted );
			$key       = ( false !== $decrypted ) ? $decrypted : '';
		}

		return new self( $key );
	}

	/**
	 * Sends a completion request to the Claude Messages API.
	 *
	 * Retries once on transient HTTP errors (429, 500, 502, 503).
	 *
	 * @since 1.1.0
	 *
	 * @param LLM_Request $request The structured request.
	 * @return LLM_Response The structured response.
	 *
	 * @throws \RuntimeException If the API returns a non-recoverable error.
	 */
	public function complete( LLM_Request $request ): LLM_Response {
		// Consent gate: never transmit content to Anthropic without the site
		// owner's explicit opt-in (Settings → Integrations). This is the single
		// chokepoint for all LLM calls, so rule-based features keep working
		// while AI features stay blocked until consent is granted.
		if ( ! \Ranklance\Settings::anthropic_consent_granted() ) {
			throw new \RuntimeException(
				esc_html__( 'Anthropic data-sharing consent is required before sending content to the Claude API. Enable it in Settings → Integrations.', 'ranklance' )
			);
		}

		$body = array(
			'model'      => $this->model_id,
			'max_tokens' => $request->get_max_tokens(),
			'system'     => $request->get_system_prompt(),
			'messages'   => $request->get_messages(),
		);

		if ( $request->get_temperature() > 0.0 ) {
			$body['temperature'] = $request->get_temperature();
		}

		$response = $this->send_request( $body );

		// Retry once on transient errors.
		if ( is_wp_error( $response ) || $this->is_retryable( $response ) ) {
			sleep( 2 );
			$response = $this->send_request( $body );
		}

		if ( is_wp_error( $response ) ) {
			throw new \RuntimeException(
				'Claude API request failed: ' . esc_html( $response->get_error_message() )
			);
		}

		$status = wp_remote_retrieve_response_code( $response );
		$data   = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( $status < 200 || $status >= 300 ) {
			$error_msg = $data['error']['message'] ?? "HTTP {$status}";
			throw new \RuntimeException( 'Claude API error: ' . esc_html( $error_msg ) );
		}

		$content       = $data['content'][0]['text'] ?? '';
		$input_tokens  = (int) ( $data['usage']['input_tokens'] ?? 0 );
		$output_tokens = (int) ( $data['usage']['output_tokens'] ?? 0 );
		$model_used    = $data['model'] ?? $this->model_id;

		$cost = LLM_Cost_Calculator::compute( $input_tokens, $output_tokens, $model_used );

		return new LLM_Response( $content, $input_tokens, $output_tokens, $model_used, $cost );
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
	 * Returns input cost per 1K tokens based on model family.
	 *
	 * @since 1.1.0
	 *
	 * @return float
	 */
	public function get_input_cost_per_1k(): float {
		$pricing = $this->get_pricing_tier();
		return $pricing['input'];
	}

	/**
	 * Returns output cost per 1K tokens based on model family.
	 *
	 * @since 1.1.0
	 *
	 * @return float
	 */
	public function get_output_cost_per_1k(): float {
		$pricing = $this->get_pricing_tier();
		return $pricing['output'];
	}

	/**
	 * Sends the HTTP request to the Anthropic API.
	 *
	 * @since 1.1.0
	 *
	 * @param array<string, mixed> $body Request body.
	 * @return array|\WP_Error The HTTP response or error.
	 */
	private function send_request( array $body ): array|\WP_Error {
		return wp_remote_post(
			self::API_URL,
			array(
				'timeout' => 120,
				'headers' => array(
					'Content-Type'      => 'application/json',
					'x-api-key'         => $this->api_key,
					'anthropic-version' => self::API_VERSION,
				),
				'body'    => wp_json_encode( $body ),
			)
		);
	}

	/**
	 * Determines if an HTTP response is retryable (transient error).
	 *
	 * @since 1.1.0
	 *
	 * @param array|\WP_Error $response The HTTP response.
	 * @return bool True if the request should be retried.
	 */
	private function is_retryable( array|\WP_Error $response ): bool {
		if ( is_wp_error( $response ) ) {
			return true;
		}

		$status = wp_remote_retrieve_response_code( $response );
		return in_array( $status, array( 429, 500, 502, 503 ), true );
	}

	/**
	 * Returns the pricing tier for the current model.
	 *
	 * @since 1.1.0
	 *
	 * @return array{input: float, output: float}
	 */
	private function get_pricing_tier(): array {
		foreach ( self::PRICING as $prefix => $pricing ) {
			if ( str_starts_with( $this->model_id, $prefix ) ) {
				return $pricing;
			}
		}

		// Default to Sonnet pricing if model not recognized.
		return self::PRICING['claude-sonnet'];
	}
}
