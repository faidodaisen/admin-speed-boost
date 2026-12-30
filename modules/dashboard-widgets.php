<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return [
	'slug'        => 'dashboard-widgets',
	'name'        => 'Dashboard Widget Cleanup',
	'description' => 'Remove WordPress news, Quick Draft and some widgets added by other plugins from the dashboard. Site Health stays.',
	'default'     => false,
	'init'        => function () {
		add_action( 'wp_dashboard_setup', function () {
			$remove = apply_filters( 'wpasb_dashboard_widgets_removed', [
				'dashboard_primary',
				'dashboard_secondary',
				'dashboard_quick_press',
				'dashboard_incoming_links',
				'dashboard_plugins',
				'dashboard_recent_drafts',
				'rank_math_dashboard_widget',
				'wpseo-dashboard-overview',
			] );

			foreach ( (array) $remove as $id ) {
				foreach ( [ 'normal', 'side', 'column3', 'column4', 'advanced' ] as $context ) {
					remove_meta_box( $id, 'dashboard', $context );
				}
			}
		}, 999 );

		// Network dashboard uses its own screen id.
		add_action( 'wp_network_dashboard_setup', function () {
			remove_meta_box( 'network_dashboard_primary', 'dashboard-network', 'side' );
		}, 999 );
	},
];
