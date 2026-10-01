<?php
/**
 * All in One SEO (AIOSEO) settings importer.
 *
 * Maps AIOSEO post meta keys to Ranklance equivalents and handles
 * AIOSEO-specific value transformations.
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
 * Class AIOSEO_Importer
 *
 * Imports meta titles, descriptions, canonical URLs, and robots meta
 * from All in One SEO (_aioseo_* post meta).
 *
 * @since 1.0.0
 */
class AIOSEO_Importer extends Importer {

	/**
	 * Returns the source plugin display name.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	public function get_source_name(): string {
		return 'All in One SEO';
	}

	/**
	 * Returns the source plugin slug.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	public function get_source_slug(): string {
		return 'aioseo';
	}

	/**
	 * Returns the AIOSEO-to-Ranklance meta key mapping.
	 *
	 * AIOSEO v4+ stores data in a custom table (aioseo_posts), but also
	 * mirrors key fields to post meta for compatibility. We import from
	 * the post meta keys.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, string> Mapping of ranklance_key => aioseo_key.
	 */
	protected function get_meta_map(): array {
		return array(
			'_ranklance_title'           => '_aioseo_title',
			'_ranklance_description'     => '_aioseo_description',
			'_ranklance_canonical'       => '_aioseo_canonical_url',
			'_ranklance_noindex'         => '_aioseo_noindex',
			'_ranklance_nofollow'        => '_aioseo_nofollow',
			'_ranklance_og_title'        => '_aioseo_og_title',
			'_ranklance_og_description'  => '_aioseo_og_description',
			'_ranklance_og_image'        => '_aioseo_og_image_url',
			'_ranklance_focus_keyphrase' => '_aioseo_keyphrases',
		);
	}

	/**
	 * Checks whether AIOSEO data exists in the database.
	 *
	 * @since 1.0.0
	 *
	 * @return bool True if AIOSEO data is found.
	 */
	public function has_data(): bool {
		global $wpdb;

		// One-time import-detection check; the query is prepared on the next line
		// (the fitness regex cannot see across the multi-line call).
		// harness-ignore: wp-sql-prepare
		$count = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time import-detection check.
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = %s LIMIT 1",
				'_aioseo_title'
			)
		);

		return ( absint( $count ) > 0 );
	}

	/**
	 * Transforms AIOSEO-specific values to Ranklance format.
	 *
	 * AIOSEO stores noindex/nofollow as '1'/'0' strings. Keyphrases
	 * are stored as JSON; we extract the primary keyphrase.
	 *
	 * @since 1.0.0
	 *
	 * @param string $ranklance_key The target Ranklance meta key.
	 * @param mixed  $value       The source AIOSEO value.
	 * @return mixed Transformed value.
	 */
	protected function transform_value( string $ranklance_key, $value ) {
		if ( '_ranklance_noindex' === $ranklance_key ) {
			return ( '1' === (string) $value ) ? '1' : '';
		}

		if ( '_ranklance_nofollow' === $ranklance_key ) {
			return ( '1' === (string) $value ) ? '1' : '';
		}

		if ( '_ranklance_focus_keyphrase' === $ranklance_key ) {
			// AIOSEO stores keyphrases as JSON with a focus.keyphrase path.
			$decoded = json_decode( (string) $value, true );
			if ( is_array( $decoded ) && isset( $decoded['focus']['keyphrase'] ) ) {
				return sanitize_text_field( $decoded['focus']['keyphrase'] );
			}
			return '';
		}

		return $value;
	}
}
