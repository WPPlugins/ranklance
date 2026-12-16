<?php
/**
 * Term edit screen row: "Hub page" checkbox for categories and tags.
 *
 * A hub is always indexed, even when it has fewer posts than the
 * near-empty archive threshold on Settings › General.
 *
 * @package Ranklance
 * @since   2.2.0
 *
 * @var bool $is_hub Whether the term is currently marked as a hub.
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<tr class="form-field ranklance-term-hub">
	<th scope="row"><?php esc_html_e( 'Ranklance hub page', 'ranklance' ); ?></th>
	<td>
		<?php wp_nonce_field( \Ranklance\SEO\Robots_Meta::HUB_NONCE_ACTION, 'ranklance_term_hub_nonce' ); ?>
		<label>
			<input type="checkbox" name="ranklance_hub_term" value="1" <?php checked( $is_hub ); ?> />
			<?php esc_html_e( 'Always let search engines index this archive', 'ranklance' ); ?>
		</label>
		<p class="description"><?php esc_html_e( 'Use this for categories or tags you are building into topic hubs. Otherwise, archives with very few posts can be set to noindex on Ranklance › Settings › General.', 'ranklance' ); ?></p>
	</td>
</tr>
