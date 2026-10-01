<?php
/**
 * Google PageSpeed Insights API v5 client.
 *
 * Provides on-demand access to Lighthouse performance scores and
 * Core Web Vitals (LCP, INP, CLS, FCP, TTFB). Also retrieves
 * Chrome UX Report (CrUX) field data when available. Uses API key
 * authentication with encrypted storage, rate limiting (400 req
 * per 100 seconds), 24-hour response caching, and a circuit breaker
 * that disables requests after 5 consecutive failures.
 *
 * @package Ranklance\Integrations
 * @since   1.0.0
 */

declare( strict_types=1 );
namespace Ranklance\Integrations;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Pagespeed_Client
 *
 * On-demand PageSpeed Insights client for performance monitoring.
 * No scheduled hooks — called by agents and dashboard components
 * when performance data is needed for a specific URL.
 *
 * @since 1.0.0
 */
class Pagespeed_Client {

	/**
	 * PageSpeed Insights API v5 endpoint.
	 *
	 * @since 1.0.0
	 */
	const API_ENDPOINT = 'https://www.googleapis.com/pagespeedonline/v5/runPagespeed';

	/**
	 * Maximum requests per 100-second window.
	 *
	 * @since 1.0.0
	 */
	const RATE_LIMIT = 400;

	/**
	 * Rate limit window in seconds.
	 *
	 * @since 1.0.0
	 */
	const RATE_WINDOW = 100;

	/**
	 * Cache duration in seconds (24 hours).
	 *
	 * @since 1.0.0
	 */
	const CACHE_TTL = 86400;

	/**
	 * Consecutive failures before the circuit breaker opens.
	 *
	 * @since 1.0.0
	 */
	const CIRCUIT_BREAKER_THRESHOLD = 5;

	/**
	 * Seconds before a tripped circuit breaker auto-resets (1 hour).
	 *
	 * @since 1.0.0
	 */
	const CIRCUIT_BREAKER_RESET = 3600;

	/**
	 * Transient key for tracking consecutive API failures.
	 *
	 * @since 1.0.0
	 */
	const TRANSIENT_ERRORS = 'ranklance_pagespeed_errors';

	/**
	 * Transient key for the rate-limit request counter.
	 *
	 * @since 1.0.0
	 */
	const TRANSIENT_RATE = 'ranklance_pagespeed_rate';

	/**
	 * Settings instance for reading API credentials.
	 *
	 * @since 1.0.0
	 * @var \Ranklance\Settings
	 */
	private \Ranklance\Settings $settings;

	/**
	 * Constructs the PageSpeed client with the settings manager.
	 *
	 * @since 1.0.0
	 *
	 * @param \Ranklance\Settings $settings Plugin settings instance.
	 */
	public function __construct( \Ranklance\Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Registers WordPress hooks.
	 *
	 * PageSpeed is on-demand only — no scheduled hooks are needed.
	 * This method exists to satisfy the integration interface contract.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		// On-demand only — no hooks to register.
	}

	/**
	 * Checks whether the PageSpeed API is available for use.
	 *
	 * Returns true only when an API key is configured and the circuit
	 * breaker has not tripped due to consecutive failures.
	 *
	 * @since 1.0.0
	 *
	 * @return bool True if connected and circuit is closed.
	 */
	public function is_connected(): bool {
		$api_key = $this->get_api_key();
		if ( empty( $api_key ) ) {
			return false;
		}

		return ! $this->is_circuit_open();
	}

	/**
	 * Tests the API connection by running a lightweight check on the site's own URL.
	 *
	 * Uses the site's home URL as the test target so the user can
	 * immediately see their own performance metrics after connecting.
	 *
	 * @since 1.0.0
	 *
	 * @return array{success: bool, message: string} Connection test result.
	 */
	public function test_connection(): array {
		$api_key = $this->get_api_key();
		if ( empty( $api_key ) ) {
			return array(
				'success' => false,
				'message' => __( 'No PageSpeed Insights API key configured.', 'ranklance' ),
			);
		}

		$result = $this->request( home_url( '/' ), 'mobile' );

		if ( isset( $result['error'] ) ) {
			return array(
				'success' => false,
				'message' => $result['error'],
			);
		}

		return array(
			'success' => true,
			'message' => __( 'PageSpeed Insights connection successful.', 'ranklance' ),
		);
	}

