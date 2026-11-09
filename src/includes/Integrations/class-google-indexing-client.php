<?php
/**
 * Google Indexing API client — notifies Google when URLs change.
 *
 * Authenticates with a Google Cloud service account (JWT bearer, RS256 signed
 * with openssl — no external dependency) and calls the Indexing API's
 * urlNotifications:publish endpoint on publish/update (URL_UPDATED) and on
 * unpublish/trash (URL_DELETED). The service-account JSON is stored encrypted.
 *
 * Note: Google officially limits this API to JobPosting and BroadcastEvent
 * structured data; other URL types may be ignored. The feature is opt-in.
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
 * Class Google_Indexing_Client
 *
 * @since 2.2.0
 */
class Google_Indexing_Client {

	/**
	 * Indexing API publish endpoint.
	 *
	 * @since 2.2.0
	 */
	const ENDPOINT = 'https://indexing.googleapis.com/v3/urlNotifications:publish';

	/**
	 * OAuth2 scope required for the Indexing API.
	 *
	 * @since 2.2.0
	 */
	const SCOPE = 'https://www.googleapis.com/auth/indexing';

	/**
	 * Transient key caching the OAuth access token.
	 *
	 * @since 2.2.0
	 */
	const TOKEN_TRANSIENT = 'ranklance_google_indexing_token';

