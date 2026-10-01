<?php
/**
 * Technical SEO audit check helpers.
 *
 * Provides static methods that each perform a single technical SEO health
 * check — crawl errors, Core Web Vitals regressions, redirect chains,
 * index coverage drops, duplicate meta tags, and sitemap-vs-published
 * discrepancies. Each method returns a uniform array of findings.
 *
 * @package Ranklance\Agents
 * @since   1.1.0
 */

declare( strict_types=1 );
namespace Ranklance\Agents;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Ranklance\Settings;

/**
 * Class Technical_Audit_Checks
 *
 * @since 1.1.0
 */
class Technical_Audit_Checks {

	/**
	 * Severity constants for consistent finding categorisation.
	 *
	 * @since 1.1.0
	 */
	public const SEVERITY_CRITICAL = 'critical';
	public const SEVERITY_HIGH     = 'high';
	public const SEVERITY_MEDIUM   = 'medium';
	public const SEVERITY_LOW      = 'low';

	/**
	 * Checks Google Search Console for 4xx/5xx crawl errors.
	 *
	 * Groups errors by HTTP status code and returns findings with
	 * affected URLs. Critical if >10 % of indexed pages are affected.
	 *
	 * @since 1.1.0
	 *
	 * @param Settings $settings Plugin settings for API credentials.
	 * @return array<int, array{type: string, severity: string, urls: string[], details: array<string, mixed>, count: int}> Crawl-error findings.
	 */
	public static function check_crawl_errors( Settings $settings ): array {
		/**
		 * Filters crawl error data from Google Search Console.
		 *
		 * Expected structure: array of arrays with 'url', 'status_code',
		 * 'last_crawled', and 'category' keys.
		 *
		 * @since 1.1.0
		 *
		 * @param array    $errors   Empty default.
		 * @param Settings $settings Plugin settings.
		 */
		$errors = apply_filters( 'ranklance_gsc_crawl_errors', array(), $settings );

		if ( empty( $errors ) ) {
			return array();
		}

		// Group errors by status code category.
		$grouped = array();
		foreach ( $errors as $error ) {
			$code = (int) ( $error['status_code'] ?? 0 );
			$key  = $code >= 500 ? '5xx' : '4xx';

			if ( ! isset( $grouped[ $key ] ) ) {
				$grouped[ $key ] = array();
			}
			$grouped[ $key ][] = $error;
		}

		$total_indexed = absint( apply_filters( 'ranklance_gsc_indexed_page_count', 0, $settings ) );
		$findings      = array();

		foreach ( $grouped as $category => $category_errors ) {
			$count      = count( $category_errors );
			$urls       = array_column( $category_errors, 'url' );
			$percentage = 0 < $total_indexed ? ( $count / $total_indexed ) * 100 : 0;

			// Critical if >10 % of pages affected, high otherwise.
			$severity = $percentage > 10 ? self::SEVERITY_CRITICAL : self::SEVERITY_HIGH;

			$findings[] = array(
				'type'     => 'crawl_error_' . $category,
				'severity' => $severity,
				'urls'     => array_slice( $urls, 0, 50 ),
				'details'  => array(
					'category'        => $category,
					'total_errors'    => $count,
					'percentage'      => round( $percentage, 2 ),
					'total_indexed'   => $total_indexed,
					'sample_statuses' => array_unique( array_column( array_slice( $category_errors, 0, 10 ), 'status_code' ) ),
				),
				'count'    => $count,
			);
		}

		return $findings;
	}

