<?php
/**
 * Rank Math settings importer.
 *
 * Maps Rank Math post meta keys to Ranklance equivalents and handles
 * Rank Math-specific value transformations.
 *
 * @package Ranklance\Import
 * @since   1.0.0
 */

declare( strict_types=1 );
namespace Ranklance\Import;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class RankMath_Importer
 *
 * Imports meta titles, descriptions, canonical URLs, robots meta,
 * and focus keywords from Rank Math (rank_math_* post meta).
 *
 * @since 1.0.0
 */
class RankMath_Importer extends Importer {

	/**
	 * Returns the source plugin display name.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	public function get_source_name(): string {
		return 'Rank Math';
	}

	/**
	 * Returns the source plugin slug.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	public function get_source_slug(): string {
		return 'rankmath';
	}

	/**
	 * Returns the Rank Math-to-Ranklance meta key mapping.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, string> Mapping of ranklance_key => rankmath_key.
	 */
	protected function get_meta_map(): array {
		return array(
			'_ranklance_title'          => 'rank_math_title',
			'_ranklance_description'    => 'rank_math_description',
			'_ranklance_canonical'      => 'rank_math_canonical_url',
			'_ranklance_noindex'        => 'rank_math_robots',
			'_ranklance_nofollow'       => 'rank_math_robots',
			'_ranklance_og_title'       => 'rank_math_facebook_title',
			'_ranklance_og_description' => 'rank_math_facebook_description',
			'_ranklance_og_image'       => 'rank_math_facebook_image',
			'_ranklance_focus_keyword'  => 'rank_math_focus_keyword',
		);
	}

	/**
	 * Checks whether Rank Math data exists in the database.
	 *
	 * @since 1.0.0
	 *
	 * @return bool True if Rank Math data is found.
	 */
	public function has_data(): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time check for import detection.
		$count = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = %s LIMIT 1",
				'rank_math_title'
			)
		);

		return ( absint( $count ) > 0 );
	}

	/**
	 * Transforms Rank Math-specific values to Ranklance format.
	 *
	 * Rank Math stores robots as a serialized array of directives
	 * (e.g. ['noindex', 'nofollow']). We extract the relevant flag.
	 *
	 * @since 1.0.0
	 *
	 * @param string $ranklance_key The target Ranklance meta key.
	 * @param mixed  $value       The source Rank Math value.
	 * @return mixed Transformed value.
	 */
	protected function transform_value( string $ranklance_key, $value ) {
		if ( '_ranklance_focus_keyword' === $ranklance_key ) {
			// Rank Math stores "primary, secondary, ..."; only the first is the focus keyword.
			return sanitize_text_field( trim( explode( ',', (string) $value )[0] ) );
		}

		if ( '_ranklance_noindex' === $ranklance_key ) {
			$robots = maybe_unserialize( $value );
			if ( is_array( $robots ) ) {
				return in_array( 'noindex', $robots, true ) ? '1' : '';
			}
			return ( false !== strpos( (string) $value, 'noindex' ) ) ? '1' : '';
		}

		if ( '_ranklance_nofollow' === $ranklance_key ) {
			$robots = maybe_unserialize( $value );
			if ( is_array( $robots ) ) {
				return in_array( 'nofollow', $robots, true ) ? '1' : '';
			}
			return ( false !== strpos( (string) $value, 'nofollow' ) ) ? '1' : '';
		}

		return $value;
	}
}
