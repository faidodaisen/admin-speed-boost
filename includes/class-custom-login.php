<?php
/**
 * Custom Login Page.
 *
 * Puts the login form in a left column, with the site logo above it, and an
 * image on the right. It only adds CSS: a stylesheet plus an inline block with
 * the image URL.
 *
 * Functions live here because a module file can be included more than once.
 *
 * @package FD_Admin_Speedboost
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPASB_Custom_Login {

	/** Attachment ID of the admin-chosen splash image. 0 = use bundled default. */
	const OPT_SPLASH = 'wpasb_login_splash_id';

	public function __construct() {
		add_action( 'login_enqueue_scripts', [ $this, 'enqueue' ] );
		add_filter( 'login_headerurl', [ $this, 'header_url' ] );
		add_filter( 'login_headertext', [ $this, 'header_text' ] );
		add_filter( 'login_body_class', [ $this, 'body_class' ] );
		add_filter( 'login_message', [ $this, 'branding' ] );

		// The centered language switcher sits under the form and clashes with the
		// split-screen layout. Hide it. Admins can still switch UI language under
		// Users > Profile.
		add_filter( 'login_display_language_dropdown', '__return_false' );
	}

	/**
	 * Bundled fallback shipped with the plugin. Used when no image is chosen or
	 * the chosen attachment has been deleted.
	 */
	public static function default_splash_url() {
		/**
		 * URL of the splash image used until one is chosen.
		 *
		 * @param string $url Image URL.
		 */
		return (string) apply_filters( 'wpasb_default_splash_url', WPASB_URL . 'assets/login/splash-default.svg' );
	}

	public function splash_url() {
		$id = (int) get_option( self::OPT_SPLASH, 0 );

		if ( $id > 0 ) {
			$url = wp_get_attachment_image_url( $id, 'full' );
			if ( $url ) {
				return $url;
			}
		}

		return self::default_splash_url();
	}

	/**
	 * The site logo that replaces the WordPress logo. Prefers the theme's custom
	 * logo, then the site icon. Empty string means "no image, fall back to the
	 * site name as text".
	 */
	public function logo_url() {
		$custom_logo_id = (int) get_theme_mod( 'custom_logo' );
		if ( $custom_logo_id > 0 ) {
			$url = wp_get_attachment_image_url( $custom_logo_id, 'full' );
			if ( $url ) {
				return $url;
			}
		}

		if ( function_exists( 'get_site_icon_url' ) ) {
			$icon = get_site_icon_url( 192 );
			if ( $icon ) {
				return $icon;
			}
		}

		return '';
	}

	public function header_url() {
		return home_url( '/' );
	}

	public function header_text() {
		return get_bloginfo( 'name', 'display' );
	}

	/**
	 * Branding block printed above the form: a compact logo lockup (logo, site
	 * title, tagline) followed by a heading that names the current task.
	 *
	 * Rendered through the login_message filter. That filter runs inside
	 * login_header(), which fires on every login action, so the branding shows on
	 * the login, lost-password and reset screens alike. $message carries any
	 * existing notice and must be preserved.
	 */
	public function branding( $message ) {
		$logo    = $this->logo_url();
		$title   = get_bloginfo( 'name', 'display' );
		$tagline = get_bloginfo( 'description', 'display' );

		ob_start();
		?>
		<div class="wpasb-brand">
			<?php if ( $logo ) : ?>
				<span class="wpasb-brand-mark">
					<img class="wpasb-brand-logo" src="<?php echo esc_url( $logo ); ?>" alt="<?php echo esc_attr( $title ); ?>">
				</span>
			<?php endif; ?>
			<span class="wpasb-brand-text">
				<?php if ( $title ) : ?>
					<span class="wpasb-brand-title"><?php echo esc_html( $title ); ?></span>
				<?php endif; ?>
				<?php if ( $tagline ) : ?>
					<span class="wpasb-brand-tagline"><?php echo esc_html( $tagline ); ?></span>
				<?php endif; ?>
			</span>
		</div>
		<?php
		$heading = $this->heading();
		if ( $heading ) :
			?>
			<div class="wpasb-head">
				<h2 class="wpasb-head-title"><?php echo esc_html( $heading['title'] ); ?></h2>
				<p class="wpasb-head-sub"><?php echo esc_html( $heading['sub'] ); ?></p>
			</div>
			<?php
		endif;

		return ob_get_clean() . $message;
	}

	/**
	 * Heading for the current login screen.
	 *
	 * @return array{title:string, sub:string}|null
	 */
	private function heading() {
		$action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : 'login';

		switch ( $action ) {
			case 'lostpassword':
			case 'retrievepassword':
				return [
					'title' => __( 'Reset your password', 'fd-admin-speedboost' ),
					'sub'   => __( 'Enter your username or email and we will send you a reset link.', 'fd-admin-speedboost' ),
				];

			case 'rp':
			case 'resetpass':
				return [
					'title' => __( 'Choose a new password', 'fd-admin-speedboost' ),
					'sub'   => __( 'Pick a strong password you have not used here before.', 'fd-admin-speedboost' ),
				];

			case 'register':
				return [
					'title' => __( 'Create your account', 'fd-admin-speedboost' ),
					'sub'   => __( 'Register to get access to this site.', 'fd-admin-speedboost' ),
				];

			case 'login':
				return [
					'title' => __( 'Welcome back', 'fd-admin-speedboost' ),
					'sub'   => __( 'Sign in to continue to your dashboard.', 'fd-admin-speedboost' ),
				];
		}

		// Any other action (postpass, confirmaction, logout interstitials) keeps
		// the lockup but skips a heading that might not describe what is shown.
		return null;
	}

	public function body_class( $classes ) {
		if ( ! is_array( $classes ) ) {
			$classes = [];
		}
		$classes[] = 'wpasb-custom-login';
		return $classes;
	}

	public function enqueue() {
		wp_enqueue_style(
			'wpasb-login',
			WPASB_URL . 'assets/login/login.css',
			[ 'login' ],
			WPASB_VERSION
		);

		$splash = $this->css_url( $this->splash_url() );

		// The default h1 logo is hidden by CSS in favour of the branding block
		// printed via login_message, so only the splash needs an inline URL here.
		$css = ".wpasb-custom-login::before{background-image:url('" . $splash . "');}";

		wp_add_inline_style( 'wpasb-login', $css );
	}

	/**
	 * Makes a URL safe inside a single-quoted CSS url(). esc_url_raw() leaves
	 * quotes, parentheses and backslashes as they are, and those could end the
	 * string early.
	 */
	private function css_url( $url ) {
		$url = esc_url_raw( (string) $url );

		return strtr(
			$url,
			[
				'\\' => '%5C',
				"'"  => '%27',
				'"'  => '%22',
				'('  => '%28',
				')'  => '%29',
			]
		);
	}
}

/**
 * Module entry point. Guarded so repeated module includes never double-bind.
 */
function wpasb_custom_login_init() {
	static $instance = null;

	if ( null === $instance ) {
		$instance = new WPASB_Custom_Login();
	}

	return $instance;
}