	/**
	 * Checks Core Web Vitals field data for regressions against thresholds.
	 *
	 * Compares LCP, INP, and CLS against Google's "good" thresholds.
	 * Critical if >10 % of pages fall into "poor"; high for 1-10 %.
	 *
	 * @since 1.1.0
	 *
	 * @param Settings $settings Plugin settings for API credentials.
	 * @return array<int, array{type: string, severity: string, urls: string[], details: array<string, mixed>, count: int}> CWV findings.
	 */
	public static function check_cwv_regressions( Settings $settings ): array {
		/**
		 * Filters PageSpeed field data (CrUX) for the site's pages.
		 *
		 * Expected structure: array of arrays with 'url', 'lcp_ms',
		 * 'inp_ms', 'cls', and 'assessment' keys.
		 *
		 * @since 1.1.0
		 *
		 * @param array    $data     Empty default.
		 * @param Settings $settings Plugin settings.
		 */
		$field_data = apply_filters( 'ranklance_pagespeed_field_data', array(), $settings );

		if ( empty( $field_data ) ) {
			return array();
		}

		$thresholds = array(
			'lcp' => array(
				'key'  => 'lcp_ms',
				'good' => 2500,
				'poor' => 4000,
				'unit' => 'ms',
			),
			'inp' => array(
				'key'  => 'inp_ms',
				'good' => 200,
				'poor' => 500,
				'unit' => 'ms',
			),
			'cls' => array(
				'key'  => 'cls',
				'good' => 0.1,
				'poor' => 0.25,
				'unit' => '',
			),
		);

		$total_pages = count( $field_data );
		$findings    = array();

		foreach ( $thresholds as $metric_name => $threshold ) {
			$poor_urls         = array();
			$needs_improvement = array();

			foreach ( $field_data as $page ) {
				$value = (float) ( $page[ $threshold['key'] ] ?? 0 );

				if ( $value > $threshold['poor'] ) {
					$poor_urls[] = $page['url'] ?? '';
				} elseif ( $value > $threshold['good'] ) {
					$needs_improvement[] = $page['url'] ?? '';
				}
			}

			$poor_count      = count( $poor_urls );
			$poor_percentage = 0 < $total_pages ? ( $poor_count / $total_pages ) * 100 : 0;
			$ni_count        = count( $needs_improvement );
			$ni_percentage   = 0 < $total_pages ? ( $ni_count / $total_pages ) * 100 : 0;

			// Only report if any pages fail the "good" threshold.
			if ( 0 === $poor_count && 0 === $ni_count ) {
				continue;
			}

			// Critical if >10 % poor, high if 1-10 % poor or any NI.
			if ( $poor_percentage > 10 ) {
				$severity = self::SEVERITY_CRITICAL;
			} elseif ( $poor_percentage >= 1 ) {
				$severity = self::SEVERITY_HIGH;
			} else {
				$severity = self::SEVERITY_MEDIUM;
			}

			$findings[] = array(
				'type'     => 'cwv_regression_' . $metric_name,
				'severity' => $severity,
				'urls'     => array_merge(
					array_slice( $poor_urls, 0, 25 ),
					array_slice( $needs_improvement, 0, 25 )
				),
				'details'  => array(
					'metric'                  => strtoupper( $metric_name ),
					'good_threshold'          => $threshold['good'],
					'poor_threshold'          => $threshold['poor'],
					'poor_count'              => $poor_count,
					'poor_percentage'         => round( $poor_percentage, 2 ),
					'needs_improvement_count' => $ni_count,
					'needs_improvement_pct'   => round( $ni_percentage, 2 ),
					'total_pages'             => $total_pages,
				),
				'count'    => $poor_count + $ni_count,
			);
		}

		return $findings;
	}

	/**
	 * Scans a set of URLs for redirect chains exceeding max hops.
	 *
	 * Follows redirects manually using wp_remote_head() with
	 * redirection disabled. Flags chains longer than the threshold.
	 *
	 * @since 1.1.0
	 *
	 * @param string[] $urls     URLs to check for redirect chains.
	 * @param int      $max_hops Maximum allowed redirects before flagging. Default 2.
	 * @return array<int, array{type: string, severity: string, urls: string[], details: array<string, mixed>, count: int}> Redirect chain findings.
	 */
	public static function check_redirect_chains( array $urls, int $max_hops = 2 ): array {
		$chains = array();

		foreach ( $urls as $url ) {
			$chain       = array( $url );
			$current_url = $url;
			$hop_count   = 0;

			while ( $hop_count < 10 ) {
				$response = wp_remote_head(
					$current_url,
					array(
						'timeout'     => 10,
						'redirection' => 0,
						'sslverify'   => false,
					)
				);

				if ( is_wp_error( $response ) ) {
					break;
				}

				$status = wp_remote_retrieve_response_code( $response );

				// Not a redirect — stop following.
				if ( $status < 300 || $status >= 400 ) {
					break;
				}

				$location = wp_remote_retrieve_header( $response, 'location' );
				if ( empty( $location ) ) {
					break;
				}

				++$hop_count;
				$current_url = $location;
				$chain[]     = $current_url;
			}

			if ( $hop_count > $max_hops ) {
				$chains[] = array(
					'origin' => $url,
					'final'  => $current_url,
					'hops'   => $hop_count,
					'chain'  => $chain,
				);
			}
		}

		if ( empty( $chains ) ) {
			return array();
		}

		$origin_urls = array_column( $chains, 'origin' );

		return array(
			array(
				'type'     => 'redirect_chain',
				'severity' => self::SEVERITY_HIGH,
				'urls'     => $origin_urls,
				'details'  => array(
					'chains'   => $chains,
					'max_hops' => $max_hops,
				),
				'count'    => count( $chains ),
			),
		);
	}

