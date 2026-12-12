<?php
/**
 * Plugin Name:       WP Admin Speedboost & Security
 * Plugin URI:        https://fidodesign.dev/
 * Description:       Modular WordPress admin performance and security toolkit. 24 toggle-able modules: heartbeat throttle, dashboard widget cleanup, disable comments, REST lockdown, emoji/oEmbed disable, jQuery Migrate kill, classic editor, XML-RPC disable, hide login URL, login attempt limiter, user enumeration block, security headers, custom login page, duplicate page & post, admin menu editor, and more. Plus a database cleanup that shows every record before it deletes anything.
 * Version:           1.11.0
 * Requires at least: 5.6
 * Tested up to:      7.1
 * Requires PHP:      7.4
 * Author:            FidoDesign
 * Author URI:        https://fidodesign.dev/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       wp-admin-speedboost
 * Domain Path:       /languages
 * Update URI:        https://github.com/faidodaisen/admin-speed-boost
 *
 * @package WP_Admin_Speedboost
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'WPASB_VERSION', '1.11.0' );
define( 'WPASB_FILE', __FILE__ );
define( 'WPASB_DIR', plugin_dir_path( __FILE__ ) );
define( 'WPASB_URL', plugin_dir_url( __FILE__ ) );
define( 'WPASB_OPTION', 'wpasb_modules' );

// Schema / upgrade-routine version, independent of the plugin version. Bump it
// when the attempts table or a stored option changes shape.
define( 'WPASB_DB_VERSION', '1' );

require_once WPASB_DIR . 'includes/module-labels.php';
require_once WPASB_DIR . 'includes/class-hide-login.php';
require_once WPASB_DIR . 'includes/class-custom-login.php';
require_once WPASB_DIR . 'includes/class-duplicate-post.php';
require_once WPASB_DIR . 'includes/class-admin-menu.php';
require_once WPASB_DIR . 'includes/class-admin-sidebar.php';
require_once WPASB_DIR . 'includes/class-module-loader.php';
require_once WPASB_DIR . 'includes/class-updater.php';
require_once WPASB_DIR . 'includes/class-plugin.php';

// Screens and AJAX handlers that only exist in wp-admin (admin-ajax.php and
// admin-post.php count as admin). Front-end, cron, REST and WP-CLI requests
// never construct them, so they are not compiled there. The security modules
// load their own files from includes/security/ only when switched on.
if ( is_admin() ) {
	require_once WPASB_DIR . 'includes/class-admin-menu-page.php';
	require_once WPASB_DIR . 'includes/class-settings-page.php';
	require_once WPASB_DIR . 'includes/class-db-cleanup.php';
}

/**
 * Activation must be registered from the main plugin file at load time, not from
 * inside a constructor that runs on every request. Registering it in the class
 * constructor meant the hook was attached after activation had already fired.
 */
register_activation_hook( __FILE__, [ 'WPASB_Plugin', 'on_activate' ] );
register_deactivation_hook( __FILE__, [ 'WPASB_Plugin', 'on_deactivate' ] );

add_action( 'plugins_loaded', [ 'WPASB_Plugin', 'instance' ], 5 );

add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), function ( $links ) {
	if ( ! is_array( $links ) ) {
		$links = [];
	}

	array_unshift(
		$links,
		sprintf(
			'<a href="%s">%s</a>',
			esc_url( admin_url( 'admin.php?page=wp-admin-speedboost' ) ),
			esc_html__( 'Settings', 'wp-admin-speedboost' )
		)
	);

	return $links;
} );
