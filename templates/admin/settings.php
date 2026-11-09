<?php
/**
 * Settings admin page template.
 *
 * Full configuration UI organized into tabbed sections. Each tab's
 * content is loaded from a partial in templates/admin/settings/.
 * Form data is submitted via AJAX to the ranklance_save_settings handler.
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

$active_tab     = isset( $_GET['tab'] ) ? sanitize_text_field( wp_unslash( $_GET['tab'] ) ) : 'general'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Tab navigation, no data modification.
$ranklance_tabs = array(
	'general'        => __( 'General', 'ranklance' ),
	'meta_templates' => __( 'Meta Templates', 'ranklance' ),
	'integrations'   => __( 'Integrations', 'ranklance' ),
	'agents'         => __( 'Agents', 'ranklance' ),
	'notifications'  => __( 'Notifications', 'ranklance' ),
	'crawler'        => __( 'Crawler', 'ranklance' ),
	'schema'         => __( 'Schema', 'ranklance' ),
	'local_business' => __( 'Local Business', 'ranklance' ),
	'social'         => __( 'Social', 'ranklance' ),
	'sitemap'        => __( 'Sitemap', 'ranklance' ),
	'indexing'       => __( 'Instant Indexing', 'ranklance' ),
	'robots'         => __( 'Robots.txt', 'ranklance' ),
	'advanced'       => __( 'Advanced', 'ranklance' ),
);

// Validate that the tab slug maps to an existing partial file.
$tab_file = RANKLANCE_PLUGIN_DIR . 'templates/admin/settings/' . $active_tab . '.php';
if ( ! file_exists( $tab_file ) ) {
	$active_tab = 'general';
	$tab_file   = RANKLANCE_PLUGIN_DIR . 'templates/admin/settings/general.php';
}
?>
<div class="wrap ranklance-wrap">
	<h1><?php esc_html_e( 'Ranklance Settings', 'ranklance' ); ?></h1>

	<div id="ranklance-settings-notice" class="notice" style="display:none;"></div>

	<nav class="nav-tab-wrapper">
		<?php foreach ( $ranklance_tabs as $tab_slug => $tab_label ) : ?>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=ranklance-settings&tab=' . $tab_slug ) ); ?>"
				class="nav-tab <?php echo ( $active_tab === $tab_slug ) ? 'nav-tab-active' : ''; ?>">
				<?php echo esc_html( $tab_label ); ?>
			</a>
		<?php endforeach; ?>
	</nav>

	<div class="ranklance-settings-content">
		<form id="ranklance-settings-form" method="post" action="">
			<?php wp_nonce_field( 'ranklance_admin_nonce', 'nonce' ); ?>
			<input type="hidden" name="tab" value="<?php echo esc_attr( $active_tab ); ?>" />

			<?php require $tab_file; ?>

			<?php
			$save_label = ( 'integrations' === $active_tab )
				? __( 'Save API Keys', 'ranklance' )
				: __( 'Save Settings', 'ranklance' );
			submit_button( $save_label );
			?>
		</form>
	</div>
</div>
