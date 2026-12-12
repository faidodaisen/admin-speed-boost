<?php
/**
 * Block User Enumeration module (S2).
 *
 * The engine lives in includes/security/class-user-enum.php and is only loaded when this
 * module is on. A module file can be included more than once (each
 * Module_Loader instance re-includes it), so it declares nothing itself.
 *
 * @package WP_Admin_Speedboost
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return [
	'slug'        => 'user-enum-block',
	'name'        => 'Block User Enumeration',
	'description' => 'Stop logged-out visitors discovering usernames: ?author=N returns a 404, the users sitemap and oEmbed author fields are removed, and login and lost-password messages no longer say whether an account exists.',
	'default'     => false,
	'security'    => true,
	'init'        => function () {
		require_once WPASB_DIR . 'includes/security/class-user-enum.php';
		WPASB_User_Enum::boot();
	},
];
