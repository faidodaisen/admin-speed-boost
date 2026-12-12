<?php
/**
 * Block User Enumeration (S2).
 *
 * Closes the usual ways a logged-out visitor learns usernames:
 * ?author=N, the users sitemap, author fields in oEmbed responses, and login
 * or lost-password messages that say whether an account exists. Optionally
 * 404s author archives as well, since /author/<nicename>/ often equals the
 * login name.
 *
 * Every callback returns at once unless the request is the one it targets, so
 * ordinary page views run no extra query.
 *
 * @package WP_Admin_Speedboost
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once WPASB_DIR . 'includes/security/class-security.php';

class WPASB_User_Enum {

	public static function boot() {
		add_filter( 'request', [ __CLASS__, 'filter_request' ], 1 );
		add_filter( 'wp_sitemaps_add_provider', [ __CLASS__, 'drop_users_sitemap' ], 10, 2 );
		add_filter( 'oembed_response_data', [ __CLASS__, 'strip_oembed_author' ], 20 );
		add_filter( 'authenticate', [ __CLASS__, 'generic_login_error' ], 100 );
		add_action( 'lostpassword_post', [ __CLASS__, 'generic_lost_password' ], 999, 2 );
	}

	/**
	 * ?author=N for logged-out visitors becomes a 404, and so do author
	 * archives when that option is on.
	 *
	 * @param array $query_vars
	 */
	public static function filter_request( $query_vars ) {
		if ( is_admin() || ! is_array( $query_vars ) ) {
			return $query_vars;
		}

		// phpcs:ignore WordPress.Security.NonceVerification -- read-only routing check.
		$probe = isset( $_GET['author'] ) || isset( $_POST['author'] );

		if ( ! $probe ) {
			$settings = WPASB_Security::settings();
			$probe    = ! empty( $settings['author_archives'] )
				&& ( ! empty( $query_vars['author'] ) || ! empty( $query_vars['author_name'] ) );
		}

		if ( ! $probe || is_user_logged_in() ) {
			return $query_vars;
		}

		return [ 'error' => '404' ];
	}

	public static function drop_users_sitemap( $provider, $name ) {
		return 'users' === $name ? false : $provider;
	}

	public static function strip_oembed_author( $data ) {
		if ( is_array( $data ) ) {
			unset( $data['author_name'], $data['author_url'] );
		}

		return $data;
	}

	/**
	 * "Unknown username", "Unknown email" and "wrong password for <user>"
	 * become one message under one error code, so the login form also behaves
	 * the same (core keeps the username field filled only for
	 * incorrect_password).
	 *
	 * @param WP_User|WP_Error|null $user
	 */
	public static function generic_login_error( $user ) {
		if ( ! is_wp_error( $user ) ) {
			return $user;
		}

		if ( ! array_intersect( $user->get_error_codes(), [ 'invalid_username', 'invalid_email', 'incorrect_password' ] ) ) {
			return $user;
		}

		return new WP_Error(
			'incorrect_password',
			sprintf(
				/* translators: %s: lost password URL */
				__( '<strong>Error:</strong> The username, email address or password you entered is incorrect. <a href="%s">Lost your password?</a>', 'wp-admin-speedboost' ),
				esc_url( wp_lostpassword_url() )
			)
		);
	}

	/**
	 * A reset request for an account that does not exist ends exactly like one
	 * that does: the "check your email" page.
	 *
	 * @param WP_Error      $errors
	 * @param WP_User|false $user_data
	 */
	public static function generic_lost_password( $errors, $user_data ) {
		if ( $user_data || ! $errors instanceof WP_Error ) {
			return;
		}

		// Any other error (empty field, plugin captcha) is shown as usual.
		if ( array_diff( $errors->get_error_codes(), [ 'invalid_email' ] ) ) {
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification -- the form handler that called us verified it.
		if ( isset( $_POST['wc_reset_password'] ) && function_exists( 'wc_get_account_endpoint_url' ) ) {
			wp_safe_redirect( add_query_arg( 'reset-link-sent', 'true', wc_get_account_endpoint_url( 'lost-password' ) ) );
			exit;
		}

		if ( isset( $GLOBALS['pagenow'] ) && 'wp-login.php' === $GLOBALS['pagenow'] ) {
			$redirect_to = ! empty( $_REQUEST['redirect_to'] ) ? wp_unslash( $_REQUEST['redirect_to'] ) : 'wp-login.php?checkemail=confirm'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			wp_safe_redirect( $redirect_to );
			exit;
		}
		// phpcs:enable
	}
}
