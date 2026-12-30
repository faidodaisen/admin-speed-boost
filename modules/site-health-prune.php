<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return [
	'slug'        => 'site-health-prune',
	'name'        => 'Site Health Probe Prune',
	'description' => 'Skip the loopback, WordPress.org and authorization header probes on the Site Health screen. The background update test and all direct tests stay.',
	'default'     => false,
	'init'        => function () {
		add_filter( 'site_status_tests', function ( $tests ) {
			if ( ! is_array( $tests ) || empty( $tests['async'] ) ) {
				return $tests;
			}

			$remove = apply_filters( 'wpasb_site_health_async_removed', [
				'dotorg_communication',
				'loopback_requests',
				'authorization_header',
			] );

			foreach ( (array) $remove as $key ) {
				unset( $tests['async'][ $key ] );
			}

			return $tests;
		} );
	},
];
