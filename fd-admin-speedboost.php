<?php
/**
 * Plugin Name:       FD Admin Speedboost
 * Description:       Hide wp-admin clutter, protect your login, duplicate posts and clean up the database. Every feature is a switch, and most are off until you turn them on.
 * Version:           1.12.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Fido Design
 * Author URI:        https://fidodesign.net/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       fd-admin-speedboost
 *
 * @package FD_Admin_Speedboost
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wpasb_other_copy_active' ) ) {
	/**
	 * Whether the earlier build of this plugin (folder wp-admin-speedboost) is
	 * active. Both builds share class names and settings, so only one may run.
	 *
	 * @param string $self Basename of the copy that asks; whichever copy loads
	 *                     first defines this function for both.
	 */
	function wpasb_other_copy_active( $self ) {
		$other  = 'wp-admin-speedboost/wp-admin-speedboost.php';
		$active = (array) get_option( 'active_plugins', [] );

		if ( is_multisite() ) {
			$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', [] ) ) );
		}

		return $self !== $other
			&& in_array( $other, $active, true )
			&& file_exists( WP_PLUGIN_DIR . '/' . $other );
	}

	function wpasb_other_copy_notice() {
		$screen = get_current_screen();

		if ( ! $screen || 'plugins' !== $screen->base || ! current_user_can( 'activate_plugins' ) ) {
			return;
		}

		printf(
			'<div class="notice notice-warning is-dismissible"><p>%s</p></div>',
			esc_html__( 'Two copies of FD Admin Speedboost are active, so only the older one is running. Update the older copy to 1.12.0 or later, deactivate it, then delete it. Your settings are kept.', 'fd-admin-speedboost' )
		);
	}
}

// Stand aside before anything is defined: nothing below may load twice.
if ( defined( 'WPASB_VERSION' ) || wpasb_other_copy_active( plugin_basename( __FILE__ ) ) ) {
	if ( ! has_action( 'admin_notices', 'wpasb_other_copy_notice' ) ) {
		add_action( 'admin_notices', 'wpasb_other_copy_notice' );
	}
	return;
}

define( 'WPASB_VERSION', '1.12.0' );
define( 'WPASB_FILE', __FILE__ );
define( 'WPASB_DIR', plugin_dir_path( __FILE__ ) );
define( 'WPASB_URL', plugin_dir_url( __FILE__ ) );
define( 'WPASB_OPTION', 'wpasb_modules' );

// Schema / upgrade-routine version, independent of the plugin version. Bump it
// when the attempts table or a stored option changes shape.
define( 'WPASB_DB_VERSION', '3' );

require_once WPASB_DIR . 'includes/module-labels.php';
require_once WPASB_DIR . 'includes/class-hide-login.php';
require_once WPASB_DIR . 'includes/class-custom-login.php';
require_once WPASB_DIR . 'includes/class-duplicate-post.php';
require_once WPASB_DIR . 'includes/class-admin-menu.php';
require_once WPASB_DIR . 'includes/class-admin-sidebar.php';
require_once WPASB_DIR . 'includes/class-module-loader.php';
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

// Registered here at file load: inside a constructor on plugins_loaded they
// would be attached after activation had already fired.
register_activation_hook( __FILE__, [ 'WPASB_Plugin', 'on_activate' ] );
register_deactivation_hook( __FILE__, [ 'WPASB_Plugin', 'on_deactivate' ] );

add_action( 'plugins_loaded', [ 'WPASB_Plugin', 'instance' ], 5 );

add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), [ 'WPASB_Plugin', 'action_links' ] );
