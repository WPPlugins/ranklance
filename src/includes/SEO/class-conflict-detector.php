<?php
/**
 * SEO plugin conflict detection and coexistence mode.
 *
 * Detects Yoast, Rank Math, AIOSEO, and SEOPress on activation
 * and at runtime. Shows an admin notice with guidance and enables
 * AEO-only execution mode to avoid duplicate meta/schema output
 * when another SEO plugin handles those concerns.
 *
 * @package Ranklance\SEO
 * @since   1.0.0
 */

declare( strict_types=1 );
namespace Ranklance\SEO;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Conflict_Detector
 *
 * Handles SEO plugin conflict detection, admin notices, and
 * AEO-only mode toggling. Checks for known SEO plugins and
 * adjusts output behaviour to avoid duplicate meta tags,
 * schema, and title overrides.
 *
 * @since 1.0.0
 */
class Conflict_Detector {

	/**
	 * Option name for storing detected conflicts.
	 *
	 * @since 1.0.0
	 */
	const OPTION_CONFLICTS = 'ranklance_detected_conflicts';

	/**
	 * Option storing whether a previously-active competitor was deactivated.
	 *
	 * @since 2.0.0
	 */
	const OPTION_DEACTIVATED = 'ranklance_conflict_deactivated';

	/**
	 * Known SEO plugins to check for, keyed by plugin file path.
	 *
	 * @since 1.0.0
	 * @var array<string, string>
	 */
	const KNOWN_PLUGINS = array(
		'wordpress-seo/wp-seo.php'                    => 'Yoast SEO',
		'seo-by-rank-math/rank-math.php'              => 'Rank Math',
		'all-in-one-seo-pack/all_in_one_seo_pack.php' => 'All in One SEO',
		'wp-seopress/seopress.php'                    => 'SEOPress',
	);

	/**
	 * Settings instance for AEO-only mode check.
	 *
	 * @since 1.0.0
	 * @var \Ranklance\Settings
	 */
	private \Ranklance\Settings $settings;

	/**
	 * Constructs Conflict_Detector with the settings manager.
	 *
	 * @since 1.0.0
	 *
	 * @param \Ranklance\Settings $settings Plugin settings instance.
	 */
	public function __construct( \Ranklance\Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Registers hooks for conflict detection and admin notices.
	 *
	 * Runs detection on admin_init and displays notices when
	 * conflicts are found. Detection runs on every admin load
	 * to catch newly activated plugins.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_action( 'admin_init', array( $this, 'detect_conflicts' ) );
		add_action( 'admin_init', array( $this, 'handle_mode_action' ) );
		add_action( 'admin_notices', array( $this, 'display_conflict_notice' ) );
	}

	/**
	 * Returns the active coexistence mode: 'full', 'aeo_only', or '' (unset).
	 *
	 * @since 2.0.0
	 *
	 * @return string
	 */
	public function get_mode(): string {
		$mode = (string) $this->settings->get( 'mode', '' );

		if ( in_array( $mode, array( 'full', 'aeo_only', 'off' ), true ) ) {
			return $mode;
		}

		// Map the legacy boolean to the new mode vocabulary.
		return $this->settings->get( 'aeo_only_mode', false ) ? 'aeo_only' : '';
	}

	/**
	 * Handles the coexistence-mode chooser links (no JavaScript required).
	 *
	 * Reads ?ranklance_set_mode=full|aeo_only with a nonce, persists the choice
	 * to ranklance_settings['mode'], and redirects back without the query args.
	 *
	 * @since 2.0.0
	 *
	 * @return void
	 */
	public function handle_mode_action(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce verified below.
		// harness-ignore: wp-input-sanitization
		if ( ! isset( $_GET['_wpnonce'] ) || ( ! isset( $_GET['ranklance_set_mode'] ) && ! isset( $_GET['ranklance_dismiss_deactivated'] ) ) ) {
			return;
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$nonce = sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) );
		if ( ! wp_verify_nonce( $nonce, 'ranklance_set_mode' ) ) {
			return;
		}

		// "Keep current" on the deactivation notice.
		// harness-ignore: wp-input-sanitization
		if ( isset( $_GET['ranklance_dismiss_deactivated'] ) ) {
			delete_option( self::OPTION_DEACTIVATED );
			wp_safe_redirect( remove_query_arg( array( 'ranklance_dismiss_deactivated', '_wpnonce' ) ) );
			exit;
		}

