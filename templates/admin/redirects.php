<?php
/**
 * Redirects admin page.
 *
 * Lists redirect rules and provides add / delete / CSV import-export forms.
 * All mutations post to admin-post.php and are handled by Redirect_Admin.
 *
 * @package Ranklance\Admin
 * @since   2.2.0
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! current_user_can( 'manage_options' ) ) {
	return;
}

$ranklance_manager   = new \Ranklance\SEO\Redirect_Manager();
$ranklance_redirects = $ranklance_manager->get_redirects();
$ranklance_nonce     = \Ranklance\Admin\Redirect_Admin::NONCE_ACTION;

// Read-only notice slug (no state change, so no nonce needed to display it).
$ranklance_notice = isset( $_GET['ranklance_redirect_notice'] ) ? sanitize_key( wp_unslash( $_GET['ranklance_redirect_notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only status slug.
$ranklance_detail = get_transient( 'ranklance_redirect_notice_' . get_current_user_id() );
if ( false !== $ranklance_detail ) {
	delete_transient( 'ranklance_redirect_notice_' . get_current_user_id() );
}

$ranklance_messages = array(
	'added'    => __( 'Redirect added.', 'ranklance' ),
	'deleted'  => __( 'Redirect deleted.', 'ranklance' ),
	'imported' => __( 'Redirects imported.', 'ranklance' ),
);

$ranklance_status_codes = array( 301, 302, 307, 410 );

// All rules live in one option, so paginate by slicing that array.
$ranklance_per_page  = 20;
$ranklance_total     = count( $ranklance_redirects );
$ranklance_pages     = max( 1, (int) ceil( $ranklance_total / $ranklance_per_page ) );
$ranklance_paged     = min( $ranklance_pages, max( 1, isset( $_GET['paged'] ) ? absint( $_GET['paged'] ) : 1 ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only page number.
$ranklance_redirects = array_slice( $ranklance_redirects, ( $ranklance_paged - 1 ) * $ranklance_per_page, $ranklance_per_page );
?>
<div class="wrap">
	<h1><?php esc_html_e( 'Redirects', 'ranklance' ); ?></h1>

	<?php if ( '' !== $ranklance_notice ) : ?>
		<?php $ranklance_is_error = ( 'error' === $ranklance_notice ); ?>
		<div class="notice <?php echo $ranklance_is_error ? 'notice-error' : 'notice-success'; ?> is-dismissible">
			<p>
				<?php
				if ( is_string( $ranklance_detail ) && '' !== $ranklance_detail ) {
					echo esc_html( $ranklance_detail );
				} elseif ( isset( $ranklance_messages[ $ranklance_notice ] ) ) {
					echo esc_html( $ranklance_messages[ $ranklance_notice ] );
				} else {
					esc_html_e( 'Something went wrong. Please try again.', 'ranklance' );
				}
				?>
			</p>
		</div>
	<?php endif; ?>

	<h2><?php esc_html_e( 'Add a redirect', 'ranklance' ); ?></h2>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="ranklance_redirect_add" />
		<?php wp_nonce_field( $ranklance_nonce ); ?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="ranklance-source"><?php esc_html_e( 'Source path', 'ranklance' ); ?></label></th>
				<td>
					<input name="source_path" id="ranklance-source" type="text" class="regular-text" placeholder="/old-page" required />
					<p class="description"><?php esc_html_e( 'The path to match, starting with a slash. With "regex" ticked, a regular expression (without delimiters).', 'ranklance' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="ranklance-target"><?php esc_html_e( 'Target URL', 'ranklance' ); ?></label></th>
				<td>
					<input name="target_url" id="ranklance-target" type="text" class="regular-text" placeholder="https://example.com/new-page" />
					<p class="description"><?php esc_html_e( 'Where to send visitors. Leave empty for a 410 (Gone) response.', 'ranklance' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="ranklance-status"><?php esc_html_e( 'Status code', 'ranklance' ); ?></label></th>
				<td>
					<select name="status_code" id="ranklance-status">
						<?php foreach ( $ranklance_status_codes as $ranklance_code ) : ?>
							<option value="<?php echo esc_attr( (string) $ranklance_code ); ?>"><?php echo esc_html( (string) $ranklance_code ); ?></option>
						<?php endforeach; ?>
					</select>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Regex', 'ranklance' ); ?></th>
				<td>
					<label><input name="is_regex" type="checkbox" value="1" /> <?php esc_html_e( 'Treat the source path as a regular expression (supports backreferences in the target).', 'ranklance' ); ?></label>
				</td>
			</tr>
		</table>
		<?php submit_button( __( 'Add redirect', 'ranklance' ) ); ?>
	</form>

	<h2><?php esc_html_e( 'Existing redirects', 'ranklance' ); ?></h2>
	<?php if ( empty( $ranklance_redirects ) ) : ?>
		<p><?php esc_html_e( 'No redirects yet.', 'ranklance' ); ?></p>
	<?php else : ?>
		<table class="wp-list-table widefat fixed striped">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Source', 'ranklance' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Target', 'ranklance' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Type', 'ranklance' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Hits', 'ranklance' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Created', 'ranklance' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Actions', 'ranklance' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $ranklance_redirects as $ranklance_rule ) : ?>
					<tr>
						<td><code><?php echo esc_html( $ranklance_rule['source_path'] ); ?></code></td>
						<td><?php echo '' !== $ranklance_rule['target'] ? esc_html( $ranklance_rule['target'] ) : '<em>' . esc_html__( '— (410 Gone)', 'ranklance' ) . '</em>'; ?></td>
						<td>
							<?php
							echo esc_html( (string) $ranklance_rule['status_code'] );
							if ( $ranklance_rule['is_regex'] ) {
								echo ' · ' . esc_html__( 'regex', 'ranklance' );
							}
							?>
						</td>
						<td><?php echo esc_html( (string) $ranklance_rule['hit_count'] ); ?></td>
						<td><?php echo esc_html( $ranklance_rule['created_at'] ); ?></td>
						<td>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
								<input type="hidden" name="action" value="ranklance_redirect_delete" />
								<input type="hidden" name="source_path" value="<?php echo esc_attr( $ranklance_rule['source_path'] ); ?>" />
								<?php wp_nonce_field( $ranklance_nonce ); ?>
								<button type="submit" class="button-link delete"><?php esc_html_e( 'Delete', 'ranklance' ); ?></button>
							</form>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>

		<?php if ( $ranklance_pages > 1 ) : ?>
			<div class="tablenav bottom">
				<div class="tablenav-pages">
					<span class="displaying-num">
						<?php
						/* translators: %s: number of redirects. */
						echo esc_html( sprintf( _n( '%s item', '%s items', $ranklance_total, 'ranklance' ), number_format_i18n( $ranklance_total ) ) );
						?>
					</span>
					<?php
					// paginate_links() copies the current query args back in; drop the one-shot notice so it does not reappear on every page.
					$ranklance_strip_notice = static fn( $link ) => remove_query_arg( 'ranklance_redirect_notice', $link );
					add_filter( 'paginate_links', $ranklance_strip_notice );

					$ranklance_links = paginate_links(
						array(
							'base'      => add_query_arg( 'paged', '%#%' ),
							'format'    => '',
							'current'   => $ranklance_paged,
							'total'     => $ranklance_pages,
							'prev_text' => '&lsaquo;',
							'next_text' => '&rsaquo;',
							'type'      => 'array',
						)
					);
					remove_filter( 'paginate_links', $ranklance_strip_notice );
					foreach ( (array) $ranklance_links as $ranklance_link ) {
						// Core sizes .tablenav-pages .button as list-table nav boxes; the "…" stays plain text.
						if ( false === strpos( $ranklance_link, 'dots' ) ) {
							$ranklance_link = strtr(
								$ranklance_link,
								array(
									'page-numbers current' => 'button button-primary page-numbers current',
									'page-numbers'         => 'button page-numbers',
								)
							);
						}
						echo wp_kses_post( $ranklance_link ) . ' ';
					}
					?>
				</div>
			</div>
		<?php endif; ?>
	<?php endif; ?>

	<h2><?php esc_html_e( 'Import / export', 'ranklance' ); ?></h2>
	<p>
		<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=ranklance_redirect_export' ), $ranklance_nonce ) ); ?>"><?php esc_html_e( 'Export CSV', 'ranklance' ); ?></a>
	</p>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data">
		<input type="hidden" name="action" value="ranklance_redirect_import" />
		<?php wp_nonce_field( $ranklance_nonce ); ?>
		<input type="file" name="csv_file" accept=".csv" required />
		<?php submit_button( __( 'Import CSV', 'ranklance' ), 'secondary', 'submit', false ); ?>
		<p class="description"><?php esc_html_e( 'CSV columns: source_path, target, status_code, is_regex, created_at.', 'ranklance' ); ?></p>
	</form>
</div>
