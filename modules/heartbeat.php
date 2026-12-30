<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return [
	'slug'        => 'heartbeat',
	'name'        => 'Heartbeat Throttle',
	'description' => 'Set the heartbeat interval to 60 seconds and stop it on core screens that do not need it, such as the dashboard, Plugins and Settings. Editors, post lists and screens added by other plugins keep it, so autosave and edit locks still work.',
	'default'     => true,
	'init'        => function () {
		add_filter( 'heartbeat_settings', function ( $settings ) {
			if ( ! is_array( $settings ) ) {
				$settings = [];
			}
			$settings['interval'] = 60;
			return $settings;
		} );

		// On most admin screens the only script that pulls heartbeat in is the
		// "session expired" login check. Not loading that check is enough to stop
		// the requests, and a script that enqueues heartbeat itself still gets it.
		add_action( 'admin_enqueue_scripts', function () {
			$screen = get_current_screen();
			if ( ! $screen ) {
				return;
			}

			// Known core screens only. Anything not listed keeps heartbeat: a
			// plugin screen may rely on it for locking (WooCommerce orders do).
			$off = [
				'dashboard',
				'plugins',
				'plugin-install',
				'themes',
				'theme-install',
				'users',
				'profile',
				'user-edit',
				'user',
				'tools',
				'import',
				'export',
				'site-health',
				'update-core',
				'nav-menus',
				'edit-comments',
				'options-general',
				'options-writing',
				'options-reading',
				'options-discussion',
				'options-media',
				'options-permalink',
				'options-privacy',
			];

			/**
			 * Screen bases on which heartbeat is switched off.
			 *
			 * @param string[] $off Values of WP_Screen::$base.
			 */
			$off = (array) apply_filters( 'wpasb_heartbeat_off_screens', $off );

			/**
			 * Screen bases that must keep heartbeat, whatever the list above says.
			 *
			 * @param string[] $keep Values of WP_Screen::$base.
			 */
			$keep = (array) apply_filters( 'wpasb_heartbeat_keep_screens', [ 'post', 'edit' ] );

			if ( in_array( $screen->base, $off, true ) && ! in_array( $screen->base, $keep, true ) ) {
				remove_action( 'admin_enqueue_scripts', 'wp_auth_check_load' );
			}
		}, 1 );
	},
];
