<?php
/**
 * SEO settings importer base class.
 *
 * Provides the common interface and batch processing logic for
 * importing meta titles, descriptions, canonical URLs, robots meta,
 * and social meta from competing SEO plugins (Yoast, Rank Math,
 * AIOSEO). Uses Action Scheduler for large-site batch processing.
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
 * Class Importer
 *
 * Abstract base for SEO plugin importers. Subclasses define the
 * source meta key mappings; this class handles the batch loop,
 * progress tracking, and rollback support.
 *
 * @since 1.0.0
 */
abstract class Importer {

	/**
	 * Action Scheduler hook for processing an import batch.
	 *
	 * @since 1.0.0
	 */
	const BATCH_HOOK = 'ranklance_import_batch';

	/**
	 * Transient key tracking import state.
	 *
	 * @since 1.0.0
	 */
	const STATE_TRANSIENT = 'ranklance_import_state';

	/**
	 * Number of posts to process per batch.
	 *
	 * @since 1.0.0
	 */
	const BATCH_SIZE = 100;

	/**
	 * Returns the human-readable name of the source plugin.
	 *
	 * @since 1.0.0
	 *
	 * @return string Plugin display name (e.g. "Yoast SEO").
	 */
	abstract public function get_source_name(): string;

	/**
	 * Returns the source plugin's slug for identification.
	 *
	 * @since 1.0.0
	 *
	 * @return string Plugin slug (e.g. "yoast").
	 */
	abstract public function get_source_slug(): string;

	/**
	 * Returns the meta key mapping from source to Ranklance keys.
	 *
	 * Keys are Ranklance meta keys, values are source plugin meta keys.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, string> Mapping of ranklance_key => source_key.
	 */
	abstract protected function get_meta_map(): array;

	/**
	 * Checks whether the source plugin's data exists in the database.
	 *
	 * @since 1.0.0
	 *
	 * @return bool True if importable data is found.
	 */
	abstract public function has_data(): bool;

	/**
	 * Returns the count of posts with importable data.
	 *
	 * @since 1.0.0
	 *
	 * @return int Number of posts that have source plugin metadata.
	 */
	public function get_importable_count(): int {
		global $wpdb;

		$meta_map    = $this->get_meta_map();
		$source_keys = array_values( $meta_map );

		if ( empty( $source_keys ) ) {
			return 0;
		}

		$placeholders = implode( ',', array_fill( 0, count( $source_keys ), '%s' ) );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Dynamic placeholder count based on meta key array.
		// harness-ignore: wp-sql-prepare
		$count = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT( DISTINCT post_id ) FROM {$wpdb->postmeta} WHERE meta_key IN ( {$placeholders} )",
				...$source_keys
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare

		return $count;
	}

	/**
	 * Starts the import process by storing state and scheduling the first batch.
	 *
	 * Creates a backup snapshot of existing Ranklance meta for rollback,
	 * then begins processing posts in batches.
	 *
	 * @since 1.0.0
	 *
	 * @return int Total posts to import.
	 */
	public function start_import(): int {
		$total = $this->get_importable_count();

		if ( 0 === $total ) {
			return 0;
		}

		$state = array(
			'source'     => $this->get_source_slug(),
			'total'      => $total,
			'offset'     => 0,
			'imported'   => 0,
			'skipped'    => 0,
			'started_at' => current_time( 'mysql', true ),
			'status'     => 'running',
		);

		set_transient( self::STATE_TRANSIENT, $state, DAY_IN_SECONDS );

		// Store a rollback snapshot option.
		update_option( 'ranklance_import_rollback_source', $this->get_source_slug(), false );

		if ( function_exists( 'as_enqueue_async_action' ) ) {
			as_enqueue_async_action( self::BATCH_HOOK, array( $this->get_source_slug() ) );
		} else {
			// Fallback: process synchronously for small sites.
			$this->process_batch();
		}

		return $total;
	}