		// harness-ignore: wp-input-sanitization
		if ( ! isset( $_GET['ranklance_set_mode'] ) ) {
			return;
		}

		$mode = sanitize_key( wp_unslash( $_GET['ranklance_set_mode'] ) );
		if ( ! in_array( $mode, array( 'full', 'aeo_only', 'off' ), true ) ) {
			return;
		}

		$this->settings->set( 'mode', $mode );
		// Keep the legacy boolean in sync for any older readers.
		$this->settings->set( 'aeo_only_mode', 'aeo_only' === $mode );
		delete_option( self::OPTION_DEACTIVATED );

		// Schema output and the dashboard's schema card vary by mode; flush both.
		if ( class_exists( '\Ranklance\SEO\Schema_Output' ) ) {
			Schema_Output::flush_cache();
		}
		\Ranklance\Admin\Dashboard_Data::flush_cache();

		wp_safe_redirect( remove_query_arg( array( 'ranklance_set_mode', '_wpnonce' ) ) );
		exit;
	}

	/**
	 * Builds a mode-selection action URL with a nonce.
	 *
	 * @since 2.0.0
	 *
	 * @param string $mode Target mode slug.
	 * @return string Nonce-protected URL.
	 */
	private function mode_action_url( string $mode ): string {
		return wp_nonce_url(
			add_query_arg( 'ranklance_set_mode', $mode ),
			'ranklance_set_mode'
		);
	}

	/**
	 * Scans for active SEO plugins and stores detected conflicts.
	 *
	 * Uses is_plugin_active() to check each known SEO plugin.
	 * Results are stored in an option for use by other components
	 * that need to know about active conflicts.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function detect_conflicts(): void {
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$conflicts = array();

		foreach ( self::KNOWN_PLUGINS as $plugin_file => $plugin_name ) {
			if ( is_plugin_active( $plugin_file ) ) {
				$conflicts[ $plugin_file ] = $plugin_name;
			}
		}

		// Detect a previously-active competitor that has since been deactivated,
		// so we can offer to switch back to Full Mode.
		$previous = get_option( self::OPTION_CONFLICTS, array() );
		if ( is_array( $previous ) && ! empty( $previous ) && empty( $conflicts ) && 'aeo_only' === $this->get_mode() ) {
			update_option( self::OPTION_DEACTIVATED, array_values( $previous ), false );
		}

		update_option( self::OPTION_CONFLICTS, $conflicts, true );
	}

	/**
	 * Displays an admin notice when competing SEO plugins are detected.
	 *
	 * Shows a dismissible notice on plugin pages listing the
	 * detected plugins and suggesting AEO-only mode. Only
	 * visible to users who can manage options.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function display_conflict_notice(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// A competing plugin was deactivated while in AEO-only mode — offer Full Mode.
		$deactivated = get_option( self::OPTION_DEACTIVATED, array() );
		if ( is_array( $deactivated ) && ! empty( $deactivated ) ) {
			printf(
				'<div class="notice notice-info"><p>%s</p><p><a href="%s" class="button button-primary">%s</a> <a href="%s" class="button">%s</a></p></div>',
				sprintf(
					/* translators: %s: comma-separated plugin names. */
					esc_html__( 'We noticed %s was deactivated. Switch Ranklance to Full Mode to manage all SEO output?', 'ranklance' ),
					'<strong>' . esc_html( implode( ', ', $deactivated ) ) . '</strong>'
				),
				esc_url( $this->mode_action_url( 'full' ) ),
				esc_html__( 'Switch to Full Mode', 'ranklance' ),
				esc_url( wp_nonce_url( add_query_arg( 'ranklance_dismiss_deactivated', '1' ), 'ranklance_set_mode' ) ),
				esc_html__( 'Keep current', 'ranklance' )
			);
			return;
		}

		$conflicts = get_option( self::OPTION_CONFLICTS, array() );
		if ( empty( $conflicts ) || ! is_array( $conflicts ) ) {
			return;
		}

		// Once a coexistence mode has been chosen, stop nagging.
		if ( '' !== $this->get_mode() ) {
			return;
		}

		$names = implode( ', ', $conflicts );

		// Multiple competing SEO plugins is explicitly discouraged.
		if ( count( $conflicts ) > 1 ) {
			printf(
				'<div class="notice notice-warning"><p>%s</p></div>',
				sprintf(
					/* translators: %s: comma-separated list of detected SEO plugin names. */
					esc_html__( 'Multiple SEO plugins detected (%s). Running more than one alongside Ranklance is not recommended — AEO-only mode is the safest choice.', 'ranklance' ),
					'<strong>' . esc_html( $names ) . '</strong>'
				)
			);
		}

		// Two-card chooser: Full Mode vs AEO-Only Mode.
		printf(
			'<div class="notice notice-warning ranklance-conflict-chooser"><p>%s</p><div class="ranklance-conflict-cards"><div class="ranklance-conflict-card"><strong>%s</strong><p>%s</p><a href="%s" class="button button-primary">%s</a></div><div class="ranklance-conflict-card"><strong>%s</strong><p>%s</p><a href="%s" class="button">%s</a></div></div></div>',
			sprintf(
				/* translators: %s: comma-separated list of detected SEO plugin names. */
				esc_html__( 'Ranklance detected another SEO plugin: %s. Choose how to proceed:', 'ranklance' ),
				'<strong>' . esc_html( $names ) . '</strong>'
			),
			esc_html__( 'Full Mode', 'ranklance' ),
			esc_html__( 'Ranklance manages all SEO output and strips duplicate tags from the other plugin.', 'ranklance' ),
			esc_url( $this->mode_action_url( 'full' ) ),
			esc_html__( 'Use Full Mode', 'ranklance' ),
			esc_html__( 'AEO-Only Mode', 'ranklance' ),
			esc_html__( 'Ranklance disables its meta, schema, sitemap, and OG output — only AEO scoring and AI-crawler management run, coexisting with the other plugin.', 'ranklance' ),
			esc_url( $this->mode_action_url( 'aeo_only' ) ),
			esc_html__( 'Use AEO-Only Mode', 'ranklance' )
		);
	}

	/**
	 * Checks whether AEO-only mode should be active.
	 *
	 * Returns true when either the user has explicitly enabled
	 * AEO-only mode in settings or when conflicts are detected
	 * and the mode is automatically suggested.
	 *
	 * @since 1.0.0
	 *
	 * @return bool True if AEO-only mode is active.
	 */
	public function is_aeo_only_mode(): bool {
		return self::aeo_only_active();
	}

	/**
	 * Statically determines whether AEO-only coexistence mode is active.
	 *
	 * Reads the persisted settings option directly so that frontend output
	 * classes (schema, meta, Open Graph, sitemap) can cheaply consult the
	 * coexistence mode without holding a Settings or Conflict_Detector
	 * instance. Honours the spec `mode` key ('full' | 'aeo_only' | 'off')
	 * and falls back to the legacy `aeo_only_mode` boolean.
	 *
	 * @since 2.0.0
	 *
	 * @return bool True when Ranklance should suppress meta/schema/OG/sitemap output.
	 */
	public static function aeo_only_active(): bool {
		$settings = get_option( 'ranklance_settings', array() );

		if ( ! is_array( $settings ) ) {
			return false;
		}

		if ( isset( $settings['mode'] ) ) {
			return 'aeo_only' === $settings['mode'];
		}

		return ! empty( $settings['aeo_only_mode'] );
	}

	/**
	 * Returns the list of currently detected conflicting plugins.
	 *
	 * Returns an associative array of plugin file => display name
	 * pairs for any SEO plugins currently active alongside Ranklance.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, string> Detected conflicts keyed by plugin file.
	 */
	public function get_detected_conflicts(): array {
		$conflicts = get_option( self::OPTION_CONFLICTS, array() );

		return is_array( $conflicts ) ? $conflicts : array();
	}

	/**
	 * Checks whether a specific SEO plugin is active.
	 *
	 * Useful for granular conflict handling where different
	 * behaviour is needed depending on which plugin is detected.
	 *
	 * @since 1.0.0
	 *
	 * @param string $plugin_file Plugin file path (e.g. 'wordpress-seo/wp-seo.php').
	 * @return bool True if the specified plugin is in the conflict list.
	 */
	public function is_plugin_conflicting( string $plugin_file ): bool {
		$conflicts = $this->get_detected_conflicts();

		return isset( $conflicts[ $plugin_file ] );
	}
}
