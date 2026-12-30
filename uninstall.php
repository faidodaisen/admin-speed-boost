<?php
/**
 * Uninstall handler. Runs when the user clicks "Delete" on the Plugins screen.
 *
 * @package FD_Admin_Speedboost
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Whether the other build of this plugin is still installed. It uses the same
 * options and table, so deleting one copy must not wipe the settings of the
 * copy that stays.
 */
function wpasb_uninstall_other_copy() {
	foreach ( [ 'fd-admin-speedboost', 'wp-admin-speedboost' ] as $slug ) {
		if ( basename( __DIR__ ) !== $slug && file_exists( WP_PLUGIN_DIR . "/$slug/$slug.php" ) ) {
			return true;
		}
	}

	return false;
}

/**
 * Removes every option and transient this plugin creates on the current site.
 */
function wpasb_uninstall_cleanup() {
	$options = [
		'wpasb_modules',
		'wpasb_login_slug',
		'wpasb_login_redirect',
		'wpasb_login_splash_id',
		'wpasb_admin_menu',
		'wpasb_admin_menu_snapshot',
		'wpasb_sidebar_style',
		'wpasb_security',
		'wpasb_db_version',
		'wpasb_update_source',
		'wpasb_update_cache',
	];

	foreach ( $options as $option ) {
		delete_option( $option );
	}

	delete_transient( 'wpasb_update_check' );
	delete_transient( 'wpasb_cleanup_running' );
	wp_clear_scheduled_hook( 'wpasb_security_prune' );

	// Provenance meta written by the Duplicate module.
	delete_post_meta_by_key( '_wpasb_duplicate_of' );
}

if ( ! wpasb_uninstall_other_copy() ) {
	if ( is_multisite() ) {
		$wpasb_site_ids = get_sites(
			[
				'fields'                 => 'ids',
				'number'                 => 0,
				'update_site_meta_cache' => false,
			]
		);

		foreach ( $wpasb_site_ids as $wpasb_site_id ) {
			switch_to_blog( $wpasb_site_id );
			wpasb_uninstall_cleanup();
			restore_current_blog();
		}
	} else {
		wpasb_uninstall_cleanup();
	}

	// Login attempts live in one network-wide table (base prefix), so it is
	// dropped once, not per site.
	$GLOBALS['wpdb']->query( $GLOBALS['wpdb']->prepare( 'DROP TABLE IF EXISTS %i', $GLOBALS['wpdb']->base_prefix . 'wpasb_login_attempts' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- removing the plugin's own table.
}
