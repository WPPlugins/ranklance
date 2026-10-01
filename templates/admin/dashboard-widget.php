<?php
/**
 * Dashboard widget template.
 *
 * Displays SEO health summary in the WordPress admin dashboard.
 *
 * @package Ranklance
 * @since   1.0.0
 *
 * @var int    $avg_seo_score   Average SEO score across pages.
 * @var int    $avg_aeo_score   Average AEO score across pages.
 * @var int    $critical_count  Number of critical technical-audit issues.
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template file; variables are passed in scope, not true globals.
?>
<div class="ranklance-widget-grid">
	<div class="ranklance-widget-metric">
		<span class="ranklance-widget-value"><?php echo esc_html( (string) $avg_seo_score ); ?></span>
		<span class="ranklance-widget-label"><?php esc_html_e( 'Avg SEO Score', 'ranklance' ); ?></span>
	</div>
	<div class="ranklance-widget-metric">
		<span class="ranklance-widget-value"><?php echo esc_html( (string) $avg_aeo_score ); ?></span>
		<span class="ranklance-widget-label"><?php esc_html_e( 'Avg AEO Score', 'ranklance' ); ?></span>
	</div>
	<div class="ranklance-widget-metric">
		<span class="ranklance-widget-value ranklance-widget-critical"><?php echo esc_html( (string) $critical_count ); ?></span>
		<span class="ranklance-widget-label"><?php esc_html_e( 'Critical Issues', 'ranklance' ); ?></span>
	</div>
</div>
<p class="ranklance-widget-links">
	<a href="<?php echo esc_url( admin_url( 'admin.php?page=ranklance' ) ); ?>"><?php esc_html_e( 'Dashboard', 'ranklance' ); ?></a>
	&nbsp;|&nbsp;
	<a href="<?php echo esc_url( admin_url( 'admin.php?page=ranklance-audit' ) ); ?>"><?php esc_html_e( 'Run Audit', 'ranklance' ); ?></a>
</p>
