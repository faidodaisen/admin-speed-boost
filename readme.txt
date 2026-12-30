=== FD Admin Speedboost ===
Contributors: fidodesign
Tags: admin, security, login, duplicate post, cleanup
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.12.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Hide wp-admin clutter, protect your login, duplicate posts and clean up the database. Every feature is a switch.

== Description ==

We build WordPress sites for clients and kept adding the same small fixes to each one: a login page bots can't find, fewer widgets on the dashboard, a Duplicate link. This plugin puts them on one settings page.

There are 24 modules. Each one is a switch, and a module that is off does not run. Only four are on when you activate the plugin: Heartbeat Throttle, Disable Emoji & oEmbed, Lazy-Load Gravatars and Duplicate Page & Post.

This is not a page cache, and it will not make a slow server fast. It cuts background requests and scripts you don't need.

It contacts no outside service and never writes to .htaccess or wp-config.php.

= Performance =

* Heartbeat Throttle (on): sets the heartbeat to 60 seconds and stops it on core screens that don't need it. Editors, post lists and other plugins' screens keep it, so autosave and edit locks still work.
* Disable Emoji & oEmbed (on): removes the emoji script and stylesheet and front-end oEmbed discovery.
* Lazy-Load Gravatars (on): adds loading and decoding attributes where they are missing.
* Disable jQuery Migrate: stops loading the compatibility script on the public site.

= Less clutter =

* Dashboard Widget Cleanup: removes WordPress news, Quick Draft and some widgets added by other plugins. Site Health stays.
* Site Health Probe Prune: skips the loopback, WordPress.org and authorization header tests. The other tests stay.
* Admin Bar Cleanup: removes the WordPress logo and the Comments shortcut. The Updates icon stays.
* Hide Vendor Promo Notices: hides known promo notices from other plugins. Error notices and WordPress update notices stay visible.
* Silence Imagick Site Health Nag: only when GD or Imagick is available.
* Admin Menu Editor: hide, rename and reorder menu items. The page behind a hidden item is blocked too. You can also widen the sidebar and change its colours.

= Login and security =

* Login Attempt Limiter: 5 failed logins for one username from one IP address within 15 minutes lock that pair for 15 minutes. The 4th lockout in a day lasts 24 hours. 20 failures from one address, whatever the username, lock the address. IPv6 visitors are counted per /64 network. It covers wp-login.php, the hidden login address, WooCommerce, XML-RPC and application passwords.
* Hide Login URL: opens the login form on an address you choose. wp-login.php answers 404.
* Block User Enumeration: stops logged-out visitors from finding usernames.
* REST API User Lockdown: refuses /wp-json/wp/v2/users to logged-out visitors.
* Disable XML-RPC: xmlrpc.php answers 403.
* Disable Application Passwords
* Disable File Editor
* Hide WordPress Version
* Registration Guard: refuses Administrator, or any role that can manage options or users, as the default role for new users.
* Security Headers: X-Content-Type-Options, X-Frame-Options, Referrer-Policy and a small Permissions-Policy on the public site. HSTS is optional.

= Editing =

* Duplicate Page & Post (on): a Duplicate link in every post list and a button in the classic editor. The copy is always a draft, and only users who can edit the original can make one.
* Enable Classic Editor
* Disable Comments Site-Wide
* Custom Login Page: your logo above the form and an image you pick beside it.

= Database cleanup =

Run a scan first. It only reads. You get a list of old revisions, expired transients and orphaned meta, with the records behind each number. Untick what you want to keep, confirm, and only then does it delete.

It never deletes anything that was added after the scan. It leaves autosaves alone, because they can hold text nobody has saved yet. Deleted rows are gone for good, so back up your database first.

= Using the login limiter behind a proxy =

The limiter counts attempts per visitor address, so it has to see the real one. Cloudflare is detected when an administrator visits the site, and the CF-Connecting-IP header is only read on connections from Cloudflare. With any other proxy, ask your host to pass the visitor's address as REMOTE_ADDR. The settings page warns you when your connection comes from a private address.

A botnet with thousands of addresses is slowed down, not stopped. Use strong passwords as well.

= Filters and actions =

* `wpasb_heartbeat_off_screens`, `wpasb_heartbeat_keep_screens`: screens where heartbeat is stopped or always kept
* `wpasb_dashboard_widgets_removed`: dashboard widget IDs to remove
* `wpasb_site_health_async_removed`: Site Health tests to remove
* `wpasb_rest_user_routes_allowlist`: user routes to allow while logged out
* `wpasb_hidden_notice_css`: CSS used to hide promo notices
* `wpasb_cleanup_batch_size`: rows deleted per request (25 to 5000)
* `wpasb_optimize_innodb`: return true to optimise InnoDB tables as well
* `wpasb_logged_in_redirect`: where a logged-in visitor to the login address goes
* `wpasb_hide_login_signup_enable`: return true to allow wp-signup.php and wp-activate.php
* `wpasb_default_splash_url`: login image used until one is chosen
* `wpasb_duplicate_post_types`, `wpasb_duplicate_skipped_meta`, `wpasb_duplicate_title_suffix`: what is copied and how it is named
* `wpasb_post_duplicated`: action fired after a copy is created
* `wpasb_trusted_proxies`: more proxy ranges whose CF-Connecting-IP header is trusted
* `wpasb_login_limiter_policy`, `wpasb_login_attempts_cap`: limits, lock times and table size
* `wpasb_security_headers`: the headers sent by Security Headers

== Installation ==

1. Install the plugin from Plugins > Add New, or upload the zip.
2. Activate it.
3. Open Speedboost in the admin menu.
4. Switch on the modules you want and save.

== Frequently Asked Questions ==

= I hid my login page and forgot the address. How do I get back in? =

Add `define( 'WPASB_DISABLE_HIDE_LOGIN', true );` to wp-config.php, or rename the plugin folder over FTP. Either one brings wp-login.php back.

= The login limiter locked me out. =

Add `define( 'WPASB_SECURITY_SAFE_MODE', true );` to wp-config.php. It stops the login limiter, user enumeration block, file editor switch, version hiding, registration guard and security headers without touching the database. Remove the line when you are done.

= Does the Heartbeat module break autosave or order locking? =

No. It stops heartbeat only on a fixed list of core screens such as the dashboard, Plugins and Settings. The editors, post lists and WooCommerce orders keep it.

= Is a hidden login URL enough protection? =

No. It keeps simple bots away from the form, and that is all. You still need strong passwords, and two-factor authentication if you can.

= Why were InnoDB tables skipped in the cleanup? =

Optimising an InnoDB table rebuilds and locks it. That is risky on a live site and frees little space.

= What happens to my data when I delete the plugin? =

Its settings, the login attempts table and its own post meta are removed. Deactivating keeps everything.

== Screenshots ==

1. The Modules screen.
2. Database cleanup, showing the records it found.
3. The Admin Menu editor.
4. The custom login page.

== Changelog ==

= 1.12.0 =
* First release on WordPress.org.
