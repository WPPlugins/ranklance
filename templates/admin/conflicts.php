<?php
/**
 * SEO plugin conflicts admin page.
 *
 * Lists detected competing SEO plugins, lets the admin choose a coexistence
 * mode (Full / AEO-Only), and shows a per-tag-type ownership table for the
 * active mode.
 *
 * @package Ranklance
 * @since   2.0.0
 *
 * @var \Ranklance\Settings $settings Plugin settings instance.
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! current_user_can( 'manage_options' ) ) {
	wp_die( esc_html__( 'You do not have permission to access this page.', 'ranklance' ) );
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template file; variables are passed in scope, not true globals.

$ranklance_detector    = new \Ranklance\SEO\Conflict_Detector( $settings );
$ranklance_mode        = $ranklance_detector->get_mode();
$ranklance_conflicts   = (array) get_option( 'ranklance_detected_conflicts', array() );
$ranklance_mode_labels = array(
	''         => __( 'Not set', 'ranklance' ),
	'full'     => __( 'Full', 'ranklance' ),
	'aeo_only' => __( 'AEO-Only', 'ranklance' ),
);

/**
 * Builds a nonce-protected mode-action URL.
 *
 * @param string $mode Target mode slug.
 * @return string
 */
$ranklance_mode_url = static function ( string $mode ): string {
	return wp_nonce_url( add_query_arg( 'ranklance_set_mode', $mode ), 'ranklance_set_mode' );
};

// In Full mode Ranklance owns output; in AEO-only the other plugin does.
$ranklance_owner = ( 'aeo_only' === $ranklance_mode )
	? __( 'Other plugin', 'ranklance' )
	: __( 'Ranklance', 'ranklance' );

$ranklance_tag_types = array(
	__( 'Title tag', 'ranklance' ),
	__( 'Meta description', 'ranklance' ),
	__( 'Open Graph / Twitter', 'ranklance' ),
	__( 'JSON-LD schema', 'ranklance' ),
	__( 'XML sitemap', 'ranklance' ),
);
?>
<div class="wrap ranklance-wrap">
	<h1><?php esc_html_e( 'SEO Plugin Conflicts', 'ranklance' ); ?></h1>

	<div class="ranklance-card">
		<h2><?php esc_html_e( 'Detected Plugins', 'ranklance' ); ?></h2>
		<?php if ( empty( $ranklance_conflicts ) ) : ?>
			<p><?php esc_html_e( 'No competing SEO plugins are currently active.', 'ranklance' ); ?></p>
		<?php else : ?>
			<ul class="ranklance-conflict-detected">
				<?php foreach ( $ranklance_conflicts as $ranklance_plugin_name ) : ?>
					<li><span class="ranklance-status-dot ranklance-status-dot-warning"></span> <?php echo esc_html( (string) $ranklance_plugin_name ); ?></li>
				<?php endforeach; ?>
			</ul>
			<?php if ( count( $ranklance_conflicts ) > 1 ) : ?>
				<p class="description"><?php esc_html_e( 'Running multiple SEO plugins alongside Ranklance is not recommended. AEO-only mode is the safest choice.', 'ranklance' ); ?></p>
			<?php endif; ?>
		<?php endif; ?>
	</div>

	<div class="ranklance-card">
		<h2><?php esc_html_e( 'Coexistence Mode', 'ranklance' ); ?></h2>
		<p>
			<?php
			printf(
				/* translators: %s: current mode label. */
				esc_html__( 'Current mode: %s', 'ranklance' ),
				'<strong>' . esc_html( $ranklance_mode_labels[ $ranklance_mode ] ?? $ranklance_mode ) . '</strong>'
			);
			?>
		</p>
		<div class="ranklance-conflict-cards">
			<div class="ranklance-conflict-card">
				<strong><?php esc_html_e( 'Full Mode', 'ranklance' ); ?></strong>
				<p><?php esc_html_e( 'Ranklance manages all SEO output and strips duplicate tags from the other plugin.', 'ranklance' ); ?></p>
				<a href="<?php echo esc_url( $ranklance_mode_url( 'full' ) ); ?>" class="button <?php echo 'full' === $ranklance_mode ? 'button-disabled' : 'button-primary'; ?>">
					<?php echo 'full' === $ranklance_mode ? esc_html__( 'Active', 'ranklance' ) : esc_html__( 'Use Full Mode', 'ranklance' ); ?>
				</a>
			</div>
			<div class="ranklance-conflict-card">
				<strong><?php esc_html_e( 'AEO-Only Mode', 'ranklance' ); ?></strong>
				<p><?php esc_html_e( 'Ranklance disables meta, schema, sitemap, and OG output — only AEO scoring and AI-crawler management run.', 'ranklance' ); ?></p>
				<a href="<?php echo esc_url( $ranklance_mode_url( 'aeo_only' ) ); ?>" class="button <?php echo 'aeo_only' === $ranklance_mode ? 'button-disabled' : 'button-primary'; ?>">
					<?php echo 'aeo_only' === $ranklance_mode ? esc_html__( 'Active', 'ranklance' ) : esc_html__( 'Use AEO-Only Mode', 'ranklance' ); ?>
				</a>
			</div>
		</div>
	</div>

	<div class="ranklance-card">
		<h2><?php esc_html_e( 'Output Ownership', 'ranklance' ); ?></h2>
		<table class="ranklance-table widefat striped">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Tag Type', 'ranklance' ); ?></th>
					<th><?php esc_html_e( 'Output By', 'ranklance' ); ?></th>
					<th><?php esc_html_e( 'Status', 'ranklance' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $ranklance_tag_types as $ranklance_tag ) : ?>
					<tr>
						<td><?php echo esc_html( $ranklance_tag ); ?></td>
						<td><?php echo esc_html( $ranklance_owner ); ?></td>
						<td>
							<?php if ( '' === $ranklance_mode ) : ?>
								<span class="ranklance-badge ranklance-badge-warning"><?php esc_html_e( 'Conflict — choose a mode', 'ranklance' ); ?></span>
							<?php else : ?>
								<span class="ranklance-badge ranklance-badge-good"><?php esc_html_e( 'Resolved', 'ranklance' ); ?></span>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<p class="description"><?php esc_html_e( 'Per-tag overrides are governed by the coexistence mode above. Hard-coded tags in your theme cannot always be stripped automatically — those are flagged in the audit report.', 'ranklance' ); ?></p>
	</div>
</div>
