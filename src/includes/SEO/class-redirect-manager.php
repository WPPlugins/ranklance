<?php
/**
 * Redirect manager — option-backed 301/302/307/410 redirects with regex support.
 *
 * Ported from the Pro build with tier gating removed: the free build unlocks
 * regex rules. Rules live in a single option (no custom table). The engine runs
 * on template_redirect at priority 1, before the 404 monitor, so a matched path
 * never reaches a 404.
 *
 * @package Ranklance\SEO
 * @since   2.2.0
 */

declare( strict_types=1 );

namespace Ranklance\SEO;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WP_Error;

/**
 * Class Redirect_Manager
 *
 * @since 2.2.0
 */
class Redirect_Manager {

	/**
	 * Option key storing all redirect rules.
	 *
	 * @since 2.2.0
	 * @var string
	 */
	private const OPTION_KEY = 'ranklance_redirects';

	/**
	 * HTTP status codes this manager supports.
	 *
	 * @since 2.2.0
	 * @var int[]
	 */
	private const VALID_STATUS_CODES = array( 301, 302, 307, 410 );

	/**
	 * Registers the frontend redirect hook.
	 *
	 * Priority 1 so a matched redirect fires before the 404 monitor (priority
	 * 999) ever sees the request.
	 *
	 * @since 2.2.0
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_action( 'template_redirect', array( $this, 'handle_redirect' ), 1 );
	}

	/**
	 * Matches the current request against stored rules and issues a response.
	 *
	 * Exact-path matches are checked first, then regex rules (free unlocks
	 * regex). Regex targets support backreference substitution.
	 *
	 * @since 2.2.0
	 *
	 * @return void
	 */
	public function handle_redirect(): void {
		$request_path = $this->get_request_path();
		$redirects    = $this->get_redirects();

		if ( empty( $redirects ) ) {
			return;
		}

		// 1. Exact match.
		if ( isset( $redirects[ $request_path ] ) ) {
			$this->issue_response( $redirects[ $request_path ] );
			return;
		}

		// 2. Regex match.
		foreach ( $redirects as $rule ) {
			if ( empty( $rule['is_regex'] ) || true !== $rule['is_regex'] ) {
				continue;
			}

			$pattern = '#' . $rule['source_path'] . '#i';

			if ( ! @preg_match( $pattern, $request_path, $matches ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Suppressing invalid regex error for user-supplied patterns.
				continue;
			}

			// Support backreference substitution in the target URL.
			$stored_target  = $rule['target'];
			$rule['target'] = preg_replace( $pattern, $rule['target'], $request_path );
			$this->issue_response( $rule, $stored_target );
			return;
		}
	}

	/**
	 * Adds a redirect rule after validating inputs and checking for chains.
	 *
	 * @since 2.2.0
	 *
	 * @param string $source_path Path that triggers the redirect (e.g. /old).
	 * @param string $target_url  Destination URL (ignored for 410 rules).
	 * @param int    $status_code 301, 302, 307, or 410.
	 * @param bool   $is_regex    Whether source_path is a regex pattern.
	 * @return true|WP_Error True on success, WP_Error on validation failure.
	 */
	public function add_redirect( string $source_path, string $target_url, int $status_code = 301, bool $is_regex = false ) {
		$source_path = '/' . ltrim( sanitize_text_field( $source_path ), '/' );

		if ( '' === $source_path || '/' === $source_path ) {
			return new WP_Error( 'empty_source', __( 'Source path cannot be empty or root.', 'ranklance' ) );
		}

		if ( ! in_array( $status_code, self::VALID_STATUS_CODES, true ) ) {
			return new WP_Error(
				'invalid_status_code',
				/* translators: %d: invalid status code value */
				sprintf( __( 'Status code %d is not supported. Use 301, 302, 307, or 410.', 'ranklance' ), $status_code )
			);
		}

		if ( 410 !== $status_code && '' === $target_url ) {
			return new WP_Error( 'empty_target', __( 'Target URL is required for 301, 302, and 307 redirects.', 'ranklance' ) );
		}

		// Chain detection: warn when the new rule would create a redirect chain.
		$chain_check = $this->detect_chain( $source_path, $target_url );
		if ( is_wp_error( $chain_check ) ) {
			return $chain_check;
		}

		$redirects = $this->get_redirects();

		$redirects[ $source_path ] = array(
			'source_path' => $source_path,
			'target'      => 410 !== $status_code ? esc_url_raw( $target_url ) : '',
			'status_code' => $status_code,
			'is_regex'    => $is_regex,
			'created_at'  => current_time( 'mysql', true ),
			'hit_count'   => 0,
		);

		update_option( self::OPTION_KEY, $redirects );

		/**
		 * Fires after a redirect rule is added.
		 *
		 * @since 2.2.0
		 *
		 * @param string $source_path URL path that triggers the redirect.
		 * @param string $target_url  Destination URL (empty for 410 rules).
		 * @param int    $status_code HTTP status code (301, 302, 307, or 410).
		 */
		do_action( 'ranklance_redirect_added', $source_path, $target_url, $status_code );

		return true;
	}

	/**
	 * Removes a redirect rule by source path.
	 *
	 * @since 2.2.0
	 *
	 * @param string $source_path The source path key to remove.
	 * @return bool True if the rule existed and was deleted, false otherwise.
	 */
	public function delete_redirect( string $source_path ): bool {
		$redirects = $this->get_redirects();

		if ( ! isset( $redirects[ $source_path ] ) ) {
			return false;
		}

		unset( $redirects[ $source_path ] );
		update_option( self::OPTION_KEY, $redirects );

		return true;
	}

	/**
	 * Returns all stored redirect rules keyed by source path, normalized.
	 *
	 * @since 2.2.0
	 *
	 * @return array<string, array{source_path: string, target: string, status_code: int, is_regex: bool, created_at: string, hit_count: int}>
	 */
	public function get_redirects(): array {
		$raw = get_option( self::OPTION_KEY, array() );

		if ( ! is_array( $raw ) ) {
			return array();
		}

		$normalized = array();

		foreach ( $raw as $key => $entry ) {
			if ( ! is_array( $entry ) ) {
				continue;
			}

			$source = $entry['source_path'] ?? (string) $key;

			$normalized[ $source ] = array(
				'source_path' => $source,
				'target'      => $entry['target'] ?? '',
				'status_code' => (int) ( $entry['status_code'] ?? 301 ),
				'is_regex'    => (bool) ( $entry['is_regex'] ?? false ),
				'created_at'  => $entry['created_at'] ?? '',
				'hit_count'   => (int) ( $entry['hit_count'] ?? 0 ),
			);
		}

		return $normalized;
	}

	/**
	 * Detects whether adding a source → target rule would create a chain.
	 *
	 * @since 2.2.0
	 *
	 * @param string $source_path Proposed source path.
	 * @param string $target_url  Proposed target URL.
	 * @return true|WP_Error True if no chain detected; WP_Error describing the chain.
	 */
	public function detect_chain( string $source_path, string $target_url ): bool|\WP_Error {
		$redirects   = $this->get_redirects();
		$target_path = wp_parse_url( $target_url, PHP_URL_PATH ) ?? $target_url;

		// Chain type 1: target is also a redirect source.
		if ( isset( $redirects[ $target_path ] ) ) {
			return new WP_Error(
				'redirect_chain',
				sprintf(
					/* translators: 1: proposed target URL, 2: its own target URL */
					__( 'Redirect chain detected: %1$s already redirects to %2$s. Update the existing rule instead.', 'ranklance' ),
					$target_path,
					$redirects[ $target_path ]['target']
				)
			);
		}

		// Chain type 2: source is already the target of another redirect.
		foreach ( $redirects as $rule ) {
			$existing_target_path = wp_parse_url( $rule['target'], PHP_URL_PATH ) ?? $rule['target'];
			if ( $existing_target_path === $source_path ) {
				return new WP_Error(
					'redirect_chain_reverse',
					sprintf(
						/* translators: %s: source path that is already a target */
						__( 'Redirect chain detected: %s is already the target of an existing redirect.', 'ranklance' ),
						$source_path
					)
				);
			}
		}

		return true;
	}

	/**
	 * Exports all redirect rules as a CSV string with a header row.
	 *
	 * @since 2.2.0
	 *
	 * @return string CSV content.
	 */
	public function export_csv(): string {
		$redirects = $this->get_redirects();

		ob_start();
		$handle = fopen( 'php://output', 'w' );

		fputcsv( $handle, array( 'source_path', 'target', 'status_code', 'is_regex', 'created_at' ) );

		foreach ( $redirects as $rule ) {
			fputcsv(
				$handle,
				array(
					$rule['source_path'],
					$rule['target'],
					$rule['status_code'],
					$rule['is_regex'] ? '1' : '0',
					$rule['created_at'],
				)
			);
		}

		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose

		return (string) ob_get_clean();
	}

	/**
	 * Imports redirect rules from a CSV file path.
	 *
	 * @since 2.2.0
	 *
	 * @param string $file_path Absolute path to the uploaded CSV file.
	 * @return array{imported: int, skipped: int, chains: int, errors: string[]}
	 */
	public function import_csv( string $file_path ): array {
		$result = array(
			'imported' => 0,
			'skipped'  => 0,
			'chains'   => 0,
			'errors'   => array(),
		);

		if ( ! file_exists( $file_path ) || ! is_readable( $file_path ) ) {
			$result['errors'][] = __( 'CSV file not found or not readable.', 'ranklance' );
			return $result;
		}

		$handle = fopen( $file_path, 'r' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen

		if ( false === $handle ) {
			$result['errors'][] = __( 'Unable to open CSV file.', 'ranklance' );
			return $result;
		}

		// Skip header row.
		fgetcsv( $handle );

		$row_num = 1;

		while ( ( $row = fgetcsv( $handle ) ) !== false ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition
			++$row_num;

			if ( count( $row ) < 3 ) {
				++$result['skipped'];
				continue;
			}

			$source      = trim( $row[0] );
			$target      = trim( $row[1] );
			$status_code = (int) trim( $row[2] );
			$is_regex    = isset( $row[3] ) && '1' === trim( $row[3] );

			$add_result = $this->add_redirect( $source, $target, $status_code, $is_regex );

			if ( is_wp_error( $add_result ) ) {
				if ( 'redirect_chain' === $add_result->get_error_code() || 'redirect_chain_reverse' === $add_result->get_error_code() ) {
					++$result['chains'];
				} else {
					++$result['skipped'];
					/* translators: 1: row number, 2: error message */
					$result['errors'][] = sprintf( __( 'Row %1$d skipped: %2$s', 'ranklance' ), $row_num, $add_result->get_error_message() );
				}
				continue;
			}

			++$result['imported'];
		}

		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose

		return $result;
	}

	/**
	 * Increments the hit counter for a matched redirect rule.
	 *
	 * @since 2.2.0
	 *
	 * @param string $source_path The source path of the matched rule.
	 * @return void
	 */
	private function increment_hit( string $source_path ): void {
		$redirects = get_option( self::OPTION_KEY, array() );

		if ( isset( $redirects[ $source_path ] ) ) {
			$redirects[ $source_path ]['hit_count'] = (int) ( $redirects[ $source_path ]['hit_count'] ?? 0 ) + 1;
			update_option( self::OPTION_KEY, $redirects );
		}
	}

	/**
	 * Issues the HTTP response for a matched redirect rule, then exits.
	 *
	 * @since 2.2.0
	 *
	 * Only the host of the admin-stored target is allowed, so a regex
	 * backreference cannot turn the rule into an open redirect.
	 *
	 * @param array<string, mixed> $rule          Normalized redirect rule array.
	 * @param string|null          $stored_target Target as stored, before regex substitution. Defaults to $rule['target'].
	 * @return void
	 */
	private function issue_response( array $rule, ?string $stored_target = null ): void {
		$this->increment_hit( $rule['source_path'] );

		if ( 410 === (int) $rule['status_code'] ) {
			status_header( 410 );
			nocache_headers();
			exit;
		}

		// Allow the stored target's host, or wp_safe_redirect() swaps cross-domain targets for admin_url().
		$host = wp_parse_url( $stored_target ?? $rule['target'], PHP_URL_HOST );
		if ( is_string( $host ) && '' !== $host ) {
			add_filter(
				'allowed_redirect_hosts',
				static function ( array $hosts ) use ( $host ): array {
					$hosts[] = strtolower( $host );
					return $hosts;
				}
			);
		}

		wp_safe_redirect( $rule['target'], (int) $rule['status_code'] );
		exit;
	}

	/**
	 * Returns the sanitized URL path from the current request.
	 *
	 * @since 2.2.0
	 *
	 * @return string URL path, e.g. '/old-post'.
	 */
	private function get_request_path(): string {
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';

		return wp_parse_url( $uri, PHP_URL_PATH ) ?: '/'; // false on malformed URIs like "//".
	}
}
