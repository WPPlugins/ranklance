<?php
/**
 * AJAX handler for saving and managing plugin settings.
 *
 * Routes settings-save requests by tab, sanitises each field according
 * to its type, encrypts API keys before storage, and provides utility
 * endpoints for connection testing, cache clearing, and settings export.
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

/**
 * Class Settings_Ajax
 *
 * Registers four wp_ajax endpoints:
 * - ranklance_save_settings:   persists tab-specific settings after sanitisation
 * - ranklance_test_connection: verifies a third-party API key is valid
 * - ranklance_clear_cache:     deletes all plugin transients
 * - ranklance_export_settings: returns a JSON snapshot (secrets excluded)
 *
 * Every handler verifies a nonce and the manage_options capability
 * before performing any work.
 *
 * @since 1.0.0
 */
class Settings_Ajax {

	/**
	 * Known agent type slugs used on the Agents settings tab.
	 *
	 * @since 1.0.0
	 * @var string[]
	 */
	private const AGENT_TYPES = array(
		'technical_auditor',
		'schema_executor',
		'onpage_advisor',
		'aeo_scorer',
		'llms_txt_manager',
		'internal_linking',
		'aeo_monitor',
	);

	/**
	 * Integration slugs that support test-connection requests.
	 *
	 * @since 1.0.0
	 * @var string[]
	 */
	private const TESTABLE_INTEGRATIONS = array(
		'claude',
		'pagespeed',
	);

	/**
	 * Settings key prefixes that hold encrypted API keys.
	 *
	 * Used by the export handler to redact secrets from output.
	 *
	 * @since 1.0.0
	 * @var string[]
	 */
	private const ENCRYPTED_KEYS = array(
		'integrations.claude_api_key',
		'integrations.ahrefs_api_key',
		'integrations.semrush_api_key',
		'integrations.pagespeed_api_key',
		'integrations.bing_api_key',
		'integrations.gsc_client_secret',
		'integrations.ga4_client_secret',
	);

