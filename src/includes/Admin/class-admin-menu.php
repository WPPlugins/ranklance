<?php
/**
 * Admin menu registration and page routing.
 *
 * Creates the top-level Ranklance menu and sub-pages: Dashboard,
 * Audit, Queue, and Settings. Each sub-page loads its own template
 * from the templates/admin/ directory.
 *
 * @package Ranklance\Admin
 * @since   1.0.0
 */

declare( strict_types=1 );
namespace Ranklance\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Ranklance\Settings;

/**
 * Class Admin_Menu
 *
 * Registers the WordPress admin menu structure for Ranklance and
 * enqueues admin-specific CSS and JavaScript on plugin pages only.
 *
 * @since 1.0.0
 */
class Admin_Menu {

	/**
	 * Menu slug prefix for all Ranklance admin pages.
	 *
	 * @since 1.0.0
	 */
	const MENU_SLUG = 'ranklance';

	/**
	 * Settings instance for page rendering.
	 *
	 * @since 1.0.0
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Hook suffixes for enqueueing assets only on plugin pages.
	 *
	 * @since 1.0.0
	 * @var array<string>
	 */
	private array $hook_suffixes = array();

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 *
	 * @param Settings $settings The plugin settings instance.
	 */
	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Registers WordPress hooks for admin menu and assets.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_action( 'admin_menu', array( $this, 'add_menu_pages' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		// Per-query GSC drill-down endpoint used by the dashboard modal (2.12.3).
		add_action( 'wp_ajax_ranklance_gsc_query_detail', array( $this, 'handle_ajax_gsc_query_detail' ) );
	}

	/**
	 * Proxies the GSC per-query drill-down AJAX request to Dashboard_Data.
	 *
	 * Instantiating Dashboard_Data here keeps the handler close to the page
	 * that uses it without requiring a separate class registration path.
	 *
	 * @since 1.6.0
	 *
	 * @return void
	 */
	public function handle_ajax_gsc_query_detail(): void {
		( new \Ranklance\Admin\Dashboard_Data( $this->settings ) )->handle_ajax_query_detail();
	}

	/**
	 * Adds the top-level menu and all sub-pages to the WordPress admin.
	 *
	 * Menu structure:
	 * - Ranklance (top-level, links to Dashboard)
	 *   - Dashboard — SEO health overview and quick actions
	 *   - Audit — Technical SEO audit results
	 *   - Import — Migrate SEO data from other plugins
	 *   - Settings — Plugin configuration
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function add_menu_pages(): void {
		// Top-level menu.
		// 'view_ranklance' is granted to admins + editors on activation/upgrade
		// (Lifecycle::add_capabilities). Editors see the dashboard and audit
		// pages in read-only mode; all mutating actions inside those pages are
		// gated to manage_options. Using a plugin-namespaced cap instead of the
		// WP core 'edit_others_posts' makes the intent explicit and lets sites
		// with customised roles control access cleanly (1.X.1).
		$ranklance_view_cap = 'view_ranklance';

		$this->hook_suffixes[] = add_menu_page(
			__( 'Ranklance', 'ranklance' ),
			__( 'Ranklance', 'ranklance' ),
			$ranklance_view_cap,
			self::MENU_SLUG,
			array( $this, 'render_dashboard_page' ),
			'dashicons-chart-area',
			30
		);

		// Dashboard sub-page (replaces the default top-level duplicate).
		$this->hook_suffixes[] = add_submenu_page(
			self::MENU_SLUG,
			__( 'SEO Dashboard', 'ranklance' ),
			__( 'Dashboard', 'ranklance' ),
			$ranklance_view_cap,
			self::MENU_SLUG,
			array( $this, 'render_dashboard_page' )
		);

		// Audit sub-page.
		$this->hook_suffixes[] = add_submenu_page(
			self::MENU_SLUG,
			__( 'Technical SEO Audit', 'ranklance' ),
			__( 'Audit', 'ranklance' ),
			$ranklance_view_cap,
			self::MENU_SLUG . '-audit',
			array( $this, 'render_audit_page' )
		);

		// 404 Monitor sub-page.
		$this->hook_suffixes[] = add_submenu_page(
			self::MENU_SLUG,
			__( '404 Monitor', 'ranklance' ),
			__( '404 Monitor', 'ranklance' ),
			'manage_options',
			self::MENU_SLUG . '-404-monitor',
			array( $this, 'render_404_monitor_page' )
		);

		// Redirects sub-page.
		$this->hook_suffixes[] = add_submenu_page(
			self::MENU_SLUG,
			__( 'Redirects', 'ranklance' ),
			__( 'Redirects', 'ranklance' ),
			'manage_options',
			self::MENU_SLUG . '-redirects',
			array( $this, 'render_redirects_page' )
		);

		// Import SEO Data sub-page.
		$this->hook_suffixes[] = add_submenu_page(
			self::MENU_SLUG,
			__( 'Import SEO Data', 'ranklance' ),
			__( 'Import', 'ranklance' ),
			'manage_options',
			self::MENU_SLUG . '-import',
			array( $this, 'render_import_page' )
		);

		// Conflicts sub-page — shown only when a competing SEO plugin is active.
		$ranklance_conflicts = get_option( 'ranklance_detected_conflicts', array() );
		if ( is_array( $ranklance_conflicts ) && ! empty( $ranklance_conflicts ) ) {
			$this->hook_suffixes[] = add_submenu_page(
				self::MENU_SLUG,
				__( 'SEO Plugin Conflicts', 'ranklance' ),
				__( 'Conflicts', 'ranklance' ),
				'manage_options',
				self::MENU_SLUG . '-conflicts',
				array( $this, 'render_conflicts_page' )
			);
		}

		// Settings sub-page.
		$this->hook_suffixes[] = add_submenu_page(
			self::MENU_SLUG,
			__( 'Ranklance Settings', 'ranklance' ),
			__( 'Settings', 'ranklance' ),
			'manage_options',
			self::MENU_SLUG . '-settings',
			array( $this, 'render_settings_page' )
		);

		// Onboarding page is registered by the Onboarding class to avoid duplicate rendering.
	}

	/**
	 * Enqueues admin CSS and JS only on Ranklance plugin pages.
	 *
	 * Also enqueues the editorial sidebar script on all post editor pages.
	 *
	 * @since 1.0.0
	 *
	 * @param string $hook_suffix The current admin page hook suffix.
	 * @return void
	 */
	public function enqueue_assets( string $hook_suffix ): void {
		$suffix = defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ? '' : '.min';

		// Editorial sidebar on block-editor screens only (built by wp-scripts):
		// it needs wp.editPost, which the classic editor does not load.
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ( 'post.php' === $hook_suffix || 'post-new.php' === $hook_suffix ) && null !== $screen && $screen->is_block_editor() ) {
			$editorial_asset_file = RANKLANCE_PLUGIN_DIR . 'assets/build/editorial-sidebar.asset.php';
			$editorial_asset      = file_exists( $editorial_asset_file )
				? require $editorial_asset_file
				: array(
					'dependencies' => array( 'wp-plugins', 'wp-edit-post', 'wp-element', 'wp-components', 'wp-data', 'wp-i18n' ),
					'version'      => RANKLANCE_VERSION,
				);

			wp_enqueue_script(
				'ranklance-editorial-sidebar',
				RANKLANCE_PLUGIN_URL . 'assets/build/editorial-sidebar.js',
				$editorial_asset['dependencies'],
				$editorial_asset['version'],
				true
			);
			wp_localize_script(
				'ranklance-editorial-sidebar',
				'ranklanceEditorial',
				array(
					'siteUrl'     => home_url(),
					'targetWords' => 1000,
				)
			);
			wp_enqueue_style(
				'ranklance-editorial-sidebar',
				RANKLANCE_PLUGIN_URL . 'assets/css/editorial-sidebar' . $suffix . '.css',
				array(),
				RANKLANCE_VERSION
			);
		}

		// Onboarding is registered by a separate class, so enqueue its assets before the hook check.
		$this->maybe_enqueue_onboarding_assets( $hook_suffix );

		// Readability score column lives on the post/page list screen (edit.php),
		// which is not a plugin page, so load the (fully namespaced) admin
		// stylesheet here to colour the score badges.
		if ( 'edit.php' === $hook_suffix ) {
			wp_enqueue_style(
				'ranklance-admin',
				RANKLANCE_PLUGIN_URL . 'assets/css/admin' . $suffix . '.css',
				array(),
				RANKLANCE_VERSION
			);
		}

		if ( ! in_array( $hook_suffix, $this->hook_suffixes, true ) ) {
			return;
		}

		wp_enqueue_style(
			'ranklance-admin',
			RANKLANCE_PLUGIN_URL . 'assets/css/admin' . $suffix . '.css',
			array(),
			RANKLANCE_VERSION
		);

		wp_enqueue_script(
			'ranklance-admin',
			RANKLANCE_PLUGIN_URL . 'assets/js/admin' . $suffix . '.js',
			array( 'jquery' ),
			RANKLANCE_VERSION,
			true
		);

		wp_localize_script(
			'ranklance-admin',
			'ranklanceAdmin',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'ranklance_admin_nonce' ),
				'i18n'    => array(
					'confirmDelete' => __( 'Are you sure you want to delete this item?', 'ranklance' ),
					'saving'        => __( 'Saving...', 'ranklance' ),
					'saved'         => __( 'Settings saved.', 'ranklance' ),
					'error'         => __( 'An error occurred. Please try again.', 'ranklance' ),
				),
			)
		);

		// The Ranklance design system (summary cards, score rings, badges) lives
		// in the audit stylesheet and is scoped to .ranklance-wrap. Load it on the
		// Dashboard too so its summary cards match the Audit page.
		if ( false !== strpos( $hook_suffix, 'toplevel_page_ranklance' ) ) {
			wp_enqueue_style(
				'ranklance-audit',
				RANKLANCE_PLUGIN_URL . 'assets/css/audit' . $suffix . '.css',
				array( 'ranklance-admin' ),
				RANKLANCE_VERSION
			);
		}

		$this->maybe_enqueue_audit_assets( $hook_suffix );
		$this->maybe_enqueue_import_assets( $hook_suffix );
	}

	/**
	 * Enqueues audit-page JS on the Technical SEO Audit page.
	 *
	 * Provides the Run Audit button handler, crawl progress polling, and
	 * progress bar updates. Only loaded on the ranklance-audit page to avoid
	 * polluting every admin screen with unused event listeners.
	 *
	 * @since 1.1.0
	 *
	 * @param string $hook_suffix Current admin page hook suffix.
	 * @return void
	 */
	private function maybe_enqueue_audit_assets( string $hook_suffix ): void {
		if ( false === strpos( $hook_suffix, 'ranklance-audit' ) ) {
			return;
		}

		$suffix = defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ? '' : '.min';

		wp_enqueue_style(
			'ranklance-audit',
			RANKLANCE_PLUGIN_URL . 'assets/css/audit' . $suffix . '.css',
			array( 'ranklance-admin' ),
			RANKLANCE_VERSION
		);

		wp_enqueue_script(
			'ranklance-audit',
			RANKLANCE_PLUGIN_URL . 'assets/js/audit' . $suffix . '.js',
			array( 'jquery', 'ranklance-admin' ),
			RANKLANCE_VERSION,
			true
		);

		wp_localize_script(
			'ranklance-audit',
			'ranklanceAudit',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'ranklance_admin_nonce' ),
				'editUrl' => admin_url( 'post.php?post=' ),
				'i18n'    => array(
					'complete'         => __( 'Audit complete. Reloading…', 'ranklance' ),
					/* translators: 1: pages crawled so far, 2: total pages. */
					'progress'         => __( 'Crawling… %1$d / %2$d pages', 'ranklance' ),
					'error'            => __( 'An error occurred. Please try again.', 'ranklance' ),
					'loading'          => __( 'Loading affected pages…', 'ranklance' ),
					'noPages'          => __( 'No affected pages found.', 'ranklance' ),
					'viewPage'         => __( '(view)', 'ranklance' ),
					'pageColumn'       => __( 'Page', 'ranklance' ),
					'scoreColumn'      => __( 'Technical Score', 'ranklance' ),
					/* translators: 1: pages shown, 2: total affected pages. */
					'morePages'        => __( 'Showing the top %1$d of %2$d affected pages.', 'ranklance' ),
					/* translators: 1: pages scanned, 2: total pages. */
					'cancelledPartial' => __( 'Audit cancelled. %1$d of %2$d pages scanned. Partial results available.', 'ranklance' ),
				),
			)
		);
	}


	/**
	 * Enqueues onboarding-specific JS and CSS on the setup wizard page.
	 *
	 * @since 1.0.0
	 *
	 * @param string $hook_suffix Current admin page hook suffix.
	 * @return void
	 */
	private function maybe_enqueue_onboarding_assets( string $hook_suffix ): void {
		if ( false === strpos( $hook_suffix, 'ranklance-onboarding' ) ) {
			return;
		}

		$suffix = defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ? '' : '.min';

		wp_enqueue_style(
			'ranklance-onboarding',
			RANKLANCE_PLUGIN_URL . 'assets/css/onboarding' . $suffix . '.css',
			array(),
			RANKLANCE_VERSION
		);

		wp_enqueue_script(
			'ranklance-onboarding',
			RANKLANCE_PLUGIN_URL . 'assets/js/onboarding' . $suffix . '.js',
			array( 'jquery' ),
			RANKLANCE_VERSION,
			true
		);

		wp_localize_script(
			'ranklance-onboarding',
			'ranklanceOnboarding',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'ranklance_onboarding_nonce' ),
				'i18n'    => array(
					'next'       => __( 'Continue →', 'ranklance' ),
					'finish'     => __( 'Finish Setup', 'ranklance' ),
					'connecting' => __( 'Connecting...', 'ranklance' ),
					'connected'  => __( 'Connected', 'ranklance' ),
					'error'      => __( 'An error occurred.', 'ranklance' ),
				),
			)
		);
	}


	/**
	 * Enqueues import-specific JS on the import page.
	 *
	 * @since 1.2.0
	 *
	 * @param string $hook_suffix Current admin page hook suffix.
	 * @return void
	 */
	private function maybe_enqueue_import_assets( string $hook_suffix ): void {
		if ( false === strpos( $hook_suffix, 'ranklance-import' ) ) {
			return;
		}

		$suffix = defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ? '' : '.min';

		wp_enqueue_script(
			'ranklance-import',
			RANKLANCE_PLUGIN_URL . 'assets/js/import' . $suffix . '.js',
			array( 'jquery', 'ranklance-admin' ),
			RANKLANCE_VERSION,
			true
		);

		wp_localize_script(
			'ranklance-import',
			'ranklanceImport',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'ranklance_admin_nonce' ),
				'i18n'    => array(
					'detecting' => __( 'Detecting installed plugins...', 'ranklance' ),
					'importing' => __( 'Importing...', 'ranklance' ),
					'complete'  => __( 'Import complete!', 'ranklance' ),
					'error'     => __( 'An error occurred during import.', 'ranklance' ),
					'noPlugins' => __( 'No compatible SEO plugins detected.', 'ranklance' ),
					/* translators: 1: imported count, 2: skipped count. */
					'summary'   => __( 'Import complete. %1$d imported, %2$d skipped.', 'ranklance' ),
					'undone'    => __( 'Import undone.', 'ranklance' ),
					'undo'      => __( 'Undo Import', 'ranklance' ),
					'confirm'   => __( 'This will import SEO data from the selected plugin. Existing Ranklance values will be backed up so the import can be undone. Continue?', 'ranklance' ),
				),
			)
		);
	}



	/**
	 * Renders the Dashboard admin page.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function render_dashboard_page(): void {
		$this->render_template( 'dashboard' );
	}

	/**
	 * Renders the Audit admin page.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function render_audit_page(): void {
		$this->render_template( 'audit' );
	}

	/**
	 * Renders the Settings admin page.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function render_settings_page(): void {
		$this->render_template( 'settings' );
	}

	/**
	 * Renders the Onboarding setup wizard page.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function render_onboarding_page(): void {
		$this->render_template( 'onboarding' );
	}

	/**
	 * Renders the 404 Monitor admin page.
	 *
	 * Lists not-found URLs captured by Not_Found_Monitor so the owner can clean
	 * them up (and, once the redirect manager ships, redirect them).
	 *
	 * @since 2.1.0
	 *
	 * @return void
	 */
	public function render_404_monitor_page(): void {
		\Ranklance\SEO\Not_Found_Monitor::purge_noise();
		$this->render_template( 'monitor-404' );
	}

	/**
	 * Renders the Redirects admin page.
	 *
	 * @since 2.2.0
	 *
	 * @return void
	 */
	public function render_redirects_page(): void {
		$this->render_template( 'redirects' );
	}

	/**
	 * Renders the Import SEO Data admin page.
	 *
	 * @since 1.2.0
	 *
	 * @return void
	 */
	public function render_import_page(): void {
		$this->render_template( 'import' );
	}

	/**
	 * Renders the SEO Plugin Conflicts admin page.
	 *
	 * Shows detected competing plugins, the coexistence-mode chooser, and a
	 * per-tag-type comparison of what each plugin would output.
	 *
	 * @since 2.0.0
	 *
	 * @return void
	 */
	public function render_conflicts_page(): void {
		$this->render_template( 'conflicts' );
	}

	/**
	 * Loads an admin template file with settings context.
	 *
	 * Templates are located in templates/admin/{name}.php. The settings
	 * instance is available as $settings within the template.
	 *
	 * @since 1.0.0
	 *
	 * @param string $template_name Template name without path or extension.
	 * @return void
	 */
	private function render_template( string $template_name ): void {
		$template_path = RANKLANCE_PLUGIN_DIR . 'templates/admin/' . $template_name . '.php';

		if ( ! file_exists( $template_path ) ) {
			return;
		}

		// Make settings available to the template.
		$settings = $this->settings; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
		include $template_path;
	}
}
