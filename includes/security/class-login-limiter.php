<?php
/**
 * Login Attempt Limiter (S1).
 *
 * Counts failed logins per IP + username and per IP alone, in a small custom
 * table, and refuses further attempts while a lock is active. Hooks into
 * authentication itself rather than any URL, so it covers wp-login.php, the
 * Hide Login slug, WooCommerce My Account, XML-RPC and application passwords
 * alike.
 *
 * Cost: nothing on ordinary page views. A login POST runs one indexed SELECT;
 * a failed one adds one INSERT ... ON DUPLICATE KEY UPDATE (plus one UPDATE on
 * the attempt that trips a lock). A locked attempt is refused before WordPress
 * hashes the password, so an attack costs the site less CPU, not more.
 *
 * Fails open: if the table is missing or a query errors, the attempt is let
 * through to normal authentication and the error is logged once.
 *
 * @package WP_Admin_Speedboost
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once WPASB_DIR . 'includes/security/class-security.php';
WPASB_Security::load_ip();

class WPASB_Login_Limiter {

	const LOCK_CODE = 'wpasb_locked';

	/** Hard cap on rows; the oldest are removed first. */
	const ROW_CAP = 50000;

	/** Opportunistic prune: about one in this many failed attempts. */
	const PRUNE_ODDS = 50;

	/** Rows removed per opportunistic prune. */
	const PRUNE_BATCH = 500;

	/** 1-in-N odds of an opportunistic prune; 0 disables it (tests). */
	public static $prune_odds = self::PRUNE_ODDS;

	/** Test clock. Null means time(). */
	public static $clock = null;

	/** @var array */
	private $settings;

	/** @var string|null Visitor IP, '' when unknown. */
	private $ip;

	/** @var bool Set after a database error: stand aside for the rest of the request. */
	private $disabled = false;

	/** @var array<string, array{user:?array, ip:?array}> SELECT results by username key. */
	private $rows = [];

	/** @var array<string, bool> Usernames already counted in this request. */
	private $counted = [];

	/** @var string Username key of the last checked attempt. */
	private $last_key = '';

	private static $logged = false;

	/**
	 * @param array|null  $settings Security settings; defaults to the saved ones.
	 * @param string|null $ip       Visitor IP; defaults to the resolved one.
	 */
	public function __construct( $settings = null, $ip = null ) {
		$this->settings = null === $settings ? WPASB_Security::settings() : WPASB_Security::clean( $settings );
		$this->ip       = null === $ip ? null : WPASB_Security_IP::normalize( $ip );
	}

	/**
	 * Module boot.
	 */
	public static function boot() {
		$conflict = WPASB_Security::conflict();

		if ( '' !== $conflict ) {
			if ( is_admin() ) {
				add_action( 'admin_notices', [ __CLASS__, 'conflict_notice' ] );
			}
			return;
		}

		$self = new self();

		add_filter( 'authenticate', [ $self, 'gate' ], 1, 3 );
		add_filter( 'determine_current_user', [ $self, 'gate_app_password' ], 19 );
		add_action( 'wp_login_failed', [ $self, 'on_login_failed' ], 10, 2 );
		add_action( 'application_password_failed_authentication', [ $self, 'on_app_password_failed' ] );
		add_action( 'wp_login', [ $self, 'on_login' ], 10, 1 );
		add_action( WPASB_Security::CRON, [ __CLASS__, 'cron_prune' ] );
	}

	public static function conflict_notice() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		printf(
			'<div class="notice notice-warning"><p>%s</p></div>',
			sprintf(
				/* translators: %s: name of another security plugin */
				esc_html__( 'Admin Speedboost & Security: the Login Attempt Limiter is not running because %s is active and already limits logins. Use one or the other.', 'wp-admin-speedboost' ),
				'<strong>' . esc_html( WPASB_Security::conflict() ) . '</strong>'
			)
		);
	}

	// ------------------------------------------------------------------
	// Policy
	// ------------------------------------------------------------------

	public static function now() {
		return null === self::$clock ? time() : (int) self::$clock;
	}

	/**
	 * @return array{user_limit:int, ip_limit:int, window:int, lock:int, long_lock:int, long_after:int, long_window:int}
	 */
	public static function policy() {
		$defaults = [
			'user_limit'  => 5,      // Fails per IP + username ...
			'ip_limit'    => 20,     // ... or per IP across all usernames ...
			'window'      => 900,    // ... within 15 minutes ...
			'lock'        => 900,    // ... lock for 15 minutes.
			'long_after'  => 4,      // The 4th lockout ...
			'long_window' => 86400,  // ... within 24 hours ...
			'long_lock'   => 86400,  // ... locks for 24 hours.
		];

		$policy = function_exists( 'apply_filters' ) ? apply_filters( 'wpasb_login_limiter_policy', $defaults ) : $defaults;
		$policy = is_array( $policy ) ? array_merge( $defaults, $policy ) : $defaults;

		foreach ( $policy as $key => $value ) {
			$policy[ $key ] = max( 1, (int) $value );
		}

		// A lock shorter than the counting window would re-lock on the very
		// next failure after it ends, because the old fails still count.
		$policy['lock']      = max( $policy['lock'], $policy['window'] );
		$policy['long_lock'] = max( $policy['long_lock'], $policy['lock'] );

		return $policy;
	}

	// ------------------------------------------------------------------
	// Identity
	// ------------------------------------------------------------------

	private function ip() {
		if ( null === $this->ip ) {
			$this->ip = WPASB_Security_IP::resolve( WPASB_Security::effective_proxy_mode( $this->settings ) );
		}

		return $this->ip;
	}

	/**
	 * Whether this visitor is never limited: unknown IP or allowlisted.
	 */
	public function is_exempt() {
		$ip = $this->ip();

		return '' === $ip || WPASB_Security_IP::in_list( $ip, $this->settings['allowlist'] );
	}

	/**
	 * Row key for a username: lowercased ASCII up to 60 characters, otherwise
	 * a hash. Keeps every query pure ASCII, so wpdb never has to inspect the
	 * table charset (an extra query) or strip bytes from the statement.
	 */
	public static function user_key( $username ) {
		$username = strtolower( trim( (string) $username ) );

		if ( '' === $username ) {
			return '';
		}

		if ( strlen( $username ) > 60 || preg_match( '/[^\x20-\x7e]/', $username ) ) {
			return 'h:' . md5( $username );
		}

		return $username;
	}

	// ------------------------------------------------------------------
	// Storage
	// ------------------------------------------------------------------

	private function fail_open( $context ) {
		global $wpdb;

		$this->disabled = true;

		if ( ! self::$logged ) {
			self::$logged = true;
			error_log( 'WP Admin Speedboost & Security: login limiter skipped (' . $context . '): ' . $wpdb->last_error ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions
		}
	}

	/**
	 * Runs a statement with wpdb's error output suppressed, so a missing table
	 * never prints into a login form. Returns false on a database error.
	 *
	 * @param string $method get_results|query
	 */
	private function db( $method, $sql, $context ) {
		global $wpdb;

		$prev   = $wpdb->suppress_errors( true );
		$result = 'get_results' === $method ? $wpdb->get_results( $sql, ARRAY_A ) : $wpdb->query( $sql ); // phpcs:ignore WordPress.DB
		$wpdb->suppress_errors( $prev );

		if ( '' !== $wpdb->last_error || false === $result ) {
			$this->fail_open( $context );
			return false;
		}

		return $result;
	}

	/**
	 * The two rows that govern this attempt, read once per request.
	 *
	 * @return array{user:?array, ip:?array}|null Null when the limiter stands aside.
	 */
	public function lookup( $key ) {
		if ( $this->disabled || '' === $key || $this->is_exempt() ) {
			return null;
		}

		if ( isset( $this->rows[ $key ] ) ) {
			return $this->rows[ $key ];
		}

		global $wpdb;

		$table = WPASB_Security::table();
		$rows  = $this->db(
			'get_results',
			$wpdb->prepare(
				"SELECT username, fails, first_fail, locked_until, lockouts_24h, lockout_window FROM {$table} WHERE ip = UNHEX(%s) AND username IN (%s, '')", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				bin2hex( WPASB_Security_IP::to_binary( $this->ip() ) ),
				$key
			),
			'lookup'
		);

		if ( false === $rows ) {
			return null;
		}

		$state = [ 'user' => null, 'ip' => null ];
		foreach ( (array) $rows as $row ) {
			$row = array_map( 'intval', array_diff_key( $row, [ 'username' => 1 ] ) ) + [ 'username' => (string) $row['username'] ];
			if ( '' === $row['username'] ) {
				$state['ip'] = $row;
			} else {
				$state['user'] = $row;
			}
		}

		$this->rows[ $key ] = $state;

		return $state;
	}

	/**
	 * Lock expiry for the visitor + username, 0 when not locked.
	 */
	public static function locked_until( $state, $now = null ) {
		$now   = null === $now ? self::now() : $now;
		$until = 0;

		foreach ( [ 'user', 'ip' ] as $which ) {
			if ( ! empty( $state[ $which ] ) && $state[ $which ]['locked_until'] > $now ) {
				$until = max( $until, $state[ $which ]['locked_until'] );
			}
		}

		return $until;
	}

	/**
	 * Fail count this attempt will produce for a row, given its state before.
	 */
	private static function next_fails( $row, $now, $window ) {
		if ( empty( $row ) || $row['first_fail'] <= $now - $window ) {
			return 1;
		}

		return $row['fails'] + 1;
	}

	/**
	 * Counts one failure for this IP + username. Atomic: concurrent attempts
	 * increment in the database, never in PHP.
	 *
	 * @return array{locked:bool, until:int, remaining:int}|null
	 */
	public function record_failure( $username ) {
		$key = self::user_key( $username );

		// One count per request: XML-RPC with application passwords in use
		// fires both failure actions for the same attempt.
		if ( '' === $key || isset( $this->counted[ $key ] ) ) {
			return null;
		}

		$state = $this->lookup( $key );
		if ( null === $state ) {
			return null;
		}

		$this->counted[ $key ] = true;

		global $wpdb;

		$p     = self::policy();
		$now   = self::now();
		$table = WPASB_Security::table();
		$ip    = bin2hex( WPASB_Security_IP::to_binary( $this->ip() ) );
		$live  = $now - $p['window'];
		$exp   = $now + $p['window'];

		// `fails` is assigned before `first_fail`, and reads only first_fail,
		// so the result is the same whether the server applies assignments
		// left to right (MySQL, MariaDB) or simultaneously.
		$ok = $this->db(
			'query',
			$wpdb->prepare(
				"INSERT INTO {$table} (ip, username, fails, first_fail, expires) VALUES (UNHEX(%s), %s, 1, %d, %d), (UNHEX(%s), '', 1, %d, %d)
				ON DUPLICATE KEY UPDATE
					fails = IF(first_fail > %d, LEAST(fails + 1, 65000), 1),
					first_fail = IF(first_fail > %d, first_fail, %d),
					expires = GREATEST(expires, %d)", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$ip,
				$key,
				$now,
				$exp,
				$ip,
				$now,
				$exp,
				$live,
				$live,
				$now,
				$exp
			),
			'record'
		);

		if ( false === $ok ) {
			return null;
		}

		$user_fails = self::next_fails( $state['user'], $now, $p['window'] );
		$ip_fails   = self::next_fails( $state['ip'], $now, $p['window'] );
		$was_locked = self::locked_until( $state, $now ) > 0;
		$trips      = ! $was_locked && ( $user_fails >= $p['user_limit'] || $ip_fails >= $p['ip_limit'] );
		$until      = 0;

		if ( $trips ) {
			$day = $now - $p['long_window'];

			// The WHERE clause makes the lock transition happen once even if
			// several failures race here: the row lock serialises them and
			// only the first still sees locked_until <= now.
			//
			// locked_until is assigned first and reads the old lockout
			// columns; the next two read only themselves or columns assigned
			// after them, so assignment order does not matter.
			$this->db(
				'query',
				$wpdb->prepare(
					"UPDATE {$table} SET
						locked_until = %d + IF(IF(lockout_window > %d, lockouts_24h + 1, 1) >= %d, %d, %d),
						lockouts_24h = IF(lockout_window > %d, LEAST(lockouts_24h + 1, 250), 1),
						lockout_window = IF(lockout_window > %d, lockout_window, %d),
						expires = GREATEST(expires, %d)
					WHERE ip = UNHEX(%s)
						AND ((username = %s AND fails >= %d) OR (username = '' AND fails >= %d))
						AND locked_until <= %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$now,
					$day,
					$p['long_after'],
					$p['long_lock'],
					$p['lock'],
					$day,
					$day,
					$now,
					$now + max( $p['long_window'], $p['long_lock'] ),
					$ip,
					$key,
					$p['user_limit'],
					$p['ip_limit'],
					$now
				),
				'lock'
			);

			$until = $now + ( $this->predict_long( $state, $now, $p, $user_fails, $ip_fails ) ? $p['long_lock'] : $p['lock'] );
		}

		// Everything this request knows is now stale.
		unset( $this->rows[ $key ] );

		if ( self::$prune_odds > 0 && 1 === mt_rand( 1, self::$prune_odds ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.rand_mt_rand
			self::prune( self::PRUNE_BATCH, 1 );
		}

		return [
			'locked'    => $trips,
			'until'     => $until,
			'remaining' => max( 0, min( $p['user_limit'] - $user_fails, $p['ip_limit'] - $ip_fails ) ),
		];
	}

	/**
	 * Whether the lock this attempt trips will be the long one. Mirrors the
	 * SQL, for the message only.
	 */
	private function predict_long( $state, $now, $p, $user_fails, $ip_fails ) {
		foreach ( [ 'user' => $user_fails >= $p['user_limit'], 'ip' => $ip_fails >= $p['ip_limit'] ] as $which => $trips ) {
			if ( ! $trips ) {
				continue;
			}
			$row      = $state[ $which ];
			$lockouts = ( ! empty( $row ) && $row['lockout_window'] > $now - $p['long_window'] ) ? $row['lockouts_24h'] + 1 : 1;
			if ( $lockouts >= $p['long_after'] ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Successful login clears this IP + username. Delete only when a row was
	 * seen, so a normal login costs no write.
	 */
	public function clear( $key ) {
		if ( '' === $key || empty( $this->rows[ $key ]['user'] ) ) {
			return false;
		}

		global $wpdb;

		$table = WPASB_Security::table();
		$this->db(
			'query',
			$wpdb->prepare(
				"DELETE FROM {$table} WHERE ip = UNHEX(%s) AND username = %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				bin2hex( WPASB_Security_IP::to_binary( $this->ip() ) ),
				$key
			),
			'clear'
		);
		unset( $this->rows[ $key ] );

		return true;
	}

	/**
	 * Deletes expired rows, then enforces the row cap (oldest first).
	 *
	 * @param int $batch  Rows per DELETE.
	 * @param int $rounds DELETE statements at most.
	 * @return int Rows removed.
	 */
	public static function prune( $batch = 5000, $rounds = 20 ) {
		global $wpdb;

		$table   = WPASB_Security::table();
		$now     = self::now();
		$removed = 0;
		$prev    = $wpdb->suppress_errors( true );

		for ( $i = 0; $i < $rounds; $i++ ) {
			$n = $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE expires < %d LIMIT %d", $now, $batch ) ); // phpcs:ignore WordPress.DB
			if ( ! $n ) {
				break;
			}
			$removed += (int) $n;
			if ( $n < $batch ) {
				break;
			}
		}

		$cap   = (int) ( function_exists( 'apply_filters' ) ? apply_filters( 'wpasb_login_attempts_cap', self::ROW_CAP ) : self::ROW_CAP );
		$cap   = max( 100, $cap );
		$count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ); // phpcs:ignore WordPress.DB

		if ( $count > $cap ) {
			$removed += (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} ORDER BY expires ASC LIMIT %d", $count - $cap ) ); // phpcs:ignore WordPress.DB
		}

		$wpdb->suppress_errors( $prev );

		return $removed;
	}

	public static function cron_prune() {
		self::prune();
	}

	// ------------------------------------------------------------------
	// Hooks
	// ------------------------------------------------------------------

	/**
	 * `authenticate`, priority 1. While locked, take the password checkers off
	 * this request so no hash is computed, and return the lock error.
	 *
	 * @param WP_User|WP_Error|null $user
	 */
	public function gate( $user, $username = '', $password = '' ) {
		if ( $user instanceof WP_User ) {
			return $user;
		}

		$key = self::user_key( $username );

		// Empty fields are rejected by core without a hash and are not counted.
		if ( '' === $key || '' === (string) $password ) {
			return $user;
		}

		$this->last_key = $key;

		$state = $this->lookup( $key );
		if ( null === $state ) {
			return $user;
		}

		$until = self::locked_until( $state );
		if ( ! $until ) {
			return $user;
		}

		self::detach_core_auth();

		return self::lock_error( $until );
	}

	private static function core_auth_callbacks() {
		return [ 'wp_authenticate_username_password', 'wp_authenticate_email_password', 'wp_authenticate_application_password' ];
	}

	/**
	 * Removes core's password checks for the rest of this authentication, and
	 * puts them back once it is over so a later call in the same request (for
	 * another user) is not affected.
	 */
	public static function detach_core_auth() {
		foreach ( self::core_auth_callbacks() as $cb ) {
			remove_filter( 'authenticate', $cb, 20 );
		}

		add_filter( 'authenticate', [ __CLASS__, 'reattach_core_auth' ], PHP_INT_MAX );
	}

	public static function reattach_core_auth( $user ) {
		remove_filter( 'authenticate', [ __CLASS__, 'reattach_core_auth' ], PHP_INT_MAX );

		foreach ( self::core_auth_callbacks() as $cb ) {
			if ( function_exists( $cb ) && ! has_filter( 'authenticate', $cb ) ) {
				add_filter( 'authenticate', $cb, 20, 3 );
			}
		}

		return $user;
	}

	public static function lock_error( $until ) {
		return new WP_Error(
			self::LOCK_CODE,
			sprintf(
				/* translators: %s: time left, e.g. "15 mins" */
				__( '<strong>Error:</strong> Too many failed login attempts. Try again in %s.', 'wp-admin-speedboost' ),
				human_time_diff( self::now(), $until )
			),
			[ 'status' => 429 ]
		);
	}

	/**
	 * Application passwords authenticate on determine_current_user (REST),
	 * outside the `authenticate` filter. Check the lock just before core's
	 * callback at 20, and drop that callback while locked.
	 *
	 * @param int|false $user_id
	 */
	public function gate_app_password( $user_id ) {
		if ( ! empty( $user_id ) || ! isset( $_SERVER['PHP_AUTH_USER'], $_SERVER['PHP_AUTH_PW'] ) ) {
			return $user_id;
		}

		$key = self::user_key( sanitize_user( wp_unslash( (string) $_SERVER['PHP_AUTH_USER'] ) ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		if ( '' === $key || '' === (string) $_SERVER['PHP_AUTH_PW'] ) {
			return $user_id;
		}

		$state = $this->lookup( $key );
		if ( null === $state ) {
			return $user_id;
		}

		$until = self::locked_until( $state );
		if ( $until ) {
			remove_filter( 'determine_current_user', 'wp_validate_application_password', 20 );
			// Reported by core's rest_application_password_check_errors().
			$GLOBALS['wp_rest_application_password_status'] = self::lock_error( $until );
		}

		return $user_id;
	}

	/**
	 * @param string        $username
	 * @param WP_Error|null $error
	 */
	public function on_login_failed( $username, $error = null ) {
		if ( $error instanceof WP_Error && in_array( self::LOCK_CODE, $error->get_error_codes(), true ) ) {
			return;
		}

		$result = $this->record_failure( $username );

		if ( $result && $error instanceof WP_Error ) {
			$this->annotate( $error, $result );
		}
	}

	/**
	 * @param WP_Error $error
	 */
	public function on_app_password_failed( $error ) {
		// A site or user without application passwords is a setup issue, not
		// a guess; counting it would lock out a misconfigured integration.
		if ( $error instanceof WP_Error && 0 === strpos( (string) $error->get_error_code(), 'application_passwords_disabled' ) ) {
			return;
		}

		$username = '';
		if ( isset( $_SERVER['PHP_AUTH_USER'] ) ) {
			$username = sanitize_user( wp_unslash( (string) $_SERVER['PHP_AUTH_USER'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		} elseif ( '' !== $this->last_key ) {
			$username = $this->last_key;
		}

		$this->record_failure( $username );
	}

	/**
	 * Adds "N attempts left" or the lock notice to the login error.
	 */
	private function annotate( WP_Error $error, array $result ) {
		if ( $result['locked'] ) {
			$error->add( 'wpasb_lockout', self::lock_error( $result['until'] )->get_error_message() );
			return;
		}

		if ( empty( $this->settings['limiter_remaining'] ) ) {
			return;
		}

		$error->add(
			'wpasb_remaining',
			sprintf(
				/* translators: %d: number of login attempts left */
				_n( '%d attempt remaining.', '%d attempts remaining.', $result['remaining'], 'wp-admin-speedboost' ),
				$result['remaining']
			)
		);
	}

	public function on_login( $user_login ) {
		$this->clear( '' !== $this->last_key ? $this->last_key : self::user_key( $user_login ) );
	}
}
