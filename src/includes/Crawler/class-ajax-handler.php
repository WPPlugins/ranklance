<?php
/**
 * AJAX handler for crawler and audit report operations.
 *
 * Registers wp_ajax hooks for starting crawls, polling progress,
 * and retrieving audit report data. All endpoints require the
 * manage_options capability and verify nonces.
 *
 * @package Ranklance\Crawler
 * @since   1.0.0
 */

declare( strict_types=1 );
namespace Ranklance\Crawler;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


/**
 * Class Ajax_Handler
 *
 * Provides AJAX endpoints for the audit admin page:
 * - ranklance_start_crawl: triggers a new site crawl
 * - ranklance_crawl_progress: returns current crawl status
 * - ranklance_audit_summary: returns the audit report summary
 * - ranklance_audit_issues: returns grouped issues list
 * - ranklance_issue_pages: returns pages affected by a specific issue
 *
 * @since 1.0.0
 */
class Ajax_Handler {

	/**
	 * Crawler instance for triggering and monitoring crawls.
	 *
	 * @since 1.0.0
	 * @var Crawler
	 */
	private Crawler $crawler;

	/**
	 * Audit report data provider.
	 *
	 * @since 1.0.0
	 * @var Audit_Report
	 */
	private Audit_Report $report;

	/**
	 * Constructs the handler with crawler and report dependencies.
	 *
	 * @since 1.0.0
	 *
	 * @param Crawler      $crawler The crawler instance.
	 * @param Audit_Report $report  The audit report provider.
	 */
	public function __construct( Crawler $crawler, Audit_Report $report ) {
		$this->crawler = $crawler;
		$this->report  = $report;
	}

	/**
	 * Registers AJAX action hooks.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_action( 'wp_ajax_ranklance_start_crawl', array( $this, 'handle_start_crawl' ) );
		add_action( 'wp_ajax_ranklance_cancel_crawl', array( $this, 'handle_cancel_crawl' ) );
		add_action( 'wp_ajax_ranklance_resume_crawl', array( $this, 'handle_resume_crawl' ) );
		add_action( 'wp_ajax_ranklance_crawl_progress', array( $this, 'handle_crawl_progress' ) );
		add_action( 'wp_ajax_ranklance_audit_summary', array( $this, 'handle_audit_summary' ) );
		add_action( 'wp_ajax_ranklance_audit_issues', array( $this, 'handle_audit_issues' ) );
		add_action( 'wp_ajax_ranklance_issue_pages', array( $this, 'handle_issue_pages' ) );
	}

	/**
	 * Starts a new site crawl.
	 *
	 * Verifies nonce and capability, checks no crawl is already running,
	 * then triggers the crawl and returns the total URL count.
	 *
	 * @since 1.0.0
	 *
	 * @return void Sends JSON response and dies.
	 */
	public function handle_start_crawl(): void {
		check_ajax_referer( 'ranklance_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				array( 'message' => __( 'You do not have permission to run audits.', 'ranklance' ) ),
				403
			);
		}

		if ( $this->crawler->is_crawling() ) {
			wp_send_json_error(
				array( 'message' => __( 'A crawl is already in progress.', 'ranklance' ) )
			);
		}

		$total = $this->crawler->start_crawl();

		if ( 0 === $total ) {
			wp_send_json_error(
				array( 'message' => __( 'No published content found to crawl.', 'ranklance' ) )
			);
		}

