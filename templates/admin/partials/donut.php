<?php
/**
 * Reusable SVG donut / score-ring partial.
 *
 * Renders a circular progress ring built from SVG presentation attributes
 * (no inline CSS), with a centered value label overlaid via CSS. Supports
 * a single coloured arc (score rings) or multiple stacked segments
 * (e.g. page-health distribution).
 *
 * Expected variables (set by the including template):
 *
 * @var array<int, array{value: float, class: string}> $donut_segments Segment fractions (0–1) and CSS modifier class.
 * @var int    $donut_size   Outer width/height in px. Default 120.
 * @var int    $donut_stroke Ring thickness in px. Default 10.
 * @var string $donut_value  Large centered label (e.g. "89").
 * @var string $donut_sub    Small caption under the value. Default ''.
 *
 * @package Ranklance
 * @since   1.5.0
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template file; variables are passed in scope.

$donut_size     = isset( $donut_size ) ? (int) $donut_size : 120;
$donut_stroke   = isset( $donut_stroke ) ? (int) $donut_stroke : 10;
$donut_segments = isset( $donut_segments ) && is_array( $donut_segments ) ? $donut_segments : array();
$donut_value    = isset( $donut_value ) ? (string) $donut_value : '';
$donut_sub      = isset( $donut_sub ) ? (string) $donut_sub : '';

$donut_center        = $donut_size / 2;
$donut_radius        = ( $donut_size - $donut_stroke ) / 2;
$donut_circumference = 2 * M_PI * $donut_radius;
$donut_cumulative    = 0.0;
?>
<div class="ranklance-ring">
	<svg width="<?php echo esc_attr( (string) $donut_size ); ?>" height="<?php echo esc_attr( (string) $donut_size ); ?>" viewBox="0 0 <?php echo esc_attr( (string) $donut_size ); ?> <?php echo esc_attr( (string) $donut_size ); ?>" role="img" aria-hidden="true">
		<circle
			class="ranklance-ring-track"
			cx="<?php echo esc_attr( (string) $donut_center ); ?>"
			cy="<?php echo esc_attr( (string) $donut_center ); ?>"
			r="<?php echo esc_attr( (string) $donut_radius ); ?>"
			stroke-width="<?php echo esc_attr( (string) $donut_stroke ); ?>"
		/>
		<?php
		foreach ( $donut_segments as $donut_seg ) :
			$donut_fraction = max( 0.0, min( 1.0, (float) ( $donut_seg['value'] ?? 0 ) ) );
			if ( $donut_fraction <= 0 ) {
				continue;
			}
			$donut_len    = $donut_fraction * $donut_circumference;
			$donut_gap    = $donut_circumference - $donut_len;
			$donut_offset = -$donut_cumulative;
			$donut_class  = isset( $donut_seg['class'] ) ? sanitize_html_class( $donut_seg['class'] ) : '';
			?>
			<circle
				class="ranklance-ring-arc <?php echo esc_attr( $donut_class ); ?>"
				cx="<?php echo esc_attr( (string) $donut_center ); ?>"
				cy="<?php echo esc_attr( (string) $donut_center ); ?>"
				r="<?php echo esc_attr( (string) $donut_radius ); ?>"
				stroke-width="<?php echo esc_attr( (string) $donut_stroke ); ?>"
				stroke-dasharray="<?php echo esc_attr( round( $donut_len, 2 ) . ' ' . round( $donut_gap, 2 ) ); ?>"
				stroke-dashoffset="<?php echo esc_attr( (string) round( $donut_offset, 2 ) ); ?>"
			/>
			<?php
			$donut_cumulative += $donut_len;
		endforeach;
		?>
	</svg>
	<?php if ( '' !== $donut_value ) : ?>
		<span class="ranklance-ring-label">
			<span class="ranklance-ring-value"><?php echo esc_html( $donut_value ); ?></span>
			<?php if ( '' !== $donut_sub ) : ?>
				<span class="ranklance-ring-sub"><?php echo esc_html( $donut_sub ); ?></span>
			<?php endif; ?>
		</span>
	<?php endif; ?>
</div>
