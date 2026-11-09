<?php
/**
 * Settings tab partial: Robots.txt editor.
 *
 * Free-text custom robots.txt rules, appended after the managed AI-crawler
 * block. Saved via the ranklance_save_settings AJAX handler (tab = robots).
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

$ranklance_custom_rules = \Ranklance\Crawlers\Robots_Editor::get_raw_rules();
$ranklance_has_physical = \Ranklance\Crawlers\Robots_Editor::has_physical_file();
$ranklance_robots_url   = home_url( '/robots.txt' );
?>

<div class="ranklance-card">
	<h2><?php esc_html_e( 'Robots.txt', 'ranklance' ); ?></h2>
	<p class="description">
		<?php esc_html_e( 'Add custom rules to your robots.txt. They are appended after the WordPress defaults and the AI-crawler rules — each section is managed separately, so your rules never overwrite them.', 'ranklance' ); ?>
	</p>

	<?php if ( $ranklance_has_physical ) : ?>
		<div class="notice notice-warning inline">
			<p>
				<?php esc_html_e( 'A physical robots.txt exists at the site root. WordPress serves that file instead of the virtual one, so rules added here will not take effect until it is removed:', 'ranklance' ); ?>
				<code><?php echo esc_html( ABSPATH . 'robots.txt' ); ?></code>
			</p>
		</div>
	<?php endif; ?>

	<table class="form-table">
		<tr>
			<th scope="row">
				<label for="robots_custom_rules"><?php esc_html_e( 'Custom rules', 'ranklance' ); ?></label>
			</th>
			<td>
				<textarea id="robots_custom_rules" name="robots_custom_rules" rows="10" class="large-text code" spellcheck="false"><?php echo esc_textarea( $ranklance_custom_rules ); ?></textarea>
				<p class="description">
					<?php esc_html_e( 'One directive per line, for example "Disallow: /private/" or "Sitemap: https://example.com/sitemap_index.xml". Only valid directives (User-agent, Disallow, Allow, Sitemap, Crawl-delay, Host), comments (#), and blank lines are saved.', 'ranklance' ); ?>
				</p>
				<p>
					<a href="<?php echo esc_url( $ranklance_robots_url ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'View your robots.txt', 'ranklance' ); ?></a>
				</p>
			</td>
		</tr>
	</table>
</div>
