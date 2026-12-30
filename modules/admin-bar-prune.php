<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return [
	'slug'        => 'admin-bar-prune',
	'name'        => 'Admin Bar Cleanup',
	'description' => 'Remove the WordPress logo and Comments shortcut from the admin bar. The Updates icon stays.',
	'default'     => false,
	'init'        => function () {
		add_action( 'admin_bar_menu', function ( $bar ) {
			if ( ! $bar instanceof WP_Admin_Bar ) {
				return;
			}
			foreach ( [ 'wp-logo', 'comments' ] as $node ) {
				$bar->remove_node( $node );
			}
		}, 999 );
	},
];
