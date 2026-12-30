<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return [
	'slug'        => 'jquery-migrate',
	'name'        => 'Disable jQuery Migrate (Frontend)',
	'description' => 'Stop loading jquery-migrate on the public site. wp-admin and the Customizer keep it. Switch this back off if an old theme or plugin breaks.',
	'default'     => false,
	'init'        => function () {
		add_action( 'wp_default_scripts', function ( $scripts ) {
			if ( is_admin() || ! isset( $scripts->registered['jquery'] ) ) {
				return;
			}

			// Login and customizer screens are not is_admin() but still load admin JS.
			if ( is_customize_preview() ) {
				return;
			}

			$jq = $scripts->registered['jquery'];
			if ( ! empty( $jq->deps ) ) {
				$jq->deps = array_values( array_diff( $jq->deps, [ 'jquery-migrate' ] ) );
			}
		} );
	},
];
