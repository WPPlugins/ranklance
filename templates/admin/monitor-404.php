<?php
/**
 * Admin page: 404 Monitor.
 *
 * Lists logged not-found URLs with hit counts and referrers. Views split real
 * 404s (a human visitor or a link on this site) from bot traffic; columns are
 * sortable; checked rows can be deleted, ignored or restored in bulk; and
 * ignore patterns stop matching paths from being logged. Each row's redirect
 * and delete forms post to admin-post.php on their own; the row checkboxes
 * join the bulk form through the HTML `form` attribute, so forms never nest.
 *
 * @package Ranklance
 * @since   1.6.0
 *
 * @var \Ranklance\Settings $settings Plugin settings instance.
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Ranklance\SEO\Not_Found_Monitor;

// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only list state and notice flags.
$ranklance_view    = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : 'real';
$ranklance_view    = in_array( $ranklance_view, Not_Found_Monitor::VIEWS, true ) ? $ranklance_view : 'real';
$ranklance_orderby = isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : 'hits';
$ranklance_orderby = in_array( $ranklance_orderby, Not_Found_Monitor::SORTABLE, true ) ? $ranklance_orderby : 'hits';
$ranklance_order   = isset( $_GET['order'] ) && 'asc' === sanitize_key( wp_unslash( $_GET['order'] ) ) ? 'asc' : 'desc';
$ranklance_notice  = isset( $_GET['ranklance_404_notice'] ) ? sanitize_key( wp_unslash( $_GET['ranklance_404_notice'] ) ) : '';
$ranklance_count   = isset( $_GET['count'] ) ? absint( $_GET['count'] ) : 0;
// phpcs:enable WordPress.Security.NonceVerification.Recommended

$ranklance_logs      = Not_Found_Monitor::get_logs( 200, $ranklance_view, $ranklance_orderby, $ranklance_order );
$ranklance_totals    = Not_Found_Monitor::get_totals( $ranklance_view );
$ranklance_can_write = class_exists( '\Ranklance\SEO\Redirect_Manager' );
$ranklance_datetime  = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
$ranklance_base_url  = admin_url( 'admin.php?page=ranklance-404-monitor' );

$ranklance_view_labels = array(
	'real'    => __( 'Real 404s', 'ranklance' ),
	'all'     => __( 'All, including bots', 'ranklance' ),
	'ignored' => __( 'Ignored', 'ranklance' ),
);

$ranklance_columns = array(
	'path'      => __( 'Path', 'ranklance' ),
	'hits'      => __( 'Hits', 'ranklance' ),
	'last_seen' => __( 'Last seen', 'ranklance' ),
);
?>
<div class="wrap ranklance-wrap">
	<h1><?php esc_html_e( '404 Monitor', 'ranklance' ); ?></h1>

	<?php if ( 'created' === $ranklance_notice ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Redirect created and the 404 was cleared.', 'ranklance' ); ?></p></div>
	<?php elseif ( 'deleted' === $ranklance_notice ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( '404 entry deleted.', 'ranklance' ); ?></p></div>
	<?php elseif ( 'bulk_done' === $ranklance_notice ) : ?>
		<div class="notice notice-success is-dismissible"><p>
			<?php
			/* translators: %s: number of 404 entries. */
			echo esc_html( sprintf( _n( '%s entry updated.', '%s entries updated.', $ranklance_count, 'ranklance' ), number_format_i18n( $ranklance_count ) ) );
			?>
		</p></div>
	<?php elseif ( 'none_selected' === $ranklance_notice ) : ?>
		<div class="notice notice-warning is-dismissible"><p><?php esc_html_e( 'Select at least one entry and an action.', 'ranklance' ); ?></p></div>
	<?php elseif ( 'patterns_saved' === $ranklance_notice ) : ?>
		<div class="notice notice-success is-dismissible"><p>
			<?php
			/* translators: %s: number of 404 entries removed. */
			echo esc_html( sprintf( _n( 'Ignore patterns saved. %s matching entry removed.', 'Ignore patterns saved. %s matching entries removed.', $ranklance_count, 'ranklance' ), number_format_i18n( $ranklance_count ) ) );
			?>
		</p></div>
	<?php elseif ( 'error' === $ranklance_notice ) : ?>
		<div class="notice notice-error is-dismissible"><p><?php esc_html_e( 'Could not create the redirect. Check the target URL and try again.', 'ranklance' ); ?></p></div>
	<?php endif; ?>

	<p class="description">
		<?php esc_html_e( 'URLs that returned a 404 on your site. Real 404s are ones a person visited or that a page on your site links to; requests from bots and scripts are under "All". Create a redirect to send visitors somewhere useful, or ignore entries you do not care about.', 'ranklance' ); ?>
	</p>

	<ul class="subsubsub">
		<?php
		$ranklance_last = array_key_last( $ranklance_view_labels );
		foreach ( $ranklance_view_labels as $ranklance_key => $ranklance_label ) :
			$ranklance_view_total = Not_Found_Monitor::get_totals( $ranklance_key );
			?>
			<li>
				<a href="<?php echo esc_url( add_query_arg( 'view', $ranklance_key, $ranklance_base_url ) ); ?>" <?php echo $ranklance_key === $ranklance_view ? 'class="current" aria-current="page"' : ''; ?>>
					<?php echo esc_html( $ranklance_label ); ?>
					<span class="count">(<?php echo esc_html( number_format_i18n( $ranklance_view_total['urls'] ) ); ?>)</span>
				</a><?php echo $ranklance_key !== $ranklance_last ? ' |' : ''; ?>
			</li>
		<?php endforeach; ?>
	</ul>
	<div class="clear"></div>

	<?php if ( empty( $ranklance_logs ) ) : ?>
		<div class="ranklance-card">
			<p>
				<?php
				if ( 'ignored' === $ranklance_view ) {
					esc_html_e( 'No ignored 404s.', 'ranklance' );
				} elseif ( 'real' === $ranklance_view ) {
					esc_html_e( 'No real 404s logged. Requests from bots and scripts, if any, are under "All, including bots".', 'ranklance' );
				} else {
					esc_html_e( 'No 404s logged yet. As visitors hit missing URLs, they will appear here.', 'ranklance' );
				}
				?>
			</p>
		</div>
	<?php else : ?>
		<p class="ranklance-404-summary">
			<?php
			echo esc_html(
				sprintf(
					/* translators: 1: number of URLs, 2: total hits. */
					_n( '%1$s URL, %2$s hits', '%1$s URLs, %2$s hits', $ranklance_totals['urls'], 'ranklance' ),
					number_format_i18n( $ranklance_totals['urls'] ),
					number_format_i18n( $ranklance_totals['hits'] )
				)
			);
			?>
			<?php if ( $ranklance_totals['urls'] > count( $ranklance_logs ) ) : ?>
				<span class="description">
					<?php
					/* translators: %s: number of rows shown. */
					echo esc_html( sprintf( __( '(showing the first %s)', 'ranklance' ), number_format_i18n( count( $ranklance_logs ) ) ) );
					?>
				</span>
			<?php endif; ?>
		</p>
		<p class="description ranklance-404-noise-note">
			<?php esc_html_e( 'Automated scans for files like .env, .json, .sql and wp-config backups, and for other platforms\' login pages, are not listed: a redirect cannot fix them.', 'ranklance' ); ?>
		</p>

		<form id="ranklance-404-bulk" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="tablenav top">
			<?php wp_nonce_field( 'ranklance_404_bulk' ); ?>
			<input type="hidden" name="action" value="ranklance_404_bulk" />
			<input type="hidden" name="view" value="<?php echo esc_attr( $ranklance_view ); ?>" />
			<div class="alignleft actions bulkactions">
				<label for="ranklance-404-bulk-action" class="screen-reader-text"><?php esc_html_e( 'Select bulk action', 'ranklance' ); ?></label>
				<select name="bulk_action" id="ranklance-404-bulk-action">
					<option value=""><?php esc_html_e( 'Bulk actions', 'ranklance' ); ?></option>
					<?php if ( 'ignored' === $ranklance_view ) : ?>
						<option value="restore"><?php esc_html_e( 'Restore', 'ranklance' ); ?></option>
					<?php else : ?>
						<option value="ignore"><?php esc_html_e( 'Ignore', 'ranklance' ); ?></option>
					<?php endif; ?>
					<option value="delete"><?php esc_html_e( 'Delete', 'ranklance' ); ?></option>
				</select>
				<button type="submit" class="button action"><?php esc_html_e( 'Apply', 'ranklance' ); ?></button>
			</div>
		</form>

		<table class="wp-list-table widefat fixed striped ranklance-404-table">
			<thead>
				<tr>
					<td class="manage-column column-cb check-column">
						<label class="screen-reader-text" for="ranklance-404-select-all"><?php esc_html_e( 'Select all', 'ranklance' ); ?></label>
						<input type="checkbox" id="ranklance-404-select-all" />
					</td>
					<?php foreach ( $ranklance_columns as $ranklance_col => $ranklance_col_label ) : ?>
						<?php
						$ranklance_sorted   = $ranklance_col === $ranklance_orderby;
						$ranklance_next     = $ranklance_sorted && 'desc' === $ranklance_order ? 'asc' : 'desc';
						$ranklance_sort_url = add_query_arg(
							array(
								'view'    => $ranklance_view,
								'orderby' => $ranklance_col,
								'order'   => $ranklance_next,
							),
							$ranklance_base_url
						);
						$ranklance_classes  = 'manage-column column-' . str_replace( '_', '-', $ranklance_col ) . ( $ranklance_sorted ? ' sorted ' . $ranklance_order : ' sortable desc' ) . ( 'hits' === $ranklance_col ? ' ranklance-num' : '' );
						?>
						<th scope="col" class="<?php echo esc_attr( $ranklance_classes ); ?>" <?php echo $ranklance_sorted ? 'aria-sort="' . esc_attr( 'asc' === $ranklance_order ? 'ascending' : 'descending' ) . '"' : ''; ?>>
							<a href="<?php echo esc_url( $ranklance_sort_url ); ?>">
								<span><?php echo esc_html( $ranklance_col_label ); ?></span>
								<span class="sorting-indicators"><span class="sorting-indicator asc" aria-hidden="true"></span><span class="sorting-indicator desc" aria-hidden="true"></span></span>
							</a>
						</th>
					<?php endforeach; ?>
					<th scope="col" class="column-source"><?php esc_html_e( 'Source', 'ranklance' ); ?></th>
					<th scope="col" class="column-referrer"><?php esc_html_e( 'Last referrer', 'ranklance' ); ?></th>
					<th scope="col" class="column-actions"><?php echo esc_html( $ranklance_can_write ? __( 'Redirect to', 'ranklance' ) : __( 'Actions', 'ranklance' ) ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $ranklance_logs as $ranklance_log ) : ?>
					<?php
					// last_seen is stored in UTC; show it in site time, with "x ago" for scanning.
					$ranklance_seen_gmt = (string) $ranklance_log['last_seen'];
					$ranklance_seen_ts  = strtotime( $ranklance_seen_gmt . ' UTC' );
					$ranklance_referrer = (string) $ranklance_log['last_referrer'];
					$ranklance_row_id   = (string) $ranklance_log['id'];
					if ( (int) $ranklance_log['internal_ref'] ) {
						$ranklance_source = array( 'internal', __( 'Link on your site', 'ranklance' ) );
					} elseif ( ! (int) $ranklance_log['is_bot'] ) {
						$ranklance_source = array( 'visitor', __( 'Visitor', 'ranklance' ) );
					} else {
						$ranklance_source = array( 'bot', __( 'Bot', 'ranklance' ) );
					}
					?>
					<tr>
						<th scope="row" class="check-column">
							<label class="screen-reader-text" for="ranklance-404-cb-<?php echo esc_attr( $ranklance_row_id ); ?>">
								<?php
								/* translators: %s: 404 path. */
								echo esc_html( sprintf( __( 'Select %s', 'ranklance' ), (string) $ranklance_log['path'] ) );
								?>
							</label>
							<input type="checkbox" id="ranklance-404-cb-<?php echo esc_attr( $ranklance_row_id ); ?>" name="ids[]" value="<?php echo esc_attr( $ranklance_row_id ); ?>" form="ranklance-404-bulk" />
						</th>
						<td class="column-path" data-colname="<?php esc_attr_e( 'Path', 'ranklance' ); ?>"><code><?php echo esc_html( (string) $ranklance_log['path'] ); ?></code></td>
						<td class="column-hits ranklance-num" data-colname="<?php esc_attr_e( 'Hits', 'ranklance' ); ?>"><?php echo esc_html( number_format_i18n( (int) $ranklance_log['hits'] ) ); ?></td>
						<td class="column-last-seen" data-colname="<?php esc_attr_e( 'Last seen', 'ranklance' ); ?>">
							<?php if ( $ranklance_seen_ts ) : ?>
								<span title="<?php echo esc_attr( get_date_from_gmt( $ranklance_seen_gmt, $ranklance_datetime ) ); ?>">
									<?php
									/* translators: %s: human-readable time difference, e.g. "2 hours". */
									echo esc_html( sprintf( __( '%s ago', 'ranklance' ), human_time_diff( $ranklance_seen_ts ) ) );
									?>
								</span>
							<?php else : ?>
								&mdash;
							<?php endif; ?>
						</td>
						<td class="column-source" data-colname="<?php esc_attr_e( 'Source', 'ranklance' ); ?>">
							<span class="ranklance-404-source ranklance-404-source--<?php echo esc_attr( $ranklance_source[0] ); ?>" title="<?php echo esc_attr( (string) $ranklance_log['last_user_agent'] ); ?>"><?php echo esc_html( $ranklance_source[1] ); ?></span>
						</td>
						<td class="column-referrer" data-colname="<?php esc_attr_e( 'Last referrer', 'ranklance' ); ?>">
							<?php if ( '' !== $ranklance_referrer ) : ?>
								<span class="ranklance-404-referrer" title="<?php echo esc_attr( $ranklance_referrer ); ?>"><?php echo esc_html( $ranklance_referrer ); ?></span>
							<?php else : ?>
								<span class="ranklance-404-none"><?php esc_html_e( 'Direct / none', 'ranklance' ); ?></span>
							<?php endif; ?>
						</td>
						<td class="column-actions" data-colname="<?php esc_attr_e( 'Actions', 'ranklance' ); ?>">
							<div class="ranklance-404-actions">
								<?php if ( $ranklance_can_write ) : ?>
									<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ranklance-404-redirect-form">
										<?php wp_nonce_field( 'ranklance_404_action' ); ?>
										<input type="hidden" name="action" value="ranklance_404_create_redirect" />
										<input type="hidden" name="id" value="<?php echo esc_attr( $ranklance_row_id ); ?>" />
										<input type="hidden" name="path" value="<?php echo esc_attr( (string) $ranklance_log['path'] ); ?>" />
										<input type="text" name="target" required placeholder="<?php esc_attr_e( '/new-page/ or https://…', 'ranklance' ); ?>" aria-label="<?php esc_attr_e( 'Redirect target URL', 'ranklance' ); ?>" />
										<button type="submit" class="button button-secondary"><?php esc_html_e( 'Create 301', 'ranklance' ); ?></button>
									</form>
								<?php endif; ?>
								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ranklance-404-delete-form">
									<?php wp_nonce_field( 'ranklance_404_action' ); ?>
									<input type="hidden" name="action" value="ranklance_404_delete" />
									<input type="hidden" name="id" value="<?php echo esc_attr( $ranklance_row_id ); ?>" />
									<button type="submit" class="button-link ranklance-404-delete"><?php esc_html_e( 'Delete', 'ranklance' ); ?></button>
								</form>
							</div>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>

	<?php endif; ?>

	<div class="ranklance-card ranklance-404-patterns">
		<h2><?php esc_html_e( 'Ignore patterns', 'ranklance' ); ?></h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'ranklance_404_patterns' ); ?>
			<input type="hidden" name="action" value="ranklance_404_save_patterns" />
			<p>
				<label for="ranklance-404-patterns-field">
					<?php esc_html_e( 'Paths to stop logging, one per line. Use * as a wildcard, e.g. /old-shop/* or /*.aspx. Matching entries already in the list are removed when you save.', 'ranklance' ); ?>
				</label>
			</p>
			<textarea id="ranklance-404-patterns-field" name="patterns" rows="4" class="large-text code"><?php echo esc_textarea( implode( "\n", Not_Found_Monitor::get_ignore_patterns() ) ); ?></textarea>
			<p><button type="submit" class="button"><?php esc_html_e( 'Save ignore patterns', 'ranklance' ); ?></button></p>
		</form>
	</div>
</div>
