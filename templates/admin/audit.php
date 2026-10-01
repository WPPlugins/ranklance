<?php
/**
 * Audit admin page template.
 *
 * Displays technical SEO audit results with severity-classified findings.
 * Data is loaded via AJAX from the Audit_Report data provider. The crawl
 * can be triggered from this page with real-time progress updates.
 *
 * @package Ranklance
 * @since   1.0.0
 *
 * @var \Ranklance\Settings $settings Plugin settings instance.
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template file; variables are passed in scope, not true globals.

if ( ! current_user_can( 'edit_others_posts' ) ) {
	wp_die( esc_html__( 'You do not have permission to access this page.', 'ranklance' ) );
}

// Editors view the report read-only; running/cancelling audits is admin-only.
$ranklance_can_manage = current_user_can( 'manage_options' );

$report      = new \Ranklance\Crawler\Audit_Report();
$summary     = $report->get_summary();
$issues      = $report->get_issues_grouped();
$site_checks = $report->get_site_check_findings();

$has_data = ( $summary['total_pages'] > 0 );
?>
<div class="wrap ranklance-wrap">
	<h1><?php esc_html_e( 'Technical SEO Audit', 'ranklance' ); ?></h1>

	<?php // Crawl controls (admins only — Editors get a read-only report). ?>
	<?php if ( $ranklance_can_manage ) : ?>
	<div class="ranklance-card ranklance-audit-controls">
		<div class="ranklance-audit-actions">
			<button type="button" class="button button-primary" id="ranklance-run-audit">
				<?php esc_html_e( 'Run Audit', 'ranklance' ); ?>
			</button>
			<button type="button" class="button" id="ranklance-cancel-audit" hidden>
				<?php esc_html_e( 'Cancel Audit', 'ranklance' ); ?>
			</button>
			<span id="ranklance-crawl-status" class="ranklance-status-pill" hidden>
				<svg class="ranklance-spinner" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
					<path d="M21 12a9 9 0 1 1-6.219-8.56" />
				</svg>
				<span class="ranklance-status-text"><?php esc_html_e( 'Crawling…', 'ranklance' ); ?></span>
			</span>
			<?php
			if ( $has_data && ! empty( $summary['last_crawled'] ) ) :
				$last_crawled_ts = strtotime( $summary['last_crawled'] );
				if ( false !== $last_crawled_ts ) :
					?>
				<span class="ranklance-last-crawled">
					<?php
					printf(
						/* translators: %s: human-readable time difference */
						esc_html__( 'Last crawled %s ago', 'ranklance' ),
						esc_html( human_time_diff( $last_crawled_ts ) )
					);
					?>
				</span>
					<?php
				endif;
			endif;
			?>
		</div>
		<div id="ranklance-crawl-progress" hidden>
			<div class="ranklance-progress-head">
				<span class="ranklance-progress-text"></span>
				<span class="ranklance-progress-pct"></span>
			</div>
			<div class="ranklance-progress-bar">
				<div class="ranklance-progress-fill"></div>
			</div>
		</div>
		<?php // Cancellation banner: shown by JS when a crawl is cancelled with partial results. ?>
		<div id="ranklance-crawl-cancelled" class="notice notice-warning inline" hidden>
			<p class="ranklance-cancelled-text"></p>
			<p>
				<button type="button" class="button button-primary" id="ranklance-resume-audit"><?php esc_html_e( 'Resume', 'ranklance' ); ?></button>
				<button type="button" class="button" id="ranklance-startover-audit"><?php esc_html_e( 'Start Over', 'ranklance' ); ?></button>
			</p>
		</div>
	</div>
	<?php endif; // End crawl controls (manage_options). ?>

	<?php
	// Site-wide technical checks (read-only) produced by the Technical SEO
	// Auditor agent. Maps a finding priority to an existing badge class.
	$ranklance_priority_badge = static function ( string $priority ): string {
		switch ( $priority ) {
			case 'critical':
				return 'ranklance-badge-critical';
			case 'high':
			case 'warning':
				return 'ranklance-badge-warning';
			default:
				return 'ranklance-badge-info';
		}
	};
	?>
	<div class="ranklance-card ranklance-site-checks">
		<h2><?php esc_html_e( 'Site-wide Technical Checks', 'ranklance' ); ?></h2>
		<p class="description">
			<?php esc_html_e( 'Site-level checks: crawl errors, Core Web Vitals, index coverage, redirect chains, duplicate meta, and sitemap consistency.', 'ranklance' ); ?>
		</p>

		<?php if ( '' === $site_checks['run_at'] ) : ?>
			<p><?php esc_html_e( 'No site-wide checks have run yet.', 'ranklance' ); ?></p>
		<?php else : ?>
			<?php
			$ranklance_checks_ts = strtotime( $site_checks['run_at'] );
			if ( false !== $ranklance_checks_ts ) :
				?>
				<p class="ranklance-last-crawled">
					<?php
					printf(
						/* translators: %s: human-readable time difference */
						esc_html__( 'Last run %s ago', 'ranklance' ),
						esc_html( human_time_diff( $ranklance_checks_ts ) )
					);
					?>
				</p>
			<?php endif; ?>

			<?php if ( empty( $site_checks['findings'] ) ) : ?>
				<p><?php esc_html_e( 'No site-wide issues found. ✓', 'ranklance' ); ?></p>
			<?php else : ?>
				<ul class="ranklance-site-checks-list">
					<?php foreach ( $site_checks['findings'] as $ranklance_finding ) : ?>
						<li>
							<span class="ranklance-badge <?php echo esc_attr( $ranklance_priority_badge( $ranklance_finding['priority'] ) ); ?>">
								<?php echo esc_html( ucfirst( $ranklance_finding['priority'] ) ); ?>
							</span>
							<?php echo esc_html( $ranklance_finding['human_summary'] ); ?>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		<?php endif; ?>

		<?php if ( $ranklance_can_manage ) : ?>
			<p>
				<button type="button" class="button ranklance-run-agent" data-agent="technical_seo_auditor">
					<?php esc_html_e( 'Run Site Checks', 'ranklance' ); ?>
				</button>
				<span class="description"><?php esc_html_e( 'Runs in the background — refresh this page in a moment to see results.', 'ranklance' ); ?></span>
			</p>
		<?php endif; ?>
	</div>

	<?php
	// Stale-data warning: latest audit older than 30 days.
	if ( $has_data && ! empty( $summary['last_crawled'] ) ) :
		$ranklance_crawled_ts = strtotime( $summary['last_crawled'] );
		if ( false !== $ranklance_crawled_ts && ( time() - $ranklance_crawled_ts ) > ( 30 * DAY_IN_SECONDS ) ) :
			$ranklance_days_old = (int) floor( ( time() - $ranklance_crawled_ts ) / DAY_IN_SECONDS );
			?>
			<div class="notice notice-warning inline ranklance-stale-audit">
				<p>
					<?php
					printf(
						/* translators: %d: number of days since the last audit */
						esc_html__( 'This report was generated %d days ago. Run a new audit for current results.', 'ranklance' ),
						absint( $ranklance_days_old )
					);
					?>
					<?php if ( $ranklance_can_manage ) : ?>
						<button type="button" class="button button-small" id="ranklance-run-audit-stale"><?php esc_html_e( 'Run New Audit', 'ranklance' ); ?></button>
					<?php endif; ?>
				</p>
			</div>
			<?php
		endif;
	endif;
	?>

	<?php if ( $has_data ) : ?>

		<?php // Summary cards. ?>
		<div class="ranklance-summary-grid">
			<div class="ranklance-card ranklance-summary-card">
				<h3><?php esc_html_e( 'Pages Audited', 'ranklance' ); ?></h3>
				<div class="ranklance-stat"><?php echo esc_html( (string) $summary['total_pages'] ); ?></div>
			</div>
			<div class="ranklance-card ranklance-summary-card">
				<h3><?php esc_html_e( 'Technical Score', 'ranklance' ); ?></h3>
				<?php
				$donut_size     = 120;
				$donut_stroke   = 10;
				$donut_value    = (string) $summary['avg_technical_score'];
				$donut_sub      = '';
				$donut_segments = array(
					array(
						'value' => $summary['avg_technical_score'] / 100,
						'class' => \Ranklance\Crawler\Audit_Report::get_score_band_class( (int) $summary['avg_technical_score'] ),
					),
				);
				require RANKLANCE_PLUGIN_DIR . 'templates/admin/partials/donut.php';
				?>
			</div>
			<div class="ranklance-card ranklance-summary-card">
				<h3><?php esc_html_e( 'Content Score', 'ranklance' ); ?></h3>
				<?php
				$donut_size     = 120;
				$donut_stroke   = 10;
				$donut_value    = (string) $summary['avg_content_score'];
				$donut_sub      = '';
				$donut_segments = array(
					array(
						'value' => $summary['avg_content_score'] / 100,
						'class' => \Ranklance\Crawler\Audit_Report::get_score_band_class( (int) $summary['avg_content_score'] ),
					),
				);
				require RANKLANCE_PLUGIN_DIR . 'templates/admin/partials/donut.php';
				?>
			</div>
			<div class="ranklance-card ranklance-summary-card">
				<h3><?php esc_html_e( 'Issues Found', 'ranklance' ); ?></h3>
				<div class="ranklance-issue-counts">
					<?php if ( $summary['issues_critical'] > 0 ) : ?>
						<span class="ranklance-badge ranklance-badge-critical"><?php echo esc_html( (string) $summary['issues_critical'] ); ?> <?php esc_html_e( 'Critical', 'ranklance' ); ?></span>
					<?php endif; ?>
					<?php if ( $summary['issues_warning'] > 0 ) : ?>
						<span class="ranklance-badge ranklance-badge-warning"><?php echo esc_html( (string) $summary['issues_warning'] ); ?> <?php esc_html_e( 'Warning', 'ranklance' ); ?></span>
					<?php endif; ?>
					<?php if ( $summary['issues_info'] > 0 ) : ?>
						<span class="ranklance-badge ranklance-badge-info"><?php echo esc_html( (string) $summary['issues_info'] ); ?> <?php esc_html_e( 'Info', 'ranklance' ); ?></span>
					<?php endif; ?>
				</div>
			</div>
		</div>

		<?php // Page health distribution. ?>
		<div class="ranklance-card">
			<h2><?php esc_html_e( 'Page Health Distribution', 'ranklance' ); ?></h2>
			<div class="ranklance-health">
				<div class="ranklance-health-chart">
					<?php
					$health_total   = max( 1, (int) $summary['total_pages'] );
					$donut_size     = 160;
					$donut_stroke   = 16;
					$donut_value    = (string) $summary['total_pages'];
					$donut_sub      = __( 'Total Pages', 'ranklance' );
					$donut_segments = array(
						array(
							'value' => $summary['pages_good'] / $health_total,
							'class' => 'is-good',
						),
						array(
							'value' => $summary['pages_needs_work'] / $health_total,
							'class' => 'is-warn',
						),
						array(
							'value' => $summary['pages_poor'] / $health_total,
							'class' => 'is-poor',
						),
					);
					require RANKLANCE_PLUGIN_DIR . 'templates/admin/partials/donut.php';
					?>
				</div>
				<div class="ranklance-health-table">
					<table class="ranklance-table">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Status', 'ranklance' ); ?></th>
								<th class="ranklance-num"><?php esc_html_e( 'Pages', 'ranklance' ); ?></th>
								<th><?php esc_html_e( 'Score Range', 'ranklance' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<tr>
								<td><span class="ranklance-badge ranklance-badge-good"><?php esc_html_e( 'Good', 'ranklance' ); ?></span></td>
								<td class="ranklance-num"><?php echo esc_html( (string) $summary['pages_good'] ); ?></td>
								<td><?php esc_html_e( '80-100', 'ranklance' ); ?></td>
							</tr>
							<tr>
								<td><span class="ranklance-badge ranklance-badge-warning"><?php esc_html_e( 'Needs Work', 'ranklance' ); ?></span></td>
								<td class="ranklance-num"><?php echo esc_html( (string) $summary['pages_needs_work'] ); ?></td>
								<td><?php esc_html_e( '50-79', 'ranklance' ); ?></td>
							</tr>
							<tr>
								<td><span class="ranklance-badge ranklance-badge-critical"><?php esc_html_e( 'Poor', 'ranklance' ); ?></span></td>
								<td class="ranklance-num"><?php echo esc_html( (string) $summary['pages_poor'] ); ?></td>
								<td><?php esc_html_e( '0-49', 'ranklance' ); ?></td>
							</tr>
						</tbody>
					</table>
				</div>
			</div>
		</div>

		<?php // Issues list. ?>
		<?php if ( ! empty( $issues ) ) : ?>
			<div class="ranklance-card">
				<h2><?php esc_html_e( 'Issues Found', 'ranklance' ); ?></h2>
				<p class="description"><?php esc_html_e( 'Select an issue to see how to fix it and which pages are affected.', 'ranklance' ); ?></p>

				<?php // Severity filter tabs. ?>
				<div class="ranklance-severity-tabs" role="tablist">
					<button type="button" class="ranklance-severity-tab is-active" data-severity="all" aria-selected="true">
						<?php esc_html_e( 'All', 'ranklance' ); ?>
					</button>
					<button type="button" class="ranklance-severity-tab" data-severity="critical" aria-selected="false">
						<?php
						printf(
							/* translators: %d: critical issue count */
							esc_html__( 'Critical (%d)', 'ranklance' ),
							absint( $summary['issues_critical'] )
						);
						?>
					</button>
					<button type="button" class="ranklance-severity-tab" data-severity="warning" aria-selected="false">
						<?php
						printf(
							/* translators: %d: warning issue count */
							esc_html__( 'Warnings (%d)', 'ranklance' ),
							absint( $summary['issues_warning'] )
						);
						?>
					</button>
					<button type="button" class="ranklance-severity-tab" data-severity="info" aria-selected="false">
						<?php
						printf(
							/* translators: %d: info issue count */
							esc_html__( 'Info (%d)', 'ranklance' ),
							absint( $summary['issues_info'] )
						);
						?>
					</button>
				</div>

				<table class="ranklance-table ranklance-issues-table">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Severity', 'ranklance' ); ?></th>
							<th><?php esc_html_e( 'Issue', 'ranklance' ); ?></th>
							<th class="ranklance-num"><?php esc_html_e( 'Affected Pages', 'ranklance' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $issues as $issue ) : ?>
							<tr class="ranklance-issue-row" data-severity="<?php echo esc_attr( $issue['severity'] ); ?>" data-issue-type="<?php echo esc_attr( $issue['type'] ); ?>" data-issue-count="<?php echo esc_attr( (string) $issue['count'] ); ?>" tabindex="0" role="button" aria-expanded="false">
								<td>
									<span class="ranklance-badge <?php echo esc_attr( \Ranklance\Crawler\Audit_Report::get_severity_class( $issue['severity'] ) ); ?>">
										<?php echo esc_html( ucfirst( $issue['severity'] ) ); ?>
									</span>
								</td>
								<td><?php echo esc_html( \Ranklance\Crawler\Audit_Report::get_issue_label( $issue['type'] ) ); ?></td>
								<td class="ranklance-issue-affected">
									<span class="ranklance-issue-count"><?php echo esc_html( (string) $issue['count'] ); ?></span>
									<span class="ranklance-issue-caret" aria-hidden="true">&#9656;</span>
								</td>
							</tr>
							<tr class="ranklance-issue-detail" hidden>
								<td colspan="3">
									<div class="ranklance-issue-fix">
										<svg class="ranklance-issue-fix-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
											<circle cx="12" cy="12" r="10" />
											<line x1="12" y1="16" x2="12" y2="12" />
											<line x1="12" y1="8" x2="12.01" y2="8" />
										</svg>
										<span>
											<strong><?php esc_html_e( 'How to fix:', 'ranklance' ); ?></strong>
											<?php echo esc_html( \Ranklance\Crawler\Audit_Report::get_issue_fix( $issue['type'] ) ); ?>
										</span>
									</div>
									<div class="ranklance-issue-pages" data-loaded="0"></div>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		<?php else : ?>
			<div class="ranklance-card ranklance-audit-success">
				<h2><?php esc_html_e( 'Congratulations! No SEO issues detected.', 'ranklance' ); ?></h2>
				<p><?php esc_html_e( 'Your audited pages are free of the technical SEO issues Ranklance checks for. Keep publishing and re-run the audit periodically.', 'ranklance' ); ?></p>
			</div>
		<?php endif; ?>

	<?php else : ?>

		<div class="ranklance-card ranklance-empty-state">
			<h2><?php esc_html_e( 'No Audit Data Yet', 'ranklance' ); ?></h2>
			<p><?php esc_html_e( 'Run your first audit to discover technical SEO issues across your site. The crawler will scan all published pages and generate a detailed report.', 'ranklance' ); ?></p>
		</div>

	<?php endif; ?>
</div>
