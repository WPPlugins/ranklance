<?php
/**
 * AJAX handler for settings import operations.
 *
 * Provides endpoints for detecting available importers, starting
 * imports, polling progress, and rolling back.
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
 * Class Import_Ajax
 *
 * Registers AJAX endpoints for the import wizard UI:
 * - ranklance_detect_importers: scans for available SEO plugin data
 * - ranklance_start_import: begins importing from a selected source
 * - ranklance_import_progress: returns current import status
 * - ranklance_rollback_import: undoes the last import
 *
 * @since 1.0.0
 */
class Import_Ajax {

	/**
	 * Available importer instances keyed by slug.
	 *
	 * @since 1.0.0
	 * @var array<string, Importer>
	 */
	private array $importers = array();

	/**
	 * Constructs the handler and registers all available importers.
	 *
	 * @since 1.0.0
	 */
	public function __construct() {
		$this->importers = array(
			'yoast'    => new Yoast_Importer(),
			'rankmath' => new RankMath_Importer(),
			'aioseo'   => new AIOSEO_Importer(),
		);
	}

	/**
	 * Registers the admin-only AJAX action hooks.
	 *
	 * These fire only for authenticated admin-ajax requests, so they may be
	 * registered from an admin-only context. The Action Scheduler batch hook is
	 * registered separately via register_batch_hook() because it must exist in
	 * every request context (see that method).
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_action( 'wp_ajax_ranklance_detect_importers', array( $this, 'handle_detect' ) );
		add_action( 'wp_ajax_ranklance_start_import', array( $this, 'handle_start' ) );
		add_action( 'wp_ajax_ranklance_import_progress', array( $this, 'handle_progress' ) );
		add_action( 'wp_ajax_ranklance_rollback_import', array( $this, 'handle_rollback' ) );
	}

	/**
	 * Registers the Action Scheduler batch-processing callback.
	 *
	 * Import batches run under Action Scheduler, which executes in non-admin
	 * request contexts (WP-Cron / loopback, where is_admin() === false). This
	 * binding must therefore be registered unconditionally — not from the
	 * admin-only initializer — or background import batches after the first
	 * (admin-triggered) batch would have no handler and silently stall.
	 *
	 * @since 1.0.1
	 *
	 * @return void
	 */
	public function register_batch_hook(): void {
		add_action( Importer::BATCH_HOOK, array( $this, 'handle_batch' ) );
	}

	/**
	 * Detects which SEO plugins have importable data.
	 *
	 * @since 1.0.0
	 *
	 * @return void Sends JSON response.
	 */
	public function handle_detect(): void {
		check_ajax_referer( 'ranklance_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}

		$available = array();

		foreach ( $this->importers as $slug => $importer ) {
			if ( $importer->has_data() ) {
				$available[] = array(
					'slug'  => $slug,
					'name'  => $importer->get_source_name(),
					'count' => $importer->get_importable_count(),
				);
			}
		}

		wp_send_json_success( $available );
	}

	/**
	 * Starts an import from the specified source plugin.
	 *
	 * Expects 'source' parameter in the POST request.
	 *
	 * @since 1.0.0
	 *
	 * @return void Sends JSON response.
	 */
	public function handle_start(): void {
		check_ajax_referer( 'ranklance_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}

		$source = sanitize_key( wp_unslash( $_POST['source'] ?? '' ) );

		if ( empty( $source ) || ! isset( $this->importers[ $source ] ) ) {
			wp_send_json_error(
				array( 'message' => __( 'Invalid import source.', 'ranklance' ) )
			);
		}

		$importer = $this->importers[ $source ];
		$total    = $importer->start_import();

		if ( 0 === $total ) {
			wp_send_json_error(
				array( 'message' => __( 'No data found to import.', 'ranklance' ) )
			);
		}

		wp_send_json_success(
			array(
				'total'   => $total,
				'source'  => $importer->get_source_name(),
				'message' => sprintf(
					/* translators: 1: number of posts, 2: source plugin name */
					__( 'Importing %1$d posts from %2$s...', 'ranklance' ),
					$total,
					$importer->get_source_name()
				),
			)
		);
	}

	/**
	 * Returns the current import progress.
	 *
	 * @since 1.0.0
	 *
	 * @return void Sends JSON response.
	 */
	public function handle_progress(): void {
		check_ajax_referer( 'ranklance_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}

		$progress = Importer::get_progress();

		if ( null === $progress ) {
			wp_send_json_success( array( 'active' => false ) );
		} else {
			// The state is kept for an hour after the import ends, so only a running import is active.
			$progress['active'] = 'running' === $progress['status'];
			wp_send_json_success( $progress );
		}
	}

	/**
	 * Rolls back the last import.
	 *
	 * @since 1.0.0
	 *
	 * @return void Sends JSON response.
	 */
	public function handle_rollback(): void {
		check_ajax_referer( 'ranklance_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}

		$source = get_option( 'ranklance_import_rollback_source', '' );

		if ( empty( $source ) || ! isset( $this->importers[ $source ] ) ) {
			wp_send_json_error(
				array( 'message' => __( 'No import to roll back.', 'ranklance' ) )
			);
		}

		$importer    = $this->importers[ $source ];
		$rolled_back = $importer->rollback();

		wp_send_json_success(
			array(
				'rolled_back' => $rolled_back,
				'message'     => sprintf(
					/* translators: %d: number of posts restored */
					__( 'Rolled back %d posts to their previous state.', 'ranklance' ),
					$rolled_back
				),
			)
		);
	}

	/**
	 * Handles the Action Scheduler batch processing callback.
	 *
	 * Receives the source slug as a parameter, instantiates the
	 * correct importer, and processes the next batch.
	 *
	 * @since 1.0.0
	 *
	 * @param string $source_slug The importer slug.
	 * @return void
	 */
	public function handle_batch( string $source_slug ): void {
		if ( ! isset( $this->importers[ $source_slug ] ) ) {
			return;
		}

		$this->importers[ $source_slug ]->process_batch();
	}
}
