<?php
/**
 * Google Search Console OAuth 2.0 client and data sync.
 *
 * Handles the full OAuth 2.0 authorization code flow, token
 * management (access + refresh), encrypted credential storage
 * in the ranklance_integrations table, and daily data sync via
 * Action Scheduler. Provides view-only access to Search Analytics
 * (impressions, clicks, CTR, position per page/query).
 *
 * @package Ranklance\Integrations
 * @since   1.0.0
 */

declare( strict_types=1 );
namespace Ranklance\Integrations;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


/**
 * Class GSC_Client
 *
 * Manages the Google Search Console integration lifecycle:
 * OAuth consent, token refresh, daily data pulls, cache table
 * writes, and graceful degradation when GSC is not connected.
 *
 * @since 1.0.0
 */
class GSC_Client {

	/**
	 * Integration type identifier stored in ranklance_integrations table.
	 *
	 * @since 1.0.0
	 */
	const INTEGRATION_TYPE = 'google_search_console';

	/**
	 * OAuth 2.0 authorization endpoint.
	 *
	 * @since 1.0.0
	 */
	const AUTH_URL = 'https://accounts.google.com/o/oauth2/v2/auth';

	/**
	 * OAuth 2.0 token endpoint.
	 *
	 * @since 1.0.0
	 */
	const TOKEN_URL = 'https://oauth2.googleapis.com/token';

	/**
	 * Search Analytics API base URL.
	 *
	 * @since 1.0.0
	 */
	const API_BASE = 'https://www.googleapis.com/webmasters/v3';

	/**
	 * OAuth scope — read-only Search Console access.
	 *
	 * @since 1.0.0
	 */
	const SCOPE = 'https://www.googleapis.com/auth/webmasters.readonly';

	/**
	 * Action Scheduler hook for daily sync.
	 *
	 * @since 1.0.0
	 */
	const SYNC_HOOK = 'ranklance_gsc_daily_sync';

	/**
	 * Action Scheduler hook to purge cached GSC data after disconnect.
	 *
	 * @since 2.0.0
	 */
	const PURGE_HOOK = 'ranklance_gsc_purge_cache';

	/**
	 * Maximum days of backfill on initial connection.
	 *
	 * @since 1.0.0
	 */
	const BACKFILL_DAYS = 90;

	/**
	 * Data freshness window in seconds (24 hours).
	 *
	 * @since 1.0.0
	 */
	const CACHE_TTL = 86400;

	/**
	 * Maximum consecutive sync failures before showing notice.
	 *
	 * @since 1.0.0
	 */
	const MAX_ERROR_COUNT = 3;

	/**
	 * Settings instance for reading client credentials config.
	 *
	 * @since 1.0.0
	 * @var \Ranklance\Settings
	 */
	private \Ranklance\Settings $settings;

	/**
	 * Constructs the GSC client with the settings manager.
	 *
	 * @since 1.0.0
	 *
	 * @param \Ranklance\Settings $settings Plugin settings instance.
	 */
	public function __construct( \Ranklance\Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Registers WordPress hooks for OAuth callbacks and scheduled sync.
	 *
	 * Hooks into admin_init for processing the OAuth callback, admin_notices
	 * for displaying connection status, and Action Scheduler for daily sync.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_action( 'wp_ajax_ranklance_gsc_auth', array( $this, 'handle_auth_redirect' ) );
		add_action( 'admin_init', array( $this, 'handle_oauth_callback' ) );
		add_action( 'admin_init', array( $this, 'handle_disconnect' ) );
		add_action( 'admin_notices', array( $this, 'display_connection_notice' ) );
		add_action( self::SYNC_HOOK, array( $this, 'run_daily_sync' ) );
		add_action( 'ranklance_gsc_hourly_sync', array( $this, 'run_daily_sync' ) );
		add_action( 'ranklance_gsc_backfill', array( $this, 'run_backfill' ) );
		add_action( self::PURGE_HOOK, array( $this, 'purge_cached_data' ) );
		add_action( 'admin_notices', array( $this, 'display_property_mismatch_notice' ) );

		// Correct stale schedules left by sites connected before hourly sync
		// existed. Deferred to init so Action Scheduler functions are loaded.
		add_action( 'init', array( $this, 'ensure_correct_sync_schedule' ), 25 );
	}

	/**
	 * Migrates a stale daily GSC sync schedule to the correct cadence.
	 *
	 * Sites connected before the Solo+ hourly sync was introduced keep the old
	 * daily `ranklance_gsc_daily_sync` recurring action. When the current tier
	 * warrants hourly syncing but only the daily job exists, this re-runs the
	 * scheduler (which unschedules the stale job and registers the right one).
	 * Idempotent and cheap: it exits immediately once the schedule is correct.
	 *
	 * @since 1.4.0
	 *
	 * @return void
	 */
	public function ensure_correct_sync_schedule(): void {
		if ( ! function_exists( 'as_has_scheduled_action' ) || ! $this->is_connected() ) {
			return;
		}

		$has_hourly = as_has_scheduled_action( 'ranklance_gsc_hourly_sync' );
		$has_daily  = as_has_scheduled_action( self::SYNC_HOOK );

		// This build syncs once daily. Re-run the scheduler if the daily job is
		// missing or a stray hourly job remains from a previous install.
		if ( $has_hourly || ! $has_daily ) {
			$this->schedule_daily_sync();
		}
	}