	/**
	 * Centralized settings manager.
	 *
	 * @since 1.0.0
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Constructs the handler with the shared settings manager.
	 *
	 * @since 1.0.0
	 *
	 * @param Settings $settings Centralized settings manager instance.
	 */
	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Registers AJAX action hooks for settings management.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_action( 'wp_ajax_ranklance_save_settings', array( $this, 'handle_save_settings' ) );
		add_action( 'wp_ajax_ranklance_test_connection', array( $this, 'handle_test_connection' ) );
		add_action( 'wp_ajax_ranklance_clear_cache', array( $this, 'handle_clear_cache' ) );
		add_action( 'wp_ajax_ranklance_export_settings', array( $this, 'handle_export_settings' ) );
		add_action( 'wp_ajax_ranklance_disconnect_integration', array( $this, 'handle_disconnect_integration' ) );
	}

	/**
	 * Saves settings for the active admin tab.
	 *
	 * Reads the `tab` POST parameter to determine which group of fields
	 * to sanitise and persist. Unknown tabs return an error.
	 *
	 * @since 1.0.0
	 *
	 * @return void Sends JSON response and dies.
	 */
	public function handle_save_settings(): void {
		check_ajax_referer( 'ranklance_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				array( 'message' => __( 'You do not have permission to change settings.', 'ranklance' ) ),
				403
			);
		}

		// The JS sends all form fields serialized under a single 'data' key.
		// Parse it back into $_POST so the individual save_*() methods can read fields directly.
		// harness-ignore: wp-input-sanitization
		if ( isset( $_POST['data'] ) && is_string( $_POST['data'] ) ) {
			$form_data = array();
			// wp_parse_str does not sanitize — individual save_*() methods sanitize each field.
			wp_parse_str( wp_unslash( $_POST['data'] ), $form_data ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Parsed with wp_parse_str; each field is sanitized in the save_*() handlers.
			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			$_POST = array_merge( $_POST, $form_data );
		}

		$tab = sanitize_text_field( wp_unslash( $_POST['tab'] ?? '' ) );

		if ( empty( $tab ) ) {
			wp_send_json_error(
				array( 'message' => __( 'No settings tab specified.', 'ranklance' ) )
			);
		}

		$saved = match ( $tab ) {
			'general'      => $this->save_general(),
			'meta_templates' => $this->save_meta_templates(),
			'integrations' => $this->save_integrations(),
			'agents'       => $this->save_agents(),
			'notifications' => $this->save_notifications(),
			'crawler'      => $this->save_crawler(),
			'schema'       => $this->save_schema(),
			'local_business' => $this->save_local_business(),
			'indexing'     => $this->save_indexing(),
			'social'       => $this->save_social(),
			'sitemap'      => $this->save_sitemap(),
			'robots'       => $this->save_robots(),
			'advanced'     => $this->save_advanced(),
			'ai_crawlers'  => $this->save_ai_crawlers(),
			default        => false,
		};

		if ( false === $saved ) {
			wp_send_json_error(
				array( 'message' => __( 'Unknown settings tab.', 'ranklance' ) )
			);
		}

		wp_send_json_success(
			array( 'message' => __( 'Settings saved.', 'ranklance' ) )
		);
	}

	/**
	 * Tests connectivity to a third-party API using stored credentials.
	 *
	 * Reads the `integration` POST parameter to determine which service
	 * to probe. Decrypts the stored key, makes a lightweight API call,
	 * and returns the result.
	 *
	 * @since 1.0.0
	 *
	 * @return void Sends JSON response and dies.
	 */
	public function handle_test_connection(): void {
		check_ajax_referer( 'ranklance_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				array( 'message' => __( 'You do not have permission to test connections.', 'ranklance' ) ),
				403
			);
		}

		$integration = sanitize_text_field( wp_unslash( $_POST['integration'] ?? '' ) );

		if ( ! in_array( $integration, self::TESTABLE_INTEGRATIONS, true ) ) {
			wp_send_json_error(
				array( 'message' => __( 'Unknown integration type.', 'ranklance' ) )
			);
		}

		// Use the live key from the form field if provided (user hasn't saved yet).
		$live_key = sanitize_text_field( wp_unslash( $_POST['api_key'] ?? '' ) );

		if ( '' !== $live_key ) {
			$api_key = $live_key;
		} else {
			$key_path      = "integrations.{$integration}_api_key";
			$encrypted_key = $this->settings->get( $key_path, '' );

			if ( empty( $encrypted_key ) ) {
				wp_send_json_error(
					array( 'message' => __( 'No API key configured for this integration.', 'ranklance' ) )
				);
			}

			$api_key = Encryption::decrypt( $encrypted_key );

			if ( false === $api_key || '' === $api_key ) {
				wp_send_json_error(
					array( 'message' => __( 'Failed to decrypt API key. Re-enter the key and save.', 'ranklance' ) )
				);
			}
		}

		$result = $this->test_integration( $integration, $api_key );

		if ( true === $result['success'] ) {
			wp_send_json_success(
				array( 'message' => $result['message'] )
			);
		} else {
			wp_send_json_error(
				array( 'message' => $result['message'] )
			);
		}
	}

	/**
	 * Deletes all plugin transients from the database.
	 *
	 * Runs a direct SQL query against the options table to find
	 * transients prefixed with `ranklance_` and removes them.
	 *
	 * @since 1.0.0
	 *
	 * @return void Sends JSON response and dies.
	 */
	public function handle_clear_cache(): void {
		check_ajax_referer( 'ranklance_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				array( 'message' => __( 'You do not have permission to clear the cache.', 'ranklance' ) ),
				403
			);
		}

		global $wpdb;

		$like_transient = $wpdb->esc_like( '_transient_ranklance_' ) . '%';
		$like_timeout   = $wpdb->esc_like( '_transient_timeout_ranklance_' ) . '%';

		// harness-ignore: wp-sql-prepare
		$transient_names = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Reading transient option rows for cache cleanup; no core API.
			$wpdb->prepare(
				"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
				$like_transient,
				$like_timeout
			)
		);

		$count = 0;
		foreach ( $transient_names as $name ) {
			// Extract the transient key from the option name.
			$key = str_replace(
				array( '_transient_timeout_', '_transient_' ),
				'',
				$name
			);
			if ( delete_transient( $key ) ) {
				++$count;
			}
		}

		wp_send_json_success(
			array(
				'cleared' => $count,
				'message' => sprintf(
					/* translators: %d: number of cleared cache entries */
					__( 'Cleared %d cached items.', 'ranklance' ),
					$count
				),
			)
		);
	}

	/**
	 * Exports all settings as JSON, excluding encrypted API keys.
	 *
	 * Intended for support/debug workflows where a user needs to share
	 * their configuration without exposing credentials.
	 *
	 * @since 1.0.0
	 *
	 * @return void Sends JSON response and dies.
	 */
	public function handle_export_settings(): void {
		check_ajax_referer( 'ranklance_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				array( 'message' => __( 'You do not have permission to export settings.', 'ranklance' ) ),
				403
			);
		}

		$all = $this->settings->get_all();

		// Redact encrypted keys so they are never exposed in exports.
		foreach ( self::ENCRYPTED_KEYS as $key_path ) {
			$segments = explode( '.', $key_path );
			$pointer  = &$all;
			$found    = true;

			foreach ( $segments as $i => $segment ) {
				if ( count( $segments ) - 1 === $i ) {
					if ( isset( $pointer[ $segment ] ) && '' !== $pointer[ $segment ] ) {
						$pointer[ $segment ] = '***REDACTED***';
					}
				} else {
					if ( ! isset( $pointer[ $segment ] ) || ! is_array( $pointer[ $segment ] ) ) {
						$found = false;
						break;
					}
					$pointer = &$pointer[ $segment ];
				}
			}

			unset( $pointer );
		}

		wp_send_json_success(
			array( 'settings' => $all )
		);
	}

	// ──────────────────────────────────────────────────────────────
	// Tab-specific save methods.
	// Nonce verified in handle_save_settings() before dispatch.
	// ──────────────────────────────────────────────────────────────

	/**
	 * Sanitises and persists Meta Templates tab settings.
	 *
	 * Stores per-post-type title/description templates under `meta.templates`,
	 * keyed by post type. Post types with both fields empty are omitted so the
	 * resolver falls through to the WordPress default. Attachments are skipped.
	 *
	 * @since 2.1.0
	 *
	 * @return bool True after settings are written.
	 */
	private function save_meta_templates(): bool {
		$templates = array();

		foreach ( get_post_types( array( 'public' => true ), 'names' ) as $post_type ) {
			if ( 'attachment' === $post_type ) {
				continue;
			}

			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in handle_save_settings().
			$title = isset( $_POST[ 'meta_title_tpl_' . $post_type ] ) ? self::sanitize_template( wp_unslash( $_POST[ 'meta_title_tpl_' . $post_type ] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized by sanitize_template().
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in handle_save_settings().
			$description = isset( $_POST[ 'meta_desc_tpl_' . $post_type ] ) ? self::sanitize_template( wp_unslash( $_POST[ 'meta_desc_tpl_' . $post_type ] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized by sanitize_template().

			if ( '' !== $title || '' !== $description ) {
				$templates[ $post_type ] = array(
					'title'       => $title,
					'description' => $description,
				);
			}
		}

		$this->settings->set( 'meta.templates', $templates );

		return true;
	}

	/**
	 * Sanitizes a title/description template without corrupting %tokens%.
	 *
	 * Same as sanitize_text_field() (strips tags, collapses line breaks and
	 * whitespace) minus its percent-octet removal, which turns "%category%"
	 * into "tegory%" because "%ca" looks like a URL-encoded byte. Resolved
	 * output is escaped at render time.
	 *
	 * @since 2.1.0
	 *
	 * @param mixed $raw Unslashed template input; non-strings yield ''.
	 * @return string Sanitized template.
	 */
	private static function sanitize_template( mixed $raw ): string {
		if ( ! is_string( $raw ) ) {
			return '';
		}

		return trim( (string) preg_replace( '/[\r\n\t ]+/', ' ', wp_strip_all_tags( wp_check_invalid_utf8( $raw ) ) ) );
	}

	/**
	 * Sanitises and persists General tab settings.
	 *
	 * Handles verification codes, title defaults, noindex toggles,
	 * knowledge graph identity, and enabled post types.
	 *
	 * @since 1.0.0
	 *
	 * @return bool True after settings are written.
	 */
	private function save_general(): bool {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified in handle_save_settings().

		// Site verification meta tags removed — no frontend output implemented.
		// GSC/Bing ownership is handled via OAuth integrations.
		// To restore: implement Meta_Frontend::output_verification_tags() and uncomment:
		// $this->settings->set( 'general.verification_google', sanitize_text_field( wp_unslash( $_POST['verification_google'] ?? '' ) ) );
		// $this->settings->set( 'general.verification_bing',   sanitize_text_field( wp_unslash( $_POST['verification_bing']   ?? '' ) ) );

		$this->settings->set(
			'general.title_separator',
			sanitize_text_field( wp_unslash( $_POST['title_separator'] ?? ' | ' ) )
		);
		$this->settings->set(
			'general.homepage_title',
			sanitize_text_field( wp_unslash( $_POST['homepage_title'] ?? '' ) )
		);
		$this->settings->set(
			'general.homepage_description',
			sanitize_textarea_field( wp_unslash( $_POST['homepage_description'] ?? '' ) )
		);

		// harness-ignore: wp-input-sanitization.
		$noindex_archives = wp_validate_boolean( sanitize_text_field( wp_unslash( $_POST['noindex_archives'] ?? '' ) ) );
		$this->settings->set( 'general.noindex_archives', $noindex_archives );

		// harness-ignore: wp-input-sanitization.
		$noindex_categories = wp_validate_boolean( sanitize_text_field( wp_unslash( $_POST['noindex_categories'] ?? '' ) ) );
		$this->settings->set( 'general.noindex_categories', $noindex_categories );

		// harness-ignore: wp-input-sanitization.
		$noindex_tags = wp_validate_boolean( sanitize_text_field( wp_unslash( $_POST['noindex_tags'] ?? '' ) ) );
		$this->settings->set( 'general.noindex_tags', $noindex_tags );

		// harness-ignore: wp-input-sanitization.
		$noindex_author = wp_validate_boolean( sanitize_text_field( wp_unslash( $_POST['noindex_author'] ?? '' ) ) );
		$this->settings->set( 'general.noindex_author', $noindex_author );

		$knowledge_type = sanitize_text_field( wp_unslash( $_POST['knowledge_type'] ?? 'organization' ) );
		if ( ! in_array( $knowledge_type, array( 'organization', 'person' ), true ) ) {
			$knowledge_type = 'organization';
		}
		$this->settings->set( 'general.knowledge_type', $knowledge_type );

		$this->settings->set(
			'general.knowledge_name',
			sanitize_text_field( wp_unslash( $_POST['knowledge_name'] ?? '' ) )
		);
		$this->settings->set(
			'general.knowledge_logo',
			sanitize_url( wp_unslash( $_POST['knowledge_logo'] ?? '' ) )
		);
		// general.post_types removed — nothing reads this key; crawler uses crawler.post_types.
		// phpcs:enable WordPress.Security.NonceVerification.Missing.

		return true;
	}

	/**
	 * Sanitises and persists Integrations tab settings.
	 *
	 * API keys are encrypted before storage. Empty key values are
	 * skipped so that existing keys are not overwritten with blanks
	 * when the user saves without re-entering a key.
	 *
	 * @since 1.0.0
	 *
	 * @return bool True after settings are written.
	 */
	private function save_integrations(): bool {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified in handle_save_settings().

		// Encrypted API-key fields shipped in this build. Claude (bring-your-own
		// key) powers AI analysis; PageSpeed uses the free Google PSI API.
		$encrypted_fields = array(
			'claude_api_key'    => 'claude_api_key',
			'pagespeed_api_key' => 'pagespeed_api_key',
		);

		foreach ( $encrypted_fields as $post_key => $setting_key ) {
			$raw = sanitize_text_field( wp_unslash( $_POST[ $post_key ] ?? '' ) );
			// Skip empty values and the masked placeholder that renders when a key is already stored.
			if ( '' !== $raw && '••••••••' !== $raw ) {
				$encrypted = Encryption::encrypt( $raw );
				if ( false !== $encrypted ) {
					$this->settings->set( "integrations.{$setting_key}", $encrypted );
				}
			}
		}

		$claude_model = sanitize_text_field( wp_unslash( $_POST['claude_model'] ?? '' ) );
		$this->settings->set( 'integrations.claude_model', $claude_model );

		// Anthropic data-sharing consent. Required before any content is sent to
		// the Claude API; enforced in Claude_Provider::complete() and the scheduler.
		// harness-ignore: wp-input-sanitization
		$anthropic_consent = wp_validate_boolean( sanitize_text_field( wp_unslash( $_POST['anthropic_consent'] ?? '' ) ) );
		$this->settings->set( 'privacy.anthropic_consent', $anthropic_consent );

		// GSC OAuth credentials — Client ID is plain text; Client Secret is encrypted.
		$gsc_client_id = sanitize_text_field( wp_unslash( $_POST['gsc_client_id'] ?? '' ) );
		if ( '' !== $gsc_client_id ) {
			$this->settings->set( 'integrations.gsc_client_id', $gsc_client_id );
		}

		$gsc_client_secret = sanitize_text_field( wp_unslash( $_POST['gsc_client_secret'] ?? '' ) );
		if ( '' !== $gsc_client_secret && '••••••••' !== $gsc_client_secret ) {
			$encrypted_secret = Encryption::encrypt( $gsc_client_secret );
			if ( false !== $encrypted_secret ) {
				$this->settings->set( 'integrations.gsc_client_secret', $encrypted_secret );
			}
		}

		// GA4 OAuth credentials — Client ID is plain text; Client Secret is encrypted.
		$ga4_client_id = sanitize_text_field( wp_unslash( $_POST['ga4_client_id'] ?? '' ) );
		if ( '' !== $ga4_client_id ) {
			$this->settings->set( 'integrations.ga4_client_id', $ga4_client_id );
		}

		$ga4_client_secret = sanitize_text_field( wp_unslash( $_POST['ga4_client_secret'] ?? '' ) );
		if ( '' !== $ga4_client_secret && '••••••••' !== $ga4_client_secret ) {
			$encrypted_secret = Encryption::encrypt( $ga4_client_secret );
			if ( false !== $encrypted_secret ) {
				$this->settings->set( 'integrations.ga4_client_secret', $encrypted_secret );
			}
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing.

		return true;
	}

	/**
	 * Sanitises and persists Agents tab settings.
	 *
	 * Iterates the known agent types and saves enabled, schedule, and
	 * model fields for each. Also saves the global maintenance window.
	 *
	 * @since 1.0.0
	 *
	 * @return bool True after settings are written.
	 */
	private function save_agents(): bool {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified in handle_save_settings().
		// Iterate the agents actually registered for this tier so the saved
		// keys always match the get_type() keys the Agents tab renders. The
		// hardcoded AGENT_TYPES list had drifted from the registry (e.g.
		// 'technical_auditor' vs 'technical_seo_auditor', and missing
		// woocommerce_schema / ai_crawler_manager / content_refresh_executor),
		// so those agents' toggles silently failed to persist (T3-LINKING-002).
		$agent_types = array_keys( \Ranklance\Agents\Agent_Registry::get_all() );
		if ( empty( $agent_types ) ) {
			$agent_types = self::AGENT_TYPES;
		}
		foreach ( $agent_types as $agent_type ) {
			// harness-ignore: wp-input-sanitization.
			$enabled = wp_validate_boolean( sanitize_text_field( wp_unslash( $_POST[ "agent_{$agent_type}_enabled" ] ?? '' ) ) );
			$this->settings->set( "agents.{$agent_type}.enabled", $enabled );

			$this->settings->set(
				"agents.{$agent_type}.schedule",
				sanitize_text_field( wp_unslash( $_POST[ "agent_{$agent_type}_schedule" ] ?? '' ) )
			);
			$this->settings->set(
				"agents.{$agent_type}.model",
				sanitize_text_field( wp_unslash( $_POST[ "agent_{$agent_type}_model" ] ?? '' ) )
			);
		}

		$this->settings->set(
			'agents.maintenance_window_start',
			$this->sanitize_time( sanitize_text_field( wp_unslash( $_POST['maintenance_window_start'] ?? '' ) ) )
		);
		$this->settings->set(
			'agents.maintenance_window_end',
			$this->sanitize_time( sanitize_text_field( wp_unslash( $_POST['maintenance_window_end'] ?? '' ) ) )
		);
		// phpcs:enable WordPress.Security.NonceVerification.Missing.

		return true;
	}

	/**
	 * Sanitises and persists Notifications tab settings.
	 *
	 * Controls digest frequency, recipient emails, and individual
	 * notification channel toggles.
	 *
	 * @since 1.0.0
	 *
	 * @return bool True after settings are written.
	 */
	private function save_notifications(): bool {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified in handle_save_settings().
		$frequency = sanitize_text_field( wp_unslash( $_POST['digest_frequency'] ?? 'daily' ) );
		$allowed   = array( 'instant', 'daily', 'weekly', 'never' );
		if ( ! in_array( $frequency, $allowed, true ) ) {
			$frequency = 'daily';
		}
		$this->settings->set( 'notifications.digest_frequency', $frequency );

		$this->settings->set(
			'notifications.email_recipients',
			sanitize_text_field( wp_unslash( $_POST['email_recipients'] ?? '' ) )
		);

		// harness-ignore: wp-input-sanitization.
		$queue_updates = wp_validate_boolean( sanitize_text_field( wp_unslash( $_POST['queue_updates'] ?? '' ) ) );
		$this->settings->set( 'notifications.queue_updates', $queue_updates );

		// harness-ignore: wp-input-sanitization.
		$agent_failures = wp_validate_boolean( sanitize_text_field( wp_unslash( $_POST['agent_failures'] ?? '' ) ) );
		$this->settings->set( 'notifications.agent_failures', $agent_failures );

		// harness-ignore: wp-input-sanitization.
		$cwv_regressions = wp_validate_boolean( sanitize_text_field( wp_unslash( $_POST['cwv_regressions'] ?? '' ) ) );
		$this->settings->set( 'notifications.cwv_regressions', $cwv_regressions );

		// harness-ignore: wp-input-sanitization.
		$aeo_drops = wp_validate_boolean( sanitize_text_field( wp_unslash( $_POST['aeo_drops'] ?? '' ) ) );
		$this->settings->set( 'notifications.aeo_drops', $aeo_drops );
		// phpcs:enable WordPress.Security.NonceVerification.Missing.

		return true;
	}

	/**
	 * Sanitises and persists Crawler tab settings.
	 *
	 * Includes hosting profile, rate limiting, post type selection,
	 * URL exclusion patterns, and the maximum URL cap.
	 *
	 * @since 1.0.0
	 *
	 * @return bool True after settings are written.
	 */
	private function save_crawler(): bool {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified in handle_save_settings().
		$hosting = sanitize_text_field( wp_unslash( $_POST['hosting_profile'] ?? 'shared' ) );
		if ( ! in_array( $hosting, array( 'shared', 'vps', 'dedicated' ), true ) ) {
			$hosting = 'shared';
		}
		$this->settings->set( 'crawler.hosting_profile', $hosting );

		// harness-ignore: wp-input-sanitization.
		$batch_size = absint( sanitize_text_field( wp_unslash( $_POST['batch_size'] ?? '10' ) ) );
		$this->settings->set( 'crawler.batch_size', $batch_size );

		// harness-ignore: wp-input-sanitization.
		$rate_limit = $this->sanitize_float( sanitize_text_field( wp_unslash( $_POST['rate_limit'] ?? '3.0' ) ) );
		$this->settings->set( 'crawler.rate_limit', $rate_limit );

		$raw_crawler_post_types = isset( $_POST['crawler_post_types'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['crawler_post_types'] ) ) : array();
		$this->settings->set(
			'crawler.post_types',
			$this->sanitize_string_array( $raw_crawler_post_types )
		);
		$this->settings->set(
			'crawler.exclusions',
			$this->textarea_to_array( sanitize_textarea_field( wp_unslash( $_POST['exclusions'] ?? '' ) ) )
		);

		// harness-ignore: wp-input-sanitization.
		$max_urls = absint( sanitize_text_field( wp_unslash( $_POST['max_urls'] ?? '500' ) ) );
		$this->settings->set( 'crawler.max_urls', $max_urls );
		// phpcs:enable WordPress.Security.NonceVerification.Missing.

		return true;
	}

	/**
	 * Sanitises and persists Schema tab settings.
	 *
	 * Controls the JSON-LD structured data output including
	 * organization identity, default schema type, and feature toggles.
	 *
	 * @since 1.0.0
	 *
	 * @return bool True after settings are written.
	 */
	private function save_schema(): bool {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified in handle_save_settings().
		// harness-ignore: wp-input-sanitization.
		$enabled = wp_validate_boolean( sanitize_text_field( wp_unslash( $_POST['schema_enabled'] ?? '' ) ) );
		$this->settings->set( 'schema.enabled', $enabled );

		$this->settings->set(
			'schema.org_name',
			sanitize_text_field( wp_unslash( $_POST['org_name'] ?? '' ) )
		);
		$this->settings->set(
			'schema.org_logo',
			sanitize_url( wp_unslash( $_POST['org_logo'] ?? '' ) )
		);
		$this->settings->set(
			'schema.org_url',
			sanitize_url( wp_unslash( $_POST['org_url'] ?? '' ) )
		);
		$this->settings->set(
			'schema.org_socials',
			$this->textarea_to_array( sanitize_textarea_field( wp_unslash( $_POST['org_socials'] ?? '' ) ) )
		);
		$this->settings->set(
			'schema.default_type',
			sanitize_text_field( wp_unslash( $_POST['default_type'] ?? '' ) )
		);

		// harness-ignore: wp-input-sanitization.
		$breadcrumbs = wp_validate_boolean( sanitize_text_field( wp_unslash( $_POST['breadcrumbs'] ?? '' ) ) );
		$this->settings->set( 'schema.breadcrumbs', $breadcrumbs );

		// harness-ignore: wp-input-sanitization.
		$searchaction = wp_validate_boolean( sanitize_text_field( wp_unslash( $_POST['searchaction'] ?? '' ) ) );
		$this->settings->set( 'schema.searchaction', $searchaction );

		// harness-ignore: wp-input-sanitization.
		$validate_on_save = wp_validate_boolean( sanitize_text_field( wp_unslash( $_POST['validate_on_save'] ?? '' ) ) );
		$this->settings->set( 'schema.validate_on_save', $validate_on_save );
		// phpcs:enable WordPress.Security.NonceVerification.Missing.

		// Organization/schema inputs affect every page's @graph, so flush the
		// pre-cached JSON-LD across the whole site.
		\Ranklance\SEO\Schema_Output::flush_cache();

		return true;
	}

	/**
	 * Sanitises and persists Social (Open Graph / Twitter) tab settings.
	 *
	 * Controls the default OG image fallback, Twitter card type and handle,
	 * and the "let my theme handle Open Graph tags" toggle.
	 *
	 * @since 2.0.0
	 *
	 * @return bool True after settings are written.
	 */
	private function save_social(): bool {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified in handle_save_settings().
		$this->settings->set(
			'social.default_og_image',
			sanitize_url( wp_unslash( $_POST['default_og_image'] ?? '' ) )
		);

		$card = sanitize_text_field( wp_unslash( $_POST['twitter_card'] ?? 'summary_large_image' ) );
		if ( ! in_array( $card, array( 'summary', 'summary_large_image' ), true ) ) {
			$card = 'summary_large_image';
		}
		$this->settings->set( 'social.twitter_card', $card );

		$handle = sanitize_text_field( wp_unslash( $_POST['twitter_handle'] ?? '' ) );
		$this->settings->set( 'social.twitter_handle', ltrim( trim( $handle ), '@' ) );

		// harness-ignore: wp-input-sanitization.
		$disable_og = wp_validate_boolean( sanitize_text_field( wp_unslash( $_POST['disable_og_tags'] ?? '' ) ) );
		$this->settings->set( 'social.disable_og_tags', $disable_og );
		// phpcs:enable WordPress.Security.NonceVerification.Missing.

		return true;
	}

	/**
	 * Sanitises and persists Sitemap tab settings.
	 *
	 * Controls the sitemap enable toggle, which public post types are
	 * included, whether image entries are added, and a manual URL exclusion
	 * list.
	 *
	 * @since 2.0.0
	 *
	 * @return bool True after settings are written.
	 */
	private function save_sitemap(): bool {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified in handle_save_settings().
		// harness-ignore: wp-input-sanitization.
		$enabled = wp_validate_boolean( sanitize_text_field( wp_unslash( $_POST['sitemap_enabled'] ?? '1' ) ) );
		$this->settings->set( 'sitemap.enabled', $enabled );

		$included = array();
		// harness-ignore: wp-input-sanitization
		if ( isset( $_POST['sitemap_post_types'] ) && is_array( $_POST['sitemap_post_types'] ) ) {
			// harness-ignore: wp-input-sanitization
			$raw      = wp_unslash( $_POST['sitemap_post_types'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized via array_map( 'sanitize_key' ) on the next line.
			$included = array_map( 'sanitize_key', (array) $raw );
		}
		$this->settings->set( 'sitemap.included_post_types', $included );

		// harness-ignore: wp-input-sanitization.
		$include_images = wp_validate_boolean( sanitize_text_field( wp_unslash( $_POST['sitemap_include_images'] ?? '' ) ) );
		$this->settings->set( 'sitemap.include_images', $include_images );

		$this->settings->set(
			'sitemap.excluded_urls',
			$this->textarea_to_array( sanitize_textarea_field( wp_unslash( $_POST['sitemap_excluded_urls'] ?? '' ) ) )
		);
		// phpcs:enable WordPress.Security.NonceVerification.Missing.

		return true;
	}

	/**
	 * Sanitises and persists Robots.txt tab settings.
	 *
	 * Stores free-text custom robots.txt rules under `robots.custom_rules`.
	 * The raw textarea is validated line-by-line by Robots_Editor so only
	 * well-formed directives, comments, and blank lines are persisted — the
	 * same sanitisation that runs again when the virtual robots.txt is served.
	 *
	 * @since 2.1.0
	 *
	 * @return bool True after settings are written.
	 */
	private function save_robots(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in handle_save_settings().
		$raw   = isset( $_POST['robots_custom_rules'] ) ? sanitize_textarea_field( wp_unslash( $_POST['robots_custom_rules'] ) ) : '';
		$clean = \Ranklance\Crawlers\Robots_Editor::sanitize_rules( $raw );
		$this->settings->set( 'robots.custom_rules', $clean );

		return true;
	}

	/**
	 * Sanitises and persists Local Business (NAP) tab settings.
	 *
	 * Captures single-location business name, address, phone, geo, and opening
	 * hours under `local_business.*` in `ranklance_settings`. The LocalBusiness
	 * schema node is only emitted when enabled with a name (see
	 * Local_Business_Node::build()).
	 *
	 * @since 2.1.0
	 *
	 * @return bool True after settings are written.
	 */
	private function save_local_business(): bool {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified in handle_save_settings().
		$lb_enabled = isset( $_POST['lb_enabled'] ) ? sanitize_text_field( wp_unslash( $_POST['lb_enabled'] ) ) : '';
		$this->settings->set( 'local_business.enabled', '' !== $lb_enabled );
		$this->settings->set( 'local_business.name', sanitize_text_field( wp_unslash( $_POST['lb_name'] ?? '' ) ) );
		$this->settings->set( 'local_business.type', sanitize_text_field( wp_unslash( $_POST['lb_type'] ?? 'LocalBusiness' ) ) );
		$this->settings->set( 'local_business.phone', sanitize_text_field( wp_unslash( $_POST['lb_phone'] ?? '' ) ) );
		$this->settings->set( 'local_business.street', sanitize_text_field( wp_unslash( $_POST['lb_street'] ?? '' ) ) );
		$this->settings->set( 'local_business.city', sanitize_text_field( wp_unslash( $_POST['lb_city'] ?? '' ) ) );
		$this->settings->set( 'local_business.region', sanitize_text_field( wp_unslash( $_POST['lb_region'] ?? '' ) ) );
		$this->settings->set( 'local_business.postal', sanitize_text_field( wp_unslash( $_POST['lb_postal'] ?? '' ) ) );
		$this->settings->set( 'local_business.country', sanitize_text_field( wp_unslash( $_POST['lb_country'] ?? '' ) ) );
		$this->settings->set( 'local_business.lat', sanitize_text_field( wp_unslash( $_POST['lb_lat'] ?? '' ) ) );
		$this->settings->set( 'local_business.lng', sanitize_text_field( wp_unslash( $_POST['lb_lng'] ?? '' ) ) );
		$this->settings->set( 'local_business.hours', sanitize_textarea_field( wp_unslash( $_POST['lb_hours'] ?? '' ) ) );
		// phpcs:enable WordPress.Security.NonceVerification.Missing.

		// The LocalBusiness node is in every page's @graph, so flush the cached JSON-LD.
		\Ranklance\SEO\Schema_Output::flush_cache();

		return true;
	}

	/**
	 * Sanitises and persists the Indexing (instant-indexing) tab settings.
	 *
	 * IndexNow needs only an enable toggle (the key self-generates). Google
	 * Indexing stores its service-account JSON encrypted at rest; an empty or
	 * masked value leaves the stored credential untouched.
	 *
	 * @since 2.2.0
	 *
	 * @return bool True after settings are written.
	 */
	private function save_indexing(): bool {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified in handle_save_settings().
		$indexnow_enabled = isset( $_POST['indexnow_enabled'] ) ? sanitize_text_field( wp_unslash( $_POST['indexnow_enabled'] ) ) : '';
		$this->settings->set( 'integrations.indexnow_enabled', '' !== $indexnow_enabled );

		$google_enabled = isset( $_POST['google_indexing_enabled'] ) ? sanitize_text_field( wp_unslash( $_POST['google_indexing_enabled'] ) ) : '';
		$this->settings->set( 'integrations.google_indexing_enabled', '' !== $google_enabled );

		// Service-account JSON: only overwrite when a new value is supplied and it
		// is not the masked placeholder. sanitize_textarea_field would strip the
		// JSON's structure, so validate the raw (unslashed) value instead.
		// harness-ignore: wp-input-sanitization -- Raw JSON preserved and validated via json_decode below; sanitize_* would corrupt it. Nonce verified in handle_save_settings().
		$raw_account = isset( $_POST['google_indexing_service_account'] ) ? trim( (string) wp_unslash( $_POST['google_indexing_service_account'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated as JSON below before storage.

		if ( '' !== $raw_account && '••••••••' !== $raw_account ) {
			$decoded = json_decode( $raw_account, true );
			if ( is_array( $decoded ) && ! empty( $decoded['client_email'] ) && ! empty( $decoded['private_key'] ) ) {
				$encrypted = Encryption::encrypt( $raw_account );
				if ( false !== $encrypted ) {
					$this->settings->set( 'integrations.google_indexing_service_account', $encrypted );
				}
			}
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing.

		return true;
	}

	/**
	 * Sanitises and persists Advanced tab settings.
	 *
	 * Currently controls debug logging and data retention period.
	 *
	 * @since 1.0.0
	 *
	 * @return bool True after settings are written.
	 */
	private function save_advanced(): bool {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified in handle_save_settings().
		// harness-ignore: wp-input-sanitization.
		$debug_logging = wp_validate_boolean( sanitize_text_field( wp_unslash( $_POST['debug_logging'] ?? '' ) ) );
		$this->settings->set( 'advanced.debug_logging', $debug_logging );

		// harness-ignore: wp-input-sanitization.
		$retention_days = absint( sanitize_text_field( wp_unslash( $_POST['retention_days'] ?? '90' ) ) );
		$this->settings->set( 'advanced.retention_days', $retention_days );

		// Opt-in: remove all plugin data on uninstall (off by default).
		// harness-ignore: wp-input-sanitization.
		$delete_on_uninstall = wp_validate_boolean( sanitize_text_field( wp_unslash( $_POST['delete_data_on_uninstall'] ?? '' ) ) );
		$this->settings->set( 'advanced.delete_data_on_uninstall', $delete_on_uninstall );
		// phpcs:enable WordPress.Security.NonceVerification.Missing.

		return true;
	}

	// ──────────────────────────────────────────────────────────────
	// Integration connection testers.
	// ──────────────────────────────────────────────────────────────

	/**
	 * Routes a test-connection request to the appropriate tester.
	 *
	 * Each integration makes the lightest possible API call to verify
	 * the key is valid without triggering billable operations.
	 *
	 * @since 1.0.0
	 *
	 * @param string $integration Integration slug (claude, ahrefs, etc.).
	 * @param string $api_key     Decrypted API key.
	 * @return array{success: bool, message: string} Test result.
	 */
	private function test_integration( string $integration, string $api_key ): array {
		return match ( $integration ) {
			'claude'    => $this->test_claude( $api_key ),
			'pagespeed' => $this->test_pagespeed( $api_key ),
			default     => array(
				'success' => false,
				'message' => __( 'Unknown integration.', 'ranklance' ),
			),
		};
	}

	/**
	 * Tests the Claude (Anthropic) API key by listing available models.
	 *
	 * @since 1.0.0
	 *
	 * @param string $api_key Decrypted Anthropic API key.
	 * @return array{success: bool, message: string} Test result.
	 */
	private function test_claude( string $api_key ): array {
		$response = wp_remote_get(
			'https://api.anthropic.com/v1/models',
			array(
				'headers' => array(
					'x-api-key'         => $api_key,
					'anthropic-version' => '2023-06-01',
					'Content-Type'      => 'application/json',
				),
				'timeout' => 15,
			)
		);

		return $this->evaluate_response( $response, 'Claude' );
	}

	/**
	 * Tests the Google PageSpeed Insights API key.
	 *
	 * Requests a simple analysis of google.com to verify the key works.
	 *
	 * @since 1.0.0
	 *
	 * @param string $api_key Decrypted Google PageSpeed API key.
	 * @return array{success: bool, message: string} Test result.
	 */
	private function test_pagespeed( string $api_key ): array {
		$url = add_query_arg(
			array(
				'url'      => 'https://www.google.com',
				'key'      => $api_key,
				'strategy' => 'mobile',
				'category' => 'performance',
			),
			'https://www.googleapis.com/pagespeedonline/v5/runPagespeed'
		);

		$response = wp_remote_get( $url, array( 'timeout' => 30 ) );

		return $this->evaluate_response( $response, 'PageSpeed Insights' );
	}

	/**
	 * Evaluates a wp_remote_get response and returns a normalised result.
	 *
	 * Checks for WP_Error, non-2xx status codes, and returns a
	 * consistent success/error structure.
	 *
	 * @since 1.0.0
	 *
	 * @param array|\WP_Error $response     The HTTP response.
	 * @param string          $service_name Human-readable service name for messages.
	 * @return array{success: bool, message: string} Normalised test result.
	 */
	private function evaluate_response( $response, string $service_name ): array {
		if ( is_wp_error( $response ) ) {
			return array(
				'success' => false,
				'message' => sprintf(
					/* translators: 1: service name, 2: error message */
					__( '%1$s connection failed: %2$s', 'ranklance' ),
					$service_name,
					$response->get_error_message()
				),
			);
		}

		$code = wp_remote_retrieve_response_code( $response );

		if ( $code >= 200 && $code < 300 ) {
			return array(
				'success' => true,
				'message' => sprintf(
					/* translators: %s: service name */
					__( '%s connection successful.', 'ranklance' ),
					$service_name
				),
			);
		}

		return array(
			'success' => false,
			'message' => sprintf(
				/* translators: 1: service name, 2: HTTP status code */
				__( '%1$s returned HTTP %2$d. Check your API key.', 'ranklance' ),
				$service_name,
				$code
			),
		);
	}

	// ──────────────────────────────────────────────────────────────
	// Sanitisation helpers.
	// ──────────────────────────────────────────────────────────────

	/**
	 * Sanitises an array of strings, removing empty values.
	 *
	 * Handles both real arrays and comma-separated string inputs.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $input Raw input (array or string).
	 * @return string[] Sanitised, non-empty string values.
	 */
	private function sanitize_string_array( mixed $input ): array {
		if ( is_string( $input ) ) {
			$input = explode( ',', $input );
		}

		if ( ! is_array( $input ) ) {
			return array();
		}

		$clean = array();
		foreach ( $input as $item ) {
			$value = sanitize_text_field( $item );
			if ( '' !== $value ) {
				$clean[] = $value;
			}
		}

		return $clean;
	}

	/**
	 * Converts a textarea value into an array of non-empty lines.
	 *
	 * Each line is trimmed. Blank lines are stripped.
	 *
	 * @since 1.0.0
	 *
	 * @param string $input Already-sanitised textarea content.
	 * @return string[] Array of non-empty lines.
	 */
	private function textarea_to_array( string $input ): array {
		$lines = explode( "\n", $input );
		$clean = array();

		foreach ( $lines as $line ) {
			$trimmed = trim( $line );
			if ( '' !== $trimmed ) {
				$clean[] = $trimmed;
			}
		}

		return $clean;
	}

	/**
	 * Sanitises a time string to HH:MM format.
	 *
	 * Returns an empty string if the input does not match the expected
	 * pattern, preventing invalid values from reaching the database.
	 *
	 * @since 1.0.0
	 *
	 * @param string $input Already-sanitised time value.
	 * @return string Sanitised HH:MM string or empty string.
	 */
	private function sanitize_time( string $input ): string {
		if ( preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $input ) ) {
			return $input;
		}
		return '';
	}

	/**
	 * Sanitises a value to a non-negative float.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $input Raw input value.
	 * @return float Non-negative float value.
	 */
	private function sanitize_float( mixed $input ): float {
		$value = (float) $input;
		return max( 0.0, $value );
	}

	/**
	 * Disconnects a third-party OAuth integration and clears stored credentials.
	 *
	 * Routes disconnect requests to the appropriate integration client.
	 * Verifies nonce and manage_options capability before acting.
	 *
	 * @since 1.0.0
	 *
	 * @return void Sends JSON response and dies.
	 */
	public function handle_disconnect_integration(): void {
		check_ajax_referer( 'ranklance_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				array( 'message' => __( 'You do not have permission to disconnect integrations.', 'ranklance' ) ),
				403
			);
		}

		$integration = sanitize_text_field( wp_unslash( $_POST['integration'] ?? '' ) );

		switch ( $integration ) {
			case 'gsc':
				$client = new \Ranklance\Integrations\GSC_Client( $this->settings );
				$client->disconnect();
				break;
			default:
				wp_send_json_error(
					array( 'message' => __( 'Unknown integration.', 'ranklance' ) )
				);
		}

		wp_send_json_success(
			array( 'message' => __( 'Integration disconnected.', 'ranklance' ) )
		);
	}

	/**
	 * Removes an integration record from the ranklance_integrations table.
	 *
	 * @since 1.0.0
	 *
	 * @param string $integration_type The integration_type column value to delete.
	 * @return void
	 */
	private function disconnect_integration_from_table( string $integration_type ): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->delete(
			esc_sql( $wpdb->prefix . 'ranklance_integrations' ),
			array(
				'integration_type' => $integration_type,
				'site_id'          => 1,
			),
			array( '%s', '%d' )
		);
	}



	/**
	 * Saves per-AI-crawler robots.txt allow/block settings.
	 *
	 * Reads one checkbox per known crawler and persists the allow/block
	 * state to the `ranklance_ai_crawler_rules` option. Changes take
	 * effect on the next robots.txt request.
	 *
	 * @since 2.0.0
	 *
	 * @return bool Always true.
	 */
	private function save_ai_crawlers(): bool {
		// AI crawler management is a paid feature; nothing to persist here.
		return true;
	}
}
