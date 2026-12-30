# Changelog

## 1.12.0

- The plugin is now called FD Admin Speedboost. The folder, your settings and the Speedboost menu do not change.
- Existing sites keep the modules they have on. On a new install only four modules start on: Heartbeat Throttle, Disable Emoji & oEmbed, Lazy-Load Gravatars and Duplicate Page & Post.
- Requires WordPress 6.2 or later.
- Security: a user could duplicate a post they may read but not edit, and then see its custom fields in the copy. Editing rights on the original are now required.
- Security: the Login Attempt Limiter counts IPv6 visitors per /64 network, so changing address inside the same network no longer resets the count.
- Fixed: Heartbeat Throttle switched off edit locking on WooCommerce orders, so two people could overwrite the same order. Screens added by other plugins now keep heartbeat.
- Fixed: Hide Login accepted paths that locked everyone out or replaced a page, such as wp-admin or the address of an existing page. These are now refused, and the redirect path can no longer be the login path.
- Security: Hide Login URL is rewritten. The login address no longer shows up in privacy request emails, or after a comment is posted with a redirect to wp-login.php.
- Changed: With Hide Login URL on, wp-signup.php now shows the 404 page.
- Fixed: WordPress update notices, the Updates icon and the Site Health widget are no longer hidden.
- Fixed: Database cleanup no longer deletes autosaves, which can hold unsaved text.
- Fixed: Disable XML-RPC now answers 403 as described.
- Database cleanup is much faster on sites with many orphaned meta rows.
- The limiter settings warn when the site sits behind a proxy that hides visitor addresses.
- The custom login page no longer shows the plugin name and version.
