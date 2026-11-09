<?php
/**
 * IndexNow client — instant URL submission to IndexNow-compatible engines.
 *
 * On publish/update of a public post, submits the permalink to Bing and Yandex
 * via the IndexNow protocol, and serves the key verification file at /{key}.txt.
 * Ported from the Pro build (no tier gating — instant indexing is free).
 *
 * @package Ranklance\Integrations
 * @since   2.2.0
 */

declare( strict_types=1 );

namespace Ranklance\Integrations;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Indexnow_Client
 *
 * @since 2.2.0
 */
class Indexnow_Client {

	/**
	 * Bing IndexNow submission endpoint.
	 *
	 * @since 2.2.0
	 */
	const ENDPOINT_BING = 'https://www.bing.com/indexnow';

	/**
	 * Yandex IndexNow submission endpoint.
	 *
	 * @since 2.2.0
	 */
	const ENDPOINT_YANDEX = 'https://yandex.com/indexnow';

	/**
	 * Maximum URLs per batch submission.
	 *
	 * @since 2.2.0
	 */
	const BATCH_LIMIT = 10000;

	/**
	 * Option key storing the submission log.
	 *
	 * @since 2.2.0
	 */
	const LOG_OPTION = 'ranklance_indexnow_log';

	/**
	 * Maximum number of log entries to retain.
	 *
	 * @since 2.2.0
	 */
	const LOG_MAX = 100;

	/**
	 * Settings instance.
	 *
	 * @since 2.2.0
	 * @var \Ranklance\Settings
	 */
	private \Ranklance\Settings $settings;

	/**
	 * Constructor.
	 *
	 * @since 2.2.0
	 *
	 * @param \Ranklance\Settings $settings Plugin settings instance.
	 */
	public function __construct( \Ranklance\Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Registers hooks for auto-submission and key-file serving.
	 *
	 * @since 2.2.0
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_action( 'transition_post_status', array( $this, 'handle_post_transition' ), 10, 3 );
		add_action( 'template_redirect', array( $this, 'serve_verification_file' ) );
		add_action( 'init', array( $this, 'ensure_api_key' ), 20 );
	}

	/**
	 * Generates the IndexNow key when the feature is enabled and none exists.
	 *
	 * @since 2.2.0
	 *
	 * @return void
	 */
	public function ensure_api_key(): void {
		if ( ! $this->is_enabled() ) {
			return;
		}

		if ( '' === (string) $this->settings->get( 'integrations.indexnow_api_key', '' ) ) {
			$this->get_api_key();
		}
	}

	/**
	 * Whether IndexNow auto-submission is enabled.
	 *
	 * @since 2.2.0
	 *
	 * @return bool
	 */
	public function is_enabled(): bool {
		return (bool) $this->settings->get( 'integrations.indexnow_enabled', false );
	}

	/**
	 * Submits a single URL to the IndexNow endpoints.
	 *
	 * @since 2.2.0
	 *
	 * @param string $url The full URL to submit.
	 * @return bool True if at least one endpoint accepted the submission.
	 */
	public function submit_url( string $url ): bool {
		if ( ! $this->is_enabled() ) {
			return false;
		}

		$api_key = $this->get_api_key();
		if ( empty( $api_key ) ) {
			return false;
		}

		$success   = false;
		$endpoints = array( self::ENDPOINT_BING, self::ENDPOINT_YANDEX );

		foreach ( $endpoints as $endpoint ) {
			$response = wp_remote_get(
				add_query_arg(
					array(
						'url'         => $url,
						'key'         => $api_key,
						'keyLocation' => home_url( '/' . $api_key . '.txt' ),
					),
					$endpoint
				),
				array( 'timeout' => 10 )
			);

			$code = is_wp_error( $response ) ? 0 : wp_remote_retrieve_response_code( $response );
			if ( 200 === $code || 202 === $code ) {
				$success = true;
			}
		}

		$this->log_submission( $url, 1, $success );

		return $success;
	}

