<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return [
	'slug'        => 'disable-app-passwords',
	'name'        => 'Disable Application Passwords',
	'description' => 'Turn off application passwords and hide them on user profiles. Leave this off if you use the REST API, WP-CLI over HTTP, Jetpack, or any app that signs in with an application password.',
	'default'     => false,
	'init'        => function () {
		add_filter( 'wp_is_application_passwords_available', '__return_false' );
	},
];