	/**
	 * Option key storing the submission log.
	 *
	 * @since 2.2.0
	 */
	const LOG_OPTION = 'ranklance_google_indexing_log';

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
	 * Registers the post-transition hook.
	 *
	 * @since 2.2.0
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_action( 'transition_post_status', array( $this, 'handle_post_transition' ), 10, 3 );
	}

	/**
	 * Whether the Google Indexing integration is enabled.
	 *
	 * @since 2.2.0
	 *
	 * @return bool
	 */
	public function is_enabled(): bool {
		return (bool) $this->settings->get( 'integrations.google_indexing_enabled', false );
	}

	/**
	 * Notifies Google on publish (URL_UPDATED) or unpublish (URL_DELETED).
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

		$permalink = get_permalink( $post );
		if ( false === $permalink ) {
			return;
		}

		if ( 'publish' === $new_status ) {
			$this->submit( $permalink, 'URL_UPDATED' );
		} elseif ( 'publish' === $old_status ) {
			// Was public, now isn't (trash/draft/private): tell Google it is gone.
			$this->submit( $permalink, 'URL_DELETED' );
		}
	}

	/**
	 * Publishes a URL notification to the Indexing API.
	 *
	 * @since 2.2.0
	 *
	 * @param string $url  The URL that changed.
	 * @param string $type URL_UPDATED or URL_DELETED.
	 * @return bool True when Google accepted the notification.
	 */
	public function submit( string $url, string $type = 'URL_UPDATED' ): bool {
		$token = $this->get_access_token();
		if ( '' === $token ) {
			$this->log_submission( $url, $type, false );
			return false;
		}

		$response = wp_remote_post(
			self::ENDPOINT,
			array(
				'timeout' => 15,
				'headers' => array(
					'Authorization' => 'Bearer ' . $token,
					'Content-Type'  => 'application/json',
				),
				'body'    => wp_json_encode(
					array(
						'url'  => $url,
						'type' => $type,
					)
				),
			)
		);

		$code    = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
		$success = ( 200 === $code );

		$this->log_submission( $url, $type, $success );

		return $success;
	}

	/**
	 * Returns a cached or freshly minted OAuth access token.
	 *
	 * @since 2.2.0
	 *
	 * @return string Access token, or empty string on failure.
	 */
	public function get_access_token(): string {
		$cached = get_transient( self::TOKEN_TRANSIENT );
		if ( is_string( $cached ) && '' !== $cached ) {
			return $cached;
		}

		$account = $this->get_service_account();
		if ( null === $account ) {
			return '';
		}

		$jwt = $this->build_jwt( $account );
		if ( '' === $jwt ) {
			return '';
		}

		$token_uri = (string) ( $account['token_uri'] ?? 'https://oauth2.googleapis.com/token' );

		$response = wp_remote_post(
			$token_uri,
			array(
				'timeout' => 15,
				'body'    => array(
					'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
					'assertion'  => $jwt,
				),
			)
		);

		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return '';
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $body ) || empty( $body['access_token'] ) ) {
			return '';
		}

		$token      = (string) $body['access_token'];
		$expires_in = (int) ( $body['expires_in'] ?? 3600 );

		// Cache slightly short of expiry so we never present a stale token.
		set_transient( self::TOKEN_TRANSIENT, $token, max( 60, $expires_in - 60 ) );

		return $token;
	}

	/**
	 * Builds and RS256-signs the service-account JWT assertion.
	 *
	 * @since 2.2.0
	 *
	 * @param array<string, mixed> $account Decoded service-account JSON.
	 * @return string Signed JWT, or empty string on failure.
	 */
	private function build_jwt( array $account ): string {
		$client_email = (string) ( $account['client_email'] ?? '' );
		$private_key  = (string) ( $account['private_key'] ?? '' );
		$token_uri    = (string) ( $account['token_uri'] ?? 'https://oauth2.googleapis.com/token' );

		if ( '' === $client_email || '' === $private_key || ! function_exists( 'openssl_sign' ) ) {
			return '';
		}

		$now    = time();
		$header = $this->base64url(
			(string) wp_json_encode(
				array(
					'alg' => 'RS256',
					'typ' => 'JWT',
				)
			)
		);
		$claim  = $this->base64url(
			(string) wp_json_encode(
				array(
					'iss'   => $client_email,
					'scope' => self::SCOPE,
					'aud'   => $token_uri,
					'iat'   => $now,
					'exp'   => $now + 3600,
				)
			)
		);

		$signature = '';
		$signed    = openssl_sign( $header . '.' . $claim, $signature, $private_key, OPENSSL_ALGO_SHA256 );

		if ( ! $signed ) {
			return '';
		}

		return $header . '.' . $claim . '.' . $this->base64url( $signature );
	}

	/**
	 * Decodes and returns the stored service-account JSON, or null.
	 *
	 * @since 2.2.0
	 *
	 * @return array<string, mixed>|null Service account array, or null when unset/invalid.
	 */
	private function get_service_account(): ?array {
		$encrypted = (string) $this->settings->get( 'integrations.google_indexing_service_account', '' );
		if ( '' === $encrypted ) {
			return null;
		}

		$json = Encryption::decrypt( $encrypted );
		if ( false === $json ) {
			return null;
		}

		$account = json_decode( $json, true );
		if ( ! is_array( $account ) || empty( $account['client_email'] ) || empty( $account['private_key'] ) ) {
			return null;
		}

		return $account;
	}

	/**
	 * URL-safe base64 encoding (no padding), per JWS.
	 *
	 * @since 2.2.0
	 *
	 * @param string $data Raw bytes.
	 * @return string URL-safe base64 string.
	 */
	private function base64url( string $data ): string {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Required for JWS base64url encoding.
		return rtrim( strtr( base64_encode( $data ), '+/', '-_' ), '=' );
	}

	/**
	 * Returns the submission log, newest first.
	 *
	 * @since 2.2.0
	 *
	 * @return array<int, array{url: string, type: string, success: bool, submitted_at: string}>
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
	 * @param string $url     Submitted URL.
	 * @param string $type    URL_UPDATED or URL_DELETED.
	 * @param bool   $success Whether Google accepted the notification.
	 * @return void
	 */
	private function log_submission( string $url, string $type, bool $success ): void {
		$log = $this->get_log();

		array_unshift(
			$log,
			array(
				'url'          => $url,
				'type'         => $type,
				'success'      => $success,
				'submitted_at' => current_time( 'mysql', true ),
			)
		);

		if ( count( $log ) > self::LOG_MAX ) {
			$log = array_slice( $log, 0, self::LOG_MAX );
		}

		update_option( self::LOG_OPTION, $log, false );
	}
}