	/**
	 * Checks GSC index coverage for significant week-over-week drops.
	 *
	 * Compares current vs. previous week indexed page count. Critical
	 * if the drop exceeds 10 %.
	 *
	 * @since 1.1.0
	 *
	 * @param Settings $settings Plugin settings for API credentials.
	 * @return array<int, array{type: string, severity: string, urls: string[], details: array<string, mixed>, count: int}> Index coverage findings.
	 */
	public static function check_index_coverage( Settings $settings ): array {
		/**
		 * Filters GSC index coverage data.
		 *
		 * Expected structure: array with 'current_indexed', 'previous_indexed',
		 * 'excluded_urls', and 'reasons' keys.
		 *
		 * @since 1.1.0
		 *
		 * @param array    $data     Empty default.
		 * @param Settings $settings Plugin settings.
		 */
		$coverage = apply_filters( 'ranklance_gsc_index_coverage', array(), $settings );

		if ( empty( $coverage ) ) {
			return array();
		}

		$current  = absint( $coverage['current_indexed'] ?? 0 );
		$previous = absint( $coverage['previous_indexed'] ?? 0 );

		// Avoid division by zero.
		if ( 0 === $previous ) {
			return array();
		}

		$change_pct = ( ( $current - $previous ) / $previous ) * 100;

		// Only flag drops (negative change).
		if ( $change_pct >= 0 ) {
			return array();
		}

		$drop_pct = abs( $change_pct );
		$severity = $drop_pct > 10 ? self::SEVERITY_CRITICAL : self::SEVERITY_HIGH;
		$excluded = $coverage['excluded_urls'] ?? array();
		$reasons  = $coverage['reasons'] ?? array();

		return array(
			array(
				'type'     => 'index_coverage_drop',
				'severity' => $severity,
				'urls'     => array_slice( $excluded, 0, 50 ),
				'details'  => array(
					'current_indexed'   => $current,
					'previous_indexed'  => $previous,
					'drop_percentage'   => round( $drop_pct, 2 ),
					'exclusion_reasons' => $reasons,
				),
				'count'    => $previous - $current,
			),
		);
	}

	/**
	 * Detects duplicate meta titles and descriptions across posts.
	 *
	 * Queries published posts for _ranklance_title and _ranklance_description
	 * values shared by more than one post. Medium severity.
	 *
	 * @since 1.1.0
	 *
	 * @return array<int, array{type: string, severity: string, post_ids: int[], details: array<string, mixed>, count: int}> Duplicate meta findings.
	 */
	public static function check_duplicate_meta(): array {
		$findings  = array();
		$meta_keys = array(
			'_ranklance_title'       => 'title',
			'_ranklance_description' => 'description',
		);

		foreach ( $meta_keys as $meta_key => $label ) {
			$duplicates = self::find_duplicate_meta_values( $meta_key );

			if ( empty( $duplicates ) ) {
				continue;
			}

			$all_post_ids = array();
			foreach ( $duplicates as $group ) {
				$all_post_ids = array_merge( $all_post_ids, $group['post_ids'] );
			}

			$findings[] = array(
				'type'     => 'duplicate_meta_' . $label,
				'severity' => self::SEVERITY_MEDIUM,
				'post_ids' => array_unique( $all_post_ids ),
				'details'  => array(
					'meta_key'   => $meta_key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Array key in a findings result array, not a WP_Query meta_key argument.
					'duplicates' => $duplicates,
				),
				'count'    => count( $duplicates ),
			);
		}

		return $findings;
	}

