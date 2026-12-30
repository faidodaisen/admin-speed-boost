<?php
/**
 * Security Headers module (S6).
 *
 * The engine lives in includes/security/class-security-headers.php and is only loaded when this
 * module is on. A module file can be included more than once (each
 * Module_Loader instance re-includes it), so it declares nothing itself.
 *
 * @package FD_Admin_Speedboost
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return [
	'slug'        => 'security-headers',
	'name'        => 'Security Headers',
	'description' => 'Send X-Content-Type-Options, X-Frame-Options, Referrer-Policy and a small Permissions-Policy on the public site. HSTS is optional and only sent over HTTPS. Content-Security-Policy is not included, because it has to be written for each site.',
	'default'     => false,
	'security'    => true,
	'init'        => function () {
		require_once WPASB_DIR . 'includes/security/class-security-headers.php';
		WPASB_Security_Headers::boot();
	},
];