	/**
	 * Processes one batch of posts, importing their meta data.
	 *
	 * Reads the import state, fetches the next batch of post IDs that
	 * have source plugin meta, maps and copies values to Ranklance keys,
	 * and schedules the next batch if more remain.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function process_batch(): void {
		$state = get_transient( self::STATE_TRANSIENT );

		if ( false === $state || ! is_array( $state ) || 'running' !== $state['status'] ) {
			return;
		}

		$meta_map     = $this->get_meta_map();
		$source_keys  = array_values( $meta_map );
		$placeholders = implode( ',', array_fill( 0, count( $source_keys ), '%s' ) );
		$offset       = $state['offset'];

		global $wpdb;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Dynamic placeholder count for import batch.
		// harness-ignore: wp-sql-prepare
		$post_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT post_id FROM {$wpdb->postmeta}
				WHERE meta_key IN ( {$placeholders} )
				ORDER BY post_id ASC
				LIMIT %d OFFSET %d",
				...array_merge( $source_keys, array( self::BATCH_SIZE, $offset ) )
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare

		if ( empty( $post_ids ) ) {
			// Import complete.
			$state['status'] = 'completed';
			set_transient( self::STATE_TRANSIENT, $state, HOUR_IN_SECONDS );
			return;
		}

		foreach ( $post_ids as $post_id ) {
			$post_id    = absint( $post_id );
			$did_import = $this->import_post_meta( $post_id, $meta_map );

			if ( $did_import ) {
				++$state['imported'];
			} else {
				++$state['skipped'];
			}
		}

		$state['offset'] = $offset + self::BATCH_SIZE;
		set_transient( self::STATE_TRANSIENT, $state, DAY_IN_SECONDS );

		// Schedule next batch if more remain.
		if ( count( $post_ids ) >= self::BATCH_SIZE ) {
			if ( function_exists( 'as_enqueue_async_action' ) ) {
				as_enqueue_async_action( self::BATCH_HOOK, array( $this->get_source_slug() ) );
			} else {
				$this->process_batch();
			}
		} else {
			// Last batch was smaller than batch size — import complete.
			$state['status'] = 'completed';
			set_transient( self::STATE_TRANSIENT, $state, HOUR_IN_SECONDS );
		}
	}

	/**
	 * Imports meta data for a single post.
	 *
	 * For each mapping, reads the source meta value and writes it to
	 * the Ranklance meta key. Before the first write to a field, saves its
	 * old value as a backup for rollback. An empty backup means the field
	 * had no value, so rollback deletes the field.
	 *
	 * @since 1.0.0
	 * @since 2.2.0 Backs up empty fields too, and keeps the first backup on a re-import.
	 *
	 * @param int   $post_id  WordPress post ID.
	 * @param array $meta_map Mapping of ranklance_key => source_key.
	 * @return bool True if at least one value was imported.
	 */
	private function import_post_meta( int $post_id, array $meta_map ): bool {
		$imported = false;

		foreach ( $meta_map as $ranklance_key => $source_key ) {
			$source_value = get_post_meta( $post_id, $source_key, true );

			if ( '' === $source_value || false === $source_value ) {
				continue;
			}

			// Back up the value from before the first import, so rollback touches only
			// the posts an import wrote. An empty backup means "had no value".
			$backup_key = $ranklance_key . '_pre_import';
			if ( ! metadata_exists( 'post', $post_id, $backup_key ) ) {
				$existing = get_post_meta( $post_id, $ranklance_key, true );
				// get_post_meta() returns unslashed values; update_post_meta() unslashes again, so slash to keep backslashes.
				update_post_meta( $post_id, $backup_key, wp_slash( is_scalar( $existing ) ? (string) $existing : '' ) );
			}

			// Apply value transformations.
			$value = $this->transform_value( $ranklance_key, $source_value );

			update_post_meta( $post_id, $ranklance_key, wp_slash( $value ) );
			$imported = true;
		}

		return $imported;
	}

	/**
	 * Transforms a source value before storing in Ranklance meta.
	 *
	 * Subclasses can override to handle plugin-specific value formats
	 * (e.g. Yoast stores noindex as '1'/'2', Rank Math as 'noindex').
	 *
	 * @since 1.0.0
	 *
	 * @param string $ranklance_key The target Ranklance meta key.
	 * @param mixed  $value       The source value.
	 * @return mixed Transformed value.
	 */
	protected function transform_value( string $ranklance_key, $value ) {
		return $value;
	}

	/**
	 * Rolls back the import by restoring pre-import meta values.
	 *
	 * Finds all _pre_import backup meta entries, restores the original
	 * values, and deletes the backup entries. An empty backup deletes the
	 * field. Posts without a backup are not changed, so values typed by hand
	 * on posts outside the import stay.
	 *
	 * @since 1.0.0
	 * @since 2.2.0 Changes only posts that have a backup.
	 *
	 * @return int Number of posts rolled back.
	 */
	public function rollback(): int {
		global $wpdb;

		$meta_map = $this->get_meta_map();
		$count    = 0;

		foreach ( array_keys( $meta_map ) as $ranklance_key ) {
			$backup_key = $ranklance_key . '_pre_import';

			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bulk rollback read of postmeta backups; internal table, no core API.
			// harness-ignore: wp-sql-prepare
			$backups = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s",
					$backup_key
				),
				ARRAY_A
			);
			// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

			foreach ( $backups as $backup ) {
				$post_id = absint( $backup['post_id'] );
				if ( '' === (string) $backup['meta_value'] ) {
					delete_post_meta( $post_id, $ranklance_key );
				} else {
					// The raw DB value is unslashed; update_post_meta() unslashes again, so slash it to keep backslashes.
					update_post_meta( $post_id, $ranklance_key, wp_slash( $backup['meta_value'] ) );
				}
				delete_post_meta( $post_id, $backup_key );
				++$count;
			}
		}

		delete_transient( self::STATE_TRANSIENT );
		delete_option( 'ranklance_import_rollback_source' );

		return $count;
	}

	/**
	 * Returns the current import progress.
	 *
	 * @since 1.0.0
	 *
	 * @return array{source: string, total: int, imported: int, skipped: int, percent: int, status: string}|null
	 */
	public static function get_progress(): ?array {
		$state = get_transient( self::STATE_TRANSIENT );

		if ( false === $state || ! is_array( $state ) ) {
			return null;
		}

		$total = max( 1, $state['total'] );

		return array(
			'source'   => $state['source'],
			'total'    => $state['total'],
			'imported' => $state['imported'],
			'skipped'  => $state['skipped'],
			'percent'  => (int) round( ( ( $state['imported'] + $state['skipped'] ) / $total ) * 100 ),
			'status'   => $state['status'],
		);
	}
}