		wp_send_json_success(
			array(
				'total'   => $total,
				'message' => sprintf(
					/* translators: %d: number of pages */
					__( 'Crawl started: %d pages queued for analysis.', 'ranklance' ),
					$total
				),
			)
		);
	}

	/**
	 * Cancels an in-progress crawl, preserving partial results.
	 *
	 * @since 2.0.0
	 *
	 * @return void Sends JSON response and dies.
	 */
	public function handle_cancel_crawl(): void {
		check_ajax_referer( 'ranklance_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}

		if ( ! $this->crawler->cancel_crawl() ) {
			wp_send_json_error(
				array( 'message' => __( 'No crawl is in progress to cancel.', 'ranklance' ) )
			);
		}

		$state = $this->crawler->get_crawl_state();

		wp_send_json_success(
			array(
				'message'   => __( 'Audit cancelled. Partial results are available.', 'ranklance' ),
				'completed' => $state['completed'] ?? 0,
				'total'     => $state['total'] ?? 0,
			)
		);
	}

	/**
	 * Resumes a previously cancelled crawl from the last completed batch.
	 *
	 * @since 2.0.0
	 *
	 * @return void Sends JSON response and dies.
	 */
	public function handle_resume_crawl(): void {
		check_ajax_referer( 'ranklance_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}

		if ( ! $this->crawler->resume_crawl() ) {
			wp_send_json_error(
				array( 'message' => __( 'No cancelled crawl to resume.', 'ranklance' ) )
			);
		}

		wp_send_json_success(
			array( 'message' => __( 'Audit resumed.', 'ranklance' ) )
		);
	}

	/**
	 * Returns the current crawl progress.
	 *
	 * @since 1.0.0
	 *
	 * @return void Sends JSON response and dies.
	 */
	public function handle_crawl_progress(): void {
		check_ajax_referer( 'ranklance_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}

		$progress = $this->crawler->get_progress();

		if ( null === $progress ) {
			// Surface a cancelled run so the UI can offer Resume / Start Over.
			$state = $this->crawler->get_crawl_state();

			if ( null !== $state && 'cancelled' === $state['status'] ) {
				wp_send_json_success(
					array(
						'crawling'  => false,
						'cancelled' => true,
						'total'     => $state['total'],
						'completed' => $state['completed'],
						'percent'   => $state['percent'],
						'message'   => __( 'Audit cancelled. Partial results available.', 'ranklance' ),
					)
				);
			}

			wp_send_json_success(
				array(
					'crawling' => false,
					'message'  => __( 'No crawl in progress.', 'ranklance' ),
				)
			);
		} else {
			wp_send_json_success(
				array(
					'crawling'  => true,
					'total'     => $progress['total'],
					'completed' => $progress['completed'],
					'errors'    => $progress['errors'],
					'percent'   => $progress['percent'],
				)
			);
		}
	}

	/**
	 * Returns the audit report summary.
	 *
	 * @since 1.0.0
	 *
	 * @return void Sends JSON response and dies.
	 */
	public function handle_audit_summary(): void {
		check_ajax_referer( 'ranklance_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}

		wp_send_json_success( $this->report->get_summary() );
	}

	/**
	 * Returns grouped issues for the audit report.
	 *
	 * @since 1.0.0
	 *
	 * @return void Sends JSON response and dies.
	 */
	public function handle_audit_issues(): void {
		check_ajax_referer( 'ranklance_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}

		$issues = $this->report->get_issues_grouped();

		// Add human-readable labels.
		foreach ( $issues as &$issue ) {
			$issue['label'] = Audit_Report::get_issue_label( $issue['type'] );
			$issue['badge'] = Audit_Report::get_severity_class( $issue['severity'] );
		}

		wp_send_json_success( $issues );
	}

	/**
	 * Returns pages affected by a specific issue type.
	 *
	 * Expects 'issue_type' parameter in the request.
	 *
	 * @since 1.0.0
	 *
	 * @return void Sends JSON response and dies.
	 */
	public function handle_issue_pages(): void {
		check_ajax_referer( 'ranklance_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}

		$issue_type = sanitize_text_field( wp_unslash( $_GET['issue_type'] ?? '' ) );

		if ( empty( $issue_type ) ) {
			wp_send_json_error(
				array( 'message' => __( 'Issue type is required.', 'ranklance' ) )
			);
		}

		$pages = $this->report->get_pages_by_issue(
			$issue_type,
			Audit_Report::MAX_AFFECTED_URLS
		);

		wp_send_json_success( $pages );
	}
}
