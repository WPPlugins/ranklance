<?php
/**
 * LLMs.txt file server.
 *
 * Intercepts requests for /llms.txt and /llms-full.txt via the
 * template_redirect hook and serves stored content as plain text
 * with appropriate cache headers.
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
 * Class Llms_Txt_Server
 *
 * Hooks into WordPress template_redirect to serve llms.txt files
 * without requiring physical files on disk. Content is read from
 * wp_options and served with text/plain content type.
 *
 * @since 1.1.0
 */
class Llms_Txt_Server {

	/**
	 * Cache duration in seconds for served llms.txt responses.
	 *
	 * @since 1.1.0
	 * @var int
	 */
	private const CACHE_MAX_AGE = 3600;

	/**
	 * Registers WordPress hooks for serving llms.txt files.
	 *
	 * Hooks into template_redirect at default priority to intercept
	 * matching requests before WordPress loads a template.
	 *
	 * @since 1.1.0
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_action( 'template_redirect', array( $this, 'handle_request' ) );
	}

	/**
	 * Handles incoming requests for /llms.txt and /llms-full.txt.
	 *
	 * Checks the request URI against known paths and serves the stored
	 * content from wp_options with text/plain content type and cache
	 * headers. Exits after serving to prevent WordPress from loading
	 * a full page template.
	 *
	 * @since 1.1.0
	 *
	 * @return void
	 */
	public function handle_request(): void {
		$request_uri = isset( $_SERVER['REQUEST_URI'] )
			? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) )
			: '';

		// Strip query string for clean path comparison.
		$path = strtok( $request_uri, '?' );

		if ( false === $path ) {
			return;
		}

		$routes = array(
			'/llms.txt'      => 'ranklance_llms_txt_content',
			'/llms-full.txt' => 'ranklance_llms_full_txt_content',
		);

		if ( ! isset( $routes[ $path ] ) ) {
			return;
		}

		$option_key = $routes[ $path ];
		$content    = (string) get_option( $option_key, '' );

		if ( '' === $content ) {
			status_header( 404 );
			echo '# Not Found';
			exit;
		}

		// Explicitly send 200: /llms.txt is not a real WP route, so the main
		// query already flagged the request as a 404 before template_redirect.
		// Without this, a populated llms.txt would serve the correct body under
		// an inherited 404 status and crawlers would treat the file as missing.
		status_header( 200 );

		// Set plain text content type and cache headers.
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'Cache-Control: public, max-age=' . self::CACHE_MAX_AGE );
		header( 'X-Robots-Tag: noindex' );

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Plain text output, not HTML context.
		echo $content;
		exit;
	}
}
