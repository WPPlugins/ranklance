<?php
/**
 * Settings tab partial: Title & meta templates.
 *
 * Per-public-post-type default title and meta-description templates with token
 * support. A value set on an individual post always overrides its template.
 * Saved via the ranklance_save_settings AJAX handler (tab = meta_templates).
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

$ranklance_post_types = get_post_types( array( 'public' => true ), 'objects' );
unset( $ranklance_post_types['attachment'] );
?>

<div class="ranklance-card">
	<h2><?php esc_html_e( 'Title & Meta Templates', 'ranklance' ); ?></h2>
	<p class="description">
		<?php esc_html_e( 'Set default title and meta-description templates per post type. A value set on an individual post always overrides its template.', 'ranklance' ); ?>
	</p>

	<p class="description">
		<strong><?php esc_html_e( 'Available tokens:', 'ranklance' ); ?></strong><br />
		<?php
		$ranklance_token_help = array();
		foreach ( \Ranklance\SEO\Meta_Template_Resolver::TOKENS as $ranklance_token => $ranklance_token_desc ) {
			$ranklance_token_help[] = '<code>' . esc_html( $ranklance_token ) . '</code> — ' . esc_html( $ranklance_token_desc );
		}
		echo wp_kses(
			implode( '<br />', $ranklance_token_help ),
			array(
				'code' => array(),
				'br'   => array(),
			)
		);
		?>
	</p>
</div>

<?php foreach ( $ranklance_post_types as $ranklance_pt ) : ?>
	<?php
	$ranklance_slug      = $ranklance_pt->name;
	$ranklance_title_tpl = \Ranklance\SEO\Meta_Template_Resolver::get_template( $ranklance_slug, 'title' );
	$ranklance_desc_tpl  = \Ranklance\SEO\Meta_Template_Resolver::get_template( $ranklance_slug, 'description' );
	?>
	<div class="ranklance-card">
		<h3><?php echo esc_html( $ranklance_pt->labels->name ); ?></h3>
		<table class="form-table">
			<tr>
				<th scope="row">
					<label for="meta_title_tpl_<?php echo esc_attr( $ranklance_slug ); ?>"><?php esc_html_e( 'Title template', 'ranklance' ); ?></label>
				</th>
				<td>
					<input type="text" class="large-text" id="meta_title_tpl_<?php echo esc_attr( $ranklance_slug ); ?>"
						name="meta_title_tpl_<?php echo esc_attr( $ranklance_slug ); ?>"
						value="<?php echo esc_attr( $ranklance_title_tpl ); ?>"
						placeholder="%title% %sep% %sitename%" />
				</td>
			</tr>
			<tr>
				<th scope="row">
					<label for="meta_desc_tpl_<?php echo esc_attr( $ranklance_slug ); ?>"><?php esc_html_e( 'Meta description template', 'ranklance' ); ?></label>
				</th>
				<td>
					<textarea class="large-text" rows="2" id="meta_desc_tpl_<?php echo esc_attr( $ranklance_slug ); ?>"
						name="meta_desc_tpl_<?php echo esc_attr( $ranklance_slug ); ?>"><?php echo esc_textarea( $ranklance_desc_tpl ); ?></textarea>
				</td>
			</tr>
		</table>
	</div>
<?php endforeach; ?>
