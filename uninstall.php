<?php
/**
 * Uninstall handler. Runs when the user clicks "Delete" on the Plugins screen.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Removes every option and transient this plugin creates, on single site and on
 * each site of a multisite network. The previous version only deleted the option
 * on the current site, so network installs kept orphaned rows forever.
 */
function wpasb_uninstall_cleanup() {
	global $wpdb;

	delete_option( 'wpasb_modules' );
	delete_option( 'wpasb_login_slug' );
	delete_option( 'wpasb_login_redirect' );
	delete_option( 'wpasb_login_splash_id' );
	delete_option( 'wpasb_update_source' );
	delete_option( 'wpasb_admin_menu' );
	delete_option( 'wpasb_admin_menu_snapshot' );
	delete_option( 'wpasb_sidebar_style' );
	delete_option( 'wpasb_update_cache' );
	delete_option( 'wpasb_security' );
	delete_option( 'wpasb_db_version' );
	delete_transient( 'wpasb_update_check' );
	wp_clear_scheduled_hook( 'wpasb_security_prune' );

	$user_transients = $wpdb->get_col(
		"SELECT option_name FROM {$wpdb->options}
		 WHERE option_name LIKE '\\_transient\\_wpasb\\_cleanup\\_report\\_%'
		    OR option_name LIKE '\\_transient\\_timeout\\_wpasb\\_cleanup\\_report\\_%'"
	);

	foreach ( $user_transients as $option_name ) {
		delete_option( $option_name );
	}

	// Provenance meta written by the Duplicate module. Harmless if left, but it
	// is plugin-owned data, so it goes too.
	delete_post_meta_by_key( '_wpasb_duplicate_of' );
}

if ( is_multisite() ) {
	$site_ids = get_sites(
		[
			'fields'                 => 'ids',
			'number'                 => 0,
			'update_site_meta_cache' => false,
		]
	);

	foreach ( $site_ids as $site_id ) {
		switch_to_blog( $site_id );
		wpasb_uninstall_cleanup();
		restore_current_blog();
	}
} else {
	wpasb_uninstall_cleanup();
}

// Login attempts live in one network-wide table (base prefix), so it is
// dropped once, not per site.
$GLOBALS['wpdb']->query( 'DROP TABLE IF EXISTS `' . esc_sql( $GLOBALS['wpdb']->base_prefix . 'wpasb_login_attempts' ) . '`' ); // phpcs:ignore WordPress.DB
