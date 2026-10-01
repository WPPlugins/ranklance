<?php
/**
 * Generic Action Scheduler batch processor with progress tracking.
 *
 * Agents that need to process large sets of posts (weekly full-site audits)
 * use this to split work into Action Scheduler ticks, each processing a
 * configurable batch size based on the hosting profile.
 *
 * @package Ranklance\Shared
 * @since   1.1.0
 */

declare( strict_types=1 );
namespace Ranklance\Shared;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Ranklance\Settings;
use Ranklance\Shared\Concurrent_Queue_Manager;

/**
 * Class Batch_Processor
 *
 * @since 1.1.0
 */
class Batch_Processor {

	/**
	 * Action Scheduler group for batch jobs.
	 *
	 * @since 1.1.0
	 */
	const GROUP = 'ranklance-batch';

	/**
	 * Batch sizes per hosting profile as defined in the spec.
	 *
	 * @since 1.1.0
	 * @var array<string, int>
	 */
	const BATCH_SIZES = array(
		'shared'    => 25,
		'vps'       => 50,
		'dedicated' => 100,
	);

	/**
	 * Plugin settings instance.
	 *
	 * @since 1.1.0
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Unique identifier for this batch job.
	 *
	 * @since 1.1.0
	 * @var string
	 */
	private string $batch_key;

	/**
	 * The Action Scheduler hook name for processing a single batch.
	 *
	 * @since 1.1.0
	 * @var string
	 */
	private string $hook;

	/**
	 * Callback that processes a single batch of items.
	 *
	 * Receives an array of items (e.g., post IDs) and returns void.
	 *
	 * @since 1.1.0
	 * @var callable
	 */
	private $processor;

	/**
	 * Default memory usage threshold percentage above which processing pauses.
	 *
	 * @since 1.5.0
	 */
	const DEFAULT_MEMORY_THRESHOLD_PCT = 85;

	/**
	 * Fallback memory limit in bytes when ini_get('memory_limit') is indeterminate.
	 *
	 * @since 1.5.0
	 */
	const FALLBACK_MEMORY_BYTES = 134217728; // 128 MB

	/**
	 * Constructs a batch processor.
	 *
	 * @since 1.1.0
	 *
	 * @param Settings $settings  Plugin settings.
	 * @param string   $batch_key Unique key identifying this batch type.
	 * @param callable $processor Callback processing an array of items per tick.
	 */
	public function __construct( Settings $settings, string $batch_key, callable $processor ) {
		$this->settings  = $settings;
		$this->batch_key = sanitize_key( $batch_key );
		$this->hook      = 'ranklance_batch_' . $this->batch_key;
		$this->processor = $processor;
	}

	/**
	 * Registers the Action Scheduler callback for this batch type.
	 *
	 * @since 1.1.0
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( $this->hook, array( $this, 'process_tick' ), 10, 1 );
	}

	/**
	 * Enqueues all items for batch processing.
	 *
	 * Splits the items into chunks based on the hosting profile batch size
	 * and schedules each chunk as a separate Action Scheduler action.
	 *
	 * @since 1.1.0
	 *
	 * @param array $items Items to process (e.g., post IDs).
	 * @return int Number of batch actions scheduled.
	 */
	public function enqueue( array $items ): int {
		if ( ! function_exists( 'as_enqueue_async_action' ) ) {
			return 0;
		}

		$batch_size = $this->get_batch_size();
		$chunks     = array_chunk( $items, $batch_size );
		$scheduled  = 0;

		foreach ( $chunks as $chunk ) {
			as_enqueue_async_action(
				$this->hook,
				array( $chunk ),
				Concurrent_Queue_Manager::next_group()
			);
			++$scheduled;
		}

		$this->update_progress( count( $items ), 0 );

		return $scheduled;
	}

	/**
	 * Checks whether current PHP memory usage is within safe limits.
	 *
	 * Returns false when memory usage already exceeds $threshold_pct percent of
	 * the configured memory_limit. Callers should stop processing the current
	 * batch and reschedule remaining items when this returns false.
	 *
	 * @since 1.5.0
	 *
	 * @param int $threshold_pct Percentage of memory_limit at which to pause (default 85).
	 * @return bool True if memory usage is within the threshold, false if limit exceeded.
	 */
	public function check_memory_before_item( int $threshold_pct = self::DEFAULT_MEMORY_THRESHOLD_PCT ): bool {
		$limit_bytes = $this->get_memory_limit_bytes();

		if ( $limit_bytes <= 0 ) {
			// Can't determine limit — assume safe to continue.
			return true;
		}

		$threshold_pct = max( 1, min( 99, $threshold_pct ) );
		$used          = memory_get_usage( true );

		return $used < (int) ( $limit_bytes * $threshold_pct / 100 );
	}