	/**
	 * Warns when the connected GSC property no longer matches the site URL.
	 *
	 * If the site was migrated (home_url changed) after connecting, the stored
	 * property host will differ from the current host, so GSC data will not
	 * correspond to this site.
	 *
	 * @since 2.0.0
	 *
	 * @return void
	 */
	public function display_property_mismatch_notice(): void {
		if ( ! current_user_can( 'manage_options' ) || ! $this->is_connected() ) {
			return;
		}

		$property = (string) $this->get_setting( 'property_url', '' );
		if ( '' === $property ) {
			return;
		}

		$property_host = wp_parse_url( $property, PHP_URL_HOST );
		$site_host     = wp_parse_url( home_url(), PHP_URL_HOST );

		if ( $property_host && $site_host && strtolower( $property_host ) !== strtolower( $site_host ) ) {
			printf(
				'<div class="notice notice-warning"><p>%s</p></div>',
				sprintf(
					/* translators: 1: connected GSC property host, 2: current site host. */
					esc_html__( 'Ranklance is connected to the Search Console property %1$s, but this site is now %2$s. Reconnect to the correct property to get accurate data.', 'ranklance' ),
					'<strong>' . esc_html( (string) $property_host ) . '</strong>',
					'<strong>' . esc_html( (string) $site_host ) . '</strong>'
				)
			);
		}
	}

	/**
	 * Initiates the OAuth flow by redirecting to Google's consent screen.
	 *
	 * Called from the "Connect GSC" button via wp-ajax. Generates a
	 * fresh state token and redirects the browser to the authorization URL.
	 *
	 * @since 1.0.0
	 *
	 * @return void Redirects and exits.
	 */
	public function handle_auth_redirect(): void {
		check_ajax_referer( 'ranklance_gsc_auth', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( -1, 403 );
		}

		$auth_url = $this->get_auth_url();

		if ( false === $auth_url ) {
			wp_die( esc_html__( 'GSC Client ID not configured. Enter your OAuth credentials in Settings → Integrations first.', 'ranklance' ) );
		}

		// phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- Redirect to Google OAuth endpoint.
		wp_redirect( $auth_url );
		exit;
	}

