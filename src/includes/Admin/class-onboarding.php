<?php
/**
 * Onboarding setup wizard for new installations.
 *
 * Detects first-time activation, redirects the administrator to a
 * multi-step setup wizard, and persists each step's choices via the
 * centralised Settings class. Once complete, the wizard sets a flag
 * so it never re-appears.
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
use Ranklance\Integrations\Encryption;
use Ranklance\Integrations\GSC_Client;

/**
 * Class Onboarding
 *
 * Handles the post-activation onboarding wizard flow including page
 * registration, step persistence via AJAX, and completion redirect.
 *
 * @since 1.0.0
 */
class Onboarding {

	/**
	 * Slug used for the hidden onboarding admin page.
	 *
	 * @since 1.0.0
	 */
	const PAGE_SLUG = 'ranklance-onboarding';

	/**
	 * Nonce action string used to verify AJAX requests from the wizard.
	 *
	 * @since 1.0.0
	 */
	const NONCE_ACTION = 'ranklance_onboarding_nonce';

	/**
	 * Settings instance for reading and writing plugin configuration.
	 *
	 * @since 1.0.0
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Constructor.
	 *
	 * Accepts the shared Settings dependency so every step can persist
	 * configuration without touching the database directly.
	 *
	 * @since 1.0.0
	 *
	 * @param Settings $settings The plugin settings instance.
	 */
	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Registers all WordPress hooks required by the onboarding wizard.
	 *
	 * Hooks into admin_init for the activation redirect, admin_menu for
	 * the hidden page, and wp_ajax_* for the step-save and completion
	 * AJAX endpoints.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	const USER_COMPLETE_META = 'ranklance_onboarding_complete';

	public function init(): void {
		add_action( 'admin_init', array( $this, 'maybe_redirect' ) );
		add_action( 'admin_menu', array( $this, 'register_page' ) );
		add_action( 'admin_notices', array( $this, 'maybe_show_resume_banner' ) );
		add_action( 'wp_ajax_ranklance_onboarding_save', array( $this, 'ajax_save_step' ) );
		add_action( 'wp_ajax_ranklance_onboarding_complete', array( $this, 'ajax_complete' ) );
		add_action( 'wp_ajax_ranklance_start_oauth', array( $this, 'handle_start_oauth' ) );
	}

	/**
	 * Determines whether the current user has completed onboarding.
	 *
	 * Completion is tracked per-user (so a different admin account sees the
	 * wizard again, per spec). Falls back to the legacy site-wide option for
	 * installs completed before per-user tracking existed.
	 *
	 * @since 2.0.0
	 *
	 * @return bool True if the current user has finished or the legacy flag is set.
	 */
	private function is_complete_for_user(): bool {
		if ( (bool) get_user_meta( get_current_user_id(), self::USER_COMPLETE_META, true ) ) {
			return true;
		}

		return (bool) get_option( 'ranklance_onboarding_complete' );
	}

	/**
	 * Shows a persistent "Continue setup" banner until onboarding is finished.
	 *
	 * Displayed on every admin page (except the wizard itself) when the current
	 * user has not completed onboarding, so an interrupted setup can be resumed.
	 *
	 * @since 2.0.0
	 *
	 * @return void
	 */
	public function maybe_show_resume_banner(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		if ( $this->is_complete_for_user() ) {
			return;
		}

		// Don't show on the wizard page itself.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only page check.
		if ( isset( $_GET['page'] ) && self::PAGE_SLUG === sanitize_text_field( wp_unslash( $_GET['page'] ) ) ) {
			return;
		}

		printf(
			'<div class="notice notice-info"><p>%s <a href="%s" class="button button-primary">%s</a></p></div>',
			esc_html__( 'Finish setting up Ranklance to start optimizing your site.', 'ranklance' ),
			esc_url( admin_url( 'admin.php?page=' . self::PAGE_SLUG ) ),
			esc_html__( 'Continue setup', 'ranklance' )
		);
	}

