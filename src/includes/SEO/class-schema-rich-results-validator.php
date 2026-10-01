<?php
/**
 * Google Rich Results pre-approval schema validator.
 *
 * Validates proposed schema JSON-LD against Google's Rich Results required-field
 * rules before proposals enter the approval queue. When a Google Search Console
 * API key is configured, also validates the live URL via the Rich Results Test
 * API to catch render-time issues with already-deployed schema.
 *
 * Required-field rules are derived from Google's Rich Results documentation
 * (https://developers.google.com/search/docs/appearance/structured-data) and
 * cover the schema types the Schema_Executor_Agent generates.
 *
 * @package Ranklance\SEO
 * @since   1.2.0
 */

declare( strict_types=1 );
namespace Ranklance\SEO;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Schema_Rich_Results_Validator
 *
 * @since 1.2.0
 */
class Schema_Rich_Results_Validator {

	/**
	 * Google Rich Results Test API endpoint.
	 *
	 * @since 1.2.0
	 */
	const GOOGLE_API_URL = 'https://searchconsole.googleapis.com/v1/urlTestingTools/richResults:run';

	/**
	 * Transient TTL for API validation results (1 hour).
	 *
	 * @since 1.2.0
	 */
	const CACHE_TTL = HOUR_IN_SECONDS;

	/**
	 * Required fields per schema @type for Google Rich Results eligibility.
	 *
	 * Missing required fields cause proposals to be flagged in the queue.
	 * Values are field paths; dot notation is not supported — only top-level keys.
	 *
	 * @since 1.2.0
	 * @var array<string, string[]>
	 */
	private const REQUIRED_FIELDS = array(
		'Article'                => array( 'headline', 'image', 'datePublished', 'author' ),
		'BlogPosting'            => array( 'headline', 'image', 'datePublished', 'author' ),
		'NewsArticle'            => array( 'headline', 'image', 'datePublished', 'author' ),
		'FAQPage'                => array( 'mainEntity' ),
		'HowTo'                  => array( 'name', 'step' ),
		'Product'                => array( 'name', 'offers' ),
		'Recipe'                 => array( 'name', 'image', 'author', 'recipeIngredient', 'recipeInstructions' ),
		'Event'                  => array( 'name', 'startDate', 'location' ),
		'Organization'           => array( 'name', 'url' ),
		'LocalBusiness'          => array( 'name', 'address', 'telephone' ),
		'SpeakableSpecification' => array( 'cssSelector' ),
		'BreadcrumbList'         => array( 'itemListElement' ),
		'VideoObject'            => array( 'name', 'description', 'thumbnailUrl', 'uploadDate' ),
	);

	/**
	 * Optional Google Search Console API key for URL-based validation.
	 *
	 * When null, only local required-field validation is performed.
	 *
	 * @since 1.2.0
	 * @var string|null
	 */
	private ?string $google_api_key;

	/**
	 * Constructs the validator.
	 *
	 * @since 1.2.0
	 *
	 * @param string|null $google_api_key Google Search Console API key, or null for local-only.
	 */
	public function __construct( ?string $google_api_key = null ) {
		$this->google_api_key = $google_api_key ?: null;
	}

	/**
	 * Validates a schema graph and returns validation errors.
	 *
	 * Runs required-field validation locally for all schema items in the graph.
	 * When a Google API key is configured and a post ID is provided, also runs
	 * the live URL through the Google Rich Results Test API to catch issues with
	 * already-deployed schema on the same page.
	 *
	 * @since 1.2.0
	 *
	 * @param array<int|string, mixed> $schema_graph One or more schema items (each with @type).
	 * @param int                      $post_id      WordPress post ID for URL-based API validation; 0 to skip.
	 * @return string[] Human-readable validation error strings.
	 */
	public function validate( array $schema_graph, int $post_id = 0 ): array {
		$errors = array();

		// Wrap a single schema item in an array if not already wrapped.
		$items = isset( $schema_graph['@type'] ) ? array( $schema_graph ) : $schema_graph;

		foreach ( $items as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$errors = array_merge( $errors, $this->validate_required_fields( $item ) );
		}

		// Optional: cross-check the live URL via Google Rich Results Test API.
		if ( null !== $this->google_api_key && $post_id > 0 ) {
			$url = get_permalink( $post_id );
			if ( $url ) {
				$errors = array_merge( $errors, $this->validate_via_google_api( $url ) );
			}
		}

		return $errors;
	}

	/**
	 * Checks required fields for a single schema item against the rules table.
	 *
	 * Returns one error string per missing required field so the queue card can
	 * display specific, actionable messages to the reviewer.
	 *
	 * @since 1.2.0
	 *
	 * @param array<string, mixed> $schema_item Single schema object with @type.
	 * @return string[] Missing-field error strings.
	 */
	private function validate_required_fields( array $schema_item ): array {
		$type   = (string) ( $schema_item['@type'] ?? '' );
		$errors = array();

		if ( '' === $type || ! isset( self::REQUIRED_FIELDS[ $type ] ) ) {
			return $errors;
		}

		foreach ( self::REQUIRED_FIELDS[ $type ] as $field ) {
			if ( empty( $schema_item[ $field ] ) ) {
				$errors[] = sprintf(
					/* translators: 1: schema @type, 2: missing field name */
					__( '"%1$s" schema is missing required field "%2$s" for Google Rich Results eligibility.', 'ranklance' ),
					$type,
					$field
				);
			}
		}

		return $errors;
	}

	/**
	 * Validates the live page URL via Google Rich Results Test API.
	 *
	 * Results are cached for CACHE_TTL to avoid repeated API calls for
	 * the same URL during a single analysis cycle. Returns an empty array
	 * on any transport error or unparseable response so the validation
	 * never blocks the agent run.
	 *
	 * @since 1.2.0
	 *
	 * @param string $url Full URL to test with Google's API.
	 * @return string[] Error strings extracted from the API response.
	 */
	private function validate_via_google_api( string $url ): array {
		$cache_key = 'ranklance_rrt_' . md5( $url );
		$cached    = get_transient( $cache_key );

		if ( is_array( $cached ) ) {
			return $cached;
		}

		$response = wp_remote_post(
			add_query_arg( array( 'key' => $this->google_api_key ), self::GOOGLE_API_URL ),
			array(
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode(
					array(
						'url'       => $url,
						'userAgent' => 'DESKTOP',
					)
				),
				'timeout' => 30,
			)
		);

		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			set_transient( $cache_key, array(), self::CACHE_TTL );
			return array();
		}

		$data = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( ! is_array( $data ) ) {
			set_transient( $cache_key, array(), self::CACHE_TTL );
			return array();
		}

		$errors = array();

		foreach ( $data['richResultsResult']['detectedItems'] ?? array() as $detected ) {
			$result_type = (string) ( $detected['richResultType'] ?? 'schema' );

			foreach ( $detected['items'] ?? array() as $rich_item ) {
				foreach ( $rich_item['issues'] ?? array() as $issue ) {
					if ( 'ERROR' === ( $issue['severity'] ?? '' ) ) {
						$errors[] = sprintf(
							/* translators: 1: schema type label, 2: error message from Google */
							__( 'Google Rich Results (%1$s): %2$s', 'ranklance' ),
							$result_type,
							$issue['issueMessage'] ?? __( 'Unknown validation error', 'ranklance' )
						);
					}
				}
			}
		}

		set_transient( $cache_key, $errors, self::CACHE_TTL );

		return $errors;
	}
}
