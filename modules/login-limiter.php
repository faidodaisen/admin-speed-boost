<?php
/**
 * Login Attempt Limiter module (S1).
 *
 * The engine lives in includes/security/class-login-limiter.php and is only loaded when this
 * module is on. A module file can be included more than once (each
 * Module_Loader instance re-includes it), so it declares nothing itself.
 *
 * @package FD_Admin_Speedboost
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return [
	'slug'        => 'login-limiter',
	'name'        => 'Login Attempt Limiter',
	'description' => 'Lock out an IP address and username after 5 failed logins in 15 minutes, for 15 minutes; the 4th lockout in a day lasts 24 hours. Covers wp-login.php, the hidden login URL, WooCommerce, XML-RPC and application passwords. Locked attempts are refused before the password is checked.',
	'default'     => false,
	'security'    => true,
	'init'        => function () {
		require_once WPASB_DIR . 'includes/security/class-login-limiter.php';
		WPASB_Login_Limiter::boot();
	},
];
