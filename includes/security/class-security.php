<?php
/**
 * Shared helpers for the security modules: settings, safe mode, the attempts
 * table name and conflict detection.
 *
 * Only loaded when a security module is switched on, or in wp-admin. Nothing
 * here runs a query: the settings option is autoloaded.
 *
 * @package WP_Admin_Speedboost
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
	 * @return array{limiter_remaining:bool, allowlist:string[], proxy_mode:string, author_archives:bool, hsts:bool}
	 */
	public static function defaults() {
		return [
			'limiter_remaining' => true,
			'allowlist'         => [],
			'proxy_mode'        => 'remote',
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

		foreach ( [ 'limiter_remaining', 'author_archives', 'hsts' ] as $key ) {
			if ( array_key_exists( $key, $input ) ) {
				$out[ $key ] = ! empty( $input[ $key ] );
			}
		}

		if ( isset( $input['proxy_mode'] ) && 'cloudflare' === $input['proxy_mode'] ) {
			$out['proxy_mode'] = 'cloudflare';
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
	 * The visitor's IP under the configured proxy mode.
	 */
	public static function client_ip() {
		self::load_ip();
		$settings = self::settings();

		return WPASB_Security_IP::resolve( $settings['proxy_mode'] );
	}

	/**
	 * Another security plugin that limits logins. Reads active_plugins, which
	 * is autoloaded.
	 *
	 * @return string Plugin name, '' when none.
	 */
	public static function conflict() {
		$known = [
			'wordfence/wordfence.php'                                   => 'Wordfence',
			'better-wp-security/better-wp-security.php'                 => 'Solid Security',
			'ithemes-security-pro/ithemes-security-pro.php'             => 'Solid Security Pro',
			'solid-security-pro/solid-security-pro.php'                 => 'Solid Security Pro',
			'limit-login-attempts-reloaded/limit-login-attempts-reloaded.php' => 'Limit Login Attempts Reloaded',
			'limit-login-attempts/limit-login-attempts.php'             => 'Limit Login Attempts',
			'loginizer/loginizer.php'                                   => 'Loginizer',
		];

		$active = (array) get_option( 'active_plugins', [] );

		if ( is_multisite() ) {
			$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', [] ) ) );
		}

		foreach ( $known as $basename => $label ) {
			if ( in_array( $basename, $active, true ) ) {
				return $label;
			}
		}

		return '';
	}
}
