<?php
/**
 * Generates before/after diffs for the approval queue display.
 *
 * Produces structured diff data that templates render as highlighted
 * additions/removals. Supports text, JSON-LD schema, and file diffs.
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
 * Class Diff_Generator
 *
 * @since 1.1.0
 */
class Diff_Generator {

	/**
	 * Generates a line-by-line diff between two text strings.
	 *
	 * Each line in the result is tagged as 'unchanged', 'added', or 'removed'.
	 *
	 * @since 1.1.0
	 *
	 * @param string $before Original text.
	 * @param string $after  Modified text.
	 * @return array<int, array{type: string, content: string}> Diff lines.
	 */
	public static function text_diff( string $before, string $after ): array {
		$before_lines = explode( "\n", $before );
		$after_lines  = explode( "\n", $after );
		$diff         = array();

		$max = max( count( $before_lines ), count( $after_lines ) );

		for ( $i = 0; $i < $max; $i++ ) {
			$old_line = $before_lines[ $i ] ?? null;
			$new_line = $after_lines[ $i ] ?? null;

			if ( $old_line === $new_line ) {
				$diff[] = array(
					'type'    => 'unchanged',
					'content' => $old_line,
				);
			} else {
				if ( null !== $old_line ) {
					$diff[] = array(
						'type'    => 'removed',
						'content' => $old_line,
					);
				}
				if ( null !== $new_line ) {
					$diff[] = array(
						'type'    => 'added',
						'content' => $new_line,
					);
				}
			}
		}

		return $diff;
	}

	/**
	 * Generates a structured diff for JSON-LD schema changes.
	 *
	 * Pretty-prints both versions and diffs line by line for
	 * syntax-highlighted display in the approval queue.
	 *
	 * @since 1.1.0
	 *
	 * @param array<string, mixed>|null $before_schema Existing schema or null.
	 * @param array<string, mixed>      $after_schema  Proposed schema.
	 * @return array<int, array{type: string, content: string}> Diff lines.
	 */
	public static function schema_diff( ?array $before_schema, array $after_schema ): array {
		$before_json = null !== $before_schema
			? wp_json_encode( $before_schema, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES )
			: '';

		$after_json = wp_json_encode( $after_schema, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );

		return self::text_diff( $before_json, $after_json );
	}

	/**
	 * Generates a summary suitable for the human_summary field.
	 *
	 * Computes a concise description of what changed between two values.
	 *
	 * @since 1.1.0
	 *
	 * @param string $field  Field name (e.g., 'title', 'meta_description').
	 * @param string $before Original value.
	 * @param string $after  New value.
	 * @return string Human-readable summary.
	 */
	public static function summarize_change( string $field, string $before, string $after ): string {
		if ( '' === $before ) {
			return sprintf( 'Add %s: "%s"', $field, self::truncate( $after, 60 ) );
		}

		if ( '' === $after ) {
			return sprintf( 'Remove %s: "%s"', $field, self::truncate( $before, 60 ) );
		}

		return sprintf(
			'Change %s from "%s" to "%s"',
			$field,
			self::truncate( $before, 40 ),
			self::truncate( $after, 40 )
		);
	}

	/**
	 * Truncates text to a maximum length with ellipsis.
	 *
	 * @since 1.1.0
	 *
	 * @param string $text   Text to truncate.
	 * @param int    $length Maximum character length.
	 * @return string Truncated text.
	 */
	private static function truncate( string $text, int $length ): string {
		if ( mb_strlen( $text ) <= $length ) {
			return $text;
		}

		return mb_substr( $text, 0, $length - 3 ) . '...';
	}
}
