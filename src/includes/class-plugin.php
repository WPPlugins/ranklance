<?php
/**
 * Main plugin bootstrap class.
 *
 * Orchestrates initialization of all plugin subsystems: admin pages,
 * settings, hooks, and feature modules. Uses singleton pattern to
 * ensure a single plugin instance across the WordPress lifecycle.
 *
 * @package Ranklance
 * @since   1.0.0
 */

declare( strict_types=1 );
namespace Ranklance;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Plugin
 *
 * Central entry point for the Ranklance plugin. Registers hooks,
 * loads dependencies, and initializes admin and frontend subsystems.
 *
 * @since 1.0.0
 */
class Plugin {

	/**
	 * Singleton instance.
	 *
	 * @since 1.0.0
	 * @var self|null
	 */
	private static ?self $instance = null;

	/**
	 * Settings manager instance.
	 *
	 * @since 1.0.0
	 * @var Settings|null
	 */
	private ?Settings $settings = null;

	/**
	 * Returns the singleton instance, creating it if needed.
	 *
	 * @since 1.0.0
	 *
	 * @return self
	 */
	public static function get_instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Prevent direct instantiation — use get_instance().
	 *
	 * @since 1.0.0
	 */
	private function __construct() {}

	/**
	 * Prevent cloning.
	 *
	 * @since 1.0.0
	 */
	private function __clone() {}

	/**
	 * Initializes the plugin by loading dependencies and registering hooks.
	 *
	 * Called from the plugins_loaded action after version checks pass.
	 * Safe to call multiple times — subsequent calls are no-ops.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function init(): void {
		static $initialized = false;
		if ( $initialized ) {
			return;
		}
		$initialized = true;

		$this->settings = new Settings();

		// Check for DB upgrades.
		Lifecycle::maybe_upgrade_db();

		// The free (WordPress.org) build ships no licensing layer: updates come
		// from WordPress.org and every feature that is present is unlocked.

		// Register core agents into the registry (free build: the rule-based
		// Technical SEO Auditor only).
		$this->register_agents();

		// Agent infrastructure: scheduler reads from registry and manages cron.
		$agent_scheduler = new Agents\Agent_Scheduler( $this->settings );
		$agent_scheduler->register_hooks();

		// AEO scoring. When the site owner supplies their own Anthropic API key
		// AND grants data-sharing consent, entity coverage is analysed with AI;
		// otherwise the scorer falls back to rule-based heuristics. This is
		// analysis only — applying fixes automatically requires Ranklance Pro.
		$entity_scorer = new SEO\Entity_Coverage_Scorer( $this->get_ai_provider() );
		$aeo_scorer    = new SEO\AEO_Scorer( $entity_scorer );
		$aeo_scorer->register_hooks();

		// Cron/Action Scheduler callbacks must be registered in ALL contexts
		// (admin, WP-Cron, REST, CLI).
		$this->init_cron_handlers();

		if ( is_admin() ) {
			$this->init_admin();
		}

		$this->init_frontend();
	}

	/**
	 * Registers cron / Action Scheduler callback bindings that must exist in
	 * every request context.
	 *
	 * WP-Cron and Action Scheduler async runs execute with is_admin() === false,
	 * so any callback registered inside init_admin() is absent when the
	 * scheduled hook fires. This method registers the cron-callback bindings
	 * (data retention and the GSC sync) unconditionally.
	 *
	 * @since 1.4.0
	 *
	 * @return void
	 */
	private function init_cron_handlers(): void {
		// Data retention cleanup.
		$data_retention = new Admin\Data_Retention( $this->settings );
		$data_retention->init();

		// Search Console scheduled sync (bring-your-own GSC connection — free).
		$gsc_client = new Integrations\GSC_Client( $this->settings );
		$gsc_client->register_hooks();

		// Importer batch processing runs under Action Scheduler, which executes
		// with is_admin() === false. Its batch-hook callback must be registered
		// in every context; the AJAX handlers stay admin-only (see init_admin()).
		$import_ajax = new Import\Import_Ajax();
		$import_ajax->register_batch_hook();
	}