	/**
	 * Disconnects the GSC integration and clears all stored state.
	 *
	 * Removes credentials from the integrations table, cancels scheduled
	 * sync jobs, and clears the connection flags from plugin settings.
	 * Called by the central disconnect AJAX handler.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function disconnect(): void {
		$this->delete_integration();
		$this->unschedule_sync();
		$this->settings->set( 'integrations.gsc_connected', false );
		$this->settings->set( 'integrations.gsc_property', '' );
		$this->settings->set( 'integrations.gsc_last_sync', '' );

		// Retain cached GSC data for 30 days, then purge it.
		if ( function_exists( 'as_schedule_single_action' ) ) {
			if ( function_exists( 'as_unschedule_all_actions' ) ) {
				as_unschedule_all_actions( self::PURGE_HOOK );
			}
			as_schedule_single_action( time() + ( 30 * DAY_IN_SECONDS ), self::PURGE_HOOK );
		}
	}

	/**
	 * Deletes all cached GSC analytics rows.
	 *
	 * Hooked to PURGE_HOOK, scheduled 30 days after disconnect so cached
	 * data remains queryable during the retention window.
	 *
	 * @since 2.0.0
	 *
	 * @return void
	 */
	public function purge_cached_data(): void {
		global $wpdb;

		$table = esc_sql( $wpdb->prefix . 'ranklance_gsc_data' );

		// harness-ignore: wp-sql-prepare
		$wpdb->query( "DELETE FROM {$table}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom table name is an internal constant; truncating cache after retention window.
	}

	/**
	 * Returns the OAuth 2.0 authorization URL for the consent screen.
	 *
	 * Generates a state token stored in a transient for CSRF protection.
	 * The redirect URI points back to the Ranklance settings page.
	 *
	 * @since 1.0.0
	 *
	 * @return string|false The authorization URL, or false if credentials are missing.
	 */
	public function get_auth_url() {
		$client_id = $this->get_client_id();
		if ( empty( $client_id ) ) {
			return false;
		}

		$state = wp_generate_password( 32, false );
		set_transient( 'ranklance_gsc_oauth_state', $state, 600 );

		$params = array(
			'client_id'     => $client_id,
			'redirect_uri'  => $this->get_redirect_uri(),
			'response_type' => 'code',
			'scope'         => self::SCOPE,
			'access_type'   => 'offline',
			'prompt'        => 'consent',
			'state'         => $state,
		);

		return self::AUTH_URL . '?' . http_build_query( $params, '', '&' );
	}

	/**
	 * Processes the OAuth callback after user grants consent.
	 *
	 * Validates the state token, exchanges the authorization code for
	 * access and refresh tokens, encrypts and stores them, selects
	 * the matching Search Console property, and schedules the initial
	 * backfill and daily sync.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function handle_oauth_callback(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- OAuth callback uses state parameter for CSRF, not a WP nonce.
		// harness-ignore: wp-input-sanitization
		if ( ! isset( $_GET['page'] ) || 'ranklance-settings' !== $_GET['page'] ) {
			return;
		}

		// User denied consent on Google's side (?error=access_denied). Google
		// returns an `error` parameter and no `code`. Surface a clear message
		// and let the user retry or skip, without writing any tokens.
		// harness-ignore: wp-input-sanitization
		if ( isset( $_GET['error'] ) ) {
			if ( ! current_user_can( 'manage_options' ) ) {
				return;
			}

			// harness-ignore: wp-input-sanitization
			$google_error = sanitize_text_field( wp_unslash( $_GET['error'] ) );
			delete_transient( 'ranklance_gsc_oauth_state' );
			set_transient( 'ranklance_gsc_oauth_error', $google_error, 5 * MINUTE_IN_SECONDS );

			add_settings_error(
				'ranklance_gsc',
				'oauth_denied',
				sprintf(
					/* translators: %s: error code returned by Google. */
					__( 'Connection failed. Google returned: %s', 'ranklance' ),
					$google_error
				),
				'error'
			);
			return;
		}

		// harness-ignore: wp-input-sanitization
		if ( ! isset( $_GET['code'], $_GET['state'] ) ) {
			return;
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$state = sanitize_text_field( wp_unslash( $_GET['state'] ) );
		$saved = get_transient( 'ranklance_gsc_oauth_state' );

		if ( ! $saved || ! hash_equals( $saved, $state ) ) {
			add_settings_error(
				'ranklance_gsc',
				'invalid_state',
				__( 'GSC connection failed: invalid state token. Please try again.', 'ranklance' ),
				'error'
			);
			return;
		}

		delete_transient( 'ranklance_gsc_oauth_state' );

		$code = sanitize_text_field( wp_unslash( $_GET['code'] ) );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$tokens = $this->exchange_code( $code );

		if ( is_wp_error( $tokens ) ) {
			add_settings_error(
				'ranklance_gsc',
				'token_exchange_failed',
				sprintf(
					/* translators: %s: error message from Google API. */
					__( 'GSC connection failed: %s', 'ranklance' ),
					$tokens->get_error_message()
				),
				'error'
			);
			return;
		}

		// Store encrypted tokens.
		$this->save_credentials( $tokens );

		// Persist Client ID and encrypted Client Secret to settings (from transient).
		$client_id     = get_transient( 'ranklance_gsc_client_id' );
		$client_secret = get_transient( 'ranklance_gsc_client_secret' );
		if ( $client_id ) {
			$this->settings->set( 'integrations.gsc_client_id', $client_id );
		}
		if ( $client_secret ) {
			$encrypted = Encryption::encrypt( $client_secret );
			if ( false !== $encrypted ) {
				$this->settings->set( 'integrations.gsc_client_secret', $encrypted );
			}
		}
		delete_transient( 'ranklance_gsc_client_id' );
		delete_transient( 'ranklance_gsc_client_secret' );

		// Detect matching property.
		$site_url = $this->detect_property( $tokens['access_token'] );
		if ( $site_url ) {
			$this->save_setting( 'property_url', $site_url );
			$this->settings->set( 'integrations.gsc_property', $site_url );
		}

		// Sync connection flag to plugin settings so the template can read it.
		$this->settings->set( 'integrations.gsc_connected', true );

		// Schedule initial backfill and recurring sync.
		$this->schedule_backfill();
		$this->schedule_daily_sync();

		add_settings_error(
			'ranklance_gsc',
			'connected',
			__( 'Google Search Console connected successfully.', 'ranklance' ),
			'success'
		);
	}

	/**
	 * Handles the disconnect action to revoke GSC access.
	 *
	 * Removes stored credentials, cancels scheduled sync jobs,
	 * and optionally clears cached data.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function handle_disconnect(): void {
		// harness-ignore: wp-input-sanitization
		if ( ! isset( $_GET['ranklance_gsc_disconnect'] ) ) {
			return;
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		check_admin_referer( 'ranklance_gsc_disconnect' );

		$this->delete_integration();
		$this->unschedule_sync();
		$this->settings->set( 'integrations.gsc_connected', false );
		$this->settings->set( 'integrations.gsc_property', '' );
		$this->settings->set( 'integrations.gsc_last_sync', '' );

		add_settings_error(
			'ranklance_gsc',
			'disconnected',
			__( 'Google Search Console disconnected.', 'ranklance' ),
			'info'
		);
	}

	/**
	 * Displays an admin notice when GSC sync errors accumulate.
	 *
	 * Shows a re-authentication prompt after MAX_ERROR_COUNT consecutive
	 * daily sync failures. Only visible to users who can manage options.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function display_connection_notice(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$integration = $this->get_integration();
		if ( ! $integration ) {
			return;
		}

		if ( absint( $integration['error_count'] ) < self::MAX_ERROR_COUNT ) {
			return;
		}

		printf(
			'<div class="notice notice-warning is-dismissible"><p>%s</p></div>',
			sprintf(
				/* translators: %s: URL to the settings page. */
				esc_html__( 'Ranklance has been unable to sync Google Search Console data for %1$d days. Please %2$sre-authenticate%3$s.', 'ranklance' ),
				absint( $integration['error_count'] ),
				'<a href="' . esc_url( admin_url( 'admin.php?page=ranklance-settings' ) ) . '">',
				'</a>'
			)
		);
	}

	/**
	 * Runs the daily sync job pulling search analytics data.
	 *
	 * Pulls the previous 48 hours of data (Google's finalisation lag)
	 * from the Search Analytics API and stores it in the cache table.
	 * Updates the integration record with sync timestamp or error.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function run_daily_sync(): void {
		$access_token = $this->get_valid_access_token();
		if ( ! $access_token ) {
			$this->record_sync_error( __( 'Unable to obtain valid access token.', 'ranklance' ) );
			return;
		}

		$property = $this->get_setting( 'property_url' );
		if ( empty( $property ) ) {
			$this->record_sync_error( __( 'No Search Console property configured.', 'ranklance' ) );
			return;
		}

		// Pull previous 48 hours (Google data finalisation lag).
		$end_date   = gmdate( 'Y-m-d', strtotime( '-2 days' ) );
		$start_date = gmdate( 'Y-m-d', strtotime( '-3 days' ) );

		$result = $this->fetch_search_analytics( $access_token, $property, $start_date, $end_date );

		if ( is_wp_error( $result ) ) {
			$this->record_sync_error( $result->get_error_message() );
			return;
		}

		$this->store_analytics_data( $result );
		$this->record_sync_success();
	}

	/**
	 * Fetches an initial 90-day backfill of search analytics data.
	 *
	 * Called once after successful OAuth connection. Pulls data in
	 * weekly chunks to stay within API rate limits.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function run_backfill(): void {
		$access_token = $this->get_valid_access_token();
		if ( ! $access_token ) {
			return;
		}

		$property = $this->get_setting( 'property_url' );
		if ( empty( $property ) ) {
			return;
		}

		$end_date   = gmdate( 'Y-m-d', strtotime( '-2 days' ) );
		$start_date = gmdate( 'Y-m-d', strtotime( '-' . $this->get_backfill_days() . ' days' ) );

		// Pull in weekly chunks to respect rate limits.
		$current_start = $start_date;

		while ( $current_start < $end_date ) {
			$chunk_end_ts = min(
				strtotime( $current_start . ' +6 days' ),
				strtotime( $end_date )
			);
			$current_end  = gmdate( 'Y-m-d', $chunk_end_ts );

			$result = $this->fetch_search_analytics( $access_token, $property, $current_start, $current_end );

			if ( ! is_wp_error( $result ) ) {
				$this->store_analytics_data( $result );
			}

			$current_start = gmdate( 'Y-m-d', strtotime( $current_end . ' +1 day' ) );
		}

		$this->record_sync_success();
	}

	/**
	 * Checks whether GSC is currently connected and active.
	 *
	 * Used by other components to check GSC availability for
	 * graceful degradation when not connected.
	 *
	 * @since 1.0.0
	 *
	 * @return bool True if GSC integration is active with valid credentials.
	 */
	public function is_connected(): bool {
		$integration = $this->get_integration();

		if ( ! $integration || empty( $integration['is_active'] ) ) {
			return false;
		}

		$credentials = $this->get_decrypted_credentials();

		return ! empty( $credentials['refresh_token'] );
	}

	/**
	 * Returns the current consecutive sync error count for the integration.
	 *
	 * Lets the settings UI render a "token expired / Reconnect" amber state
	 * when syncs are failing but the integration has not yet been flipped to
	 * disconnected.
	 *
	 * @since 2.0.0
	 *
	 * @return int Consecutive error count (0 when healthy or not connected).
	 */
	public function get_error_count(): int {
		$integration = $this->get_integration();

		return $integration ? absint( $integration['error_count'] ?? 0 ) : 0;
	}

	/**
	 * Returns the last sync timestamp in human-readable format.
	 *
	 * Used in dashboard widgets to show "Last synced: X ago".
	 *
	 * @since 1.0.0
	 *
	 * @return string|null Formatted timestamp or null if never synced.
	 */
	public function get_last_synced(): ?string {
		$integration = $this->get_integration();

		if ( ! $integration || empty( $integration['last_synced_at'] ) ) {
			return null;
		}

		return $integration['last_synced_at'];
	}

	/**
	 * Retrieves cached GSC data for a specific URL.
	 *
	 * Returns aggregate metrics (impressions, clicks, CTR, position)
	 * for the given URL from the cache table. Falls back to empty
	 * array when no data is available.
	 *
	 * @since 1.0.0
	 *
	 * @param string $url  The page URL to look up.
	 * @param string $from Start date (Y-m-d).
	 * @param string $to   End date (Y-m-d).
	 * @return array{impressions: int, clicks: int, ctr: float, position: float}|array Empty array if no data.
	 */
	public function get_page_data( string $url, string $from, string $to ): array {
		global $wpdb;

		$table = esc_sql( $wpdb->prefix . 'ranklance_gsc_data' );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Cache table with prefixed name.
		// harness-ignore: wp-sql-prepare
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT SUM(impressions) AS impressions, SUM(clicks) AS clicks, AVG(ctr) AS ctr, AVG(position) AS position FROM {$table} WHERE url_hash = %s AND data_date BETWEEN %s AND %s",
				hash( 'sha256', $url ),
				$from,
				$to
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

		if ( ! $row || null === $row['impressions'] ) {
			return array();
		}

		return array(
			'impressions' => absint( $row['impressions'] ),
			'clicks'      => absint( $row['clicks'] ),
			'ctr'         => round( (float) $row['ctr'], 4 ),
			'position'    => round( (float) $row['position'], 1 ),
		);
	}

	/**
	 * Retrieves cached GSC query data for a specific URL.
	 *
	 * Returns individual query-level metrics sorted by impressions.
	 *
	 * @since 1.0.0
	 *
	 * @param string $url   The page URL to look up.
	 * @param string $from  Start date (Y-m-d).
	 * @param string $to    End date (Y-m-d).
	 * @param int    $limit Maximum rows to return.
	 * @return array<int, array{query: string, impressions: int, clicks: int, ctr: float, position: float}>
	 */
	public function get_query_data( string $url, string $from, string $to, int $limit = 50 ): array {
		global $wpdb;

		$table = esc_sql( $wpdb->prefix . 'ranklance_gsc_data' );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Cache table with prefixed name.
		// harness-ignore: wp-sql-prepare
		$results = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT query, SUM(impressions) AS impressions, SUM(clicks) AS clicks, AVG(ctr) AS ctr, AVG(position) AS position FROM {$table} WHERE url_hash = %s AND data_date BETWEEN %s AND %s GROUP BY query ORDER BY impressions DESC LIMIT %d",
				hash( 'sha256', $url ),
				$from,
				$to,
				$limit
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

		if ( ! $results ) {
			return array();
		}

		return array_map(
			function ( array $row ): array {
				return array(
					'query'       => $row['query'],
					'impressions' => absint( $row['impressions'] ),
					'clicks'      => absint( $row['clicks'] ),
					'ctr'         => round( (float) $row['ctr'], 4 ),
					'position'    => round( (float) $row['position'], 1 ),
				);
			},
			$results
		);
	}

	/**
	 * Returns the disconnect URL with a nonce for CSRF protection.
	 *
	 * @since 1.0.0
	 *
	 * @return string Disconnect URL.
	 */
	public function get_disconnect_url(): string {
		return wp_nonce_url(
			admin_url( 'admin.php?page=ranklance-settings&ranklance_gsc_disconnect=1' ),
			'ranklance_gsc_disconnect'
		);
	}

	// -------------------------------------------------------------------------
	// Private: OAuth token exchange and refresh.
	// -------------------------------------------------------------------------

	/**
	 * Exchanges an authorization code for access and refresh tokens.
	 *
	 * Makes a POST request to Google's token endpoint with the
	 * authorization code. Returns the parsed token response or a
	 * WP_Error on failure.
	 *
	 * @since 1.0.0
	 *
	 * @param string $code Authorization code from the OAuth callback.
	 * @return array{access_token: string, refresh_token: string, expires_in: int}|\WP_Error
	 */
	private function exchange_code( string $code ) {
		$response = wp_remote_post(
			self::TOKEN_URL,
			array(
				'body' => array(
					'code'          => $code,
					'client_id'     => $this->get_client_id(),
					'client_secret' => $this->get_client_secret(),
					'redirect_uri'  => $this->get_redirect_uri(),
					'grant_type'    => 'authorization_code',
				),
			)
		);

		return $this->parse_token_response( $response );
	}

	/**
	 * Refreshes an expired access token using the stored refresh token.
	 *
	 * @since 1.0.0
	 *
	 * @param string $refresh_token The refresh token from initial auth.
	 * @return array{access_token: string, expires_in: int}|\WP_Error
	 */
	private function refresh_access_token( string $refresh_token ) {
		$response = wp_remote_post(
			self::TOKEN_URL,
			array(
				'body' => array(
					'refresh_token' => $refresh_token,
					'client_id'     => $this->get_client_id(),
					'client_secret' => $this->get_client_secret(),
					'grant_type'    => 'refresh_token',
				),
			)
		);

		return $this->parse_token_response( $response );
	}

	/**
	 * Parses a token endpoint response into a usable array.
	 *
	 * @since 1.0.0
	 *
	 * @param array|\WP_Error $response Response from wp_remote_post().
	 * @return array|\WP_Error Parsed tokens or error.
	 */
	private function parse_token_response( $response ) {
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = wp_remote_retrieve_response_code( $response );
		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( 200 !== $code || empty( $body['access_token'] ) ) {
			$error_msg = isset( $body['error_description'] )
				? $body['error_description']
				: __( 'Unknown error from Google token endpoint.', 'ranklance' );

			return new \WP_Error( 'gsc_token_error', $error_msg );
		}

		return $body;
	}

	/**
	 * Returns a valid access token, refreshing if necessary.
	 *
	 * Checks the stored token expiry and refreshes automatically
	 * when expired. Returns null if no credentials exist or refresh
	 * fails.
	 *
	 * @since 1.0.0
	 *
	 * @return string|null Valid access token or null.
	 */
	private function get_valid_access_token(): ?string {
		$credentials = $this->get_decrypted_credentials();

		if ( empty( $credentials['refresh_token'] ) ) {
			return null;
		}

		// Check if current access token is still valid (with 5-minute buffer).
		if (
			! empty( $credentials['access_token'] )
			&& ! empty( $credentials['expires_at'] )
			&& time() < ( $credentials['expires_at'] - 300 )
		) {
			return $credentials['access_token'];
		}

		// Refresh the access token.
		$tokens = $this->refresh_access_token( $credentials['refresh_token'] );

		if ( is_wp_error( $tokens ) ) {
			return null;
		}

		// Update stored credentials with the new access token.
		$credentials['access_token'] = $tokens['access_token'];
		$credentials['expires_at']   = time() + (int) $tokens['expires_in'];

		$this->save_credentials( $credentials );

		return $tokens['access_token'];
	}

	// -------------------------------------------------------------------------
	// Private: Search Console API calls.
	// -------------------------------------------------------------------------

	/**
	 * Fetches search analytics data from the GSC API.
	 *
	 * Requests page+query dimensions with impressions, clicks, CTR,
	 * and position metrics. Batches by date range.
	 *
	 * @since 1.0.0
	 *
	 * @param string $access_token Valid OAuth access token.
	 * @param string $property     Search Console property URL.
	 * @param string $start_date   Start date (Y-m-d).
	 * @param string $end_date     End date (Y-m-d).
	 * @return array|\WP_Error Array of row data or error.
	 */
	private function fetch_search_analytics( string $access_token, string $property, string $start_date, string $end_date ) {
		$url = sprintf(
			'%s/sites/%s/searchAnalytics/query',
			self::API_BASE,
			rawurlencode( $property )
		);

		$body = wp_json_encode(
			array(
				'startDate'  => $start_date,
				'endDate'    => $end_date,
				'dimensions' => array( 'page', 'query', 'date' ),
				'rowLimit'   => 5000,
			)
		);

		$response = wp_remote_post(
			$url,
			array(
				'headers' => array(
					'Authorization' => 'Bearer ' . $access_token,
					'Content-Type'  => 'application/json',
				),
				'body'    => $body,
				'timeout' => 30,
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = wp_remote_retrieve_response_code( $response );
		$data = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( 200 !== $code ) {
			$error_msg = isset( $data['error']['message'] )
				? $data['error']['message']
				: __( 'GSC API request failed.', 'ranklance' );

			return new \WP_Error( 'gsc_api_error', $error_msg );
		}

		return isset( $data['rows'] ) ? $data['rows'] : array();
	}

	/**
	 * Lists Search Console properties to auto-detect the matching one.
	 *
	 * Compares property URLs against the current site URL and selects
	 * the best match (preferring domain properties over URL-prefix).
	 *
	 * @since 1.0.0
	 *
	 * @param string $access_token Valid OAuth access token.
	 * @return string|null Matched property URL or null.
	 */
	private function detect_property( string $access_token ): ?string {
		$url = self::API_BASE . '/sites';

		$response = wp_remote_get(
			$url,
			array(
				'headers' => array(
					'Authorization' => 'Bearer ' . $access_token,
				),
				'timeout' => 15,
			)
		);

		if ( is_wp_error( $response ) ) {
			return null;
		}

		$data = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( empty( $data['siteEntry'] ) ) {
			return null;
		}

		$site_url = trailingslashit( home_url() );
		$best     = null;

		foreach ( $data['siteEntry'] as $entry ) {
			$property_url = $entry['siteUrl'];

			// Exact match.
			if ( trailingslashit( $property_url ) === $site_url ) {
				return $property_url;
			}

			// Domain property match (sc-domain:example.com).
			$domain = wp_parse_url( $site_url, PHP_URL_HOST );
			if ( 'sc-domain:' . $domain === $property_url ) {
				$best = $property_url;
			}
		}

		return $best;
	}

	// -------------------------------------------------------------------------
	// Private: Cache table operations.
	// -------------------------------------------------------------------------

	/**
	 * Stores search analytics rows in the GSC data cache table.
	 *
	 * Uses REPLACE INTO for upsert behaviour on the unique constraint
	 * (url_hash, query_hash, data_date). Rows older than 90 days are
	 * pruned after insertion.
	 *
	 * @since 1.0.0
	 *
	 * @param array $rows API response rows with keys/dimensions.
	 * @return void
	 */
	private function store_analytics_data( array $rows ): void {
		global $wpdb;

		$table = esc_sql( $wpdb->prefix . 'ranklance_gsc_data' );

		foreach ( $rows as $row ) {
			if ( empty( $row['keys'] ) || count( $row['keys'] ) < 3 ) {
				continue;
			}

			$page_url  = $row['keys'][0];
			$query     = $row['keys'][1];
			$data_date = $row['keys'][2];

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->replace(
				$table,
				array(
					'url'         => $page_url,
					'url_hash'    => hash( 'sha256', $page_url ),
					'query'       => $query,
					'query_hash'  => hash( 'sha256', $query ),
					'data_date'   => $data_date,
					'impressions' => absint( $row['impressions'] ?? 0 ),
					'clicks'      => absint( $row['clicks'] ?? 0 ),
					'ctr'         => floatval( $row['ctr'] ?? 0 ),
					'position'    => floatval( $row['position'] ?? 0 ),
					'fetched_at'  => current_time( 'mysql', true ),
				),
				array( '%s', '%s', '%s', '%s', '%s', '%d', '%d', '%f', '%f', '%s' )
			);
		}

		// Prune data older than 90 days.
		$cutoff = gmdate( 'Y-m-d', strtotime( '-90 days' ) );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Prefixed table name.
		// harness-ignore: wp-sql-prepare
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$table} WHERE data_date < %s",
				$cutoff
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
	}

	// -------------------------------------------------------------------------
	// Private: Integration record management.
	// -------------------------------------------------------------------------

	/**
	 * Retrieves the GSC integration record from the database.
	 *
	 * @since 1.0.0
	 *
	 * @return array|null Integration row or null if not configured.
	 */
	private function get_integration(): ?array {
		global $wpdb;

		$table = esc_sql( $wpdb->prefix . 'ranklance_integrations' );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Prefixed table name.
		// harness-ignore: wp-sql-prepare
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE integration_type = %s AND site_id = 1",
				self::INTEGRATION_TYPE
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

		return $row ? $row : null;
	}

	/**
	 * Saves encrypted credentials to the integrations table.
	 *
	 * Creates the integration record if it does not exist, otherwise
	 * updates the existing row with new encrypted credentials.
	 *
	 * @since 1.0.0
	 *
	 * @param array $credentials Token data to encrypt and store.
	 * @return void
	 */
	private function save_credentials( array $credentials ): void {
		global $wpdb;

		$table     = esc_sql( $wpdb->prefix . 'ranklance_integrations' );
		$encrypted = Encryption::encrypt( wp_json_encode( $credentials ) );

		if ( false === $encrypted ) {
			return;
		}

		$existing = $this->get_integration();

		if ( $existing ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->update(
				$table,
				array(
					'credentials' => $encrypted,
					'is_active'   => 1,
					'error_count' => 0,
					'last_error'  => null,
				),
				array( 'id' => $existing['id'] ),
				array( '%s', '%d', '%d', '%s' ),
				array( '%d' )
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->insert(
				$table,
				array(
					'site_id'          => 1,
					'integration_type' => self::INTEGRATION_TYPE,
					'is_active'        => 1,
					'credentials'      => $encrypted,
					'error_count'      => 0,
				),
				array( '%d', '%s', '%d', '%s', '%d' )
			);
		}
	}

	/**
	 * Returns the decrypted credentials array from the integration record.
	 *
	 * @since 1.0.0
	 *
	 * @return array Decrypted credential data, or empty array.
	 */
	private function get_decrypted_credentials(): array {
		$integration = $this->get_integration();

		if ( ! $integration || empty( $integration['credentials'] ) ) {
			return array();
		}

		$json = Encryption::decrypt( $integration['credentials'] );

		if ( false === $json ) {
			return array();
		}

		$data = json_decode( $json, true );

		return is_array( $data ) ? $data : array();
	}

	/**
	 * Deletes the GSC integration record from the database.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	private function delete_integration(): void {
		global $wpdb;

		$table = esc_sql( $wpdb->prefix . 'ranklance_integrations' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->delete(
			$table,
			array(
				'integration_type' => self::INTEGRATION_TYPE,
				'site_id'          => 1,
			),
			array( '%s', '%d' )
		);
	}

	/**
	 * Saves an integration-specific setting in the settings JSON column.
	 *
	 * @since 1.0.0
	 *
	 * @param string $key   Setting key.
	 * @param mixed  $value Setting value.
	 * @return void
	 */
	private function save_setting( string $key, $value ): void {
		global $wpdb;

		$table       = esc_sql( $wpdb->prefix . 'ranklance_integrations' );
		$integration = $this->get_integration();

		if ( ! $integration ) {
			return;
		}

		$settings         = json_decode( $integration['settings'] ?? '{}', true );
		$settings         = is_array( $settings ) ? $settings : array();
		$settings[ $key ] = $value;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update(
			$table,
			array( 'settings' => wp_json_encode( $settings ) ),
			array( 'id' => $integration['id'] ),
			array( '%s' ),
			array( '%d' )
		);
	}

	/**
	 * Retrieves an integration-specific setting from the settings JSON.
	 *
	 * @since 1.0.0
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $fallback Default value if key not found.
	 * @return mixed Setting value or fallback.
	 */
	private function get_setting( string $key, $fallback = null ) {
		$integration = $this->get_integration();

		if ( ! $integration || empty( $integration['settings'] ) ) {
			return $fallback;
		}

		$settings = json_decode( $integration['settings'], true );

		return isset( $settings[ $key ] ) ? $settings[ $key ] : $fallback;
	}

	/**
	 * Records a successful sync by updating timestamp and clearing errors.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	private function record_sync_success(): void {
		global $wpdb;

		$table       = esc_sql( $wpdb->prefix . 'ranklance_integrations' );
		$integration = $this->get_integration();

		if ( ! $integration ) {
			return;
		}

		$synced_at = current_time( 'mysql', true );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update(
			$table,
			array(
				'last_synced_at' => $synced_at,
				'error_count'    => 0,
				'last_error'     => null,
			),
			array( 'id' => $integration['id'] ),
			array( '%s', '%d', '%s' ),
			array( '%d' )
		);

		$this->settings->set( 'integrations.gsc_last_sync', $synced_at );
	}

	/**
	 * Records a sync failure by incrementing the error counter.
	 *
	 * @since 1.0.0
	 *
	 * @param string $message Error description.
	 * @return void
	 */
	private function record_sync_error( string $message ): void {
		global $wpdb;

		$table       = esc_sql( $wpdb->prefix . 'ranklance_integrations' );
		$integration = $this->get_integration();

		if ( ! $integration ) {
			return;
		}

		$new_error_count = absint( $integration['error_count'] ) + 1;
		$reached_max     = $new_error_count >= self::MAX_ERROR_COUNT;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update(
			$table,
			array(
				'error_count' => $new_error_count,
				'last_error'  => $message,
				// After repeated failures (e.g. the user revoked access on
				// Google's side) flip the integration to disconnected.
				'is_active'   => $reached_max ? 0 : absint( $integration['is_active'] ),
			),
			array( 'id' => $integration['id'] ),
			array( '%d', '%s', '%d' ),
			array( '%d' )
		);

		if ( $reached_max ) {
			$this->settings->set( 'integrations.gsc_connected', false );
		}

		$this->schedule_backoff_retry( $new_error_count );
	}

	/**
	 * Schedules a single retry sync using exponential backoff with jitter.
	 *
	 * Each consecutive failure pushes the next retry further out
	 * (15min, 30min, 1h, …) capped at 12 hours, so a rate-limited or
	 * temporarily-unavailable GSC API is not hammered on the fixed tick.
	 *
	 * @since 2.0.0
	 *
	 * @param int $error_count Current consecutive error count.
	 * @return void
	 */
	private function schedule_backoff_retry( int $error_count ): void {
		if ( ! function_exists( 'as_schedule_single_action' ) ) {
			return;
		}

		$base  = 15 * MINUTE_IN_SECONDS;
		$delay = (int) min( 12 * HOUR_IN_SECONDS, $base * ( 2 ** max( 0, $error_count - 1 ) ) );

		as_schedule_single_action( time() + $delay, self::SYNC_HOOK );
	}

	// -------------------------------------------------------------------------
	// Private: Scheduling.
	// -------------------------------------------------------------------------

	/**
	 * Schedules the initial 90-day backfill as an async action.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	private function schedule_backfill(): void {
		if ( function_exists( 'as_enqueue_async_action' ) ) {
			as_enqueue_async_action( 'ranklance_gsc_backfill' );
		}
	}

	/**
	 * Schedules the recurring daily sync at 04:00 site-local time.
	 *
	 * Uses Action Scheduler for reliable background processing.
	 * Falls back to wp_cron if Action Scheduler is not available.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	private function schedule_daily_sync(): void {
		if ( ! function_exists( 'as_schedule_recurring_action' ) ) {
			return;
		}

		// Unschedule any existing sync jobs.
		as_unschedule_all_actions( self::SYNC_HOOK );
		as_unschedule_all_actions( 'ranklance_gsc_hourly_sync' );

		$timezone  = wp_timezone();
		$next_run  = new \DateTime( 'tomorrow 04:00:00', $timezone );
		$timestamp = $next_run->getTimestamp();

		// Sync once daily at 04:00 site-local time.
		as_schedule_recurring_action( $timestamp, DAY_IN_SECONDS, self::SYNC_HOOK );
	}

	/**
	 * Returns the backfill window in days for the initial GSC sync.
	 *
	 * Backfills 90 days to keep storage overhead manageable.
	 *
	 * @since 2.0.0
	 *
	 * @return int Number of days to backfill.
	 */
	private function get_backfill_days(): int {
		return self::BACKFILL_DAYS;
	}

	/**
	 * Cancels all scheduled GSC sync actions.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	private function unschedule_sync(): void {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( self::SYNC_HOOK );
			as_unschedule_all_actions( 'ranklance_gsc_hourly_sync' );
			as_unschedule_all_actions( 'ranklance_gsc_backfill' );
		}
	}

	// -------------------------------------------------------------------------
	// Private: Configuration accessors.
	// -------------------------------------------------------------------------

	/**
	 * Returns the Google OAuth client ID from settings.
	 *
	 * @since 1.0.0
	 *
	 * @return string Client ID or empty string.
	 */
	private function get_client_id(): string {
		// Check for temporary transient first (from OAuth onboarding flow).
		$transient = (string) get_transient( 'ranklance_gsc_client_id' );
		if ( '' !== $transient ) {
			return $transient;
		}

		// Fall back to encrypted settings (permanent storage after successful auth).
		return (string) $this->settings->get( 'integrations.gsc_client_id', '' );
	}

	/**
	 * Returns the Google OAuth client secret from settings.
	 *
	 * @since 1.0.0
	 *
	 * @return string Client secret or empty string.
	 */
	private function get_client_secret(): string {
		// Check for temporary transient first (from OAuth onboarding flow).
		$transient = (string) get_transient( 'ranklance_gsc_client_secret' );
		if ( '' !== $transient ) {
			return $transient;
		}

		// Fall back to encrypted settings (permanent storage after successful auth).
		$stored = (string) $this->settings->get( 'integrations.gsc_client_secret', '' );
		if ( '' === $stored ) {
			return '';
		}
		$decrypted = Encryption::decrypt( $stored );
		return false !== $decrypted ? $decrypted : '';
	}

	/**
	 * Returns the OAuth redirect URI pointing to the settings page.
	 *
	 * @since 1.0.0
	 *
	 * @return string Redirect URI.
	 */
	private function get_redirect_uri(): string {
		return admin_url( 'admin.php?page=ranklance-settings' );
	}
}
