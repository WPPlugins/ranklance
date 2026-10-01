<?php
/**
 * Generator-based chunked query helper for large post sets.
 *
 * Executes a caller-supplied fetcher callable repeatedly with incrementing
 * offsets and yields result rows in configurable-size chunks. Prevents single
 * queries from returning tens-of-thousands of rows on 500K+ post sites.
 *
 * @package Ranklance\Shared
 * @since   1.5.0
 */

declare( strict_types=1 );
namespace Ranklance\Shared;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Chunked_Query
 *
 * Provides a static generator that pages through DB results without loading
 * the entire result set into memory. Callers supply a $fetcher callable that
 * accepts ($offset, $limit) and returns an array; iteration stops when the
 * fetcher returns an empty array.
 *
 * Usage:
 *   foreach ( Chunked_Query::run( $fetcher ) as $row ) { ... }
 *
 * @since 1.5.0
 */
class Chunked_Query {

	/**
	 * Executes a chunked query and yields individual rows via a generator.
	 *
	 * The $fetcher is called with incrementing offsets until it returns an
	 * empty array, at which point iteration stops. Each row from each chunk
	 * is yielded individually so callers can stream results without buffering.
	 *
	 * @since 1.5.0
	 *
	 * @param callable $fetcher    Callback accepting ($offset, $limit): array. Must
	 *                             return an array of rows (empty array signals end).
	 * @param int      $chunk_size Number of rows to request per DB call (default 500).
	 * @return \Generator Yields one row per iteration.
	 */
	public static function run( callable $fetcher, int $chunk_size = 500 ): \Generator {
		$chunk_size = max( 1, $chunk_size );
		$offset     = 0;

		while ( true ) {
			$rows = call_user_func( $fetcher, $offset, $chunk_size );

			if ( ! is_array( $rows ) || empty( $rows ) ) {
				return;
			}

			foreach ( $rows as $row ) {
				yield $row;
			}

			// If we got fewer rows than requested, we've reached the end.
			if ( count( $rows ) < $chunk_size ) {
				return;
			}

			$offset += $chunk_size;
		}
	}
}
