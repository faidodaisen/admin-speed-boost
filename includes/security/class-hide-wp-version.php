<?php
/**
 * Hide WP Version (S4).
 *
 * Removes the generator tag (page head and feeds) and replaces the WordPress
 * version in core asset URLs (?ver=7.1.3) with a short hash of the version
 * and the site's salt. The hash still changes on every WordPress update, so
 * browsers fetch fresh core scripts after an update; only the readable
 * version is gone. Set once per request when the script registries are built,
 * not per asset.
 *
 * @package WP_Admin_Speedboost
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPASB_Hide_WP_Version {

	public static function boot() {
		add_filter( 'the_generator', '__return_empty_string', 99 );

		// Core sets default_version on these same actions at priority 10.
		add_action( 'wp_default_scripts', [ __CLASS__, 'mask' ], 11 );
		add_action( 'wp_default_styles', [ __CLASS__, 'mask' ], 11 );

		// The emoji loader builds its URL from the version directly instead of
		// going through the script registry.
		add_filter( 'script_loader_src', [ __CLASS__, 'mask_emoji_src' ], 10, 2 );
	}

	/**
	 * @param string $src
	 * @param string $handle
	 */
	public static function mask_emoji_src( $src, $handle = '' ) {
		if ( 'concatemoji' !== $handle || ! is_string( $src ) || empty( $GLOBALS['wp_version'] ) ) {
			return $src;
		}

		return str_replace( 'ver=' . $GLOBALS['wp_version'], 'ver=' . self::token(), $src );
	}

	/**
	 * @param string $version WordPress version.
	 * @param string $salt    Site secret.
	 */
	public static function token( $version = null, $salt = null ) {
		if ( null === $version ) {
			$version = isset( $GLOBALS['wp_version'] ) ? (string) $GLOBALS['wp_version'] : '';
		}
		if ( null === $salt ) {
			$salt = function_exists( 'wp_salt' ) ? wp_salt( 'auth' ) : ABSPATH;
		}

		return substr( md5( $version . $salt ), 0, 8 );
	}

	/**
	 * @param WP_Scripts|WP_Styles $deps
	 */
	public static function mask( $deps ) {
		if ( is_object( $deps ) && property_exists( $deps, 'default_version' ) ) {
			$deps->default_version = self::token();
		}
	}
}
