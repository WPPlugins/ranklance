<?php
/**
 * LocalBusiness schema node builder (single location).
 *
 * Builds a LocalBusiness JSON-LD node from the captured business NAP settings,
 * for inclusion in Schema_Output's single @graph. Single-location only — no
 * maps, locator, or multi-location (off-strategy, OQ-10). In the free build
 * schema output is unlocked; competitor deference is handled globally by
 * Schema_Output::should_skip_schema.
 *
 * @package Ranklance\Schema
 * @since   2.1.0
 */

declare( strict_types=1 );

namespace Ranklance\Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Local_Business_Node
 *
 * @since 2.1.0
 */
class Local_Business_Node {

	/**
	 * Builds the LocalBusiness node, or an empty array when it should not emit.
	 *
	 * Returns empty when the business info is disabled or the required name is
	 * missing.
	 *
	 * @since 2.1.0
	 *
	 * @return array<string, mixed> LocalBusiness node, or empty array.
	 */
	public static function build(): array {
		$settings = get_option( \Ranklance\Settings::OPTION_KEY, array() );
		$business = ( is_array( $settings ) && isset( $settings['local_business'] ) && is_array( $settings['local_business'] ) )
			? $settings['local_business']
			: array();

		if ( empty( $business['enabled'] ) || empty( $business['name'] ) ) {
			return array();
		}

		$type = isset( $business['type'] ) ? sanitize_text_field( (string) $business['type'] ) : 'LocalBusiness';
		if ( '' === $type ) {
			$type = 'LocalBusiness';
		}

		$node = array(
			'@type' => $type,
			'@id'   => home_url( '/#localbusiness' ),
			'name'  => sanitize_text_field( (string) $business['name'] ),
			'url'   => home_url( '/' ),
		);

		if ( ! empty( $business['phone'] ) ) {
			$node['telephone'] = sanitize_text_field( (string) $business['phone'] );
		}

		$address = array_filter(
			array(
				'streetAddress'   => isset( $business['street'] ) ? sanitize_text_field( (string) $business['street'] ) : '',
				'addressLocality' => isset( $business['city'] ) ? sanitize_text_field( (string) $business['city'] ) : '',
				'addressRegion'   => isset( $business['region'] ) ? sanitize_text_field( (string) $business['region'] ) : '',
				'postalCode'      => isset( $business['postal'] ) ? sanitize_text_field( (string) $business['postal'] ) : '',
				'addressCountry'  => isset( $business['country'] ) ? sanitize_text_field( (string) $business['country'] ) : '',
			)
		);

		if ( ! empty( $address ) ) {
			$node['address'] = array_merge( array( '@type' => 'PostalAddress' ), $address );
		}

		if ( ! empty( $business['lat'] ) && ! empty( $business['lng'] ) ) {
			$node['geo'] = array(
				'@type'     => 'GeoCoordinates',
				'latitude'  => (float) $business['lat'],
				'longitude' => (float) $business['lng'],
			);
		}

		$hours = self::opening_hours( isset( $business['hours'] ) ? (string) $business['hours'] : '' );
		if ( ! empty( $hours ) ) {
			$node['openingHours'] = $hours;
		}

		return $node;
	}

	/**
	 * Parses free-text opening hours into an array of directive strings.
	 *
	 * One directive per line, e.g. "Mo-Fr 09:00-17:00". Empty lines are dropped.
	 *
	 * @since 2.1.0
	 *
	 * @param string $raw Raw hours text.
	 * @return string[] Opening-hours directives.
	 */
	private static function opening_hours( string $raw ): array {
		if ( '' === trim( $raw ) ) {
			return array();
		}

		$lines = preg_split( '/\r\n|\r|\n/', $raw );

		if ( false === $lines ) {
			return array();
		}

		$out = array();
		foreach ( $lines as $line ) {
			$line = sanitize_text_field( trim( $line ) );
			if ( '' !== $line ) {
				$out[] = $line;
			}
		}

		return $out;
	}
}
