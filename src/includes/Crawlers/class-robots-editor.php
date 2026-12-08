<?php
/**
 * User-editable robots.txt custom rules.
 *
 * Lets the site owner append free-text directives to the virtual robots.txt
 * that WordPress serves. Runs on the `robots_txt` filter at a later priority
 * than AI_Crawler_Registry so the owner's rules are appended *after* the
 * managed AI-crawler block, keeping a single merged output with each concern
 * owning its own delimited section.
 *
 * The rules are stored as free text under `robots.custom_rules` in the single
 * serialized `ranklance_settings` option and are validated line-by-line so
 * only well-formed robots directives (or comments/blank lines) reach output.
 *
 * @package Ranklance\Crawlers
 * @since   1.6.0
 */

declare( strict_types=1 );

namespace Ranklance\Crawlers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Robots_Editor
 *
 * @since 1.6.0
 */
class Robots_Editor {

	/**
	 * Settings sub-key (under `ranklance_settings`) holding the raw custom rules.
	 *
	 * @since 1.6.0
	 */
	const SETTINGS_GROUP = 'robots';

	/**
	 * Directive names permitted in custom rules. Anything else on a non-comment,
	 * non-blank line is dropped so the editor cannot inject arbitrary content
	 * into the served robots.txt.
	 *
	 * @since 1.6.0
	 * @var string[]
	 */
	const ALLOWED_DIRECTIVES = array(
		'user-agent',
		'disallow',
		'allow',
		'sitemap',
		'crawl-delay',
		'host',
	);

	/**
	 * Registers the robots_txt filter at priority 21.
	 *
	 * Priority 21 places the owner's custom rules after AI_Crawler_Registry's
	 * managed block (registered at priority 20 in Plugin::init()).
	 *
	 * @since 1.6.0
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_filter( 'robots_txt', array( __CLASS__, 'filter_robots_txt' ), 21, 2 );
	}

	/**
	 * Appends the owner's validated custom rules to the virtual robots.txt.
	 *
	 * WordPress only invokes the `robots_txt` filter when no physical robots.txt
	 * exists on disk; when one is present these edits do not take effect, which
	 * the settings screen warns about (see has_physical_file()).
	 *
	 * @since 1.6.0
	 *
	 * @param string $output The robots.txt content generated so far.
	 * @param bool   $public Whether the site is search-engine visible.
	 * @return string Robots.txt content with custom rules appended.
	 */
	public static function filter_robots_txt( string $output, $public ): string {
		if ( ! $public ) {
			return $output;
		}

		$rules = self::sanitize_rules( self::get_raw_rules() );

		if ( '' === trim( $rules ) ) {
			return $output;
		}

		return rtrim( $output ) . "\n\n# Ranklance — custom rules\n" . $rules . "\n";
	}

	/**
	 * Reads the raw (unsanitized) custom rules from settings.
	 *
	 * @since 1.6.0
	 *
	 * @return string Raw custom rules, or empty string when none are set.
	 */
	public static function get_raw_rules(): string {
		$settings = get_option( \Ranklance\Settings::OPTION_KEY, array() );

		if ( ! is_array( $settings ) ) {
			return '';
		}

		return isset( $settings[ self::SETTINGS_GROUP ]['custom_rules'] )
			? (string) $settings[ self::SETTINGS_GROUP ]['custom_rules']
			: '';
	}

	/**
	 * Validates custom-rule text, keeping only safe robots.txt lines.
	 *
	 * Blank lines and comments (`# …`) are preserved for readability. Every
	 * other line must be a `directive: value` pair whose directive is in
	 * ALLOWED_DIRECTIVES; non-conforming lines are dropped. HTML tags and
	 * control characters are stripped first.
	 *
	 * @since 1.6.0
	 *
	 * @param string $raw Raw custom-rule text.
	 * @return string Sanitized text safe to emit in robots.txt.
	 */
	public static function sanitize_rules( string $raw ): string {
		$raw   = wp_strip_all_tags( $raw );
		$lines = preg_split( '/\r\n|\r|\n/', $raw );

		if ( false === $lines ) {
			return '';
		}

		$clean = array();

		foreach ( $lines as $line ) {
			$line = trim( $line );

			// Preserve blank lines and comments verbatim.
			if ( '' === $line || 0 === strpos( $line, '#' ) ) {
				$clean[] = $line;
				continue;
			}

			$parts = explode( ':', $line, 2 );

			if ( count( $parts ) !== 2 ) {
				continue;
			}

			$directive = strtolower( trim( $parts[0] ) );

			if ( ! in_array( $directive, self::ALLOWED_DIRECTIVES, true ) ) {
				continue;
			}

			$clean[] = $line;
		}

		return trim( implode( "\n", $clean ) );
	}

	/**
	 * Reports whether a physical robots.txt exists at the web root.
	 *
	 * When one does, WordPress bypasses the `robots_txt` filter entirely, so
	 * virtual edits made here have no effect. The settings screen surfaces this
	 * so the owner understands why their changes are not visible.
	 *
	 * @since 1.6.0
	 *
	 * @return bool True when a physical robots.txt is present at ABSPATH.
	 */
	public static function has_physical_file(): bool {
		return file_exists( ABSPATH . 'robots.txt' );
	}

	/**
	 * Finds "Sitemap:" lines that point at sitemaps this site does not serve.
	 *
	 * While Ranklance serves /sitemap.xml it disables WordPress core's
	 * /wp-sitemap.xml, and /sitemap_index.xml is the index URL of Yoast,
	 * Rank Math and similar plugins, typically left behind after switching.
	 * Search engines that follow these lines get a 404.
	 *
	 * @since 2.1.1
	 *
	 * @param string $text Robots.txt content or custom rules.
	 * @return array<int, string> The offending lines, trimmed.
	 */
	public static function find_stale_sitemap_lines( string $text ): array {
		$stale = array();

		foreach ( preg_split( '/\r\n|\r|\n/', $text ) ?: array() as $line ) {
			$line = trim( $line );
			if ( ! preg_match( '/^sitemap\s*:\s*(\S+)/i', $line, $m ) ) {
				continue;
			}

			$path = strtolower( (string) wp_parse_url( $m[1], PHP_URL_PATH ) );
			if ( str_ends_with( $path, '/sitemap_index.xml' ) || str_ends_with( $path, '/wp-sitemap.xml' ) ) {
				$stale[] = $line;
			}
		}

		return $stale;
	}

	/**
	 * Reads the physical robots.txt at the web root, if there is one.
	 *
	 * @since 2.1.1
	 *
	 * @return string File contents, or empty string when absent/unreadable.
	 */
	public static function get_physical_contents(): string {
		if ( ! self::has_physical_file() ) {
			return '';
		}

		$contents = file_get_contents( ABSPATH . 'robots.txt' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file at the web root.

		return is_string( $contents ) ? $contents : '';
	}
}
