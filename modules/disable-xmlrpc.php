<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return [
	'slug'        => 'disable-xmlrpc',
	'name'        => 'Disable XML-RPC',
	'description' => 'Turn off xmlrpc.php, pingbacks and the RSD link. Bots use xmlrpc.php to guess passwords and to attack other sites. Leave this off if you use the WordPress mobile app, Jetpack, or a remote publishing client.',
	'default'     => false,
	'init'        => function () {
		add_filter( 'xmlrpc_enabled', '__return_false' );

		// Refuse every XML-RPC method, including ones registered by plugins.
		add_filter(
			'xmlrpc_methods',
			function () {
				return [];
			},
			100
		);

		// Drop the RSD discovery link so clients stop probing.
		remove_action( 'wp_head', 'rsd_link' );
		remove_action( 'wp_head', 'wlwmanifest_link' );

		// Pingbacks use XML-RPC.
		add_filter(
			'wp_headers',
			function ( $headers ) {
				unset( $headers['X-Pingback'], $headers['x-pingback'] );
				return $headers;
			},
			100
		);

		add_filter( 'pings_open', '__return_false', 100 );
		add_filter( 'pre_option_default_ping_status', function () {
			return 'closed';
		} );

		// xmlrpc.php itself answers 403 before WordPress parses the body.
		if ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) {
			add_action(
				'init',
				function () {
					status_header( 403 );
					nocache_headers();
					header( 'Content-Type: text/plain; charset=utf-8' );
					echo 'XML-RPC is disabled on this site.';
					exit;
				},
				0
			);
		}
	},
];
