<?php
/**
 * Ranklance uninstall handler.
 *
 * Runs when the user deletes the plugin from the WordPress admin.
 * Only removes data if the delete_data_on_uninstall setting is enabled,
 * preventing accidental data loss during temporary deactivation.
 *
 * @package Ranklance
 * @since   1.0.0
 */

declare( strict_types=1 );

// Abort if not called by WordPress uninstall process.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

require_once __DIR__ . '/src/includes/class-lifecycle.php';

\Ranklance\Lifecycle::uninstall();