	/**
	 * Submits multiple URLs via a single batch POST to each endpoint.
	 *
	 * @since 2.2.0
	 *
	 * @param array<int, string> $urls List of URLs (capped at BATCH_LIMIT).
	 * @return bool True if at least one endpoint accepted the batch.
	 */
	public function submit_urls( array $urls ): bool {
		if ( ! $this->is_enabled() || empty( $urls ) ) {
			return false;
		}

		$api_key = $this->get_api_key();
		if ( empty( $api_key ) ) {
			return false;
		}

		$urls = array_slice( array_map( 'esc_url_raw', $urls ), 0, self::BATCH_LIMIT );
		$host = wp_parse_url( home_url(), PHP_URL_HOST );

		$payload = wp_json_encode(
			array(
				'host'        => $host,
				'key'         => $api_key,
				'keyLocation' => home_url( '/' . $api_key . '.txt' ),
				'urlList'     => array_values( $urls ),
			)
		);

		$success   = false;
		$endpoints = array( self::ENDPOINT_BING, self::ENDPOINT_YANDEX );

		foreach ( $endpoints as $endpoint ) {
			$response = wp_remote_post(
				$endpoint,
				array(
					'timeout' => 15,
					'headers' => array( 'Content-Type' => 'application/json; charset=utf-8' ),
					'body'    => $payload,
				)
			);

			if ( ! is_wp_error( $response ) ) {
				$code = wp_remote_retrieve_response_code( $response );
				if ( 200 === $code || 202 === $code ) {
					$success = true;
				}
			}
		}

		$this->log_submission( count( $urls ) . ' URLs (batch)', count( $urls ), $success );

		return $success;
	}

	/**
	 * Returns the submission log, newest first.
	 *
	 * @since 2.2.0
	 *
	 * @return array<int, array{url: string, url_count: int, success: bool, submitted_at: string}>
	 */
	public function get_log(): array {
		$log = get_option( self::LOG_OPTION, array() );
		return is_array( $log ) ? $log : array();
	}

	/**
	 * Appends a log entry, capped at LOG_MAX.
	 *
	 * @since 2.2.0
	 *
	 * @param string $url       URL (or batch description) submitted.
	 * @param int    $url_count Number of URLs in this submission.
	 * @param bool   $success   Whether at least one endpoint accepted.
	 * @return void
	 */
	private function log_submission( string $url, int $url_count, bool $success ): void {
		$log = $this->get_log();

		array_unshift(
			$log,
			array(
				'url'          => $url,
				'url_count'    => $url_count,
				'success'      => $success,
				'submitted_at' => current_time( 'mysql', true ),
			)
		);

		if ( count( $log ) > self::LOG_MAX ) {
			$log = array_slice( $log, 0, self::LOG_MAX );
		}

		update_option( self::LOG_OPTION, $log, false );
	}

	/**
	 * Returns the IndexNow key, generating and persisting one when absent.
	 *
	 * @since 2.2.0
	 *
	 * @return string The IndexNow API key (32-char hex).
	 */
	public function get_api_key(): string {
		$key = $this->settings->get( 'integrations.indexnow_api_key', '' );

		if ( ! empty( $key ) ) {
			return (string) $key;
		}

		$key = bin2hex( random_bytes( 16 ) );
		$this->settings->set( 'integrations.indexnow_api_key', $key );

		return $key;
	}

	/**
	 * Serves the key verification file at /{key}.txt.
	 *
	 * @since 2.2.0
	 *
	 * @return void
	 */
	public function serve_verification_file(): void {
		if ( ! $this->is_enabled() ) {
			return;
		}

		$api_key = $this->settings->get( 'integrations.indexnow_api_key', '' );
		if ( empty( $api_key ) ) {
			return;
		}

		$request_path = trim( (string) wp_parse_url( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ) ), PHP_URL_PATH ), '/' );
		$expected     = $api_key . '.txt';

		if ( $request_path !== $expected ) {
			return;
		}

		// Force 200: WordPress has already set a 404 for this virtual path, but
		// IndexNow engines only trust the key file when it responds 200 OK.
		status_header( 200 );
		nocache_headers();
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'X-Robots-Tag: noindex' );
		echo esc_html( (string) $api_key );
		exit;
	}

	/**
	 * Auto-submits on publish or update of a public post.
	 *
	 * @since 2.2.0
	 *
	 * @param string   $new_status New post status.
	 * @param string   $old_status Previous post status.
	 * @param \WP_Post $post       The post object.
	 * @return void
	 */
	public function handle_post_transition( string $new_status, string $old_status, \WP_Post $post ): void {
		if ( ! $this->is_enabled() ) {
			return;
		}

		$post_type_object = get_post_type_object( $post->post_type );
		if ( null === $post_type_object || ! $post_type_object->public ) {
			return;
		}

		$is_new_publish = ( 'publish' === $new_status && 'publish' !== $old_status );
		$is_update      = ( 'publish' === $new_status && 'publish' === $old_status );

		if ( ! $is_new_publish && ! $is_update ) {
			return;
		}

		$permalink = get_permalink( $post );
		if ( false === $permalink ) {
			return;
		}

		$this->submit_url( $permalink );
	}
}
