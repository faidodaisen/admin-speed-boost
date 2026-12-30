<?php
/**
 * Hide Login URL.
 *
 * wp-login.php answers 404 and the login form opens on an address the site
 * owner picks. wp-admin sends logged-out visitors to a second address, so
 * nothing they try points at the form.
 *
 * @package FD_Admin_Speedboost
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPASB_Hide_Login {

	const OPT_SLUG     = 'wpasb_login_slug';
	const OPT_REDIRECT = 'wpasb_login_redirect';

	/**
	 * What this request gets: 'form', 'missing', 'signup', or '' for a request
	 * this module leaves alone.
	 *
	 * @var string
	 */
	private $answer = '';

	/** @var int Site whose settings were loaded. */
	private $blog_id;

	public function __construct() {
		$this->blog_id = get_current_blog_id();

		// Late, so translation plugins have already filtered home_url().
		add_action( 'plugins_loaded', [ $this, 'route' ], PHP_INT_MAX );
		add_action( 'wp_loaded', [ $this, 'respond' ] );

		add_filter( 'site_url', [ $this, 'site_url' ], 10, 4 );
		add_filter( 'network_site_url', [ $this, 'network_site_url' ], 10, 2 );
		add_filter( 'login_url', [ $this, 'login_url' ] );
		add_filter( 'wp_redirect', [ $this, 'redirect_location' ] );
		add_filter( 'user_request_action_email_content', [ $this, 'privacy_email' ], 10, 2 );

		// A page saved later must not take the login address.
		add_filter( 'wp_unique_post_slug_is_bad_hierarchical_slug', [ $this, 'reserve_slug' ], 10, 2 );
		add_filter( 'wp_unique_post_slug_is_bad_flat_slug', [ $this, 'reserve_slug' ], 10, 2 );

		// Core answers /login and /admin with a redirect to the login form.
		remove_action( 'template_redirect', 'wp_redirect_admin_locations', 1000 );
	}

	/* ------------------------------------------------------------ settings */

	/** Used when the module is on but no slug was ever saved. */
	public static function default_slug() {
		return 'login';
	}

	/**
	 * Fills the settings field until a slug is saved, so nobody ends up on the
	 * first address a bot would try.
	 */
	public static function suggested_slug() {
		return 'login-' . strtolower( wp_generate_password( 8, false ) );
	}

	public static function default_redirect() {
		return '404';
	}

	private static function saved( $option, $fallback ) {
		$value = get_option( $option );

		return is_string( $value ) && '' !== trim( $value ) ? trim( $value ) : $fallback;
	}

	public static function slug() {
		return self::saved( self::OPT_SLUG, self::default_slug() );
	}

	/**
	 * Everything in front of a slug: https://example.com/ or, on sites that
	 * cannot serve /my-page/ style addresses, https://example.com/?
	 */
	public static function url_prefix() {
		return home_url( '/' ) . ( self::has_pretty_urls() ? '' : '?' );
	}

	private static function has_pretty_urls() {
		$structure = (string) get_option( 'permalink_structure' );

		return '' !== $structure && 0 !== strpos( $structure, '/index.php' );
	}

	private static function url_for( $slug ) {
		$slash = self::has_pretty_urls() && '/' === substr( (string) get_option( 'permalink_structure' ), -1 );

		return self::url_prefix() . $slug . ( $slash ? '/' : '' );
	}

	/** Where logged-out visitors to wp-admin are sent. */
	private static function decoy_url() {
		return self::url_for( self::saved( self::OPT_REDIRECT, self::default_redirect() ) );
	}

	public function reserve_slug( $is_bad, $slug ) {
		return $is_bad || self::slug() === $slug;
	}

	/**
	 * Slugs WordPress uses itself: query vars, feeds and rewrite bases.
	 *
	 * @return string[]
	 */
	private static function reserved_slugs() {
		global $wp, $wp_rewrite;

		$slugs = [
			'404', 'admin', 'dashboard', 'category', 'tag', 'comments', 'trackback',
			'rdf', 'rss', 'rss2', 'atom', 'xmlrpc', 'xmlrpc-php', 'index-php',
			'robots-txt', 'favicon-ico', 'sitemap-xml',
			rest_get_url_prefix(),
			get_option( 'category_base' ),
			get_option( 'tag_base' ),
			$wp_rewrite->author_base,
			$wp_rewrite->search_base,
			$wp_rewrite->comments_base,
			$wp_rewrite->pagination_base,
		];

		$public = array_merge(
			get_post_types( [ 'public' => true ], 'objects' ),
			get_taxonomies( [ 'public' => true ], 'objects' )
		);

		foreach ( $public as $object ) {
			if ( is_array( $object->rewrite ) && isset( $object->rewrite['slug'] ) ) {
				$slugs[] = $object->rewrite['slug'];
			}
			if ( isset( $object->has_archive ) && is_string( $object->has_archive ) ) {
				$slugs[] = $object->has_archive;
			}
		}

		return array_merge( $slugs, $wp->public_query_vars, $wp->private_query_vars );
	}

	/**
	 * Why a slug cannot be the login address.
	 *
	 * @param string $slug Sanitized slug.
	 * @return string 'reserved', 'in_use', or '' when it is fine.
	 */
	public static function slug_problem( $slug ) {
		if ( 0 === strpos( $slug, 'wp-' ) || false !== strpos( $slug, 'wp-login' )
			|| in_array( $slug, self::reserved_slugs(), true ) ) {
			return 'reserved';
		}

		// A real file or folder in the web root is served before WordPress runs.
		if ( file_exists( ABSPATH . $slug ) ) {
			return 'in_use';
		}

		$types = array_diff( get_post_types( [ 'public' => true ] ), [ 'attachment' ] );

		return get_page_by_path( $slug, OBJECT, array_values( $types ) ) ? 'in_use' : '';
	}

	/* ------------------------------------------------------------- request */

	/**
	 * Decides what the request gets before other plugins look at $pagenow.
	 */
	public function route() {
		global $pagenow;

		// The file PHP is running, whatever the address looked like.
		$file    = isset( $_SERVER['SCRIPT_FILENAME'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SCRIPT_FILENAME'] ) ) : '';
		$running = [ $pagenow, strtolower( wp_basename( $file ) ) ];

		if ( in_array( 'wp-login.php', $running, true ) ) {
			if ( ! $this->is_postpass_request() && ! $this->is_privacy_confirmation() ) {
				$this->answer = 'missing';
				$pagenow      = 'index.php'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride -- the visitor gets a 404, not the login screen.
			}
		} elseif ( ! is_multisite() && array_intersect( [ 'wp-signup.php', 'wp-activate.php' ], $running ) ) {
			$this->answer = 'signup';
		} elseif ( 'index.php' === $pagenow && ! is_admin() && $this->is_login_address() ) {
			$this->answer = 'form';
			$pagenow      = 'wp-login.php'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride -- plugins check it to recognise the login screen.

			// is_login() looks for the script name inside wp_login_url().
			$_SERVER['SCRIPT_NAME'] = self::slug();
		}
	}

	private function is_login_address() {
		$slug = rawurldecode( self::slug() );

		if ( ! self::has_pretty_urls() ) {
			return isset( $_GET[ $slug ] ) && '' === $_GET[ $slug ]; // phpcs:ignore WordPress.Security.NonceVerification -- only picks which page to show.
		}

		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$path = self::path_of( $uri );

		// Both forms, because a translation plugin may add /fr/ to home_url().
		return self::path_of( home_url( '/' ) ) . '/' . $slug === $path
			|| self::path_of( get_option( 'home' ) ) . '/' . $slug === $path;
	}

	private static function path_of( $url ) {
		return untrailingslashit( rawurldecode( (string) wp_parse_url( $url, PHP_URL_PATH ) ) );
	}

	/**
	 * The form on a password-protected post, which posts to wp-login.php.
	 *
	 * $_GET['action'] alone is not enough: with ?action=postpass in the URL and
	 * action=login in the body, wp-login.php runs the login action, because
	 * WordPress builds $_REQUEST as array_merge( $_GET, $_POST ). ?key= and
	 * ?checkemail= override the action too.
	 */
	private function is_postpass_request() {
		// phpcs:disable WordPress.Security.NonceVerification -- only picks which page to show.
		return isset( $_GET['action'], $_REQUEST['action'], $_POST['post_password'] )
			&& 'postpass' === $_GET['action']
			&& 'postpass' === $_REQUEST['action']
			&& ! isset( $_POST['action'] )
			&& ! isset( $_GET['key'] )
			&& ! isset( $_GET['checkemail'] )
			&& is_string( $_POST['post_password'] );
		// phpcs:enable
	}

	/**
	 * The link in a "confirm your data request" email. The person who opens it
	 * may have no account, so it stays on wp-login.php and works only with the
	 * key from that email.
	 */
	private function is_privacy_confirmation() {
		// phpcs:disable WordPress.Security.NonceVerification -- the emailed key is the proof, a visitor from an email has no nonce.
		if ( ! empty( $_POST ) || ! isset( $_GET['action'], $_GET['request_id'], $_GET['confirm_key'] )
			|| 'confirmaction' !== $_GET['action'] || ! is_string( $_GET['confirm_key'] )
			|| isset( $_GET['key'] ) || isset( $_GET['checkemail'] ) ) {
			return false;
		}

		$valid = wp_validate_user_request_key( absint( $_GET['request_id'] ), sanitize_text_field( wp_unslash( $_GET['confirm_key'] ) ) );
		// phpcs:enable

		return ! is_wp_error( $valid );
	}

	public function respond() {
		if ( 'form' === $this->answer ) {
			$this->show_form();
		}

		/**
		 * Return true to keep wp-signup.php and wp-activate.php open. On a single
		 * site WordPress redirects both to the login form.
		 *
		 * @param bool $enable Default false.
		 */
		if ( 'missing' === $this->answer
			|| ( 'signup' === $this->answer && ! apply_filters( 'wpasb_hide_login_signup_enable', false ) ) ) {
			$this->show_404();
		}
	}

	private function show_form() {
		// wp-login.php expects to run in the global scope.
		global $action, $error, $errors, $interim_login, $user_login;

		// phpcs:disable WordPress.Security.NonceVerification -- a link to the login form carries no nonce.
		if ( is_user_logged_in() && empty( $_POST ) && ! isset( $_GET['action'] ) && ! isset( $_GET['reauth'] ) ) {
			$requested = isset( $_GET['redirect_to'] ) ? esc_url_raw( wp_unslash( $_GET['redirect_to'] ) ) : '';
			// phpcs:enable

			/**
			 * Where someone who is already logged in goes from the login address.
			 *
			 * @param string  $url       Dashboard URL.
			 * @param string  $requested The redirect_to parameter, if any.
			 * @param WP_User $user      Current user.
			 */
			wp_safe_redirect( apply_filters( 'wpasb_logged_in_redirect', admin_url(), $requested, wp_get_current_user() ) );
			exit;
		}

		require_once ABSPATH . 'wp-login.php';
		exit;
	}

	/**
	 * The theme's own 404 page.
	 */
	private function show_404() {
		// Loaded for templates that read these without declaring them global.
		global $wp, $wp_query, $wpdb, $post;

		if ( ! defined( 'WP_USE_THEMES' ) ) {
			define( 'WP_USE_THEMES', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- WordPress constant.
		}

		// Whatever the address asked for, the query is "not found".
		add_filter(
			'request',
			function () {
				return [ 'error' => '404' ];
			},
			PHP_INT_MAX
		);
		remove_action( 'template_redirect', 'redirect_canonical' );

		wp();
		require_once ABSPATH . WPINC . '/template-loader.php';
		exit;
	}

	/* ---------------------------------------------------------------- URLs */

	public function site_url( $url, $path, $scheme, $blog_id ) {
		return self::is_login_path( $path ) ? $this->swap_for_site( $url, $blog_id ? (int) $blog_id : get_current_blog_id() ) : $url;
	}

	public function network_site_url( $url, $path ) {
		return self::is_login_path( $path ) ? $this->swap_for_site( $url, get_current_blog_id() ) : $url;
	}

	private static function is_login_path( $path ) {
		return is_string( $path ) && 1 === preg_match( '#^/?wp-login\.php(\?|$)#', $path );
	}

	/**
	 * Another site in the network has its own address, or does not use this
	 * module at all.
	 */
	private function swap_for_site( $url, $blog_id ) {
		if ( $blog_id === $this->blog_id ) {
			return self::swap( $url );
		}

		switch_to_blog( $blog_id );

		$plugin  = plugin_basename( WPASB_FILE );
		$network = (array) get_site_option( 'active_sitewide_plugins', [] );
		$modules = (array) get_option( WPASB_OPTION, [] );

		if ( ! empty( $modules['hide-login'] )
			&& ( isset( $network[ $plugin ] ) || in_array( $plugin, (array) get_option( 'active_plugins', [] ), true ) ) ) {
			$url = self::swap( $url );
		}

		restore_current_blog();

		return $url;
	}

	/**
	 * Puts the login address in place of wp-login.php and keeps the query
	 * string exactly as it was.
	 */
	private static function swap( $url ) {
		list( $base, $query ) = array_pad( explode( '?', $url, 2 ), 2, '' );

		if ( false === strpos( $base, 'wp-login.php' ) || preg_match( '/(^|&)action=postpass(&|$)/', $query ) ) {
			return $url;
		}

		$scheme = wp_parse_url( $base, PHP_URL_SCHEME );
		$login  = set_url_scheme( self::url_for( self::slug() ), $scheme ? $scheme : 'relative' );

		if ( '' === $query ) {
			return $login;
		}

		return $login . ( false === strpos( $login, '?' ) ? '?' : '&' ) . $query;
	}

	/**
	 * auth_redirect() asks for this URL when a logged-out visitor opens
	 * wp-admin. That is the moment to hand out the other address.
	 */
	public function login_url( $url ) {
		global $pagenow;

		if ( did_action( 'wp' ) && is_404() ) {
			return home_url( '/' );
		}

		if ( is_user_logged_in() ) {
			return $url;
		}

		// Both serve the public site too, where a login link must work.
		$admin_screen = is_admin() && ! in_array( $pagenow, [ 'admin-ajax.php', 'admin-post.php' ], true );

		// Gravity Forms preview and print pages ask visitors to log in.
		$form_preview = isset( $_GET['gf_page'] ); // phpcs:ignore WordPress.Security.NonceVerification -- presence check only.

		return $admin_screen || $form_preview ? self::decoy_url() : $url;
	}

	/**
	 * Redirects written as a plain wp-login.php address.
	 */
	public function redirect_location( $location ) {
		$parts = wp_parse_url( (string) $location );

		if ( empty( $parts['path'] ) || 'wp-login.php' !== wp_basename( $parts['path'] ) ) {
			return $location;
		}

		if ( isset( $parts['host'] ) ) {
			$own = [
				wp_parse_url( home_url(), PHP_URL_HOST ),
				wp_parse_url( site_url(), PHP_URL_HOST ),
				wp_parse_url( network_home_url(), PHP_URL_HOST ),
			];

			if ( ! in_array( $parts['host'], $own, true ) ) {
				return $location;
			}
		}

		// The visitor chose this target, for example with redirect_to on the
		// comment form. Swapping it would tell them the address.
		if ( 'form' !== $this->answer && self::visitor_sent_login_url() ) {
			return $location;
		}

		return self::swap( $location );
	}

	private static function visitor_sent_login_url() {
		// phpcs:disable WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- only searched for a fixed string.
		$sent = http_build_query(
			[
				$_GET,
				$_POST,
				isset( $_SERVER['HTTP_REFERER'] ) ? $_SERVER['HTTP_REFERER'] : '',
			]
		);
		// phpcs:enable

		return false !== stripos( $sent, 'wp-login.php' );
	}

	/**
	 * Keeps the login address out of privacy request emails.
	 *
	 * @param string $content Email text with a ###CONFIRM_URL### placeholder.
	 * @param array  $data    Values for the placeholders.
	 */
	public function privacy_email( $content, $data ) {
		if ( empty( $data['confirm_url'] ) ) {
			return $content;
		}

		parse_str( (string) wp_parse_url( $data['confirm_url'], PHP_URL_QUERY ), $args );
		$args = array_intersect_key( $args, array_flip( [ 'action', 'request_id', 'confirm_key' ] ) );

		return str_replace(
			'###CONFIRM_URL###',
			esc_url_raw( add_query_arg( array_map( 'rawurlencode', $args ), site_url( '/' ) . 'wp-login.php' ) ),
			$content
		);
	}
}

/**
 * Starts the module unless another plugin already moves the login page.
 */
function wpasb_hide_login_init() {
	// For an admin who lost the address: one line in wp-config.php brings
	// wp-login.php back.
	if ( defined( 'WPASB_DISABLE_HIDE_LOGIN' ) && WPASB_DISABLE_HIDE_LOGIN ) {
		return;
	}

	if ( '' !== wpasb_hide_login_conflict() ) {
		add_action( 'admin_notices', 'wpasb_hide_login_conflict_notice' );
		return;
	}

	new WPASB_Hide_Login();
}

/**
 * Two plugins moving the login page at once can lock everyone out.
 *
 * @return string Plugin file of the other plugin, empty when there is none.
 */
function wpasb_hide_login_conflict() {
	return WPASB_Plugin::first_active( [ 'wps-hide-login/wps-hide-login.php', 'rename-wp-login/rename-wp-login.php' ] );
}

function wpasb_hide_login_conflict_notice() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	printf(
		'<div class="notice notice-warning"><p>%s</p></div>',
		sprintf(
			/* translators: %s: name of the other plugin */
			esc_html__( 'FD Admin Speedboost: the Hide Login URL module is off because %s is active. Deactivate that plugin to use the built-in module.', 'fd-admin-speedboost' ),
			'<strong>' . esc_html( WPASB_Plugin::plugin_name( wpasb_hide_login_conflict() ) ) . '</strong>'
		)
	);
}