	/**
	 * Retrieves Core Web Vitals and performance score for a URL.
	 *
	 * Runs a Lighthouse audit via the PageSpeed API and extracts the
	 * key metrics: LCP, INP, CLS, FCP, TTFB, and the overall
	 * performance score (0-100).
	 *
	 * @since 1.0.0
	 *
	 * @param string $url      The URL to analyze.
	 * @param string $strategy Device strategy: 'mobile' or 'desktop' (default 'mobile').
	 * @return array{lcp: float, inp: float, cls: float, fcp: float, ttfb: float, performance_score: int}|array{error: string}
	 */
	public function get_scores( string $url, string $strategy = 'mobile' ): array {
		$strategy = in_array( $strategy, array( 'mobile', 'desktop' ), true ) ? $strategy : 'mobile';

		$result = $this->request( $url, $strategy );

		if ( isset( $result['error'] ) ) {
			return $result;
		}

		$audits     = $result['lighthouseResult']['audits'] ?? array();
		$categories = $result['lighthouseResult']['categories'] ?? array();

		return array(
			'lcp'               => (float) ( $audits['largest-contentful-paint']['numericValue'] ?? 0.0 ),
			'inp'               => (float) ( $audits['interaction-to-next-paint']['numericValue'] ?? 0.0 ),
			'cls'               => (float) ( $audits['cumulative-layout-shift']['numericValue'] ?? 0.0 ),
			'fcp'               => (float) ( $audits['first-contentful-paint']['numericValue'] ?? 0.0 ),
			'ttfb'              => (float) ( $audits['server-response-time']['numericValue'] ?? 0.0 ),
			'performance_score' => (int) ( ( $categories['performance']['score'] ?? 0 ) * 100 ),
		);
	}

	/**
	 * Retrieves Chrome UX Report (CrUX) field data for a URL.
	 *
	 * Returns real-user performance metrics from the Chrome UX Report
	 * if the URL has sufficient traffic to be included. Returns null
	 * if no field data is available.
	 *
	 * @since 1.0.0
	 *
	 * @param string $url The URL to look up in CrUX.
	 * @return array{lcp_p75: float, inp_p75: float, cls_p75: float, fcp_p75: float, ttfb_p75: float}|null Field data or null if unavailable.
	 */
	public function get_field_data( string $url ): ?array {
		$result = $this->request( $url, 'mobile' );

		if ( isset( $result['error'] ) ) {
			return null;
		}

		$loading = $result['loadingExperience'] ?? array();
		$metrics = $loading['metrics'] ?? array();

		if ( empty( $metrics ) ) {
			return null;
		}

		return array(
			'lcp_p75'  => (float) ( $metrics['LARGEST_CONTENTFUL_PAINT_MS']['percentile'] ?? 0.0 ),
			'inp_p75'  => (float) ( $metrics['INTERACTION_TO_NEXT_PAINT']['percentile'] ?? 0.0 ),
			'cls_p75'  => (float) ( $metrics['CUMULATIVE_LAYOUT_SHIFT_SCORE']['percentile'] ?? 0.0 ),
			'fcp_p75'  => (float) ( $metrics['FIRST_CONTENTFUL_PAINT_MS']['percentile'] ?? 0.0 ),
			'ttfb_p75' => (float) ( $metrics['EXPERIMENTAL_TIME_TO_FIRST_BYTE']['percentile'] ?? 0.0 ),
		);
	}

