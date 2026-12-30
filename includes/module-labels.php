<?php
/**
 * Translatable module labels.
 *
 * Module files are discovered on `plugins_loaded`, before translations may load,
 * so they carry plain English strings. The translated copy lives here and is
 * resolved only when the settings page renders.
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
			'name'        => __( 'Heartbeat Throttle', 'fd-admin-speedboost' ),
			'description' => __( 'Set the heartbeat interval to 60 seconds and stop it on core screens that do not need it, such as the dashboard, Plugins and Settings. Editors, post lists and screens added by other plugins keep it, so autosave and edit locks still work.', 'fd-admin-speedboost' ),
		],
		'dashboard-widgets'     => [
			'name'        => __( 'Dashboard Widget Cleanup', 'fd-admin-speedboost' ),
			'description' => __( 'Remove WordPress news, Quick Draft and some widgets added by other plugins from the dashboard. Site Health stays.', 'fd-admin-speedboost' ),
		],
		'emoji-oembed'          => [
			'name'        => __( 'Disable Emoji & oEmbed', 'fd-admin-speedboost' ),
			'description' => __( 'Remove the emoji script and front-end oEmbed discovery. Embed blocks still work in the editor.', 'fd-admin-speedboost' ),
		],
		'rest-lockdown'         => [
			'name'        => __( 'REST API User Lockdown', 'fd-admin-speedboost' ),
			'description' => __( 'Refuse /wp-json/wp/v2/users to visitors who are not logged in, so bots cannot list your usernames there. Logged-in users and apps that sign in still get it.', 'fd-admin-speedboost' ),
		],
		'jquery-migrate'        => [
			'name'        => __( 'Disable jQuery Migrate (Frontend)', 'fd-admin-speedboost' ),
			'description' => __( 'Stop loading jquery-migrate on the public site. wp-admin and the Customizer keep it. Switch this back off if an old theme or plugin breaks.', 'fd-admin-speedboost' ),
		],
		'disable-comments'      => [
			'name'        => __( 'Disable Comments Site-Wide', 'fd-admin-speedboost' ),
			'description' => __( 'Turn off comments on every post type, along with the Comments screen, comment REST routes, the comment feed and pingbacks. For sites that never use comments.', 'fd-admin-speedboost' ),
		],
		'site-health-prune'     => [
			'name'        => __( 'Site Health Probe Prune', 'fd-admin-speedboost' ),
			'description' => __( 'Skip the loopback, WordPress.org and authorization header probes on the Site Health screen. The background update test and all direct tests stay.', 'fd-admin-speedboost' ),
		],
		'admin-bar-prune'       => [
			'name'        => __( 'Admin Bar Cleanup', 'fd-admin-speedboost' ),
			'description' => __( 'Remove the WordPress logo and Comments shortcut from the admin bar. The Updates icon stays.', 'fd-admin-speedboost' ),
		],
		'lazy-gravatars'        => [
			'name'        => __( 'Lazy-Load Gravatars', 'fd-admin-speedboost' ),
			'description' => __( 'Add loading="lazy" and decoding="async" to Gravatar images that do not have them yet, so they load only when needed.', 'fd-admin-speedboost' ),
		],
		'disable-app-passwords' => [
			'name'        => __( 'Disable Application Passwords', 'fd-admin-speedboost' ),
			'description' => __( 'Turn off application passwords and hide them on user profiles. Leave this off if you use the REST API, WP-CLI over HTTP, Jetpack, or any app that signs in with an application password.', 'fd-admin-speedboost' ),
		],
		'vendor-notices-hide'   => [
			'name'        => __( 'Hide Vendor Promo Notices', 'fd-admin-speedboost' ),
			'description' => __( 'Hide known promo notices from other plugins. Error notices and WordPress update notices stay visible.', 'fd-admin-speedboost' ),
		],
		'imagick-nag-silence'   => [
			'name'        => __( 'Silence Imagick Site Health Nag', 'fd-admin-speedboost' ),
			'description' => __( 'Remove the "Imagick not installed" advice from Site Health when GD is available. WordPress can do all its image work with GD.', 'fd-admin-speedboost' ),
		],
		'classic-editor'        => [
			'name'        => __( 'Enable Classic Editor', 'fd-admin-speedboost' ),
			'description' => __( 'Use the classic TinyMCE editor instead of the block editor for posts, pages and widgets. Leave this off if your content relies on Gutenberg blocks.', 'fd-admin-speedboost' ),
		],
		'disable-xmlrpc'        => [
			'name'        => __( 'Disable XML-RPC', 'fd-admin-speedboost' ),
			'description' => __( 'Turn off xmlrpc.php, pingbacks and the RSD link. Bots use xmlrpc.php to guess passwords and to attack other sites. Leave this off if you use the WordPress mobile app, Jetpack, or a remote publishing client.', 'fd-admin-speedboost' ),
		],
		'duplicate-post'        => [
			'name'        => __( 'Duplicate Page & Post', 'fd-admin-speedboost' ),
			'description' => __( 'Add a Duplicate link to every post, page and custom post type list, plus a "Copy to a new draft" button in the classic editor. The copy keeps the content, taxonomies and custom fields, and is always a draft.', 'fd-admin-speedboost' ),
		],
		'hide-login'            => [
			'name'        => __( 'Hide Login URL', 'fd-admin-speedboost' ),
			'description' => __( 'Open the login form on an address you choose. wp-login.php answers 404, and logged-out visitors to wp-admin are sent to the redirect path. Bookmark the new address before you sign out.', 'fd-admin-speedboost' ),
		],
		'admin-menu-editor'     => [
			'name'        => __( 'Admin Menu Editor', 'fd-admin-speedboost' ),
			'description' => __( 'Hide items from the wp-admin sidebar and block the pages behind them, for everyone except administrators. Pick the items under Speedboost > Admin Menu. User capabilities do not change. You can also widen the sidebar and give it your own colours there.', 'fd-admin-speedboost' ),
		],
		'custom-login'          => [
			'name'        => __( 'Custom Login Page', 'fd-admin-speedboost' ),
			'description' => __( 'Show the login form on the left, under your site logo, and an image on the right. Pick the image below. A built-in one is used until you do.', 'fd-admin-speedboost' ),
		],
		'login-limiter'         => [
			'name'        => __( 'Login Attempt Limiter', 'fd-admin-speedboost' ),
			'description' => __( 'Lock out an IP address and username after 5 failed logins in 15 minutes, for 15 minutes; the 4th lockout in a day lasts 24 hours. Covers wp-login.php, the hidden login URL, WooCommerce, XML-RPC and application passwords. Locked attempts are refused before the password is checked.', 'fd-admin-speedboost' ),
		],
		'user-enum-block'       => [
			'name'        => __( 'Block User Enumeration', 'fd-admin-speedboost' ),
			'description' => __( 'Stop logged-out visitors discovering usernames: ?author=N returns a 404, the users sitemap and oEmbed author fields are removed, and login and lost-password messages no longer say whether an account exists.', 'fd-admin-speedboost' ),
		],
		'disable-file-editor'   => [
			'name'        => __( 'Disable File Editor', 'fd-admin-speedboost' ),
			'description' => __( 'Remove the theme and plugin file editors from wp-admin, so a stolen admin login cannot be used to edit PHP files. Same as DISALLOW_FILE_EDIT in wp-config.php.', 'fd-admin-speedboost' ),
		],
		'hide-wp-version'       => [
			'name'        => __( 'Hide WordPress Version', 'fd-admin-speedboost' ),
			'description' => __( 'Remove the generator tag and replace the WordPress version in core asset URLs with a short hash. The hash changes on every WordPress update, so browser caches still refresh.', 'fd-admin-speedboost' ),
		],
		'registration-guard'    => [
			'name'        => __( 'Registration Guard', 'fd-admin-speedboost' ),
			'description' => __( 'Refuse to save Administrator, or any role that can manage options or users, as the default role for new users, and warn if it is already set.', 'fd-admin-speedboost' ),
		],
		'security-headers'      => [
			'name'        => __( 'Security Headers', 'fd-admin-speedboost' ),
			'description' => __( 'Send X-Content-Type-Options, X-Frame-Options, Referrer-Policy and a small Permissions-Policy on the public site. HSTS is optional and only sent over HTTPS. Content-Security-Policy is not included, because it has to be written for each site.', 'fd-admin-speedboost' ),
		],
	];
}