	/**
	 * Registers the free-tier agents into the Agent_Registry.
	 *
	 * The free build ships only the rule-based Technical SEO Auditor, which
	 * powers the read-only audit report with no LLM calls. Execution agents
	 * (schema, on-page, content) belong to the paid build.
	 *
	 * @since 1.1.0
	 *
	 * @return void
	 */
	private function register_agents(): void {
		Agents\Agent_Registry::register( new Agents\Technical_SEO_Auditor_Agent( $this->settings ) );
	}

	/**
	 * Registers admin-specific hooks and subsystems.
	 *
	 * Loads admin menu, settings pages, and admin-only features.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	private function init_admin(): void {
		$admin = new Admin\Admin_Menu( $this->settings );
		$admin->register_hooks();

		// Settings AJAX handler for save/export/import/reset.
		$settings_ajax = new Admin\Settings_Ajax( $this->settings );
		$settings_ajax->register_hooks();

		// Onboarding wizard.
		$onboarding = new Admin\Onboarding( $this->settings );
		$onboarding->init();

		// Dashboard widget.
		$dashboard_widget = new Admin\Dashboard_Widget();
		$dashboard_widget->init();

		$meta_editor = new SEO\Meta_Editor();
		$meta_editor->register_hooks();

		$conflict_detector = new SEO\Conflict_Detector( $this->settings );
		$conflict_detector->register_hooks();

		// PageSpeed is free (Google PSI API). Always registered.
		$pagespeed_client = new Integrations\Pagespeed_Client( $this->settings );
		$pagespeed_client->register_hooks();

		$crawler      = new Crawler\Crawler( $this->settings );
		$audit_report = new Crawler\Audit_Report();
		$crawl_ajax   = new Crawler\Ajax_Handler( $crawler, $audit_report );

		$crawler->register_hooks();
		$crawl_ajax->register_hooks();

		$import_ajax = new Import\Import_Ajax();
		$import_ajax->register_hooks();
	}

	/**
	 * Registers frontend hooks for SEO output injection.
	 *
	 * Handles meta tags, schema JSON-LD, robots directives, and
	 * Open Graph tags on the public-facing site.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	private function init_frontend(): void {
		$meta_frontend = new SEO\Meta_Frontend();
		$meta_frontend->register_hooks();

		$robots_meta = new SEO\Robots_Meta();
		$robots_meta->register_hooks();

		$open_graph = new SEO\Open_Graph( $this->settings );
		$open_graph->register_hooks();

		$xml_sitemap = new SEO\XML_Sitemap();
		$xml_sitemap->register_hooks();

		$schema_output = new SEO\Schema_Output( $this->settings );
		$schema_output->register_hooks();
	}

	/**
	 * Builds the AI provider for analysis, or null when unavailable.
	 *
	 * The free edition uses AI for analysis only, and only when the site owner
	 * has supplied their own Anthropic API key AND ticked the data-sharing
	 * consent box. Both conditions are required so no content is ever sent to
	 * Anthropic without explicit, authorized consent (WordPress.org guideline 7).
	 *
	 * @since 1.0.0
	 *
	 * @return LLM\Claude_Provider|null Configured provider, or null to use rule-based scoring.
	 */
	private function get_ai_provider(): ?LLM\Claude_Provider {
		$api_key = $this->get_claude_api_key();
		$consent = (bool) $this->settings->get( 'privacy.anthropic_consent', false );

		if ( '' === $api_key || ! $consent ) {
			return null;
		}

		return new LLM\Claude_Provider( $api_key );
	}

	/**
	 * Retrieves and decrypts the user-supplied Anthropic API key from settings.
	 *
	 * @since 1.0.0
	 *
	 * @return string Decrypted key, or empty string when none is stored.
	 */
	private function get_claude_api_key(): string {
		$encrypted = $this->settings->get( 'integrations.claude_api_key', '' );
		if ( empty( $encrypted ) ) {
			return '';
		}

		$decrypted = Integrations\Encryption::decrypt( $encrypted );
		return false !== $decrypted ? $decrypted : '';
	}

	/**
	 * Returns the Settings instance.
	 *
	 * @since 1.0.0
	 *
	 * @return Settings The settings manager.
	 */
	public function settings(): Settings {
		if ( null === $this->settings ) {
			$this->settings = new Settings();
		}
		return $this->settings;
	}
}
