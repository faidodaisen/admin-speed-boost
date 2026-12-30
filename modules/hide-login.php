<?php
/**
 * Hide Login module.
 *
 * The helper functions live in includes/class-hide-login.php because a module
 * file can be included more than once (each Module_Loader instance re-includes
 * it), and redeclaring a function there would be fatal.
 *
 * @package FD_Admin_Speedboost
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return [
	'slug'        => 'hide-login',
	'name'        => 'Hide Login URL',
	'description' => 'Open the login form on an address you choose. wp-login.php answers 404, and logged-out visitors to wp-admin are sent to the redirect path. Bookmark the new address before you sign out.',
	'default'     => false,
	'init'        => 'wpasb_hide_login_init',
];
