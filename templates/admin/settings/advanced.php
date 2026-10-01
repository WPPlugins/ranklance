<?php
/**
 * Settings tab partial: Advanced.
 *
 * Debug logging, data retention, cache clearing, import/export,
 * and the danger zone for destructive operations.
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
?>

<div class="ranklance-card">
	<h2><?php esc_html_e( 'Debugging', 'ranklance' ); ?></h2>
	<table class="form-table">
		<tr>
			<th scope="row"><?php esc_html_e( 'Debug Logging', 'ranklance' ); ?></th>
			<td><label><input type="checkbox" name="debug_logging" value="1" <?php checked( $settings->get( 'advanced.debug_logging' ) ); ?> /> <?php esc_html_e( 'Write debug information to the WordPress error log', 'ranklance' ); ?></label></td>
		</tr>
	</table>
</div>

<div class="ranklance-card">
	<h2><?php esc_html_e( 'Data Retention', 'ranklance' ); ?></h2>
	<table class="form-table">
		<tr>
			<th scope="row"><label for="retention_days"><?php esc_html_e( 'Keep resolved queue items for', 'ranklance' ); ?></label></th>
			<td>
				<input type="number" id="retention_days" name="retention_days" min="7" max="365" value="<?php echo esc_attr( (string) $settings->get( 'advanced.retention_days', 90 ) ); ?>" class="small-text" />
				<?php esc_html_e( 'days', 'ranklance' ); ?>
			</td>
		</tr>
	</table>
</div>

<div class="ranklance-card">
	<h2><?php esc_html_e( 'Maintenance', 'ranklance' ); ?></h2>
	<table class="form-table">
		<tr>
			<td>
				<button type="button" id="ranklance-clear-cache" class="button"><?php esc_html_e( 'Clear All Caches', 'ranklance' ); ?></button>
				<button type="button" id="ranklance-export-settings" class="button"><?php esc_html_e( 'Export Settings', 'ranklance' ); ?></button>
				<label class="button" for="ranklance-import-file"><?php esc_html_e( 'Import Settings', 'ranklance' ); ?></label>
				<input type="file" id="ranklance-import-file" accept=".json" style="display:none;" />
			</td>
		</tr>
	</table>
</div>

<div class="ranklance-card ranklance-danger-zone">
	<h2><?php esc_html_e( 'Danger Zone', 'ranklance' ); ?></h2>
	<table class="form-table">
		<tr>
			<th scope="row"><?php esc_html_e( 'Delete Data on Uninstall', 'ranklance' ); ?></th>
			<td>
				<label>
					<input type="checkbox" name="delete_data_on_uninstall" value="1" <?php checked( (bool) $settings->get( 'advanced.delete_data_on_uninstall', false ) ); ?> />
					<?php esc_html_e( 'Remove all Ranklance data when the plugin is deleted', 'ranklance' ); ?>
				</label>
				<p class="description"><?php esc_html_e( 'Off by default: your audit history, scores, settings, and tokens are preserved if you deactivate or delete the plugin. Enable this only if you want everything permanently removed on uninstall. This cannot be undone.', 'ranklance' ); ?></p>
			</td>
		</tr>
		<tr>
			<td>
				<button type="button" id="ranklance-reset-settings" class="button button-link-delete"><?php esc_html_e( 'Reset All Settings', 'ranklance' ); ?></button>
				<p class="description"><?php esc_html_e( 'This will delete all Ranklance settings and cannot be undone.', 'ranklance' ); ?></p>
			</td>
		</tr>
		<tr>
			<td>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=ranklance-onboarding' ) ); ?>" class="button"><?php esc_html_e( 'Re-run Setup Wizard', 'ranklance' ); ?></a>
			</td>
		</tr>
	</table>
</div>