	/**
	 * Finds meta values that appear on more than one published post.
	 *
	 * Retrieves all published posts with the given meta key, groups
	 * them by meta value, and returns groups with duplicates.
	 *
	 * @since 1.1.0
	 *
	 * @param string $meta_key The postmeta key to check for duplicates.
	 * @return array<int, array{value: string, post_ids: int[], count: int}> Duplicate groups.
	 */
	private static function find_duplicate_meta_values( string $meta_key ): array {
		$query = new \WP_Query(
			array(
				'post_type'      => array( 'post', 'page', 'product' ),
				'post_status'    => 'publish',
				'posts_per_page' => 1000, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- Bounded site-wide audit; ids-only + no_found_rows keeps the query light.
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					array(
						'key'     => $meta_key,
						'value'   => '',
						'compare' => '!=',
					),
				),
			)
		);

		// Group post IDs by their meta value.
		$value_map = array();
		foreach ( $query->posts as $post_id ) {
			$value = get_post_meta( (int) $post_id, $meta_key, true );
			if ( '' !== $value ) {
				$value_map[ $value ][] = (int) $post_id;
			}
		}

		// Keep only groups with more than one post.
		$duplicates = array();
		foreach ( $value_map as $value => $post_ids ) {
			if ( count( $post_ids ) > 1 ) {
				sort( $post_ids );
				$duplicates[] = array(
					'value'    => $value,
					'post_ids' => $post_ids,
					'count'    => count( $post_ids ),
				);
			}
		}

		// Sort by count descending, limit to 50.
		usort(
			$duplicates,
			static function ( array $a, array $b ): int {
				return $b['count'] <=> $a['count'];
			}
		);

		return array_slice( $duplicates, 0, 50 );
	}

	/**
	 * Compares the XML sitemap URLs against actually published posts.
	 *
	 * Detects URLs in the sitemap that are no longer published and
	 * published posts missing from the sitemap. Low severity.
	 *
	 * @since 1.1.0
	 *
	 * @return array<int, array{type: string, severity: string, urls: string[], details: array<string, mixed>, count: int}> Sitemap discrepancy findings.
	 */
	public static function check_sitemap_vs_published(): array {
		/**
		 * Filters the list of URLs present in the XML sitemap.
		 *
		 * @since 1.1.0
		 *
		 * @param string[] $urls Empty default.
		 */
		$sitemap_urls = apply_filters( 'ranklance_sitemap_urls', array() );

		if ( empty( $sitemap_urls ) ) {
			return array();
		}

		// Gather published post URLs.
		$query = new \WP_Query(
			array(
				'post_type'      => array( 'post', 'page', 'product' ),
				'post_status'    => 'publish',
				'posts_per_page' => 1000, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- Bounded site-wide audit; ids-only + no_found_rows keeps the query light.
				'fields'         => 'ids',
				'no_found_rows'  => true,
			)
		);

		$published_urls = array();
		foreach ( $query->posts as $post_id ) {
			$permalink = get_permalink( (int) $post_id );
			if ( $permalink ) {
				$published_urls[] = untrailingslashit( $permalink );
			}
		}

		$sitemap_normalised  = array_map( 'untrailingslashit', $sitemap_urls );
		$in_sitemap_not_live = array_diff( $sitemap_normalised, $published_urls );
		$live_not_in_sitemap = array_diff( $published_urls, $sitemap_normalised );

		$findings = array();

		if ( ! empty( $in_sitemap_not_live ) ) {
			$findings[] = array(
				'type'     => 'sitemap_stale_urls',
				'severity' => self::SEVERITY_LOW,
				'urls'     => array_values( array_slice( $in_sitemap_not_live, 0, 50 ) ),
				'details'  => array(
					'description' => 'URLs in sitemap that are no longer published.',
				),
				'count'    => count( $in_sitemap_not_live ),
			);
		}

		if ( ! empty( $live_not_in_sitemap ) ) {
			$findings[] = array(
				'type'     => 'sitemap_missing_urls',
				'severity' => self::SEVERITY_LOW,
				'urls'     => array_values( array_slice( $live_not_in_sitemap, 0, 50 ) ),
				'details'  => array(
					'description' => 'Published posts not present in the XML sitemap.',
				),
				'count'    => count( $live_not_in_sitemap ),
			);
		}

		return $findings;
	}
}
