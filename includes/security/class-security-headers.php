<?php
/**
 * Security Headers (S6).
 *
 * Front end only: WordPress already sends X-Frame-Options on wp-admin and the
 * login page (send_frame_options_header), and `send_headers` does not fire
 * there, so nothing is sent twice. No Content-Security-Policy: a wrong one
 * breaks themes and plugins silently.
 *
 * @package WP_Admin_Speedboost
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once WPASB_DIR . 'includes/security/class-security.php';

class WPASB_Security_Headers {

	public static function boot() {
		add_action( 'send_headers', [ __CLASS__, 'send' ], 99 );
	}

	/**
	 * Headers for a request. Pure, for tests.
	 *
	 * @param bool $embed Post embed (?embed=true), which other sites frame.
	 * @param bool $ssl   HTTPS request.
	 * @param bool $hsts  HSTS option on.
	 * @return array<string,string>
	 */
	public static function headers( $embed, $ssl, $hsts ) {
		$headers = [
			'X-Content-Type-Options' => 'nosniff',
			'X-Frame-Options'        => 'SAMEORIGIN',
			'Referrer-Policy'        => 'strict-origin-when-cross-origin',
			'Permissions-Policy'     => 'camera=(), microphone=(), geolocation=()',
		];

		// Embeds exist to be framed by other sites.
		if ( $embed ) {
			unset( $headers['X-Frame-Options'] );
		}

		// Only over HTTPS: browsers ignore it on HTTP, and a site that is not
		// fully on HTTPS must not opt in. No includeSubDomains / preload.
		if ( $hsts && $ssl ) {
			$headers['Strict-Transport-Security'] = 'max-age=31536000';
		}

		return $headers;
	}

	/**
	 * @param WP $wp
	 */
	public static function send( $wp = null ) {
		if ( headers_sent() ) {
			return;
		}

		$settings = WPASB_Security::settings();
		$embed    = is_object( $wp ) && ! empty( $wp->query_vars['embed'] );

		/**
		 * Front-end security headers. Return an empty value for a key to drop
		 * that header.
		 *
		 * @param array<string,string> $headers
		 */
		$headers = apply_filters( 'wpasb_security_headers', self::headers( $embed, is_ssl(), ! empty( $settings['hsts'] ) ) );

		if ( ! is_array( $headers ) ) {
			return;
		}

		// Respect a header another plugin or the theme already set.
		$sent = [];
		foreach ( headers_list() as $line ) {
			$sent[ strtolower( trim( strtok( $line, ':' ) ) ) ] = true;
		}

		foreach ( $headers as $name => $value ) {
			$name  = preg_replace( '/[^A-Za-z0-9-]/', '', (string) $name );
			$value = str_replace( [ "\r", "\n" ], '', (string) $value );

			if ( '' === $name || '' === $value || isset( $sent[ strtolower( $name ) ] ) ) {
				continue;
			}

			header( $name . ': ' . $value );
		}
	}
}
