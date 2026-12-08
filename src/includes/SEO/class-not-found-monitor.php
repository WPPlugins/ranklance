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
	 * Version of the noise rules below. Bump it when they change so rows that
	 * were logged under older rules are purged once (see purge_noise()).
	 *
	 * @since 2.1.1
	 */
	const NOISE_RULES_VERSION = 1;

	/**
	 * Option holding the site owner's ignore patterns (one wildcard path each).
	 *
	 * @since 2.2.0
	 */
	const IGNORE_PATTERNS_OPTION = 'ranklance_404_ignore_patterns';

	/**
	 * List views: real 404s (default), every open 404, and ignored ones.
	 *
	 * @since 2.2.0
	 * @var string[]
	 */
	const VIEWS = array( 'real', 'all', 'ignored' );

	/**
	 * Columns the list can be sorted by.
	 *
	 * @since 2.2.0
	 * @var string[]
	 */
	const SORTABLE = array( 'path', 'hits', 'last_seen' );

	/**
	 * User-agent fragments of crawlers, scanners, HTTP libraries and link
	 * previewers. A hit with an empty user agent also counts as a bot.
	 *
	 * @since 2.2.0
	 */
	const BOT_AGENT_PATTERN = '/bot|crawl|spider|slurp|scan|curl|wget|python|httpclient|http-client|go-http|java\/|okhttp|libwww|headless|axios|node-fetch|guzzle|php\/|ruby|perl|feed|monitor|uptime|preview|facebookexternalhit|embedly|semrush|ahrefs|mj12|bytespider|petal|yandex|baidu|sogou|exabot|ia_archiver|lighthouse|pingdom/i';

	/**
	 * Extensions that are never a WordPress page: static assets, plus files
	 * that vulnerability scanners probe for (secrets, config, backups, dumps,
	 * and scripts from other platforms). Matched at the end of the path.
	 *
	 * @since 2.1.1
	 * @var string[]
	 */
	const IGNORED_EXTENSIONS = array(
		// Static assets.
		'jpe?g',
		'png',
		'gif',
		'svg',
		'webp',
		'avif',
		'ico',
		'css',
		'js',
		'map',
		'woff2?',
		'ttf',
		'eot',
		'pdf',
		'zip',
		'mp4',
		'xml',
		'txt',
		// Secrets, config, lock and dependency files.
		'json',
		'env',
		'ya?ml',
		'toml',
		'ini',
		'conf',
		'cfg',
		'properties',
		'key',
		'pem',
		'pwd',
		'lock',
		'sum',
		// Backups and dumps.
		'sql',
		'bak',
		'old',
		'orig',
		'original',
		'save',
		'sw[op]',
		'log',
		'tar',
		'gz',
		'rar',
		'7z',
		// Scripts and pages from other platforms.
		'php\d?',
		'aspx?',
		'axd',
		'jspa?',
		'do',
		'action',
		'cgi',
		'pl',
		'py',
		'rb',
		'sh',
		'esp',
		'application',
	);

	/**
	 * First path segments that only scanners request on a WordPress site:
	 * framework debug routes, VPN/mail/admin panels of other products, and
	 * directory-listing probes. Compared case-insensitively.
	 *
	 * @since 2.1.1
	 * @var string[]
	 */
	const IGNORED_FIRST_SEGMENTS = array(
		// WordPress internals: a real missing upload is an asset and skipped above.
		'wp-admin',
		'wp-content',
		'wp-includes',
		'wordpress',
		// Other frameworks and dev tooling.
		'_ignition',
		'_profiler',
		'_fragment',
		'_environment',
		'_layouts',
		'_vti_pvt',
		'@fs',
		'@vite',
		'actuator',
		'telescope',
		'livewire',
		'debug',
		'node_modules',
		'vendor',
		'app_dev.php',
		'server-status',
		'v2',
		'trace.axd',
		// Other products' login, VPN and mail panels.
		'cgi-bin',
		'cgi-mod',
		'dana-na',
		'owa',
		'ecp',
		'rdweb',
		'remote',
		'global-protect',
		'sonicui',
		'mifs',
		'fpui',
		'jira',
		'logon',
		'iam',
		'orion',
		'rashtml5gateway',
		'cache',
		'alfa_data',
		'appliance',
		'portal',
		'console',
		'panel',
		'admin',
		'auth',
		'login',
		'credentials',
		'configurations',
		'env',
		'server',
		'health',
		'version',
		// WordPress serves its API at /wp-json, so /api/... is always another product.
		'api',
		// Directory-listing probes.
		'assets',
		'images',
		'js',
		'lib',
		'files',
		'modules',
		'include',
		'includes',
		'plugins',
		'system',
		'template',
		'upload',
		'uploads',
		'web',
		'www',
		'php',
		'public',
		'site',
		'sites',
		'components',
		'local',
		'index',
		'id',
	);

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
		add_action( 'admin_post_ranklance_404_bulk', array( $this, 'handle_bulk' ) );
		add_action( 'admin_post_ranklance_404_save_patterns', array( $this, 'handle_save_patterns' ) );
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
	 * Returns whether a 404 path is worth showing to the site owner.
	 *
	 * Most 404s on a public site are automated scans for secrets, backups and
	 * other platforms' admin panels (/credentials.json, /.env, /wp-config.bak,
	 * /owa/auth/logon.aspx). None of them can be fixed with a redirect, and
	 * they bury real broken links, so they are not logged. Skipped: static
	 * assets and probe extensions (IGNORED_EXTENSIONS), dot-segments such as
	 * /.git or /.well-known, editor backups ending in "~", known probe roots
	 * (IGNORED_FIRST_SEGMENTS), and phpinfo / wp-config / passwd lookups.
	 *
	 * @since 1.6.0
	 * @since 2.1.1 Also skips vulnerability-scanner probes.
	 *
	 * @param string $path Request path.
	 * @return bool True when loggable.
	 */
	public static function is_loggable_path( string $path ): bool {
		$lower      = strtolower( rawurldecode( $path ) );
		$extensions = implode( '|', self::IGNORED_EXTENSIONS );
		$segments   = array_values( array_filter( explode( '/', $lower ), 'strlen' ) );

		$noise = 1 === preg_match( '/\.(?:' . $extensions . ')\/?$/', $lower )
			|| str_ends_with( $lower, '~' )
			|| 1 === preg_match( '#(?:^|/)\.|\.git(?:/|$)#', $lower )
			|| 1 === preg_match( '/phpinfo|wp-config|etc\/passwd|proc\/self|dockerfile|___proxy_subdomain|_environment|sslvpn|admin_login|[*]/', $lower )
			|| ( isset( $segments[0] ) && in_array( $segments[0], self::IGNORED_FIRST_SEGMENTS, true ) )
			|| self::matches_ignore_pattern( $lower, self::get_ignore_patterns() );

		/**
		 * Filters whether a 404 path is logged by the 404 Monitor.
		 *
		 * @since 2.1.1
		 *
		 * @param bool   $loggable True when the path is kept, false for scanner noise.
		 * @param string $path     Request path.
		 */
		return (bool) apply_filters( 'ranklance_404_is_loggable', ! $noise, $path );
	}

	/**
	 * Removes logged rows the current noise rules would no longer record.
	 *
	 * Runs once per NOISE_RULES_VERSION (the table holds at most MAX_ROWS
	 * rows), so 404s captured before a rule existed disappear from the list
	 * without waiting to be pruned.
	 *
	 * @since 2.1.1
	 *
	 * @return int Number of rows removed.
	 */
	public static function purge_noise(): int {
		self::maybe_classify_existing();

		if ( (int) get_option( 'ranklance_404_noise_rules', 0 ) >= self::NOISE_RULES_VERSION ) {
			return 0;
		}

		$removed = self::delete_unloggable();
		update_option( 'ranklance_404_noise_rules', self::NOISE_RULES_VERSION, false );

		return $removed;
	}

	/**
	 * Deletes every logged row whose path is_loggable_path() now rejects.
	 *
	 * Used after the noise rules change and after the owner saves new ignore
	 * patterns. The table holds at most MAX_ROWS rows, so a full scan is cheap.
	 *
	 * @since 2.2.0
	 *
	 * @return int Number of rows removed.
	 */
	public static function delete_unloggable(): int {
		global $wpdb;

		$table = self::table();
		// harness-ignore: wp-sql-prepare
		$rows  = $wpdb->get_results( "SELECT id, path FROM {$table}", ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from $wpdb->prefix.
		$noise = array();

		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			if ( ! self::is_loggable_path( (string) $row['path'] ) ) {
				$noise[] = (int) $row['id'];
			}
		}

		self::delete_many( $noise );

		return count( $noise );
	}

	/**
	 * Fills in is_bot / internal_ref for rows logged before those columns existed.
	 *
	 * New columns default to "bot, external", so without this every older row
	 * would vanish from the Real 404s view. Classifies from the stored last
	 * user agent and referrer; runs once.
	 *
	 * @since 2.2.0
	 *
	 * @return void
	 */
	public static function maybe_classify_existing(): void {
		global $wpdb;

		if ( get_option( 'ranklance_404_classified' ) ) {
			return;
		}

		$table = self::table();
		// harness-ignore: wp-sql-prepare
		$rows = $wpdb->get_results( "SELECT id, last_referrer, last_user_agent FROM {$table}", ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from $wpdb->prefix.

		$human    = array();
		$internal = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			if ( ! self::is_bot_agent( (string) $row['last_user_agent'] ) ) {
				$human[] = (int) $row['id'];
			}
			if ( self::is_internal_referrer( (string) $row['last_referrer'] ) ) {
				$internal[] = (int) $row['id'];
			}
		}

		foreach ( array( 'is_bot = 0' => $human, 'internal_ref = 1' => $internal ) as $set => $ids ) {
			foreach ( array_chunk( $ids, 200 ) as $chunk ) {
				$placeholders = implode( ',', array_fill( 0, count( $chunk ), '%d' ) );
				// harness-ignore: wp-sql-prepare
				$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET {$set} WHERE id IN ({$placeholders})", $chunk ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Table name from $wpdb->prefix; SET clause is a fixed literal; ids are %d placeholders.
			}
		}

		update_option( 'ranklance_404_classified', 1, false );
	}

	/**
	 * Whether a user agent belongs to a crawler, scanner or script.
	 *
	 * @since 2.2.0
	 *
	 * @param string $agent User-agent string; empty counts as a bot.
	 * @return bool
	 */
	public static function is_bot_agent( string $agent ): bool {
		return '' === trim( $agent ) || 1 === preg_match( self::BOT_AGENT_PATTERN, $agent );
	}

	/**
	 * Whether a referrer is a page on this site, i.e. the 404 is a broken internal link.
	 *
	 * @since 2.2.0
	 *
	 * @param string $referrer Referring URL.
	 * @return bool
	 */
	public static function is_internal_referrer( string $referrer ): bool {
		$host = wp_parse_url( $referrer, PHP_URL_HOST );

		return is_string( $host ) && '' !== $host
			&& 0 === strcasecmp( $host, (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
	}

	/**
	 * Returns the saved ignore patterns.
	 *
	 * @since 2.2.0
	 *
	 * @return string[] Lower-case path patterns; `*` matches any characters.
	 */
	public static function get_ignore_patterns(): array {
		$patterns = get_option( self::IGNORE_PATTERNS_OPTION, array() );

		return is_array( $patterns ) ? array_values( array_filter( $patterns, 'is_string' ) ) : array();
	}

	/**
	 * Turns the textarea input into clean patterns: one per line, lower-case,
	 * each starting with "/", blanks and duplicates dropped.
	 *
	 * @since 2.2.0
	 *
	 * @param string $raw Textarea value.
	 * @return string[]
	 */
	public static function parse_ignore_patterns( string $raw ): array {
		$patterns = array();
		foreach ( preg_split( '/\R/', $raw ) as $line ) {
			$line = strtolower( trim( sanitize_text_field( $line ) ) );
			if ( '' === $line || '*' === trim( $line, '/' ) ) {
				continue; // A bare "*" would silence the whole monitor.
			}
			$patterns[] = '/' . ltrim( $line, '/' );
		}

		return array_values( array_unique( $patterns ) );
	}

	/**
	 * Whether a path matches any ignore pattern. Patterns match the whole
	 * path; `*` stands for any run of characters, and a trailing slash on
	 * the path is ignored.
	 *
	 * @since 2.2.0
	 *
	 * @param string   $path     Lower-case request path.
	 * @param string[] $patterns Patterns from get_ignore_patterns().
	 * @return bool
	 */
	public static function matches_ignore_pattern( string $path, array $patterns ): bool {
		$path = '/' . trim( $path, '/' );
		foreach ( $patterns as $pattern ) {
			$regex = '#^' . str_replace( '\*', '.*', preg_quote( '/' . trim( $pattern, '/' ), '#' ) ) . '$#';
			if ( 1 === preg_match( $regex, $path ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * SQL condition selecting the rows of a list view.
	 *
	 * @since 2.2.0
	 *
	 * @param string $view One of VIEWS.
	 * @return string Fixed SQL fragment (no user input).
	 */
	private static function view_where( string $view ): string {
		switch ( $view ) {
			case 'ignored':
				return "status = 'ignored'";
			case 'all':
				return "status = 'open'";
			default:
				return "status = 'open' AND ( is_bot = 0 OR internal_ref = 1 )";
		}
	}

	/**
	 * Returns the number of 404 URLs and their combined hits in a view.
	 *
	 * The list shows at most 200 rows, so the page summary needs the real totals.
	 *
	 * @since 2.1.1
	 * @since 2.2.0 Added $view.
	 *
	 * @param string $view One of VIEWS.
	 * @return array{urls: int, hits: int}
	 */
	public static function get_totals( string $view = 'real' ): array {
		global $wpdb;

		$table = self::table();
		$where = self::view_where( $view );
		// harness-ignore: wp-sql-prepare
		$row = $wpdb->get_row( "SELECT COUNT(*) AS urls, COALESCE(SUM(hits), 0) AS hits FROM {$table} WHERE {$where}", ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from $wpdb->prefix; WHERE is a fixed fragment from view_where().

		return array(
			'urls' => (int) ( $row['urls'] ?? 0 ),
			'hits' => (int) ( $row['hits'] ?? 0 ),
		);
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

		// One human hit makes a path "real" for good (LEAST), as does one hit
		// from a link on this site (GREATEST); later bot hits don't undo either.
		// harness-ignore: wp-sql-prepare
		$affected = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
			$wpdb->prepare(
				"INSERT INTO {$table} (path, path_hash, hits, last_referrer, last_user_agent, is_bot, internal_ref, first_seen, last_seen)
				VALUES (%s, %s, 1, %s, %s, %d, %d, %s, %s)
				ON DUPLICATE KEY UPDATE hits = hits + 1, last_referrer = VALUES(last_referrer), last_user_agent = VALUES(last_user_agent), is_bot = LEAST(is_bot, VALUES(is_bot)), internal_ref = GREATEST(internal_ref, VALUES(internal_ref)), last_seen = VALUES(last_seen)", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from $wpdb->prefix.
				$path,
				$hash,
				substr( $referrer, 0, 255 ),
				substr( $agent, 0, 255 ),
				self::is_bot_agent( $agent ) ? 1 : 0,
				self::is_internal_referrer( $referrer ) ? 1 : 0,
				$now,
				$now
			)
		);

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
	 * Returns the 404 rows of a list view, sorted.
	 *
	 * @since 1.6.0
	 * @since 2.2.0 Added $view, $orderby and $order.
	 *
	 * @param int    $limit   Max rows.
	 * @param string $view    One of VIEWS; unknown values fall back to 'real'.
	 * @param string $orderby One of SORTABLE; unknown values fall back to 'hits'.
	 * @param string $order   'asc' or 'desc'.
	 * @return array<int, array<string, mixed>> Log rows.
	 */
	public static function get_logs( int $limit = 200, string $view = 'real', string $orderby = 'hits', string $order = 'desc' ): array {
		global $wpdb;

		$table   = self::table();
		$where   = self::view_where( $view );
		$orderby = in_array( $orderby, self::SORTABLE, true ) ? $orderby : 'hits';
		$order   = 'asc' === strtolower( $order ) ? 'ASC' : 'DESC';

		// harness-ignore: wp-sql-prepare
		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
			$wpdb->prepare(
				"SELECT id, path, hits, last_referrer, last_user_agent, is_bot, internal_ref, first_seen, last_seen FROM {$table} WHERE {$where} ORDER BY {$orderby} {$order}, id DESC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from $wpdb->prefix; WHERE/ORDER BY are whitelisted above.
				$limit
			),
			ARRAY_A
		);

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Deletes log rows by id.
	 *
	 * @since 2.2.0
	 *
	 * @param int[] $ids Row ids.
	 * @return void
	 */
	public static function delete_many( array $ids ): void {
		global $wpdb;

		$table = self::table();
		foreach ( array_chunk( array_map( 'absint', $ids ), 200 ) as $chunk ) {
			$placeholders = implode( ',', array_fill( 0, count( $chunk ), '%d' ) );
			// harness-ignore: wp-sql-prepare
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE id IN ({$placeholders})", $chunk ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Table name from $wpdb->prefix; ids are %d placeholders built above.
		}
	}

	/**
	 * Sets the status of log rows. An ignored row stays ignored on later hits
	 * (record() never touches status), so it no longer clutters the list.
	 *
	 * @since 2.2.0
	 *
	 * @param int[]  $ids    Row ids.
	 * @param string $status 'open' or 'ignored'.
	 * @return void
	 */
	public static function set_status( array $ids, string $status ): void {
		global $wpdb;

		$table  = self::table();
		$status = 'ignored' === $status ? 'ignored' : 'open';
		foreach ( array_chunk( array_map( 'absint', $ids ), 200 ) as $chunk ) {
			$placeholders = implode( ',', array_fill( 0, count( $chunk ), '%d' ) );
			// harness-ignore: wp-sql-prepare
			$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET status = %s WHERE id IN ({$placeholders})", array_merge( array( $status ), $chunk ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Table name from $wpdb->prefix; values are placeholders built above.
		}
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
					'page'                => 'ranklance-404-monitor',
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
					'page'                => 'ranklance-404-monitor',
					'ranklance_404_notice' => 'deleted',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * admin-post handler: delete, ignore or restore the checked rows.
	 *
	 * @since 2.2.0
	 *
	 * @return void
	 */
	public function handle_bulk(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'ranklance' ) );
		}

		check_admin_referer( 'ranklance_404_bulk' );

		$ids    = isset( $_POST['ids'] ) ? array_filter( array_map( 'absint', (array) wp_unslash( $_POST['ids'] ) ) ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- absint applied to each id.
		$action = isset( $_POST['bulk_action'] ) ? sanitize_key( wp_unslash( $_POST['bulk_action'] ) ) : '';
		$view   = isset( $_POST['view'] ) ? sanitize_key( wp_unslash( $_POST['view'] ) ) : 'real';
		$notice = 'none_selected';

		if ( ! empty( $ids ) ) {
			$notice = 'bulk_done';
			switch ( $action ) {
				case 'delete':
					self::delete_many( $ids );
					break;
				case 'ignore':
					self::set_status( $ids, 'ignored' );
					break;
				case 'restore':
					self::set_status( $ids, 'open' );
					break;
				default:
					$notice = 'none_selected';
			}
		}

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'                 => 'ranklance-404-monitor',
					'view'                 => in_array( $view, self::VIEWS, true ) ? $view : 'real',
					'ranklance_404_notice' => $notice,
					'count'                => count( $ids ),
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * admin-post handler: save ignore patterns and drop rows they now match.
	 *
	 * @since 2.2.0
	 *
	 * @return void
	 */
	public function handle_save_patterns(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'ranklance' ) );
		}

		check_admin_referer( 'ranklance_404_patterns' );

		$raw = isset( $_POST['patterns'] ) ? sanitize_textarea_field( wp_unslash( $_POST['patterns'] ) ) : '';
		update_option( self::IGNORE_PATTERNS_OPTION, self::parse_ignore_patterns( $raw ), false );
		$removed = self::delete_unloggable();

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'                 => 'ranklance-404-monitor',
					'ranklance_404_notice' => 'patterns_saved',
					'count'                => $removed,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}
}
