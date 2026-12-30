<?php
/**
 * Shared helpers for the security modules: settings, safe mode, the attempts
 * table name and conflict detection.
 *
 * Only loaded when a security module is switched on, or in wp-admin. Nothing
 * here runs a query: the settings option is autoloaded.
 *
 * @package FD_Admin_Speedboost
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPASB_Security {

	/** Security settings (small, autoloaded). */
	const OPTION = 'wpasb_security';

	/** Schema/upgrade marker, compared with WPASB_DB_VERSION on every request. */
	const DB_OPTION = 'wpasb_db_version';

	/** Attempts table, without prefix. Network-wide: uses $wpdb->base_prefix. */
	const TABLE = 'wpasb_login_attempts';

	/** Daily prune event, scheduled only while the login limiter is on. */
	const CRON = 'wpasb_security_prune';

	/** Most allowlist entries kept. */
	const ALLOWLIST_MAX = 100;

	/** @var array|null */
	private static $settings = null;

	/**
	 * proxy_mode: 'auto' reads CF-Connecting-IP only after an administrator's
	 * own request has shown the site is behind Cloudflare (cf_seen);
	 * 'cloudflare' always reads it from Cloudflare addresses; 'remote' never
	 * reads it.
	 *
	 * @return array{limiter_remaining:bool, allowlist:string[], proxy_mode:string, cf_seen:bool, author_archives:bool, hsts:bool}
	 */
	public static function defaults() {
		return [
			'limiter_remaining' => true,
			'allowlist'         => [],
			'proxy_mode'        => 'auto',
			'cf_seen'           => false,
			'author_archives'   => false,
			'hsts'              => false,
		];
	}

	/**
	 * Normalises any stored or posted value into the settings shape. Idempotent,
	 * so it is safe as a sanitize callback that WordPress runs twice.
	 *
	 * @param mixed $input
	 * @return array
	 */
	public static function clean( $input ) {
		$input = is_array( $input ) ? $input : [];
		$out   = self::defaults();

		foreach ( [ 'limiter_remaining', 'cf_seen', 'author_archives', 'hsts' ] as $key ) {
			if ( array_key_exists( $key, $input ) ) {
				$out[ $key ] = ! empty( $input[ $key ] );
			}
		}

		// Anything unknown falls back to auto, which trusts no header until
		// an administrator's request has confirmed Cloudflare.
		if ( isset( $input['proxy_mode'] ) && in_array( $input['proxy_mode'], [ 'auto', 'cloudflare', 'remote' ], true ) ) {
			$out['proxy_mode'] = $input['proxy_mode'];
		}

		if ( isset( $input['allowlist'] ) ) {
			self::load_ip();
			$out['allowlist'] = WPASB_Security_IP::clean_list( $input['allowlist'], self::ALLOWLIST_MAX );
		}

		return $out;
	}

	/**
	 * Saved settings merged over defaults, cached for the request.
	 */
	public static function settings() {
		if ( null === self::$settings ) {
			self::$settings = self::clean( get_option( self::OPTION, [] ) );
		}

		return self::$settings;
	}

	public static function flush_settings() {
		self::$settings = null;
	}

	/**
	 * define( 'WPASB_SECURITY_SAFE_MODE', true ) in wp-config.php switches every
	 * security module off without touching the database.
	 */
	public static function safe_mode() {
		return defined( 'WPASB_SECURITY_SAFE_MODE' ) && WPASB_SECURITY_SAFE_MODE;
	}

	public static function table() {
		global $wpdb;

		return $wpdb->base_prefix . self::TABLE;
	}

	public static function load_ip() {
		if ( ! class_exists( 'WPASB_Security_IP', false ) ) {
			require_once WPASB_DIR . 'includes/security/class-ip.php';
		}
	}

	/**
	 * The mode the IP resolver actually uses: 'cloudflare' or 'remote'.
	 *
	 * @param array $settings Cleaned settings.
	 */
	public static function effective_proxy_mode( $settings ) {
		$mode = isset( $settings['proxy_mode'] ) ? $settings['proxy_mode'] : 'auto';

		if ( 'cloudflare' === $mode || ( 'auto' === $mode && ! empty( $settings['cf_seen'] ) ) ) {
			return 'cloudflare';
		}

		return 'remote';
	}

	/**
	 * The visitor's IP under the configured proxy mode.
	 */
	public static function client_ip() {
		self::load_ip();

		return WPASB_Security_IP::resolve( self::effective_proxy_mode( self::settings() ) );
	}

	/**
	 * Whether this request reached PHP through Cloudflare: the connection is
	 * a Cloudflare (or filtered trusted proxy) address and carries a valid
	 * CF-Connecting-IP. Pure CPU, no query.
	 *
	 * @param array|null $server Defaults to $_SERVER (injectable for tests).
	 */
	public static function via_cloudflare( $server = null ) {
		self::load_ip();

		if ( null === $server ) {
			$server = $_SERVER;
		}

		$remote = isset( $server['REMOTE_ADDR'] ) && is_string( $server['REMOTE_ADDR'] ) ? $server['REMOTE_ADDR'] : '';
		$header = isset( $server['HTTP_CF_CONNECTING_IP'] ) && is_string( $server['HTTP_CF_CONNECTING_IP'] ) ? $server['HTTP_CF_CONNECTING_IP'] : '';

		return '' !== WPASB_Security_IP::normalize( $header )
			&& WPASB_Security_IP::in_list( $remote, WPASB_Security_IP::trusted_proxies( WPASB_Security_IP::MODE_CLOUDFLARE ) );
	}

	/**
	 * Whether the connection comes from a private address and no trusted proxy
	 * header explains it: a reverse proxy that hides the visitor's IP.
	 *
	 * @param array|null $server Defaults to $_SERVER (injectable for tests).
	 */
	public static function behind_unknown_proxy( $server = null ) {
		self::load_ip();

		$server = null === $server ? $_SERVER : $server;
		$remote = isset( $server['REMOTE_ADDR'] ) && is_string( $server['REMOTE_ADDR'] ) ? $server['REMOTE_ADDR'] : '';

		return WPASB_Security_IP::is_private( $remote ) && ! self::via_cloudflare( $server );
	}

	/**
	 * Auto proxy mode. Only a logged-in administrator's request decides
	 * whether the site is behind Cloudflare. A per-request guess would let
	 * anyone forge CF-Connecting-IP on a site that is not behind Cloudflare
	 * (a Cloudflare Worker fetching the origin directly connects from a
	 * Cloudflare address and may set that header to any value). Writes only
	 * when the answer changes.
	 */
	public static function detect_cloudflare() {
		if ( ! function_exists( 'current_user_can' ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$settings = self::settings();
		if ( 'auto' !== $settings['proxy_mode'] ) {
			return;
		}

		$seen = self::via_cloudflare();
		if ( $seen === $settings['cf_seen'] ) {
			return;
		}

		$settings['cf_seen'] = $seen;
		update_option( self::OPTION, $settings );
		self::flush_settings();
	}

	/**
	 * Another security plugin that limits logins. Reads active_plugins, which
	 * is autoloaded.
	 *
	 * @return string Plugin file, '' when none.
	 */
	public static function conflict() {
		return WPASB_Plugin::first_active(
			[
				'wordfence/wordfence.php',
				'better-wp-security/better-wp-security.php',
				'ithemes-security-pro/ithemes-security-pro.php',
				'solid-security-pro/solid-security-pro.php',
				'limit-login-attempts-reloaded/limit-login-attempts-reloaded.php',
				'limit-login-attempts/limit-login-attempts.php',
				'loginizer/loginizer.php',
			]
		);
	}
}
