<?php
/**
 * Import SEO Data admin page template.
 *
 * Allows users to migrate SEO settings from Yoast SEO, Rank Math,
 * or All in One SEO into Ranklance.
 *
 * @package Ranklance
 * @since   1.2.0
 */

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template file; variables are passed in scope, not true globals.
?>
<div class="wrap ranklance-wrap">
	<h1><?php esc_html_e( 'Import SEO Data', 'ranklance' ); ?></h1>

	<div class="ranklance-card">
		<h2><?php esc_html_e( 'Migrate from Another SEO Plugin', 'ranklance' ); ?></h2>
		<p><?php esc_html_e( 'Import your existing SEO titles, meta descriptions, Open Graph data, and robots directives from a supported plugin. Any existing Ranklance values are backed up first, so you can undo the import.', 'ranklance' ); ?></p>

		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Source Plugin', 'ranklance' ); ?></th>
				<td>
					<fieldset>
						<label>
							<input type="radio" name="ranklance_import_source" value="yoast" />
							<?php esc_html_e( 'Yoast SEO', 'ranklance' ); ?>
						</label><br />
						<label>
							<input type="radio" name="ranklance_import_source" value="rankmath" />
							<?php esc_html_e( 'Rank Math', 'ranklance' ); ?>
						</label><br />
						<label>
							<input type="radio" name="ranklance_import_source" value="aioseo" />
							<?php esc_html_e( 'All in One SEO', 'ranklance' ); ?>
						</label>
					</fieldset>
				</td>
			</tr>
		</table>

		<p class="ranklance-import-actions">
			<button type="button" id="ranklance-detect-btn" class="button button-secondary">
				<?php esc_html_e( 'Detect Installed Plugins', 'ranklance' ); ?>
			</button>
			<button type="button" id="ranklance-import-btn" class="button button-primary" disabled>
				<?php esc_html_e( 'Start Import', 'ranklance' ); ?>
			</button>
			<?php
			// Keep Undo available after a reload: show it when a finished import can still be rolled back.
			$ranklance_import_progress = \Ranklance\Import\Importer::get_progress();
			$ranklance_can_undo        = '' !== get_option( 'ranklance_import_rollback_source', '' )
				&& ( null === $ranklance_import_progress || 'running' !== $ranklance_import_progress['status'] );
			?>
			<button type="button" id="ranklance-undo-btn" class="button<?php echo $ranklance_can_undo ? '' : ' hidden'; ?>">
				<?php esc_html_e( 'Undo Import', 'ranklance' ); ?>
			</button>
		</p>

		<div id="ranklance-import-status" class="hidden">
			<div class="ranklance-progress-bar">
				<div class="ranklance-progress-fill" style="width: 0%;"></div>
			</div>
			<p class="ranklance-import-message"></p>
		</div>

		<div id="ranklance-import-results" class="hidden">
			<h3><?php esc_html_e( 'Import Results', 'ranklance' ); ?></h3>
			<table class="widefat striped">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Total Posts', 'ranklance' ); ?></th>
						<th><?php esc_html_e( 'Imported', 'ranklance' ); ?></th>
						<th><?php esc_html_e( 'Skipped', 'ranklance' ); ?></th>
					</tr>
				</thead>
				<tbody id="ranklance-import-results-body"></tbody>
			</table>
		</div>
	</div>
</div>
