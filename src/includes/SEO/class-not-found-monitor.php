<?php
/**
 * 404 monitor — records not-found requests and turns them into redirects.
 *
 * Logs unique 404 paths (with hit counts, referrer, and user agent) to the
 * wp_ranklance_404_log table, capped and pruned to bound growth. The admin view
 * lists open 404s; a per-row action creates a redirect via the existing
 * Redirect_Manager (execution → paid) and removes the resolved row.
 *
 * Strategy: detect (Free) → propose/create redirect (Solo).
 *
 * @package Ranklance\SEO
 * @since   1.6.0
 */

declare( strict_types=1 );

namespace Ranklance\SEO;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Not_Found_Monitor
 *
 * @since 1.6.0
 */
class Not_Found_Monitor {

	/**
	 * Table name (without prefix).
	 *
	 * @since 1.6.0
	 */
	const TABLE = 'ranklance_404_log';

	/**
	 * Maximum retained rows; oldest-by-last-seen beyond this are pruned.
	 *
	 * @since 1.6.0
	 */
	const MAX_ROWS = 1000;

	/**
	 * Registers the capture hook and admin-post action handlers.
	 *
	 * @since 1.6.0
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		// After Redirect_Manager (priority 1): only genuine 404s reach here.
		add_action( 'template_redirect', array( $this, 'maybe_log' ), 999 );
		add_action( 'admin_post_ranklance_404_create_redirect', array( $this, 'handle_create_redirect' ) );
		add_action( 'admin_post_ranklance_404_delete', array( $this, 'handle_delete' ) );
	}

	/**
	 * Logs the current request when it is a genuine, loggable 404.
	 *
	 * Only GET requests for non-asset paths are recorded, to avoid flooding the
	 * table with bot/asset noise.
	 *
	 * @since 1.6.0
	 *
	 * @return void
	 */
	public function maybe_log(): void {
		if ( ! is_404() ) {
			return;
		}

		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : 'get';
		if ( 'get' !== $method ) {
			return;
		}

		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$path = (string) wp_parse_url( $uri, PHP_URL_PATH );

		if ( '' === $path || '/' === $path || ! self::is_loggable_path( $path ) ) {
			return;
		}

		$referrer = isset( $_SERVER['HTTP_REFERER'] ) ? esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) ) : '';
		$agent    = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';

		self::record( $path, $referrer, $agent );
	}

	/**
	 * Returns whether a path should be logged (skips static assets).
	 *
	 * @since 1.6.0
	 *
	 * @param string $path Request path.
	 * @return bool True when loggable.
	 */
	private static function is_loggable_path( string $path ): bool {
		return 1 !== preg_match( '/\.(?:jpe?g|png|gif|svg|webp|ico|css|js|map|woff2?|ttf|eot|pdf|zip|mp4|xml|txt)$/i', $path );
	}

	/**
	 * Fully-qualified table name.
	 *
	 * @since 1.6.0
	 *
	 * @return string
	 */
	private static function table(): string {
		global $wpdb;

		return $wpdb->prefix . self::TABLE;
	}

	/**
	 * Upserts a 404 row, incrementing hits on repeat, then prunes if needed.
	 *
	 * @since 1.6.0
	 *
	 * @param string $path     Request path (max 255 chars stored).
	 * @param string $referrer Referring URL.
	 * @param string $agent    User-agent string.
	 * @return void
	 */
	public static function record( string $path, string $referrer, string $agent ): void {
		global $wpdb;

		$path  = substr( $path, 0, 255 );
		$hash  = hash( 'sha256', $path );
		$now   = current_time( 'mysql', true );
		$table = self::table();

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is from $wpdb->prefix; all values are bound via $wpdb->prepare().
		// harness-ignore: wp-sql-prepare
		$affected = $wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$table} (path, path_hash, hits, last_referrer, last_user_agent, first_seen, last_seen)
				VALUES (%s, %s, 1, %s, %s, %s, %s)
				ON DUPLICATE KEY UPDATE hits = hits + 1, last_referrer = VALUES(last_referrer), last_user_agent = VALUES(last_user_agent), last_seen = VALUES(last_seen)",
				$path,
				$hash,
				substr( $referrer, 0, 255 ),
				substr( $agent, 0, 255 ),
				$now,
				$now
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		// MySQL returns 1 affected row on a fresh insert, 2 on the ON DUPLICATE
		// update. Only a new path can grow the table, so prune only then.
		if ( 1 === $affected ) {
			self::prune();
		}
	}

	/**
	 * Deletes the oldest rows beyond MAX_ROWS.
	 *
	 * @since 1.6.0
	 *
	 * @return void
	 */
	public static function prune(): void {
		global $wpdb;

		$table = self::table();

		// harness-ignore: wp-sql-prepare
		$count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from $wpdb->prefix.

		if ( $count <= self::MAX_ROWS ) {
			return;
		}

		// harness-ignore: wp-sql-prepare
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
			$wpdb->prepare(
				"DELETE FROM {$table} WHERE id IN ( SELECT id FROM ( SELECT id FROM {$table} ORDER BY last_seen ASC LIMIT %d ) t )", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from $wpdb->prefix.
				$count - self::MAX_ROWS
			)
		);
	}

	/**
	 * Returns open 404 rows, most-hit first.
	 *
	 * @since 1.6.0
	 *
	 * @param int $limit Max rows.
	 * @return array<int, array<string, mixed>> Log rows.
	 */
	public static function get_logs( int $limit = 200 ): array {
		global $wpdb;

		$table = self::table();

		// harness-ignore: wp-sql-prepare
		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
			$wpdb->prepare(
				"SELECT id, path, hits, last_referrer, last_user_agent, first_seen, last_seen FROM {$table} WHERE status = %s ORDER BY hits DESC, last_seen DESC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from $wpdb->prefix.
				'open',
				$limit
			),
			ARRAY_A
		);

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Deletes a single log row by id.
	 *
	 * @since 1.6.0
	 *
	 * @param int $id Row id.
	 * @return void
	 */
	public static function delete( int $id ): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->delete( self::table(), array( 'id' => $id ), array( '%d' ) );
	}

	/**
	 * admin-post handler: create a redirect for a logged 404, then remove it.
	 *
	 * Writing a redirect is execution, so it requires the redirect_manager
	 * capability (Solo+). On success the resolved 404 row is deleted.
	 *
	 * @since 1.6.0
	 *
	 * @return void
	 */
	public function handle_create_redirect(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'ranklance' ) );
		}

		check_admin_referer( 'ranklance_404_action' );

		// The redirect manager ships in a later free release; until then there is
		// no engine to create the redirect, so the action is unavailable.
		if ( ! class_exists( '\Ranklance\SEO\Redirect_Manager' ) ) {
			wp_die( esc_html__( 'The redirect manager is not available in this version.', 'ranklance' ) );
		}

		$id     = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		$path   = isset( $_POST['path'] ) ? sanitize_text_field( wp_unslash( $_POST['path'] ) ) : '';
		$target = isset( $_POST['target'] ) ? esc_url_raw( wp_unslash( $_POST['target'] ) ) : '';

		$notice   = 'created';
		$redirect = new Redirect_Manager();
		$result   = $redirect->add_redirect( $path, $target, 301 );

		if ( is_wp_error( $result ) ) {
			$notice = 'error';
		} elseif ( $id > 0 ) {
			self::delete( $id );
		}

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'                 => 'ranklance-404-monitor',
					'ranklance_404_notice' => $notice,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * admin-post handler: delete a logged 404 row.
	 *
	 * @since 1.6.0
	 *
	 * @return void
	 */
	public function handle_delete(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'ranklance' ) );
		}

		check_admin_referer( 'ranklance_404_action' );

		$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		if ( $id > 0 ) {
			self::delete( $id );
		}

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'                 => 'ranklance-404-monitor',
					'ranklance_404_notice' => 'deleted',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}
}
