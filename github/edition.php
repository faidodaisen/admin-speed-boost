<?php
/**
 * GitHub edition only: self-hosted updates and the original bundled splash
 * photo. The build adds this file to the GitHub package and leaves it out of
 * the directory package.
 *
 * @package FD_Admin_Speedboost
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once WPASB_DIR . 'includes/class-updater.php';

// Not inside is_admin(): WordPress also refreshes the update transient from
// wp-cron, which runs on front-end requests with no admin context.
add_action(
	'plugins_loaded',
	function () {
		WPASB_Updater::instance()->init();
	},
	6
);

add_action( 'wpasb_settings_header', [ 'WPASB_Updater', 'render_status_panel' ] );

add_filter(
	'wpasb_default_splash_url',
	function () {
		return WPASB_URL . 'assets/login/splash-default.jpg';
	}
);
