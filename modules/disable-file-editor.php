<?php
/**
 * Disable File Editor module (S3).
 *
 * Defines DISALLOW_FILE_EDIT, which core itself checks in map_meta_cap(), so
 * this costs nothing at runtime (no capability filter). If wp-config.php
 * already defines it as false, that wins and a notice says so.
 *
 * @package WP_Admin_Speedboost
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return [
	'slug'        => 'disable-file-editor',
	'name'        => 'Disable File Editor',
	'description' => 'Remove the theme and plugin file editors from wp-admin, so a stolen admin login cannot be used to edit PHP files. Same as DISALLOW_FILE_EDIT in wp-config.php.',
	'default'     => false,
	'security'    => true,
	'init'        => function () {
		if ( ! defined( 'DISALLOW_FILE_EDIT' ) ) {
			define( 'DISALLOW_FILE_EDIT', true );
			return;
		}

		if ( ! DISALLOW_FILE_EDIT && is_admin() ) {
			add_action(
				'admin_notices',
				function () {
					if ( ! current_user_can( 'manage_options' ) ) {
						return;
					}
					printf(
						'<div class="notice notice-warning"><p>%s</p></div>',
						esc_html__( 'Admin Speedboost & Security: the file editor stays on because wp-config.php sets DISALLOW_FILE_EDIT to false. Remove that line to let the Disable File Editor module work.', 'wp-admin-speedboost' )
					);
				}
			);
		}
	},
];
