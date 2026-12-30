<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return [
	'slug'        => 'vendor-notices-hide',
	'name'        => 'Hide Vendor Promo Notices',
	'description' => 'Hide known promo notices from other plugins. Error notices and WordPress update notices stay visible.',
	'default'     => false,
	'init'        => function () {
		add_action( 'admin_enqueue_scripts', function () {
			if ( ! current_user_can( 'manage_options' ) ) {
				return;
			}

			// Screens that exist to show status keep every notice.
			$screen    = get_current_screen();
			$id        = $screen ? $screen->id : '';
			$protected = [ 'update-core', 'update-core-network', 'plugins', 'plugins-network', 'site-health', 'themes' ];

			if ( in_array( $id, $protected, true ) ) {
				return;
			}

			$css = '.rank-math-notice:not(.notice-error),'
				. '.acf-admin-notice.notice-info,'
				. '.yoast-notice-go-premium,'
				. '.breakdance-notice:not(.notice-error)'
				. '{display:none !important;}';

			$css = apply_filters( 'wpasb_hidden_notice_css', $css );

			wp_register_style( 'wpasb-hide-notices', false, [], WPASB_VERSION );
			wp_enqueue_style( 'wpasb-hide-notices' );
			wp_add_inline_style( 'wpasb-hide-notices', wp_strip_all_tags( (string) $css ) );
		} );
	},
];
