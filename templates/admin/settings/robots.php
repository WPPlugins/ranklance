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

// Sitemap line checks only matter while Ranklance serves /sitemap.xml.
$ranklance_sitemap_on    = \Ranklance\SEO\XML_Sitemap::is_served();
$ranklance_sitemap_url   = \Ranklance\SEO\XML_Sitemap::url();
$ranklance_physical_txt  = $ranklance_has_physical ? \Ranklance\Crawlers\Robots_Editor::get_physical_contents() : '';
// With a physical file the custom rules are not served at all; that warning covers it.
$ranklance_stale_custom  = ( $ranklance_sitemap_on && ! $ranklance_has_physical ) ? \Ranklance\Crawlers\Robots_Editor::find_stale_sitemap_lines( $ranklance_custom_rules ) : array();
$ranklance_stale_file    = $ranklance_sitemap_on ? \Ranklance\Crawlers\Robots_Editor::find_stale_sitemap_lines( $ranklance_physical_txt ) : array();
$ranklance_file_no_line  = $ranklance_sitemap_on && $ranklance_has_physical && false === stripos( $ranklance_physical_txt, 'Sitemap: ' . $ranklance_sitemap_url );
?>

<div class="ranklance-card">
	<h2><?php esc_html_e( 'Robots.txt', 'ranklance' ); ?></h2>
	<p class="description">
		<?php esc_html_e( 'Add custom rules to your robots.txt. They are appended after the WordPress defaults and the AI-crawler rules — each section is managed separately, so your rules never overwrite them.', 'ranklance' ); ?>
	</p>

	<?php if ( $ranklance_sitemap_on && ! $ranklance_has_physical ) : ?>
		<p class="description">
			<?php esc_html_e( 'Ranklance adds this line for your sitemap automatically:', 'ranklance' ); ?>
			<code><?php echo esc_html( 'Sitemap: ' . $ranklance_sitemap_url ); ?></code>
		</p>
	<?php endif; ?>

	<?php if ( $ranklance_has_physical ) : ?>
		<div class="notice notice-warning inline">
			<p>
				<?php esc_html_e( 'A physical robots.txt exists at the site root. WordPress serves that file instead of the virtual one, so rules added here will not take effect until it is removed:', 'ranklance' ); ?>
				<code><?php echo esc_html( ABSPATH . 'robots.txt' ); ?></code>
			</p>
			<?php if ( $ranklance_file_no_line ) : ?>
				<p>
					<?php esc_html_e( 'That file does not point search engines to your sitemap. Add this line to it, or remove the file so Ranklance can add it:', 'ranklance' ); ?>
					<code><?php echo esc_html( 'Sitemap: ' . $ranklance_sitemap_url ); ?></code>
				</p>
			<?php endif; ?>
			<?php if ( ! empty( $ranklance_stale_file ) ) : ?>
				<p><?php esc_html_e( 'It also lists sitemaps this site does not serve (search engines get "not found"). Remove these lines from the file:', 'ranklance' ); ?></p>
				<ul class="ul-disc">
					<?php foreach ( $ranklance_stale_file as $ranklance_stale_line ) : ?>
						<li><code><?php echo esc_html( $ranklance_stale_line ); ?></code></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</div>
	<?php endif; ?>

	<?php if ( ! empty( $ranklance_stale_custom ) ) : ?>
		<div class="notice notice-warning inline">
			<p><?php esc_html_e( 'Your custom rules list sitemaps this site does not serve (search engines get "not found"). Remove these lines; Ranklance already adds the right one:', 'ranklance' ); ?></p>
			<ul class="ul-disc">
				<?php foreach ( $ranklance_stale_custom as $ranklance_stale_line ) : ?>
					<li><code><?php echo esc_html( $ranklance_stale_line ); ?></code></li>
				<?php endforeach; ?>
			</ul>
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
					<?php esc_html_e( 'One directive per line, for example "Disallow: /private/". Only valid directives (User-agent, Disallow, Allow, Sitemap, Crawl-delay, Host), comments (#), and blank lines are saved. You do not need to add your Ranklance sitemap here.', 'ranklance' ); ?>
				</p>
				<p>
					<a href="<?php echo esc_url( $ranklance_robots_url ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'View your robots.txt', 'ranklance' ); ?></a>
				</p>
			</td>
		</tr>
	</table>
</div>
