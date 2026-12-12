<?php
/**
 * Schema and upgrade routine.
 *
 * Loaded only when wpasb_db_version differs from WPASB_DB_VERSION (once per
 * site after an install or update), on activation, and when the Modules
 * screen is saved. Updates through the GitHub updater do not fire activation
 * hooks, which is why the version check exists at all.
 *
 * @package WP_Admin_Speedboost
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once WPASB_DIR . 'includes/security/class-security.php';

class WPASB_Security_Install {

	/**
	 * Brings the site to the current schema and stamps the version. Runs once
	 * per version: afterwards the comparison on plugins_loaded is a read of an
	 * autoloaded option, no query.
	 */
	public static function upgrade() {
		self::create_table();

		// Settings row exists from the start, autoloaded, so reading it on
		// the front end never costs a query (a missing option would).
		if ( false === get_option( WPASB_Security::OPTION ) ) {
			add_option( WPASB_Security::OPTION, WPASB_Security::defaults(), '', 'yes' );
		}

		self::migrate_updater_storage();
		self::migrate_proxy_mode();

		update_option( WPASB_Security::DB_OPTION, WPASB_DB_VERSION, true );
	}

	/**
	 * Perf fixes. The fork override option was read on every admin page and,
	 * because it never existed, cost a query each time. Store it (empty,
	 * autoloaded) so the read comes from the autoload cache. The old
	 * transient cache was not autoloaded either; its replacement is an
	 * autoloaded option, so the transient goes.
	 */
	private static function migrate_updater_storage() {
		$source = get_option( 'wpasb_update_source', null );

		if ( null === $source ) {
			add_option( 'wpasb_update_source', [], '', 'yes' );
		} elseif ( function_exists( 'wp_set_option_autoload' ) ) {
			wp_set_option_autoload( 'wpasb_update_source', true );
		}

		delete_transient( 'wpasb_update_check' );

		// Activation used to add the module switches with autoload off, so
		// sites activated that way paid a query on every request to read them.
		if ( function_exists( 'wp_set_option_autoload' ) && false !== get_option( WPASB_OPTION, false ) ) {
			wp_set_option_autoload( WPASB_OPTION, true );
		}
	}

	/**
	 * 1.11.0 defaulted to 'remote', which behind Cloudflare counts every
	 * visitor as a Cloudflare address. Sites still on that default move to
	 * 'auto'; it behaves exactly like 'remote' until an administrator's
	 * request shows the site is behind Cloudflare. Runs once, on the first
	 * request after updating from schema 1.
	 */
	private static function migrate_proxy_mode() {
		if ( '1' !== get_option( WPASB_Security::DB_OPTION ) ) {
			return;
		}

		$settings = get_option( WPASB_Security::OPTION );
		if ( is_array( $settings ) && isset( $settings['proxy_mode'] ) && 'remote' === $settings['proxy_mode'] ) {
			$settings['proxy_mode'] = 'auto';
			update_option( WPASB_Security::OPTION, $settings );
			WPASB_Security::flush_settings();
		}
	}

	/**
	 * Attempts table. One row per (IP, username) plus one per IP with an empty
	 * username for the IP-wide threshold. `expires` is the moment the row stops
	 * mattering; pruning deletes by it.
	 */
	public static function create_table() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table   = WPASB_Security::table();
		$charset = $wpdb->get_charset_collate();

		dbDelta(
			"CREATE TABLE {$table} (
  ip varbinary(16) NOT NULL,
  username varchar(60) NOT NULL DEFAULT '',
  fails smallint(5) unsigned NOT NULL DEFAULT 0,
  first_fail int(10) unsigned NOT NULL DEFAULT 0,
  locked_until int(10) unsigned NOT NULL DEFAULT 0,
  lockouts_24h tinyint(3) unsigned NOT NULL DEFAULT 0,
  lockout_window int(10) unsigned NOT NULL DEFAULT 0,
  expires int(10) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (ip,username),
  KEY expires (expires)
) {$charset};"
		);

		if ( ! self::table_exists() ) {
			// The limiter fails open without its table; say why once.
			error_log( 'WP Admin Speedboost & Security: could not create table ' . $table . ': ' . $wpdb->last_error ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions
			return false;
		}

		return true;
	}

	public static function table_exists() {
		global $wpdb;

		$table = WPASB_Security::table();

		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
	}

	/**
	 * Keeps the prune event in step with the login limiter: scheduled while it
	 * is on, gone while it is off. wp_next_scheduled() reads the autoloaded
	 * cron option, so calling this costs no query unless it changes something.
	 */
	public static function sync_cron( $limiter_on ) {
		$next = wp_next_scheduled( WPASB_Security::CRON );

		if ( $limiter_on && ! $next ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', WPASB_Security::CRON );
		} elseif ( ! $limiter_on && $next ) {
			wp_clear_scheduled_hook( WPASB_Security::CRON );
		}
	}
}
