<?php
/**
 * Bootstrap class. Wires module loader, settings page, and DB cleanup handler.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPASB_Plugin {

	private static $instance = null;

	/**
	 * @var WPASB_Module_Loader
	 */
	private $loader;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		// Loaded on init, not in the constructor. WP 6.7+ warns when a textdomain
		// resolves before init, and plugins_loaded is too early.
		add_action( 'init', [ $this, 'load_textdomain' ] );

		// Once per version, not per request: the stored marker is autoloaded,
		// so this comparison runs no query. Updates through the GitHub updater
		// never fire the activation hook, so this is where they upgrade.
		if ( WPASB_DB_VERSION !== get_option( 'wpasb_db_version' ) ) {
			self::upgrade();
		}

		$this->loader = new WPASB_Module_Loader();
		$this->loader->load();

		// Not inside is_admin(): WP also refreshes the update transient from
		// wp-cron, which runs on front-end requests with no admin context.
		WPASB_Updater::instance()->init();

		// Saving the Modules screen (or `wp option update`) switches the
		// limiter's prune event and table along with the module.
		add_action( 'add_option_' . WPASB_OPTION, [ $this, 'on_modules_saved' ], 10, 0 );
		add_action( 'update_option_' . WPASB_OPTION, [ $this, 'on_modules_saved' ], 10, 0 );

		if ( is_admin() ) {
			new WPASB_Settings_Page( $this->loader );
			new WPASB_DB_Cleanup();

			// Self-heal the prune schedule in both directions. Reads the
			// autoloaded cron option only; writes only when out of step.
			add_action( 'admin_init', [ $this, 'sync_security_cron' ] );

			// Auto proxy mode learns from the administrator's own requests
			// whether the site is behind Cloudflare.
			add_action( 'admin_init', [ $this, 'detect_proxy' ], 20 );
		}
	}

	public function detect_proxy() {
		if ( $this->limiter_active() ) {
			require_once WPASB_DIR . 'includes/security/class-security.php';
			WPASB_Security::detect_cloudflare();
		}
	}

	/**
	 * Whether the login limiter actually runs on this site.
	 */
	public function limiter_active() {
		$settings = $this->loader->get_settings();

		return ! empty( $settings['login-limiter'] ) && ! WPASB_Module_Loader::security_safe_mode();
	}

	public function sync_security_cron() {
		$on   = $this->limiter_active();
		$next = wp_next_scheduled( 'wpasb_security_prune' );

		if ( (bool) $next !== $on ) {
			require_once WPASB_DIR . 'includes/security/class-security-install.php';
			WPASB_Security_Install::sync_cron( $on );
		}
	}

	public function on_modules_saved() {
		$on = $this->limiter_active();

		require_once WPASB_DIR . 'includes/security/class-security-install.php';

		// The upgrade routine normally creates the table; switching the
		// limiter on is the moment to retry if that failed (one SHOW TABLES).
		if ( $on && ! WPASB_Security_Install::table_exists() ) {
			WPASB_Security_Install::create_table();
		}

		WPASB_Security_Install::sync_cron( $on );
	}

	/**
	 * Schema + one-off migrations, then stamps wpasb_db_version.
	 */
	public static function upgrade() {
		require_once WPASB_DIR . 'includes/security/class-security-install.php';
		WPASB_Security_Install::upgrade();
	}

	public function load_textdomain() {
		load_plugin_textdomain(
			'wp-admin-speedboost',
			false,
			dirname( plugin_basename( WPASB_FILE ) ) . '/languages'
		);
	}

	public function get_loader() {
		return $this->loader;
	}

	/**
	 * Seeds defaults on activation. Static so it can be registered from the main
	 * plugin file before the class is instantiated.
	 */
	public static function on_activate() {
		self::upgrade();

		if ( false !== get_option( WPASB_OPTION ) ) {
			return;
		}

		// Autoloaded: the module switches are read on every request, and a
		// non-autoloaded option costs a query each time.
		$loader = new WPASB_Module_Loader();
		add_option( WPASB_OPTION, $loader->get_defaults(), '', true );
	}

	/**
	 * A deactivated plugin cannot run its cron callback; do not leave the
	 * event behind. Data stays until uninstall.
	 */
	public static function on_deactivate() {
		wp_clear_scheduled_hook( 'wpasb_security_prune' );
	}

	private function __clone() {}

	public function __wakeup() {
		throw new \RuntimeException( 'WPASB_Plugin cannot be unserialized.' );
	}
}