	/**
	 * Redirects new installations to the onboarding wizard.
	 *
	 * Checks for the transient set during plugin activation. If it exists
	 * and the onboarding has not been completed, the admin is redirected
	 * to the setup wizard page. The transient is always deleted to prevent
	 * redirect loops. Skips redirect during AJAX, CLI, bulk activations,
	 * and network-wide activations.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function maybe_redirect(): void {
		if ( ! get_transient( 'ranklance_activation_redirect' ) ) {
			return;
		}

		// Always delete transient to prevent redirect loops.
		delete_transient( 'ranklance_activation_redirect' );

		// Do not redirect if this user has already completed onboarding.
		if ( $this->is_complete_for_user() ) {
			return;
		}

		// Do not redirect during AJAX, CLI, bulk activation, or network admin.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only isset() check.
		$is_bulk_activate = isset( $_GET['activate-multi'] ) && sanitize_text_field( wp_unslash( $_GET['activate-multi'] ) );

		if (
			wp_doing_ajax()
			|| wp_doing_cron()
			|| ( defined( 'WP_CLI' ) && WP_CLI )
			|| $is_bulk_activate
			|| is_network_admin()
		) {
			return;
		}

		// Do not redirect if already on the onboarding page.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['page'] ) && self::PAGE_SLUG === sanitize_text_field( wp_unslash( $_GET['page'] ) ) ) {
			return;
		}

		wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE_SLUG ) );
		exit;
	}

	/**
	 * Registers a hidden admin page for the onboarding wizard.
	 *
	 * Uses a null parent slug so the page does not appear in the admin
	 * menu but remains accessible via direct URL.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function register_page(): void {
		add_submenu_page(
			null,
			__( 'Ranklance Setup', 'ranklance' ),
			__( 'Ranklance Setup', 'ranklance' ),
			'manage_options',
			self::PAGE_SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * Renders the onboarding wizard page.
	 *
	 * Loads the onboarding template from the templates/admin directory.
	 * The Settings instance is made available to the template as $settings.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'ranklance' ) );
		}

		$template_path = RANKLANCE_PLUGIN_DIR . 'templates/admin/onboarding.php';

		if ( ! file_exists( $template_path ) ) {
			return;
		}

		// Make settings available to the template.
		$settings = $this->settings; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
		include $template_path;
	}

	/**
	 * AJAX handler for saving individual onboarding wizard steps.
	 *
	 * Verifies the nonce and manage_options capability, then dispatches
	 * to the appropriate step handler based on the step number. Each step
	 * persists its data through the Settings class.
	 *
	 * Expected POST parameters:
	 * - _ajax_nonce: Nonce matching NONCE_ACTION.
	 * - step: Integer step number (1-4).
	 * - step_data: Array of key-value pairs for the step.
	 *
	 * Step mapping:
	 * - 1 (site-type): Saves general.site_type.
	 * - 2 (integrations): Saves encrypted GSC/GA4 tokens and Claude API key.
	 * - 3 (agents): Saves enabled agents and their schedules.
	 * - 4 (notifications): Saves notification preferences.
	 *
	 * @since 1.0.0
	 *
	 * @return void Sends JSON response and terminates.
	 */
	public function ajax_save_step(): void {
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				array( 'message' => __( 'Insufficient permissions.', 'ranklance' ) ),
				403
			);
		}

		$step = isset( $_POST['step'] ) ? absint( $_POST['step'] ) : 0;

		if ( 0 === $step || $step > 4 ) {
			wp_send_json_error(
				array( 'message' => __( 'Invalid step number.', 'ranklance' ) )
			);
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitised via map_deep below.
		$step_data = isset( $_POST['step_data'] ) && is_array( $_POST['step_data'] ) ? map_deep( wp_unslash( $_POST['step_data'] ), 'sanitize_text_field' ) : array();

		match ( $step ) {
			1 => $this->save_site_type( $step_data ),
			2 => $this->save_integrations( $step_data ),
			3 => $this->save_agents( $step_data ),
			4 => $this->save_notifications( $step_data ),
		};

		wp_send_json_success(
			array( 'message' => __( 'Step saved.', 'ranklance' ) )
		);
	}

	/**
	 * AJAX handler for completing the onboarding wizard.
	 *
	 * Sets the ranklance_onboarding_complete option to prevent the wizard
	 * from showing again. Returns a JSON success response with the
	 * dashboard redirect URL.
	 *
	 * @since 1.0.0
	 *
	 * @return void Sends JSON response and terminates.
	 */
	public function ajax_complete(): void {
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				array( 'message' => __( 'Insufficient permissions.', 'ranklance' ) ),
				403
			);
		}

		// Per-user completion (a different admin account sees the wizard again).
		update_user_meta( get_current_user_id(), self::USER_COMPLETE_META, true );
		// Retain the legacy site-wide flag for backward compatibility.
		update_option( 'ranklance_onboarding_complete', true, true );

		// Kick off the first site audit as the final onboarding step.
		$crawler = new \Ranklance\Crawler\Crawler( $this->settings );
		if ( ! $crawler->is_crawling() ) {
			$crawler->start_crawl();
		}

		wp_send_json_success(
			array(
				'message'      => __( 'Onboarding complete.', 'ranklance' ),
				'redirect_url' => admin_url( 'admin.php?page=ranklance' ),
			)
		);
	}

	/**
	 * Persists the site type selected in step 1.
	 *
	 * Stores the site type value (e.g. blog, ecommerce, agency) under
	 * general.site_type in the settings array.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $data Step data containing 'site_type'.
	 * @return void
	 */
	private function save_site_type( array $data ): void {
		$site_type = isset( $data['site_type'] )
			? sanitize_text_field( $data['site_type'] )
			: '';

		if ( '' !== $site_type ) {
			$this->settings->set( 'general.site_type', $site_type );
		}

		// Site identity (name, organisation vs person, logo).
		if ( isset( $data['brand_name'] ) ) {
			$brand = sanitize_text_field( $data['brand_name'] );
			if ( '' !== $brand ) {
				$this->settings->set( 'general.brand_name', $brand );
				// Seed the Organization schema name when not already set.
				if ( '' === (string) $this->settings->get( 'schema.org_name', '' ) ) {
					$this->settings->set( 'schema.org_name', $brand );
				}
			}
		}

		if ( isset( $data['entity_type'] ) ) {
			$entity = 'person' === $data['entity_type'] ? 'person' : 'organization';
			$this->settings->set( 'general.entity_type', $entity );
		}

		if ( isset( $data['brand_logo'] ) ) {
			$logo = esc_url_raw( $data['brand_logo'] );
			if ( '' !== $logo ) {
				$this->settings->set( 'general.brand_logo', $logo );
				if ( '' === (string) $this->settings->get( 'schema.org_logo', '' ) ) {
					$this->settings->set( 'schema.org_logo', $logo );
				}
			}
		}
	}

	/**
	 * Persists integration credentials from step 2.
	 *
	 * Encrypts GSC OAuth token, GA4 OAuth token, and the Claude API key
	 * before saving them through the Settings class. Skips any credential
	 * that was left empty (allows partial completion).
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $data Step data containing 'gsc_token', 'ga4_token', 'claude_api_key'.
	 * @return void
	 */
	private function save_integrations( array $data ): void {
		if ( ! empty( $data['gsc_token'] ) ) {
			$encrypted = Encryption::encrypt( sanitize_text_field( $data['gsc_token'] ) );
			if ( false !== $encrypted ) {
				$this->settings->set( 'integrations.gsc_token', $encrypted );
			}
		}

		if ( ! empty( $data['ga4_token'] ) ) {
			$encrypted = Encryption::encrypt( sanitize_text_field( $data['ga4_token'] ) );
			if ( false !== $encrypted ) {
				$this->settings->set( 'integrations.ga4_token', $encrypted );
			}
		}

		if ( ! empty( $data['claude_api_key'] ) ) {
			$encrypted = Encryption::encrypt( sanitize_text_field( $data['claude_api_key'] ) );
			if ( false !== $encrypted ) {
				$this->settings->set( 'integrations.claude_api_key', $encrypted );
			}
		}
	}

	/**
	 * Persists agent configuration from step 3.
	 *
	 * Saves the list of enabled agents and their schedule preferences.
	 * Each agent entry is sanitised before storage.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $data Step data containing 'enabled_agents' and 'schedule'.
	 * @return void
	 */
	private function save_agents( array $data ): void {
		if ( isset( $data['enabled_agents'] ) && is_array( $data['enabled_agents'] ) ) {
			$enabled = array_map( 'sanitize_text_field', $data['enabled_agents'] );
			$this->settings->set( 'agents.enabled', $enabled );
		}

		if ( isset( $data['schedule'] ) && is_array( $data['schedule'] ) ) {
			$schedule = array();
			foreach ( $data['schedule'] as $agent_slug => $frequency ) {
				$schedule[ sanitize_key( $agent_slug ) ] = sanitize_text_field( $frequency );
			}
			$this->settings->set( 'agents.schedule', $schedule );
		}
	}

	/**
	 * Persists notification preferences from step 4.
	 *
	 * Stores email notification toggle, email address, and Slack webhook
	 * URL if provided.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $data Step data containing 'email_enabled', 'email_address', 'slack_webhook'.
	 * @return void
	 */
	private function save_notifications( array $data ): void {
		if ( isset( $data['email_enabled'] ) ) {
			$this->settings->set(
				'notifications.email_enabled',
				rest_sanitize_boolean( $data['email_enabled'] )
			);
		}

		if ( ! empty( $data['email_address'] ) ) {
			$email = sanitize_email( $data['email_address'] );
			if ( '' !== $email ) {
				$this->settings->set( 'notifications.email_address', $email );
			}
		}

		if ( ! empty( $data['slack_webhook'] ) ) {
			$url = esc_url_raw( $data['slack_webhook'] );
			if ( '' !== $url ) {
				$this->settings->set( 'notifications.slack_webhook', $url );
			}
		}
	}

	/**
	 * AJAX handler that returns the OAuth authorization URL for a given integration.
	 *
	 * Called by the onboarding wizard's "Connect GSC/GA4" buttons. Accepts Client ID
	 * and Secret from the form, stores them temporarily in the integration table, then
	 * returns the Google OAuth consent URL as JSON so the JS can open it in a popup.
	 *
	 * Expected POST parameters:
	 * - nonce:        Nonce matching NONCE_ACTION.
	 * - integration:  'gsc' or 'ga4'.
	 * - client_id:    Google OAuth Client ID.
	 * - client_secret: Google OAuth Client Secret.
	 *
	 * @since 1.0.0
	 *
	 * @return void Sends JSON response and terminates.
	 */
	public function handle_start_oauth(): void {
		// Accept both onboarding nonce and admin settings nonce.
		$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, self::NONCE_ACTION ) && ! wp_verify_nonce( $nonce, 'ranklance_admin_nonce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed.', 'ranklance' ) ), 403 );
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'ranklance' ) ), 403 );
		}

		$integration   = isset( $_POST['integration'] ) ? sanitize_key( $_POST['integration'] ) : '';
		$client_id     = isset( $_POST['client_id'] ) ? sanitize_text_field( wp_unslash( $_POST['client_id'] ) ) : '';
		$client_secret = isset( $_POST['client_secret'] ) ? sanitize_text_field( wp_unslash( $_POST['client_secret'] ) ) : '';

		if ( empty( $client_id ) || empty( $client_secret ) ) {
			wp_send_json_error( array( 'message' => __( 'Client ID and Secret are required.', 'ranklance' ) ) );
		}

		if ( 'gsc' === $integration ) {
			// Store credentials temporarily in transient (expires in 10 minutes).
			set_transient( 'ranklance_gsc_client_id', $client_id, 600 );
			set_transient( 'ranklance_gsc_client_secret', $client_secret, 600 );

			$client   = new GSC_Client( $this->settings );
			$auth_url = $client->get_auth_url();
			$label    = __( 'Google Search Console', 'ranklance' );
		} else {
			wp_send_json_error( array( 'message' => __( 'Unknown integration.', 'ranklance' ) ) );
		}

		if ( false === $auth_url ) {
			wp_send_json_error(
				array(
					/* translators: %s: integration name */
					'message' => sprintf( __( 'Could not generate %s authorization URL. Please check your credentials.', 'ranklance' ), $label ),
				)
			);
		}

		wp_send_json_success( array( 'auth_url' => $auth_url ) );
	}
}
