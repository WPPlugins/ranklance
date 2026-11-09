<?php
/**
 * Settings tab partial: Local Business (single-location NAP).
 *
 * Captures business name, address, phone, geo, hours, and type. When enabled
 * with a name, Local_Business_Node emits a single LocalBusiness node into the
 * schema @graph. Single-location only.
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

$ranklance_types = array(
	'LocalBusiness'               => __( 'Local Business (generic)', 'ranklance' ),
	'Store'                       => __( 'Store', 'ranklance' ),
	'Restaurant'                  => __( 'Restaurant', 'ranklance' ),
	'ProfessionalService'         => __( 'Professional Service', 'ranklance' ),
	'MedicalBusiness'             => __( 'Medical Business', 'ranklance' ),
	'HomeAndConstructionBusiness' => __( 'Home & Construction', 'ranklance' ),
);
$ranklance_type  = (string) $settings->get( 'local_business.type', 'LocalBusiness' );
?>

<div class="ranklance-card">
	<h2><?php esc_html_e( 'Local Business', 'ranklance' ); ?></h2>
	<p class="description">
		<?php esc_html_e( 'Add your business details to emit a single-location LocalBusiness schema node. Leave disabled if you are not a local business.', 'ranklance' ); ?>
	</p>

	<table class="form-table">
		<tr>
			<th scope="row"><?php esc_html_e( 'Enable', 'ranklance' ); ?></th>
			<td>
				<label>
					<input type="checkbox" name="lb_enabled" value="1" <?php checked( (bool) $settings->get( 'local_business.enabled', false ) ); ?> />
					<?php esc_html_e( 'Output LocalBusiness schema for this site', 'ranklance' ); ?>
				</label>
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="lb_type"><?php esc_html_e( 'Business type', 'ranklance' ); ?></label></th>
			<td>
				<select id="lb_type" name="lb_type">
					<?php foreach ( $ranklance_types as $ranklance_value => $ranklance_label ) : ?>
						<option value="<?php echo esc_attr( $ranklance_value ); ?>" <?php selected( $ranklance_type, $ranklance_value ); ?>><?php echo esc_html( $ranklance_label ); ?></option>
					<?php endforeach; ?>
				</select>
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="lb_name"><?php esc_html_e( 'Business name', 'ranklance' ); ?></label></th>
			<td><input type="text" class="regular-text" id="lb_name" name="lb_name" value="<?php echo esc_attr( (string) $settings->get( 'local_business.name', '' ) ); ?>" /></td>
		</tr>
		<tr>
			<th scope="row"><label for="lb_phone"><?php esc_html_e( 'Phone', 'ranklance' ); ?></label></th>
			<td><input type="text" class="regular-text" id="lb_phone" name="lb_phone" value="<?php echo esc_attr( (string) $settings->get( 'local_business.phone', '' ) ); ?>" /></td>
		</tr>
		<tr>
			<th scope="row"><label for="lb_street"><?php esc_html_e( 'Street address', 'ranklance' ); ?></label></th>
			<td><input type="text" class="regular-text" id="lb_street" name="lb_street" value="<?php echo esc_attr( (string) $settings->get( 'local_business.street', '' ) ); ?>" /></td>
		</tr>
		<tr>
			<th scope="row"><label for="lb_city"><?php esc_html_e( 'City / locality', 'ranklance' ); ?></label></th>
			<td><input type="text" class="regular-text" id="lb_city" name="lb_city" value="<?php echo esc_attr( (string) $settings->get( 'local_business.city', '' ) ); ?>" /></td>
		</tr>
		<tr>
			<th scope="row"><label for="lb_region"><?php esc_html_e( 'Region / state', 'ranklance' ); ?></label></th>
			<td><input type="text" class="regular-text" id="lb_region" name="lb_region" value="<?php echo esc_attr( (string) $settings->get( 'local_business.region', '' ) ); ?>" /></td>
		</tr>
		<tr>
			<th scope="row"><label for="lb_postal"><?php esc_html_e( 'Postal code', 'ranklance' ); ?></label></th>
			<td><input type="text" class="regular-text" id="lb_postal" name="lb_postal" value="<?php echo esc_attr( (string) $settings->get( 'local_business.postal', '' ) ); ?>" /></td>
		</tr>
		<tr>
			<th scope="row"><label for="lb_country"><?php esc_html_e( 'Country', 'ranklance' ); ?></label></th>
			<td><input type="text" class="regular-text" id="lb_country" name="lb_country" value="<?php echo esc_attr( (string) $settings->get( 'local_business.country', '' ) ); ?>" placeholder="<?php esc_attr_e( 'e.g. US', 'ranklance' ); ?>" /></td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'Coordinates', 'ranklance' ); ?></th>
			<td>
				<input type="text" class="small-text" id="lb_lat" name="lb_lat" value="<?php echo esc_attr( (string) $settings->get( 'local_business.lat', '' ) ); ?>" placeholder="<?php esc_attr_e( 'Latitude', 'ranklance' ); ?>" aria-label="<?php esc_attr_e( 'Latitude', 'ranklance' ); ?>" />
				<input type="text" class="small-text" id="lb_lng" name="lb_lng" value="<?php echo esc_attr( (string) $settings->get( 'local_business.lng', '' ) ); ?>" placeholder="<?php esc_attr_e( 'Longitude', 'ranklance' ); ?>" aria-label="<?php esc_attr_e( 'Longitude', 'ranklance' ); ?>" />
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="lb_hours"><?php esc_html_e( 'Opening hours', 'ranklance' ); ?></label></th>
			<td>
				<textarea id="lb_hours" name="lb_hours" rows="3" class="large-text code" placeholder="Mo-Fr 09:00-17:00"><?php echo esc_textarea( (string) $settings->get( 'local_business.hours', '' ) ); ?></textarea>
				<p class="description"><?php esc_html_e( 'One directive per line in schema.org format, e.g. "Mo-Fr 09:00-17:00" or "Sa 10:00-14:00".', 'ranklance' ); ?></p>
			</td>
		</tr>
	</table>
</div>
