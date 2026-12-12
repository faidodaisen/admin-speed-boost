<?php
/**
 * Registration Guard module (S5).
 *
 * The engine lives in includes/security/class-registration-guard.php and is only loaded when this
 * module is on. A module file can be included more than once (each
 * Module_Loader instance re-includes it), so it declares nothing itself.
 *
 * @package WP_Admin_Speedboost
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return [
	'slug'        => 'registration-guard',
	'name'        => 'Registration Guard',
	'description' => 'Refuse to save Administrator, or any role that can manage options or users, as the default role for new users, and warn if it is already set.',
	'default'     => false,
	'security'    => true,
	'init'        => function () {
		require_once WPASB_DIR . 'includes/security/class-registration-guard.php';
		WPASB_Registration_Guard::boot();
	},
];
