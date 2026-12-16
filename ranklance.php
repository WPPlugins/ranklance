<?php
/**
 * Ranklance — WordPress SEO + AEO Plugin
 *
 * Consumes external intelligence, generates AI-driven fixes,
 * queues them for human approval, and executes on the live site.
 *
 * @package   Ranklance
 * @author    WisdmLabs
 * @license   GPL-2.0-or-later
 * @link      https://ranklance.wisdmlabs.net/
 *
 * @wordpress-plugin
 * Plugin Name:       Ranklance — AI SEO and AEO Execution
 * Plugin URI:        https://ranklance.wisdmlabs.net/
 * Description:       SEO + AEO plugin that executes optimizations, not just diagnoses them. AI agents analyze, propose, and apply changes with human approval.
 * Version:           2.2.0
 * Requires at least: 6.8
 * Requires PHP:      8.2
 * Author:            WisdmLabs
 * Author URI:        https://wisdmlabs.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       ranklance
 * Domain Path:       /languages
 */

declare( strict_types=1 );

// Abort if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Plugin version constant.
 *
 * @since 1.0.0
 */
define( 'RANKLANCE_VERSION', '2.2.0' );

/**
 * Plugin file path constant.
 *
 * @since 1.0.0
 */
define( 'RANKLANCE_PLUGIN_FILE', __FILE__ );

/**
 * Plugin directory path constant (with trailing slash).
 *
 * @since 1.0.0
 */
define( 'RANKLANCE_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );

/**
 * Plugin directory URL constant (with trailing slash).
 *
 * @since 1.0.0
 */
define( 'RANKLANCE_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

/**
 * Plugin basename constant.
 *
 * @since 1.0.0
 */
define( 'RANKLANCE_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

/**
 * Database version for schema migrations.
 *
 * @since 1.0.0
 */
define( 'RANKLANCE_DB_VERSION', '2.1.2' );

/**
 * Minimum PHP version required.
 *
 * @since 1.0.0
 */
define( 'RANKLANCE_MIN_PHP', '8.2' );

/**
 * Minimum WordPress version required.
 *
 * @since 1.0.0
 */
define( 'RANKLANCE_MIN_WP', '6.8' );

// Check PHP version before loading anything else.
if ( version_compare( PHP_VERSION, RANKLANCE_MIN_PHP, '<' ) ) {
	add_action( 'admin_notices', 'ranklance_php_version_notice' );
	return;
}

/**
 * Displays an admin notice when the PHP version is too low.
 *
 * @since 1.0.0
 *
 * @return void
 */
function ranklance_php_version_notice(): void {
	printf(
		'<div class="notice notice-error"><p>%s</p></div>',
		esc_html(
			sprintf(
				/* translators: 1: Required PHP version, 2: Current PHP version. */
				__( 'Ranklance requires PHP %1$s or higher. You are running PHP %2$s. Please upgrade your PHP version.', 'ranklance' ),
				RANKLANCE_MIN_PHP,
				PHP_VERSION
			)
		)
	);
}

// Load Composer autoloader.
$ranklance_autoloader = RANKLANCE_PLUGIN_DIR . 'vendor/autoload.php';
if ( file_exists( $ranklance_autoloader ) ) {
	require_once $ranklance_autoloader;
}

// Bootstrap the plugin.
require_once RANKLANCE_PLUGIN_DIR . 'src/includes/class-plugin.php';

/**
 * Returns the singleton Plugin instance.
 *
 * @since 1.0.0
 *
 * @return \Ranklance\Plugin The plugin instance.
 */
function ranklance(): \Ranklance\Plugin {
	return \Ranklance\Plugin::get_instance();
}

// Activation and deactivation hooks must be registered from the main plugin file.
// WordPress passes $network_wide (bool) as the first argument.
register_activation_hook( __FILE__, array( \Ranklance\Lifecycle::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( \Ranklance\Lifecycle::class, 'deactivate' ) );

// Initialize on plugins_loaded to allow other plugins to unhook if needed.
add_action( 'plugins_loaded', 'ranklance_init' );

/**
 * Initializes the plugin after all plugins have loaded.
 *
 * Checks WordPress version before proceeding. Fires the ranklance_loaded action
 * after successful initialization for extension points.
 *
 * @since 1.0.0
 *
 * @return void
 */
function ranklance_init(): void {
	// Check WordPress version.
	if ( version_compare( get_bloginfo( 'version' ), RANKLANCE_MIN_WP, '<' ) ) {
		add_action( 'admin_notices', 'ranklance_wp_version_notice' );
		return;
	}

	// Translations are loaded automatically by WordPress for plugins hosted on WordPress.org (since WP 4.6).

	// Boot the plugin.
	ranklance()->init();

	/**
	 * Fires after Ranklance has fully initialized.
	 *
	 * @since 1.0.0
	 */
	do_action( 'ranklance_loaded' );
}

/**
 * Displays an admin notice when the WordPress version is too low.
 *
 * @since 1.0.0
 *
 * @return void
 */
function ranklance_wp_version_notice(): void {
	printf(
		'<div class="notice notice-error"><p>%s</p></div>',
		esc_html(
			sprintf(
				/* translators: 1: Required WordPress version, 2: Current WordPress version. */
				__( 'Ranklance requires WordPress %1$s or higher. You are running WordPress %2$s. Please upgrade.', 'ranklance' ),
				RANKLANCE_MIN_WP,
				get_bloginfo( 'version' )
			)
		)
	);
}

if ( ! function_exists( 'ranklance_breadcrumbs' ) ) {
	/**
	 * Template tag: echo the Ranklance breadcrumb trail.
	 *
	 * Convenience wrapper for themes. Outputs the accessible breadcrumb
	 * navigation for the current queried post, or nothing when there is no post
	 * context. The markup is escaped in the renderer's template partial.
	 *
	 * @since 2.1.0
	 *
	 * @return void
	 */
	function ranklance_breadcrumbs(): void {
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Markup is escaped per field in templates/frontend/breadcrumbs.php.
		echo \Ranklance\SEO\Breadcrumb_Trail::render();
	}
}
