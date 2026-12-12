<?php
/**
 * Hide WordPress Version module (S4).
 *
 * The engine lives in includes/security/class-hide-wp-version.php and is only loaded when this
 * module is on. A module file can be included more than once (each
 * Module_Loader instance re-includes it), so it declares nothing itself.
 *
 * @package WP_Admin_Speedboost
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return [
	'slug'        => 'hide-wp-version',
	'name'        => 'Hide WordPress Version',
	'description' => 'Remove the generator tag and replace the WordPress version in core asset URLs with a short hash. The hash changes on every WordPress update, so browser caches still refresh.',
	'default'     => false,
	'security'    => true,
	'init'        => function () {
		require_once WPASB_DIR . 'includes/security/class-hide-wp-version.php';
		WPASB_Hide_WP_Version::boot();
	},
];
