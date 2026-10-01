<?php
/**
 * Yoast SEO settings importer.
 *
 * Maps Yoast SEO post meta keys to Ranklance equivalents and handles
 * Yoast-specific value transformations (e.g. robots meta format).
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
 * Class Yoast_Importer
 *
 * Imports meta titles, descriptions, canonical URLs, robots meta,
 * and Open Graph data from Yoast SEO (_yoast_wpseo_* post meta).
 *
 * @since 1.0.0
 */
class Yoast_Importer extends Importer {

	/**
	 * Returns the source plugin display name.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	public function get_source_name(): string {
		return 'Yoast SEO';
	}

	/**
	 * Returns the source plugin slug.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	public function get_source_slug(): string {
		return 'yoast';
	}

	/**
	 * Returns the Yoast-to-Ranklance meta key mapping.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, string> Mapping of ranklance_key => yoast_key.
	 */
	protected function get_meta_map(): array {
		return array(
			'_ranklance_title'           => '_yoast_wpseo_title',
			'_ranklance_description'     => '_yoast_wpseo_metadesc',
			'_ranklance_canonical'       => '_yoast_wpseo_canonical',
			'_ranklance_noindex'         => '_yoast_wpseo_meta-robots-noindex',
			'_ranklance_nofollow'        => '_yoast_wpseo_meta-robots-nofollow',
			'_ranklance_og_title'        => '_yoast_wpseo_opengraph-title',
			'_ranklance_og_description'  => '_yoast_wpseo_opengraph-description',
			'_ranklance_og_image'        => '_yoast_wpseo_opengraph-image',
			'_ranklance_focus_keyphrase' => '_yoast_wpseo_focuskw',
		);
	}

	/**
	 * Checks whether Yoast SEO data exists in the database.
	 *
	 * Looks for the primary Yoast meta key (_yoast_wpseo_title) in postmeta.
	 *
	 * @since 1.0.0
	 *
	 * @return bool True if Yoast data is found.
	 */
	public function has_data(): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time check for import detection.
		$count = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = %s LIMIT 1",
				'_yoast_wpseo_title'
			)
		);

		return ( absint( $count ) > 0 );
	}

	/**
	 * Transforms Yoast-specific values to Ranklance format.
	 *
	 * Yoast stores noindex as '1' (noindex) or '2' (index). Ranklance
	 * uses '1' for noindex and '' for index.
	 *
	 * @since 1.0.0
	 *
	 * @param string $ranklance_key The target Ranklance meta key.
	 * @param mixed  $value       The source Yoast value.
	 * @return mixed Transformed value.
	 */
	protected function transform_value( string $ranklance_key, $value ) {
		if ( '_ranklance_noindex' === $ranklance_key ) {
			// Yoast: '1' = noindex, '2' = index (override default).
			return ( '1' === (string) $value ) ? '1' : '';
		}

		if ( '_ranklance_nofollow' === $ranklance_key ) {
			return ( '1' === (string) $value ) ? '1' : '';
		}

		return $value;
	}
}
