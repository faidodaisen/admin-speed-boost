<?php
/**
 * Registration Guard (S5).
 *
 * Refuses to save a "New User Default Role" that can manage the site or its
 * users, and warns in wp-admin when the stored value already is one. With
 * "Anyone can register" on, such a default hands that role to anyone who
 * signs up.
 *
 * @package WP_Admin_Speedboost
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPASB_Registration_Guard {

	/** Capabilities a self-registered user must never get. */
	const DANGEROUS_CAPS = [ 'manage_options', 'edit_users', 'promote_users' ];

	public static function boot() {
		add_filter( 'pre_update_option_default_role', [ __CLASS__, 'filter_default_role' ], 10, 2 );

		if ( is_admin() ) {
			add_action( 'admin_notices', [ __CLASS__, 'notice' ] );
		}
	}

	public static function is_dangerous( $role ) {
		$role = (string) $role;

		if ( 'administrator' === $role ) {
			return true;
		}

		$object = function_exists( 'get_role' ) ? get_role( $role ) : null;
		if ( ! $object || empty( $object->capabilities ) ) {
			return false;
		}

		foreach ( self::DANGEROUS_CAPS as $cap ) {
			if ( ! empty( $object->capabilities[ $cap ] ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @param mixed $new_value
	 * @param mixed $old_value
	 */
	public static function filter_default_role( $new_value, $old_value ) {
		if ( ! self::is_dangerous( $new_value ) ) {
			return $new_value;
		}

		if ( function_exists( 'add_settings_error' ) ) {
			add_settings_error(
				'default_role',
				'wpasb_default_role',
				__( 'Admin Speedboost & Security: that role can manage the site or its users, so it cannot be the default role for new users. The previous role was kept.', 'wp-admin-speedboost' )
			);
		}

		if ( ! self::is_dangerous( $old_value ) ) {
			return $old_value;
		}

		return get_role( 'subscriber' ) ? 'subscriber' : $old_value;
	}

	public static function notice() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$role = (string) get_option( 'default_role' );
		if ( ! self::is_dangerous( $role ) ) {
			return;
		}

		$message = get_option( 'users_can_register' )
			/* translators: %s: role name */
			? __( 'Admin Speedboost & Security: anyone who registers on this site gets the %s role, which can manage the site or its users. Change "New User Default Role" under Settings > General now.', 'wp-admin-speedboost' )
			/* translators: %s: role name */
			: __( 'Admin Speedboost & Security: the "New User Default Role" is %s, which can manage the site or its users. Change it under Settings > General before you open registration.', 'wp-admin-speedboost' );

		printf(
			'<div class="notice notice-error"><p>%s</p></div>',
			sprintf( esc_html( $message ), '<strong>' . esc_html( translate_user_role( wp_roles()->role_names[ $role ] ?? $role ) ) . '</strong>' )
		);
	}
}
