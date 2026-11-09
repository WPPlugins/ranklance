<?php
/**
 * Frontend partial: breadcrumb trail.
 *
 * Renders an accessible breadcrumb navigation from a prepared trail. Separators
 * are added by CSS (decorative, not announced to assistive tech); the final
 * crumb is marked with aria-current="page" and is not a link.
 *
 * @package Ranklance
 * @since   1.6.0
 *
 * @var array<int, array{name: string, url: string}> $ranklance_trail Ordered crumbs.
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( empty( $ranklance_trail ) || ! is_array( $ranklance_trail ) ) {
	return;
}

$ranklance_last = count( $ranklance_trail ) - 1;
?>
<nav class="ranklance-breadcrumbs" aria-label="<?php esc_attr_e( 'Breadcrumb', 'ranklance' ); ?>">
	<ol class="ranklance-breadcrumbs__list">
		<?php foreach ( $ranklance_trail as $ranklance_i => $ranklance_crumb ) : ?>
			<li class="ranklance-breadcrumbs__item">
				<?php if ( $ranklance_i === $ranklance_last ) : ?>
					<span class="ranklance-breadcrumbs__current" aria-current="page"><?php echo esc_html( $ranklance_crumb['name'] ); ?></span>
				<?php else : ?>
					<a class="ranklance-breadcrumbs__link" href="<?php echo esc_url( $ranklance_crumb['url'] ); ?>"><?php echo esc_html( $ranklance_crumb['name'] ); ?></a>
				<?php endif; ?>
			</li>
		<?php endforeach; ?>
	</ol>
</nav>
