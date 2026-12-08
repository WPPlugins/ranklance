<?php
/**
 * Settings tab partial: Crawler.
 *
 * Hosting profile, batch sizes, rate limiting, and URL exclusions.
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

$ranklance_post_types = get_post_types( array( 'public' => true ), 'objects' );
$crawl_types          = (array) $settings->get( 'crawler.post_types', \Ranklance\Crawler\Crawler::default_post_types() );
?>

<div class="ranklance-card">
	<h2><?php esc_html_e( 'Crawler Settings', 'ranklance' ); ?></h2>
	<table class="form-table">
		<tr>
			<th scope="row"><label for="hosting_profile"><?php esc_html_e( 'Hosting Profile', 'ranklance' ); ?></label></th>
			<td>
				<select id="hosting_profile" name="hosting_profile">
					<?php
					$profiles        = array(
						'shared'    => __( 'Shared Hosting (conservative)', 'ranklance' ),
						'vps'       => __( 'VPS (moderate)', 'ranklance' ),
						'dedicated' => __( 'Dedicated / Cloud (aggressive)', 'ranklance' ),
					);
					$current_profile = $settings->get( 'crawler.hosting_profile', 'shared' );
					foreach ( $profiles as $pval => $plabel ) :
						?>
						<option value="<?php echo esc_attr( $pval ); ?>" <?php selected( $current_profile, $pval ); ?>><?php echo esc_html( $plabel ); ?></option>
					<?php endforeach; ?>
				</select>
				<p class="description"><?php esc_html_e( 'Affects batch size and rate limiting.', 'ranklance' ); ?></p>
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="crawler_batch_size"><?php esc_html_e( 'Batch Size', 'ranklance' ); ?></label></th>
			<td><input type="number" id="crawler_batch_size" name="batch_size" min="1" max="200" value="<?php echo esc_attr( (string) $settings->get( 'crawler.batch_size', 10 ) ); ?>" class="small-text" /></td>
		</tr>
		<tr>
			<th scope="row"><label for="crawler_rate_limit"><?php esc_html_e( 'Rate Limit (seconds)', 'ranklance' ); ?></label></th>
			<td><input type="number" id="crawler_rate_limit" name="rate_limit" min="0.1" max="10" step="0.1" value="<?php echo esc_attr( (string) $settings->get( 'crawler.rate_limit', 3 ) ); ?>" class="small-text" /></td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'Post Types to Crawl', 'ranklance' ); ?></th>
			<td>
				<?php
				foreach ( $ranklance_post_types as $pt ) :
					if ( 'attachment' === $pt->name ) {
						continue;
					}
					?>
					<label><input type="checkbox" name="crawler_post_types[]" value="<?php echo esc_attr( $pt->name ); ?>" <?php checked( in_array( $pt->name, $crawl_types, true ) ); ?> /> <?php echo esc_html( $pt->label ); ?></label><br />
				<?php endforeach; ?>
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="crawler_exclusions"><?php esc_html_e( 'Exclusion Patterns', 'ranklance' ); ?></label></th>
			<td>
				<textarea id="crawler_exclusions" name="exclusions" rows="4" class="large-text"><?php echo esc_textarea( implode( "\n", (array) $settings->get( 'crawler.exclusions', array() ) ) ); ?></textarea>
				<p class="description"><?php esc_html_e( 'One URL pattern per line. URLs containing these strings will be skipped.', 'ranklance' ); ?></p>
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="crawler_max_urls"><?php esc_html_e( 'Max URLs per Crawl', 'ranklance' ); ?></label></th>
			<td><input type="number" id="crawler_max_urls" name="max_urls" min="10" max="100000" value="<?php echo esc_attr( (string) $settings->get( 'crawler.max_urls', 10000 ) ); ?>" class="small-text" /></td>
		</tr>
	</table>
</div>
