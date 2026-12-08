<?php
/**
 * Dashboard admin page template.
 *
 * Displays SEO health overview: technical score, AEO score, schema
 * coverage, GSC summary, and quick actions.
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

// Editors see a read-only dashboard; only admins get state-mutating controls.
$ranklance_can_manage = current_user_can( 'manage_options' );

$dashboard = new \Ranklance\Admin\Dashboard_Data( $settings );
$data      = $dashboard->get_all();

$health = $data['health'];
$aeo    = $data['aeo'];
$schema = $data['schema'];
$gsc    = $data['gsc'];

$has_audit_data = ( $health['total_pages'] > 0 );
?>
<div class="wrap ranklance-wrap">
	<h1><?php esc_html_e( 'Ranklance — SEO Dashboard', 'ranklance' ); ?></h1>

	<?php if ( empty( $health['has_data'] ) ) : ?>

		<?php // First-visit empty state. ?>
		<div class="ranklance-card ranklance-welcome">
			<h2><?php esc_html_e( 'Welcome to Ranklance!', 'ranklance' ); ?></h2>
			<p><?php esc_html_e( 'Run your first site audit to see your SEO health score.', 'ranklance' ); ?></p>
			<?php if ( $ranklance_can_manage ) : ?>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=ranklance-audit' ) ); ?>" class="button button-primary button-hero">
					<?php esc_html_e( 'Run Full Site Audit', 'ranklance' ); ?>
				</a>
			<?php endif; ?>
		</div>

	<?php else : ?>

		<?php if ( ! empty( $health['score_drop'] ) && $health['score_drop'] > 0 ) : ?>
			<div class="notice notice-error ranklance-score-drop">
				<p>
					<?php
					printf(
						/* translators: %d: number of points the health score dropped */
						esc_html__( 'Your SEO health score dropped %d points this week.', 'ranklance' ),
						absint( $health['score_drop'] )
					);
					?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=ranklance-audit' ) ); ?>"><?php esc_html_e( 'View issues', 'ranklance' ); ?></a>
				</p>
			</div>
		<?php endif; ?>

		<?php // Score cards row. ?>
	<div class="ranklance-summary-grid">

		<?php // Composite SEO + AEO Health Score. ?>
		<?php
		$ranklance_health_class = 'green' === $health['composite_color']
			? 'good'
			: ( 'amber' === $health['composite_color'] ? 'warning' : 'poor' );

		$ranklance_spark   = array();
		$ranklance_history = ( isset( $health['history'] ) && is_array( $health['history'] ) ) ? $health['history'] : array();
		$ranklance_hcount  = count( $ranklance_history );
		if ( $ranklance_hcount > 1 ) {
			$ranklance_step = 120 / ( $ranklance_hcount - 1 );
			foreach ( $ranklance_history as $ranklance_i => $ranklance_pt ) {
				$ranklance_x       = round( $ranklance_i * $ranklance_step, 1 );
				$ranklance_y       = round( 36 - ( max( 0, min( 100, (int) $ranklance_pt['score'] ) ) / 100 ) * 36, 1 );
				$ranklance_spark[] = $ranklance_x . ',' . $ranklance_y;
			}
		}
		?>
		<div class="ranklance-card ranklance-summary-card">
			<h3><?php esc_html_e( 'Health Score', 'ranklance' ); ?></h3>
			<?php
					$donut_size     = 120;
					$donut_stroke   = 10;
					$donut_value    = (string) $health['composite_score'];
					$donut_sub      = '';
					$donut_segments = array(
						array(
							'value' => max( 0, min( 100, (int) $health['composite_score'] ) ) / 100,
							'class' => \Ranklance\Crawler\Audit_Report::get_score_band_class( (int) $health['composite_score'] ),
						),
					);
					require RANKLANCE_PLUGIN_DIR . 'templates/admin/partials/donut.php';
					?>
			<p class="ranklance-stat-detail">
				<?php
				printf(
					/* translators: 1: SEO subscore, 2: AEO subscore */
					esc_html__( 'SEO %1$d · AEO %2$d', 'ranklance' ),
					absint( $health['seo_score'] ),
					absint( $health['aeo_score'] )
				);
				?>
			</p>
			<?php if ( ! empty( $ranklance_spark ) ) : ?>
				<svg class="ranklance-sparkline ranklance-score-<?php echo esc_attr( $ranklance_health_class ); ?>" width="120" height="36" viewBox="0 0 120 36" role="img" aria-label="<?php esc_attr_e( '7-day health trend', 'ranklance' ); ?>">
					<polyline fill="none" stroke="currentColor" stroke-width="2" points="<?php echo esc_attr( implode( ' ', $ranklance_spark ) ); ?>" />
				</svg>
			<?php endif; ?>
		</div>

		<?php // Technical Health Score. ?>
		<div class="ranklance-card ranklance-summary-card">
			<h3><?php esc_html_e( 'Technical Health', 'ranklance' ); ?></h3>
			<?php if ( $has_audit_data ) : ?>
				<?php
					$donut_size     = 120;
					$donut_stroke   = 10;
					$donut_value    = (string) $health['score'];
					$donut_sub      = '';
					$donut_segments = array(
						array(
							'value' => max( 0, min( 100, (int) $health['score'] ) ) / 100,
							'class' => \Ranklance\Crawler\Audit_Report::get_score_band_class( (int) $health['score'] ),
						),
					);
					require RANKLANCE_PLUGIN_DIR . 'templates/admin/partials/donut.php';
					?>
				<p class="ranklance-stat-detail">
					<?php
					printf(
						/* translators: %d: number of pages */
						esc_html__( '%d pages audited', 'ranklance' ),
						absint( $health['total_pages'] )
					);
					?>
				</p>
			<?php else : ?>
				<div class="ranklance-stat ranklance-stat-empty">&mdash;</div>
				<p class="ranklance-stat-detail"><?php esc_html_e( 'Run an audit to see your score', 'ranklance' ); ?></p>
			<?php endif; ?>
		</div>

		<?php // AEO Score. ?>
		<div class="ranklance-card ranklance-summary-card">
			<h3><?php esc_html_e( 'AEO Score', 'ranklance' ); ?></h3>
			<?php if ( $aeo['scored_posts'] > 0 ) : ?>
				<?php
					$donut_size     = 120;
					$donut_stroke   = 10;
					$donut_value    = (string) $aeo['avg_score'];
					$donut_sub      = '';
					$donut_segments = array(
						array(
							'value' => max( 0, min( 100, (int) $aeo['avg_score'] ) ) / 100,
							'class' => \Ranklance\Crawler\Audit_Report::get_score_band_class( (int) $aeo['avg_score'] ),
						),
					);
					require RANKLANCE_PLUGIN_DIR . 'templates/admin/partials/donut.php';
					?>
				<p class="ranklance-stat-detail">
					<?php
					printf(
						/* translators: %d: number of posts */
						esc_html__( '%d posts scored', 'ranklance' ),
						absint( $aeo['scored_posts'] )
					);
					?>
				</p>
			<?php else : ?>
				<div class="ranklance-stat ranklance-stat-empty">&mdash;</div>
				<p class="ranklance-stat-detail"><?php esc_html_e( 'Publish content to see AEO scores', 'ranklance' ); ?></p>
			<?php endif; ?>
		</div>

		<?php // Schema Coverage. ?>
		<div class="ranklance-card ranklance-summary-card">
			<h3><?php esc_html_e( 'Schema Coverage', 'ranklance' ); ?></h3>
			<?php
			$ranklance_schema_verified = absint( $schema['pages_with_schema'] ) + absint( $schema['pages_other_schema'] ) + absint( $schema['pages_without_schema'] );
			?>
			<?php if ( ! empty( $schema['output_off'] ) ) : ?>
				<div class="ranklance-stat ranklance-stat-empty">&mdash;</div>
				<p class="ranklance-stat-detail"><?php esc_html_e( 'Ranklance schema output is off (AEO-only mode or disabled in settings).', 'ranklance' ); ?></p>
			<?php elseif ( $has_audit_data && 0 === $ranklance_schema_verified ) : ?>
				<div class="ranklance-stat ranklance-stat-empty">&mdash;</div>
				<p class="ranklance-stat-detail"><?php esc_html_e( 'Re-run the audit to verify schema on your live pages.', 'ranklance' ); ?></p>
			<?php elseif ( $has_audit_data ) : ?>
				<?php
					$donut_size     = 120;
					$donut_stroke   = 10;
					$donut_value    = (string) $schema['coverage_percent'];
					$donut_sub      = '%';
					$donut_segments = array(
						array(
							'value' => max( 0, min( 100, (int) $schema['coverage_percent'] ) ) / 100,
							'class' => \Ranklance\Crawler\Audit_Report::get_score_band_class( (int) $schema['coverage_percent'] ),
						),
					);
					require RANKLANCE_PLUGIN_DIR . 'templates/admin/partials/donut.php';
					?>
				<p class="ranklance-stat-detail">
					<?php
					printf(
						/* translators: 1: pages with Ranklance schema, 2: audited pages */
						esc_html__( 'Verified on %1$d of %2$d live pages', 'ranklance' ),
						absint( $schema['pages_with_schema'] ),
						absint( $ranklance_schema_verified )
					);
					?>
				</p>
				<?php if ( absint( $schema['pages_other_schema'] ) > 0 || absint( $schema['pages_without_schema'] ) > 0 ) : ?>
					<p class="ranklance-stat-detail">
						<?php
						printf(
							/* translators: 1: pages with schema only from another plugin or theme, 2: pages with no schema */
							esc_html__( '%1$d only from another plugin, %2$d with none', 'ranklance' ),
							absint( $schema['pages_other_schema'] ),
							absint( $schema['pages_without_schema'] )
						);
						?>
					</p>
				<?php endif; ?>
				<?php if ( absint( $schema['pages_unverified'] ) > 0 ) : ?>
					<p class="ranklance-stat-detail">
						<?php
						printf(
							/* translators: %d: pages audited before schema verification existed */
							esc_html( _n( '%d page not re-checked yet. Re-run the audit.', '%d pages not re-checked yet. Re-run the audit.', absint( $schema['pages_unverified'] ), 'ranklance' ) ),
							absint( $schema['pages_unverified'] )
						);
						?>
					</p>
				<?php endif; ?>
				<?php if ( ! empty( $schema['last_audited_at'] ) ) : ?>
					<p class="ranklance-stat-detail">
						<?php
						printf(
							/* translators: %s: human-readable time since the last audit, e.g. "3 days" */
							esc_html__( 'Checked %s ago', 'ranklance' ),
							esc_html( human_time_diff( (int) strtotime( $schema['last_audited_at'] . ' UTC' ) ) )
						);
						?>
					</p>
				<?php endif; ?>
			<?php else : ?>
				<div class="ranklance-stat ranklance-stat-empty">&mdash;</div>
				<p class="ranklance-stat-detail"><?php esc_html_e( 'Run an audit to check schema', 'ranklance' ); ?></p>
			<?php endif; ?>
		</div>
	</div>

		<?php // GSC Data Summary. ?>
	<div class="ranklance-card">
		<h2><?php esc_html_e( 'Search Console', 'ranklance' ); ?></h2>
		<?php if ( $gsc['connected'] ) : ?>
			<div class="ranklance-gsc-metrics">
				<div class="ranklance-gsc-metric">
					<span class="ranklance-gsc-value"><?php echo esc_html( number_format_i18n( $gsc['impressions'] ) ); ?></span>
					<span class="ranklance-gsc-label"><?php esc_html_e( 'Impressions (28d)', 'ranklance' ); ?></span>
				</div>
				<div class="ranklance-gsc-metric">
					<span class="ranklance-gsc-value"><?php echo esc_html( number_format_i18n( $gsc['clicks'] ) ); ?></span>
					<span class="ranklance-gsc-label"><?php esc_html_e( 'Clicks (28d)', 'ranklance' ); ?></span>
				</div>
				<div class="ranklance-gsc-metric">
					<span class="ranklance-gsc-value"><?php echo esc_html( (string) $gsc['avg_position'] ); ?></span>
					<span class="ranklance-gsc-label"><?php esc_html_e( 'Avg Position', 'ranklance' ); ?></span>
				</div>
			</div>
			<?php
			if ( ! empty( $gsc['last_synced'] ) ) :
				$last_synced_ts = strtotime( $gsc['last_synced'] );
				if ( false !== $last_synced_ts ) :
					?>
				<p class="ranklance-stat-detail">
					<?php
					printf(
						/* translators: %s: human-readable time difference */
						esc_html__( 'Last synced %s ago', 'ranklance' ),
						esc_html( human_time_diff( $last_synced_ts ) )
					);
					?>
				</p>
					<?php
				endif;
			endif;
			?>
		<?php else : ?>
			<p>
				<?php esc_html_e( 'Connect Google Search Console to see impressions, clicks, and ranking data.', 'ranklance' ); ?>
			</p>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=ranklance-settings' ) ); ?>" class="button">
				<?php esc_html_e( 'Connect GSC', 'ranklance' ); ?>
			</a>
		<?php endif; ?>
	</div>

		<?php // Decaying Content Widget. ?>
		<?php
		$decaying = $dashboard->get_decaying_content();
		if ( $decaying['count'] > 0 ) :
			?>
	<div class="ranklance-card">
		<h2>
			<?php
			printf(
				/* translators: %d: number of decaying pages */
				esc_html__( 'Decaying Content (%d pages)', 'ranklance' ),
				absint( $decaying['count'] )
			);
			?>
		</h2>
		<table class="wp-list-table widefat fixed striped">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Page', 'ranklance' ); ?></th>
					<th><?php esc_html_e( 'Decline', 'ranklance' ); ?></th>
					<th><?php esc_html_e( 'Clicks (prior)', 'ranklance' ); ?></th>
					<th><?php esc_html_e( 'Clicks (current)', 'ranklance' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $decaying['pages'] as $decaying_page ) : ?>
					<tr>
						<td>
							<?php if ( $decaying_page['post_id'] > 0 ) : ?>
								<a href="<?php echo esc_url( get_edit_post_link( $decaying_page['post_id'] ) ); ?>">
									<?php echo esc_html( wp_parse_url( $decaying_page['url'], PHP_URL_PATH ) ); ?>
								</a>
							<?php else : ?>
								<?php echo esc_html( wp_parse_url( $decaying_page['url'], PHP_URL_PATH ) ); ?>
							<?php endif; ?>
						</td>
						<td class="ranklance-score-poor">-<?php echo esc_html( (string) $decaying_page['decline_pct'] ); ?>%</td>
						<td><?php echo esc_html( number_format_i18n( $decaying_page['clicks_prior'] ) ); ?></td>
						<td><?php echo esc_html( number_format_i18n( $decaying_page['clicks_current'] ) ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>
		<?php endif; ?>

		<?php
		// Quick Wins Widget.
		$quick_wins = $dashboard->get_quick_win_keywords( 5 );
		if ( $quick_wins['count'] > 0 ) :
			?>
	<div class="ranklance-card">
		<h2>
			<?php
			printf(
				/* translators: %d: number of quick win keywords */
				esc_html__( 'Quick Win Keywords (%d)', 'ranklance' ),
				absint( $quick_wins['count'] )
			);
			?>
		</h2>
		<p><?php esc_html_e( 'Keywords ranking 4-20 with high impressions — small optimizations could push these to page 1.', 'ranklance' ); ?></p>
		<table class="wp-list-table widefat fixed striped">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Keyword', 'ranklance' ); ?></th>
					<th><?php esc_html_e( 'Position', 'ranklance' ); ?></th>
					<th><?php esc_html_e( 'Impressions', 'ranklance' ); ?></th>
					<th><?php esc_html_e( 'Clicks', 'ranklance' ); ?></th>
					<th></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $quick_wins['keywords'] as $kw ) : ?>
					<tr>
						<td><?php echo esc_html( $kw['query'] ); ?></td>
						<td><?php echo esc_html( (string) $kw['position'] ); ?></td>
						<td><?php echo esc_html( number_format_i18n( $kw['impressions'] ) ); ?></td>
						<td><?php echo esc_html( number_format_i18n( $kw['clicks'] ) ); ?></td>
						<td>
							<button type="button"
								class="button button-small ranklance-gsc-drilldown"
								data-query="<?php echo esc_attr( $kw['query'] ); ?>">
								<?php esc_html_e( 'Details', 'ranklance' ); ?>
							</button>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>
		<?php endif; ?>

		<?php // GSC per-query drill-down modal (hidden; populated via AJAX on "Details" click). ?>
	<div id="ranklance-gsc-modal" style="display:none;" role="dialog" aria-modal="true" aria-labelledby="ranklance-gsc-modal-title">
		<div id="ranklance-gsc-modal-inner">
			<div id="ranklance-gsc-modal-header">
				<h2 id="ranklance-gsc-modal-title"><?php esc_html_e( 'Query detail', 'ranklance' ); ?></h2>
				<button type="button" id="ranklance-gsc-modal-close" class="button-link" aria-label="<?php esc_attr_e( 'Close', 'ranklance' ); ?>">&#x2715;</button>
			</div>
			<div id="ranklance-gsc-modal-body">
				<p><?php esc_html_e( 'Loading…', 'ranklance' ); ?></p>
			</div>
		</div>
	</div>

		<?php // Quick Actions (admins only — Editors get a read-only dashboard). ?>
		<?php if ( $ranklance_can_manage ) : ?>
	<div class="ranklance-card">
		<h2><?php esc_html_e( 'Quick Actions', 'ranklance' ); ?></h2>
		<div class="ranklance-quick-actions">
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=ranklance-audit' ) ); ?>" class="button button-primary">
				<?php esc_html_e( 'Run Audit', 'ranklance' ); ?>
			</a>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=ranklance-settings' ) ); ?>" class="button">
				<?php esc_html_e( 'Settings', 'ranklance' ); ?>
			</a>
		</div>
	</div>
	<?php endif; // End Quick Actions (manage_options). ?>

		<?php // Integration status row. ?>
	<div class="ranklance-card">
		<h2><?php esc_html_e( 'Integrations', 'ranklance' ); ?></h2>
		<ul class="ranklance-integration-list">
			<?php foreach ( $data['integrations'] as $ranklance_integration ) : ?>
				<?php
				$ranklance_dot_status = in_array( $ranklance_integration['status'], array( 'connected', 'warning', 'disconnected' ), true )
					? $ranklance_integration['status']
					: 'disconnected';
				?>
				<li class="ranklance-integration-item">
					<span class="ranklance-status-dot ranklance-status-dot-<?php echo esc_attr( $ranklance_dot_status ); ?>" aria-hidden="true"></span>
					<span class="ranklance-integration-label"><?php echo esc_html( $ranklance_integration['label'] ); ?></span>
					<?php if ( 'connected' === $ranklance_dot_status ) : ?>
						<span class="ranklance-integration-state"><?php esc_html_e( 'Connected', 'ranklance' ); ?></span>
					<?php else : ?>
						<a href="<?php echo esc_url( $ranklance_integration['action_url'] ); ?>" class="ranklance-integration-action">
							<?php echo 'warning' === $ranklance_dot_status ? esc_html__( 'Reconnect', 'ranklance' ) : esc_html__( 'Connect', 'ranklance' ); ?>
						</a>
					<?php endif; ?>
				</li>
			<?php endforeach; ?>
		</ul>
	</div>

		<?php // Technical audit CTA. ?>
	<div class="ranklance-card ranklance-free-cta">
		<h2><?php esc_html_e( 'Technical SEO Audit', 'ranklance' ); ?></h2>
		<p>
			<?php esc_html_e( 'Crawl your site to find meta tag, heading, image, and schema issues. Run the audit and review the findings on the Audit page.', 'ranklance' ); ?>
		</p>
		<?php if ( $ranklance_can_manage ) : ?>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=ranklance-audit' ) ); ?>" class="button button-primary">
				<?php esc_html_e( 'Go to Audit', 'ranklance' ); ?>
			</a>
		<?php endif; ?>
	</div>

	<?php endif; // End has_data check. ?>
</div>
