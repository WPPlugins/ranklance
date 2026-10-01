<?php
/**
 * Generates SHA-256 checksums for WordPress content targets.
 *
 * Used by the approval queue to detect conflicts — if a target's content
 * changes after a proposal is created, the checksum won't match and the
 * action moves to 'conflict' status.
 *
 * @package Ranklance\Shared
 * @since   1.1.0
 */

declare( strict_types=1 );
namespace Ranklance\Shared;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Checksum
 *
 * @since 1.1.0
 */
class Checksum {

	/**
	 * Computes a checksum for a target object's current state.
	 *
	 * @since 1.1.0
	 *
	 * @param string $target_type One of 'post', 'term', 'site'.
	 * @param int    $target_id   WordPress object ID.
	 * @return string 64-character hex SHA-256 hash, or empty on failure.
	 */
	public static function for_target( string $target_type, int $target_id ): string {
		$data = match ( $target_type ) {
			'post' => self::get_post_state( $target_id ),
			'term' => self::get_term_state( $target_id ),
			'site' => self::get_site_state(),
			default => '',
		};

		if ( '' === $data ) {
			return '';
		}

		return hash( 'sha256', $data );
	}

	/**
	 * Validates that a target's current checksum matches the stored one.
	 *
	 * @since 1.1.0
	 *
	 * @param string $target_type    One of 'post', 'term', 'site'.
	 * @param int    $target_id      WordPress object ID.
	 * @param string $stored_checksum The checksum from proposal time.
	 * @return bool True if checksums match (no conflict).
	 */
	public static function validate( string $target_type, int $target_id, string $stored_checksum ): bool {
		if ( '' === $stored_checksum ) {
			return true;
		}

		return self::for_target( $target_type, $target_id ) === $stored_checksum;
	}

	/**
	 * Serializes a post's SEO-relevant state for hashing.
	 *
	 * @since 1.1.0
	 *
	 * @param int $post_id WordPress post ID.
	 * @return string Serialized state or empty string.
	 */
	private static function get_post_state( int $post_id ): string {
		$post = get_post( $post_id );

		if ( ! $post ) {
			return '';
		}

		$state = array(
			'title'         => $post->post_title,
			'content'       => $post->post_content,
			'excerpt'       => $post->post_excerpt,
			'status'        => $post->post_status,
			'modified'      => $post->post_modified_gmt,
			'seo_title'     => get_post_meta( $post_id, '_ranklance_seo_title', true ),
			'seo_desc'      => get_post_meta( $post_id, '_ranklance_seo_description', true ),
			'noindex'       => get_post_meta( $post_id, '_ranklance_noindex', true ),
			'nofollow'      => get_post_meta( $post_id, '_ranklance_nofollow', true ),
			'focus_keyword' => get_post_meta( $post_id, '_ranklance_focus_keyword', true ),
		);

		return wp_json_encode( $state );
	}

	/**
	 * Serializes a term's state for hashing.
	 *
	 * @since 1.1.0
	 *
	 * @param int $term_id WordPress term ID.
	 * @return string Serialized state or empty string.
	 */
	private static function get_term_state( int $term_id ): string {
		$term = get_term( $term_id );

		if ( is_wp_error( $term ) || ! $term ) {
			return '';
		}

		$state = array(
			'name'        => $term->name,
			'slug'        => $term->slug,
			'description' => $term->description,
		);

		return wp_json_encode( $state );
	}

	/**
	 * Serializes site-level state for hashing (robots.txt, llms.txt).
	 *
	 * @since 1.1.0
	 *
	 * @return string Serialized state.
	 */
	private static function get_site_state(): string {
		$state = array(
			'blogname'    => get_option( 'blogname' ),
			'siteurl'     => get_option( 'siteurl' ),
			'description' => get_option( 'blogdescription' ),
		);

		return wp_json_encode( $state );
	}
}
