<?php
/**
 * Redirect manager admin actions (server-rendered, no JS).
 *
 * Handles the add/delete/import/export form submissions on the Redirects admin
 * page via admin-post, mirroring the pattern the 404 monitor already uses. The
 * page itself is rendered by templates/admin/redirects.php.
 *
 * @package Ranklance\Admin
 * @since   2.2.0
 */

declare( strict_types=1 );

namespace Ranklance\Admin;

use Ranklance\SEO\Redirect_Manager;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Redirect_Admin
 *
 * @since 2.2.0
 */
class Redirect_Admin {

	/**
	 * Shared nonce action for every redirect form.
	 *
	 * @since 2.2.0
	 */
	const NONCE_ACTION = 'ranklance_redirects';

	/**
	 * Transient prefix for a one-shot detail message shown after an action.
	 *
	 * @since 2.2.0
	 */
	const NOTICE_TRANSIENT = 'ranklance_redirect_notice_';

	/**
	 * The redirect engine/data store.
	 *
	 * @since 2.2.0
	 * @var Redirect_Manager
	 */
	private Redirect_Manager $manager;

	/**
	 * Constructor.
	 *
	 * @since 2.2.0
	 *
	 * @param Redirect_Manager $manager Redirect manager instance.
	 */
	public function __construct( Redirect_Manager $manager ) {
		$this->manager = $manager;
	}

	/**
	 * Registers the admin-post action handlers.
	 *
	 * @since 2.2.0
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_action( 'admin_post_ranklance_redirect_add', array( $this, 'handle_add' ) );
		add_action( 'admin_post_ranklance_redirect_delete', array( $this, 'handle_delete' ) );
		add_action( 'admin_post_ranklance_redirect_import', array( $this, 'handle_import' ) );
		add_action( 'admin_post_ranklance_redirect_export', array( $this, 'handle_export' ) );
	}

	/**
	 * Verifies capability and nonce for every incoming form, or dies.
	 *
	 * @since 2.2.0
	 *
	 * @return void
	 */
	private function guard(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to manage redirects.', 'ranklance' ) );
		}
		check_admin_referer( self::NONCE_ACTION );
	}

	/**
	 * Handles the "Add redirect" form.
	 *
	 * @since 2.2.0
	 *
	 * @return void
	 */
	public function handle_add(): void {
		$this->guard();

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified in guard().
		$source      = isset( $_POST['source_path'] ) ? sanitize_text_field( wp_unslash( $_POST['source_path'] ) ) : '';
		$target      = isset( $_POST['target_url'] ) ? esc_url_raw( wp_unslash( $_POST['target_url'] ) ) : '';
		$status_code = isset( $_POST['status_code'] ) ? absint( $_POST['status_code'] ) : 301;
		$is_regex    = '' !== sanitize_text_field( wp_unslash( $_POST['is_regex'] ?? '' ) );
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		$result = $this->manager->add_redirect( $source, $target, $status_code, $is_regex );

		if ( is_wp_error( $result ) ) {
			$this->set_notice( $result->get_error_message() );
			$this->redirect_back( 'error' );
		}

		$this->redirect_back( 'added' );
	}

	/**
	 * Handles a per-row "Delete" form.
	 *
	 * @since 2.2.0
	 *
	 * @return void
	 */
	public function handle_delete(): void {
		$this->guard();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in guard().
		$source  = isset( $_POST['source_path'] ) ? sanitize_text_field( wp_unslash( $_POST['source_path'] ) ) : '';
		$deleted = '' !== $source && $this->manager->delete_redirect( $source );

		$this->redirect_back( $deleted ? 'deleted' : 'error' );
	}

	/**
	 * Handles the CSV import form.
	 *
	 * @since 2.2.0
	 *
	 * @return void
	 */
	public function handle_import(): void {
		$this->guard();

		// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotValidated -- Nonce verified in guard(); existence checked here, path sanitized below.
		if ( empty( $_FILES['csv_file'] ) || UPLOAD_ERR_OK !== (int) ( $_FILES['csv_file']['error'] ?? UPLOAD_ERR_NO_FILE ) ) {
			$this->set_notice( __( 'No valid CSV file uploaded.', 'ranklance' ) );
			$this->redirect_back( 'error' );
		}

		$tmp = isset( $_FILES['csv_file']['tmp_name'] ) ? sanitize_text_field( wp_unslash( $_FILES['csv_file']['tmp_name'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotValidated
		$res = $this->manager->import_csv( $tmp );

		$this->set_notice(
			sprintf(
				/* translators: 1: imported count, 2: skipped count, 3: chain-conflict count */
				__( 'Import complete: %1$d added, %2$d skipped, %3$d chain conflicts.', 'ranklance' ),
				$res['imported'],
				$res['skipped'],
				$res['chains']
			)
		);
		$this->redirect_back( 'imported' );
	}

	/**
	 * Streams all rules as a downloadable CSV, then exits.
	 *
	 * @since 2.2.0
	 *
	 * @return void
	 */
	public function handle_export(): void {
		$this->guard();

		$csv = $this->manager->export_csv();

		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="ranklance-redirects-' . gmdate( 'Y-m-d' ) . '.csv"' );
		header( 'Pragma: no-cache' );
		header( 'Expires: 0' );

		// harness-ignore: wp-output-escaping -- CSV body streamed as text/csv; no HTML context.
		echo $csv; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV body; no HTML context.
		exit;
	}

	/**
	 * Stores a one-shot detail message for the current user.
	 *
	 * @since 2.2.0
	 *
	 * @param string $message Message to show once on the redirect page.
	 * @return void
	 */
	private function set_notice( string $message ): void {
		set_transient( self::NOTICE_TRANSIENT . get_current_user_id(), $message, MINUTE_IN_SECONDS );
	}

	/**
	 * Redirects back to the Redirects admin page with a status code, then exits.
	 *
	 * @since 2.2.0
	 *
	 * @param string $notice Short status slug (added|deleted|imported|error).
	 * @return void
	 */
	private function redirect_back( string $notice ): void {
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'                      => 'ranklance-redirects',
					'ranklance_redirect_notice' => $notice,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}
}
