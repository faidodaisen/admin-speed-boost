<?php
/**
 * Translatable module labels.
 *
 * Module files are discovered on `plugins_loaded`, which is earlier than `init`.
 * Calling __() there triggers the WP 6.7+ "_load_textdomain_just_in_time was
 * called incorrectly" notice. So module files carry plain English strings and the
 * translated copy lives here, resolved lazily only when the settings page renders
 * (well after `init`).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * @return array<string, array{name:string, description:string}>
 */
function wpasb_module_labels() {
	return [
		'heartbeat'             => [
			'name'        => __( 'Heartbeat Throttle', 'wp-admin-speedboost' ),
			'description' => __( 'Throttle admin-ajax heartbeat to 60s and disable it on screens that do not need it. The post editor and post list keep heartbeat so autosave and post locking still work.', 'wp-admin-speedboost' ),
		],
		'dashboard-widgets'     => [
			'name'        => __( 'Dashboard Widget Cleanup', 'wp-admin-speedboost' ),
			'description' => __( 'Remove WP news, Site Health, and known vendor widgets that fire HTTP probes on dashboard load.', 'wp-admin-speedboost' ),
		],
		'emoji-oembed'          => [
			'name'        => __( 'Disable Emoji & oEmbed', 'wp-admin-speedboost' ),
			'description' => __( 'Strip the WP emoji loader and front-end oEmbed discovery. The block editor keeps wp-embed so embed blocks still render in admin.', 'wp-admin-speedboost' ),
		],
		'rest-lockdown'         => [
			'name'        => __( 'REST API User Lockdown', 'wp-admin-speedboost' ),
			'description' => __( 'Block /wp-json/wp/v2/users for unauthenticated requests. Stops user enumeration without breaking logged-in editors or authenticated integrations.', 'wp-admin-speedboost' ),
		],
		'jquery-migrate'        => [
			'name'        => __( 'Disable jQuery Migrate (Frontend)', 'wp-admin-speedboost' ),
			'description' => __( 'Drop the jquery-migrate dependency on the public site. Admin and the customizer keep it. Disable this module if an old theme or plugin relies on removed jQuery APIs.', 'wp-admin-speedboost' ),
		],
		'disable-comments'      => [
			'name'        => __( 'Disable Comments Site-Wide', 'wp-admin-speedboost' ),
			'description' => __( 'Strip comments from every post type, hide the Comments admin area, drop comment REST routes, and kill the comment feed and pingbacks. Use for institutional or business sites.', 'wp-admin-speedboost' ),
		],
		'site-health-prune'     => [
			'name'        => __( 'Site Health Probe Prune', 'wp-admin-speedboost' ),
			'description' => __( 'Remove async HTTP probes (loopback, WordPress.org, background updates) that fire on Site Health loads. Direct security and PHP tests are kept.', 'wp-admin-speedboost' ),
		],
		'admin-bar-prune'       => [
			'name'        => __( 'Admin Bar Cleanup', 'wp-admin-speedboost' ),
			'description' => __( 'Remove the WP logo, Comments shortcut, and Updates icon from the admin bar.', 'wp-admin-speedboost' ),
		],
		'lazy-gravatars'        => [
			'name'        => __( 'Lazy-Load Gravatars', 'wp-admin-speedboost' ),
			'description' => __( 'Add loading="lazy" and decoding="async" to Gravatar img tags that do not already declare them. Defers external image fetches.', 'wp-admin-speedboost' ),
		],
		'disable-app-passwords' => [
			'name'        => __( 'Disable Application Passwords', 'wp-admin-speedboost' ),
			'description' => __( 'Hide the Application Passwords UI on user profiles. Leave this OFF if you use the REST API, Jetpack, or any app that authenticates with an application password.', 'wp-admin-speedboost' ),
		],
		'vendor-notices-hide'   => [
			'name'        => __( 'Hide Vendor Promo Notices', 'wp-admin-speedboost' ),
			'description' => __( 'Suppress non-critical promo notices from common plugins. Error notices, the Updates screen, and Site Health stay untouched.', 'wp-admin-speedboost' ),
		],
		'imagick-nag-silence'   => [
			'name'        => __( 'Silence Imagick Site Health Nag', 'wp-admin-speedboost' ),
			'description' => __( 'Remove the "Imagick not installed" recommendation from Site Health when GD is available. GD ships with PHP and handles every core image operation.', 'wp-admin-speedboost' ),
		],
		'classic-editor'        => [
			'name'        => __( 'Enable Classic Editor', 'wp-admin-speedboost' ),
			'description' => __( 'Use the classic TinyMCE editor instead of the block editor for posts, pages and widgets. Turn this OFF if your content relies on Gutenberg blocks.', 'wp-admin-speedboost' ),
		],
		'disable-xmlrpc'        => [
			'name'        => __( 'Disable XML-RPC', 'wp-admin-speedboost' ),
			'description' => __( 'Turn off xmlrpc.php, pingbacks and the RSD link. Blocks a common brute-force and DDoS amplification target. Turn this OFF if you use the WordPress mobile app, Jetpack, or a remote publishing client.', 'wp-admin-speedboost' ),
		],
		'duplicate-post'        => [
			'name'        => __( 'Duplicate Page & Post', 'wp-admin-speedboost' ),
			'description' => __( 'Adds a Duplicate link to every post, page and custom post type list, plus a "Copy to a new draft" button in the editor. The copy carries content, taxonomies and custom fields, and is always saved as a draft.', 'wp-admin-speedboost' ),
		],
		'hide-login'            => [
			'name'        => __( 'Hide Login URL', 'wp-admin-speedboost' ),
			'description' => __( 'Move wp-login.php to a custom slug and send logged-out visitors hitting wp-admin or wp-login.php to a 404. Set the slug in the Login URL field below. Bookmark the new URL before you save.', 'wp-admin-speedboost' ),
		],
		'admin-menu-editor'     => [
			'name'        => __( 'Admin Menu Editor', 'wp-admin-speedboost' ),
			'description' => __( 'Hide items from the wp-admin sidebar and block the pages behind them, for everyone except administrators. Pick the items under Speedboost > Admin Menu. This hides menus and pages, it does not remove user capabilities.', 'wp-admin-speedboost' ),
		],
		'custom-login'          => [
			'name'        => __( 'Custom Login Page', 'wp-admin-speedboost' ),
			'description' => __( 'Restyle wp-login.php into a split-screen layout: login form on the left with your site logo, a splash image on the right. Choose the splash image below. A bundled image is used until you pick one.', 'wp-admin-speedboost' ),
		],
		'login-limiter'         => [
			'name'        => __( 'Login Attempt Limiter', 'wp-admin-speedboost' ),
			'description' => __( 'Lock out an IP and username after 5 failed logins in 15 minutes, for 15 minutes; the 4th lockout in a day lasts 24 hours. Covers wp-login.php, the hidden login URL, WooCommerce, XML-RPC and application passwords. Locked attempts are refused before the password is checked.', 'wp-admin-speedboost' ),
		],
		'user-enum-block'       => [
			'name'        => __( 'Block User Enumeration', 'wp-admin-speedboost' ),
			'description' => __( 'Stop logged-out visitors discovering usernames: ?author=N returns a 404, the users sitemap and oEmbed author fields are removed, and login and lost-password messages no longer say whether an account exists.', 'wp-admin-speedboost' ),
		],
		'disable-file-editor'   => [
			'name'        => __( 'Disable File Editor', 'wp-admin-speedboost' ),
			'description' => __( 'Remove the theme and plugin file editors from wp-admin, so a stolen admin login cannot be used to edit PHP files. Same as DISALLOW_FILE_EDIT in wp-config.php.', 'wp-admin-speedboost' ),
		],
		'hide-wp-version'       => [
			'name'        => __( 'Hide WordPress Version', 'wp-admin-speedboost' ),
			'description' => __( 'Remove the generator tag and replace the WordPress version in core asset URLs with a short hash. The hash changes on every WordPress update, so browser caches still refresh.', 'wp-admin-speedboost' ),
		],
		'registration-guard'    => [
			'name'        => __( 'Registration Guard', 'wp-admin-speedboost' ),
			'description' => __( 'Refuse to save Administrator, or any role that can manage options or users, as the default role for new users, and warn if it is already set.', 'wp-admin-speedboost' ),
		],
		'security-headers'      => [
			'name'        => __( 'Security Headers', 'wp-admin-speedboost' ),
			'description' => __( 'Send X-Content-Type-Options, X-Frame-Options, Referrer-Policy and a minimal Permissions-Policy on the public site. HSTS is optional and only sent over HTTPS. No Content-Security-Policy.', 'wp-admin-speedboost' ),
		],
	];
}