	/**
	 * Central HTTP method for PageSpeed Insights API requests.
	 *
	 * Applies rate limiting (400 req per 100 seconds via transient
	 * counter), 24-hour response caching keyed by md5 of URL+strategy,
	 * and circuit breaker logic that disables further requests after
	 * 5 consecutive failures. Auto-resets after 1 hour.
	 *
	 * @since 1.0.0
	 *
	 * @param string $url      The URL to analyze.
	 * @param string $strategy Device strategy ('mobile' or 'desktop').
	 * @return array<string, mixed> Decoded JSON response or error array.
	 */
	private function request( string $url, string $strategy ): array {
		if ( $this->is_circuit_open() ) {
			return array( 'error' => __( 'PageSpeed API temporarily disabled due to repeated failures.', 'ranklance' ) );
		}

		// Check rate limit.
		$rate_count = (int) get_transient( self::TRANSIENT_RATE );
		if ( $rate_count >= self::RATE_LIMIT ) {
			return array( 'error' => __( 'PageSpeed API rate limit reached. Try again shortly.', 'ranklance' ) );
		}

		// Check cache.
		$cache_key = 'ranklance_psi_' . md5( $url . $strategy );
		$cached    = get_transient( $cache_key );
		if ( false !== $cached ) {
			return $cached;
		}

		// Build request URL.
		$api_key = $this->get_api_key();
		if ( empty( $api_key ) ) {
			return array( 'error' => __( 'No PageSpeed Insights API key configured.', 'ranklance' ) );
		}

		$request_url = add_query_arg(
			array(
				'url'      => $url,
				'strategy' => $strategy,
				'key'      => $api_key,
				'category' => 'performance',
			),
			self::API_ENDPOINT
		);

		// Increment rate counter.
		if ( false === get_transient( self::TRANSIENT_RATE ) ) {
			set_transient( self::TRANSIENT_RATE, 1, self::RATE_WINDOW );
		} else {
			set_transient( self::TRANSIENT_RATE, $rate_count + 1, self::RATE_WINDOW );
		}

		$response = wp_remote_get(
			$request_url,
			array(
				'timeout' => 60,
				'headers' => array(
					'Accept' => 'application/json',
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			$this->record_failure();
			return array( 'error' => $response->get_error_message() );
		}

		$code = wp_remote_retrieve_response_code( $response );
		$body = wp_remote_retrieve_body( $response );
		$data = json_decode( $body, true );

		if ( 200 !== $code || ! is_array( $data ) ) {
			$this->record_failure();
			$message = $data['error']['message'] ?? sprintf(
				/* translators: %d: HTTP status code */
				__( 'PageSpeed API returned HTTP %d.', 'ranklance' ),
				$code
			);
			return array( 'error' => $message );
		}

		// Success — reset circuit breaker and cache.
		$this->reset_circuit_breaker();
		set_transient( $cache_key, $data, self::CACHE_TTL );

		return $data;
	}

	/**
	 * Retrieves and decrypts the PageSpeed Insights API key from settings.
	 *
	 * @since 1.0.0
	 *
	 * @return string The decrypted API key, or empty string if not set.
	 */
	private function get_api_key(): string {
		$encrypted = $this->settings->get( 'integrations.pagespeed_api_key', '' );
		if ( empty( $encrypted ) ) {
			return '';
		}

		$decrypted = Encryption::decrypt( $encrypted );
		return false !== $decrypted ? $decrypted : '';
	}

	/**
	 * Records a consecutive API failure for circuit breaker tracking.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	private function record_failure(): void {
		$failures = (int) get_transient( self::TRANSIENT_ERRORS );
		set_transient( self::TRANSIENT_ERRORS, $failures + 1, self::CIRCUIT_BREAKER_RESET );
	}

	/**
	 * Resets the circuit breaker failure counter after a successful request.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	private function reset_circuit_breaker(): void {
		delete_transient( self::TRANSIENT_ERRORS );
	}

	/**
	 * Checks whether the circuit breaker is currently open (tripped).
	 *
	 * @since 1.0.0
	 *
	 * @return bool True if the circuit is open and requests should be blocked.
	 */
	private function is_circuit_open(): bool {
		$failures = (int) get_transient( self::TRANSIENT_ERRORS );
		return $failures >= self::CIRCUIT_BREAKER_THRESHOLD;
	}
}