	/**
	 * Processes a single batch tick with memory safety checks.
	 *
	 * Iterates items individually so it can stop mid-batch when memory is low,
	 * rescheduling remaining items as a new async action.
	 *
	 * @since 1.1.0
	 * @since 1.5.0 Added per-item memory safety check.
	 *
	 * @param array $items Items in this batch chunk.
	 * @return void
	 */
	public function process_tick( array $items ): void {
		$remaining = array();

		foreach ( $items as $index => $item ) {
			if ( ! $this->check_memory_before_item() ) {
				// Memory threshold exceeded — reschedule the rest of this chunk.
				$remaining = array_values( array_slice( $items, $index ) );
				break;
			}

			call_user_func( $this->processor, array( $item ) );
		}

		if ( ! empty( $remaining ) && function_exists( 'as_enqueue_async_action' ) ) {
			as_enqueue_async_action( $this->hook, array( $remaining ), Concurrent_Queue_Manager::next_group() );
		}

		// Update progress.
		$processed_count = count( $items ) - count( $remaining );
		$progress        = get_option( 'ranklance_batch_progress_' . $this->batch_key, array() );
		$processed       = ( $progress['processed'] ?? 0 ) + $processed_count;
		$this->update_progress( $progress['total'] ?? $processed, $processed );
	}

	/**
	 * Returns the PHP memory_limit in bytes, with a safe fallback.
	 *
	 * Handles shorthand notation (128M, 256M, 1G etc.) from php.ini.
	 * Returns -1 if the limit is configured as -1 (unlimited), which callers
	 * treat as "always safe."
	 *
	 * @since 1.5.0
	 *
	 * @return int Memory limit in bytes, or self::FALLBACK_MEMORY_BYTES on parse failure.
	 */
	private function get_memory_limit_bytes(): int {
		$raw = ini_get( 'memory_limit' );

		if ( false === $raw || '' === $raw ) {
			return self::FALLBACK_MEMORY_BYTES;
		}

		$raw = trim( $raw );

		// Unlimited — callers treat <= 0 as "always safe."
		if ( '-1' === $raw ) {
			return -1;
		}

		$unit  = strtolower( substr( $raw, -1 ) );
		$value = (int) $raw;

		switch ( $unit ) {
			case 'g':
				$value *= 1024 * 1024 * 1024;
				break;
			case 'm':
				$value *= 1024 * 1024;
				break;
			case 'k':
				$value *= 1024;
				break;
		}

		return $value > 0 ? $value : self::FALLBACK_MEMORY_BYTES;
	}

	/**
	 * Returns the current batch progress.
	 *
	 * @since 1.1.0
	 *
	 * @return array{total: int, processed: int, percent: float}
	 */
	public function get_progress(): array {
		$progress  = get_option( 'ranklance_batch_progress_' . $this->batch_key, array() );
		$total     = $progress['total'] ?? 0;
		$processed = $progress['processed'] ?? 0;
		$percent   = $total > 0 ? round( ( $processed / $total ) * 100, 1 ) : 0.0;

		return array(
			'total'     => $total,
			'processed' => $processed,
			'percent'   => $percent,
		);
	}

	/**
	 * Returns the batch size for the current hosting profile.
	 *
	 * @since 1.1.0
	 *
	 * @return int Items per batch tick.
	 */
	private function get_batch_size(): int {
		$profile = $this->settings->get( 'general.hosting_profile', 'shared' );
		return self::BATCH_SIZES[ $profile ] ?? self::BATCH_SIZES['shared'];
	}

	/**
	 * Persists batch progress to wp_options.
	 *
	 * @since 1.1.0
	 *
	 * @param int $total     Total items to process.
	 * @param int $processed Items processed so far.
	 * @return void
	 */
	private function update_progress( int $total, int $processed ): void {
		update_option(
			'ranklance_batch_progress_' . $this->batch_key,
			array(
				'total'     => $total,
				'processed' => $processed,
			),
			false
		);
	}
}
