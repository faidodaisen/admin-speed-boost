<?php
/**
 * Custom Login Page module.
 *
 * The engine lives in includes/class-custom-login.php because a module file can
 * be included more than once (each Module_Loader instance re-includes it), and
 * redeclaring a class there would be fatal.
 *
 * @package FD_Admin_Speedboost
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return [
	'slug'        => 'custom-login',
	'name'        => 'Custom Login Page',
	'description' => 'Show the login form on the left, under your site logo, and an image on the right. Pick the image below. A built-in one is used until you do.',
	'default'     => false,
	'init'        => 'wpasb_custom_login_init',
];
