<?php
/**
 * Regression checks on a real WordPress install with the plugin active.
 *
 *   wp --path=C:/path/to/scratch-wp eval-file tests/test-regressions.php
 *
 * Use a throwaway site. Options it changes are put back at the end.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit( 1 );
}

global $wpdb, $rg;
$rg = [ 0, 0 ];

function rg( $label, $ok, $detail = '' ) {
	global $rg;
	$rg[ $ok ? 0 : 1 ]++;
	if ( ! $ok ) {
		echo "FAIL: $label $detail\n";
	}
}

require_once ABSPATH . 'wp-admin/includes/admin.php';
require_once WPASB_DIR . 'includes/class-settings-page.php';
require_once WPASB_DIR . 'includes/class-db-cleanup.php';
require_once WPASB_DIR . 'includes/security/class-security-install.php';
require_once WPASB_DIR . 'includes/security/class-login-limiter.php';

$keep = [];
foreach ( [ 'wpasb_modules', 'wpasb_db_version', 'wpasb_login_slug', 'wpasb_login_redirect' ] as $o ) {
	$keep[ $o ] = get_option( $o, null );
}
$loader = WPASB_Plugin::instance()->get_loader();
wp_set_current_user( 1 );

// New installs: four modules on.
$on = array_keys( array_filter( $loader->get_defaults() ) );
sort( $on );
rg( 'four defaults', [ 'duplicate-post', 'emoji-oembed', 'heartbeat', 'lazy-gravatars' ] === $on, implode( ',', $on ) );

$reset = function ( $modules, $db ) {
	foreach ( [ 'wpasb_modules' => $modules, 'wpasb_db_version' => $db ] as $k => $v ) {
		delete_option( $k );
		if ( null !== $v ) {
			add_option( $k, $v );
		}
	}
};
$reset( null, null );
WPASB_Plugin::on_activate();
rg( 'fresh install stores the new defaults', 4 === count( array_filter( get_option( 'wpasb_modules' ) ) ) );
rg( 'schema stamped', '3' === (string) get_option( 'wpasb_db_version' ) );

// Existing sites: nothing flips.
$reset( [ 'classic-editor' => false, 'heartbeat' => true ], '2' );
WPASB_Plugin::upgrade();
$s = $loader->get_settings();
rg( 'saved off stays off', false === $s['classic-editor'] );
rg( 'unsaved old default stays on', $s['disable-xmlrpc'] && $s['rest-lockdown'] && $s['jquery-migrate'] && $s['admin-bar-prune'] );
rg( 'opt-in modules stay off', ! $s['hide-login'] && ! $s['login-limiter'] );
$reset( [ 'heartbeat' => false ], null );
WPASB_Plugin::upgrade();
$s = $loader->get_settings();
rg( 'pre-1.11 site keeps its switches', ! $s['heartbeat'] && $s['classic-editor'] );
$reset( null, '2' );
WPASB_Plugin::upgrade();
rg( 'site without a saved row keeps 13 on', 13 === count( array_filter( $loader->get_settings() ) ) );

// Login slug.
$page = new WPASB_Settings_Page( $loader );
$pid  = wp_insert_post( [ 'post_title' => 'RG taken', 'post_name' => 'rg-taken', 'post_type' => 'page', 'post_status' => 'publish' ] );
update_option( 'wpasb_login_slug', 'rg-good' );
foreach ( [ 'wp-admin', 'wp-content', 'wp-includes', 'wp-json', 'wp-login', '404', 'admin', 'feed', 'author', 'page', 'category', 'rg-taken', 'index-php' ] as $bad ) {
	rg( "slug refused: $bad", 'rg-good' === $page->sanitize_login_slug( $bad ) );
}
rg( 'normal slug accepted', 'my-door' === $page->sanitize_login_slug( 'My Door' ) );
rg( 'stored slug survives a re-save', 'rg-good' === $page->sanitize_login_slug( 'rg-good' ) );
delete_option( 'wpasb_login_slug' );
rg( 'refused slug on a first save becomes a random one', 1 === preg_match( '/^login-[a-z0-9]{8}$/', $page->sanitize_login_slug( 'wp-admin' ) ) );
update_option( 'wpasb_login_slug', 'rg-good' );
rg( 'redirect equal to login slug becomes 404', '404' === $page->sanitize_redirect_slug( 'rg-good' ) );
rg( 'other redirect kept', 'home' === $page->sanitize_redirect_slug( 'home' ) );
rg( 'suggested slug is random', WPASB_Hide_Login::suggested_slug() !== WPASB_Hide_Login::suggested_slug() );
rg( 'suggested slug is valid', '' === WPASB_Hide_Login::slug_problem( WPASB_Hide_Login::suggested_slug() ) );

// Login address in URLs. The module may be off here, so an own instance is used.
$perma = get_option( 'permalink_structure' );
$home  = home_url( '/' );
$hl    = new WPASB_Hide_Login();
foreach ( [ '/%postname%/' => $home . 'rg-good/', '/%postname%' => $home . 'rg-good', '' => $home . '?rg-good', '/index.php/%postname%/' => $home . '?rg-good' ] as $structure => $address ) {
	update_option( 'permalink_structure', $structure );
	$join = false === strpos( $address, '?' ) ? '?' : '&';
	rg( "login URL with '$structure'", $address === site_url( 'wp-login.php', 'login' ), site_url( 'wp-login.php', 'login' ) );
	rg( "query kept with '$structure'", $address . $join . 'action=rp&key=k&login=a%20b%2Bc' === network_site_url( 'wp-login.php?action=rp&key=k&login=a%20b%2Bc', 'login' ), network_site_url( 'wp-login.php?action=rp&key=k&login=a%20b%2Bc', 'login' ) );
}
update_option( 'permalink_structure', '/%postname%/' );
rg( 'post password form keeps wp-login.php', false !== strpos( site_url( 'wp-login.php?action=postpass', 'login_post' ), 'wp-login.php' ) );
rg( 'redirect to wp-login.php is swapped', false !== strpos( $hl->redirect_location( 'wp-login.php?checkemail=confirm' ), '/rg-good/?checkemail=confirm' ) );
rg( 'redirect to another host is not', 'https://other.example/wp-login.php' === $hl->redirect_location( 'https://other.example/wp-login.php' ) );
$_POST['redirect_to'] = '/wp-login.php';
rg( 'a target sent by the visitor is not', '/wp-login.php' === $hl->redirect_location( '/wp-login.php' ) );
unset( $_POST['redirect_to'] );
$mail = $hl->privacy_email( 'x ###CONFIRM_URL### y', [ 'confirm_url' => $home . 'rg-good/?action=confirmaction&request_id=7&confirm_key=abc' ] );
rg( 'privacy email does not show the address', "x {$home}wp-login.php?action=confirmaction&request_id=7&confirm_key=abc y" === $mail, $mail );
rg( 'a page cannot take the login slug', 'rg-good' !== wp_unique_post_slug( 'rg-good', 0, 'publish', 'page', 0 ) );
foreach ( [ 'site_url' => 'site_url', 'network_site_url' => 'network_site_url', 'login_url' => 'login_url', 'wp_redirect' => 'redirect_location', 'user_request_action_email_content' => 'privacy_email', 'wp_unique_post_slug_is_bad_hierarchical_slug' => 'reserve_slug', 'wp_unique_post_slug_is_bad_flat_slug' => 'reserve_slug' ] as $hook => $method ) {
	remove_filter( $hook, [ $hl, $method ] );
}
update_option( 'permalink_structure', $perma );

// Duplicate.
$c    = wp_insert_user( [ 'user_login' => 'rg_' . wp_rand(), 'user_pass' => wp_generate_password(), 'role' => 'contributor' ] );
$post = wp_insert_post( [ 'post_title' => 'RG post', 'post_status' => 'publish', 'post_author' => 1 ] );
$own  = wp_insert_post( [ 'post_title' => 'RG own', 'post_status' => 'draft', 'post_author' => $c ] );
rg( 'admin may duplicate', WPASB_Duplicate_Post::can_duplicate( $post ) );
wp_set_current_user( $c );
rg( 'contributor may not duplicate a post of someone else', ! WPASB_Duplicate_Post::can_duplicate( $post ) );
rg( 'contributor may duplicate an own draft', WPASB_Duplicate_Post::can_duplicate( $own ) );
wp_set_current_user( 1 );

// Limiter: IPv6 per /64.
$ip = 'WPASB_Security_IP';
rg( 'IPv6 bucket', $ip::bucket( '2001:db8:1:2:aaaa::9' ) === $ip::bucket( '2001:db8:1:2::1' ) && $ip::bucket( '2001:db8:1:2::1' ) !== $ip::bucket( '2001:db8:1:3::1' ) );
rg( 'IPv4 bucket', '203.0.113.9' === $ip::bucket( '203.0.113.9' ) && '203.0.113.9' === $ip::bucket( '::ffff:203.0.113.9' ) );
WPASB_Login_Limiter::$prune_odds = 0;
$allowed = 0;
for ( $i = 1; $i <= 40; $i++ ) {
	$l = new WPASB_Login_Limiter( [], '2001:db8:1:2::' . dechex( $i ) );
	if ( ! WPASB_Login_Limiter::locked_until( $l->lookup( 'rg' ) ) ) {
		$l->record_failure( 'rg' );
		$allowed++;
	}
}
rg( 'IPv6 rotation locks after 5', 5 === $allowed, (string) $allowed );
$other = new WPASB_Login_Limiter( [], '2001:db8:1:3::1' );
rg( 'neighbour /64 is not locked', ! WPASB_Login_Limiter::locked_until( $other->lookup( 'rg' ) ) );
$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE ip = %s', WPASB_Security::table(), inet_pton( '2001:db8:1:2::' ) ) );
rg( 'private address flagged', WPASB_Security::behind_unknown_proxy( [ 'REMOTE_ADDR' => '10.0.0.5' ] ) );
rg( 'public address not flagged', ! WPASB_Security::behind_unknown_proxy( [ 'REMOTE_ADDR' => '8.8.8.8' ] ) );

// Cleanup: autosaves survive, and full batches do not recount.
$rev  = wp_insert_post( [ 'post_type' => 'revision', 'post_status' => 'inherit', 'post_parent' => $post, 'post_name' => "$post-revision-v1", 'post_title' => 'r' ] );
$auto = wp_insert_post( [ 'post_type' => 'revision', 'post_status' => 'inherit', 'post_parent' => $post, 'post_name' => "$post-autosave-v1", 'post_title' => 'a' ] );
$db   = new WPASB_DB_Cleanup();
$call = function ( $m, ...$a ) use ( $db ) {
	$r = new ReflectionMethod( $db, $m );
	if ( PHP_VERSION_ID < 80100 ) {
		$r->setAccessible( true );
	}
	return $r->invoke( $db, ...$a );
};
$cut = max( $auto, $call( 'cutoff_for', 'revisions' ) );
do {
	$r = $call( 'run_step', 'revisions', $cut, 0 );
} while ( $r['remaining'] > 0 && ! $r['stalled'] );
clean_post_cache( $rev );
clean_post_cache( $auto );
rg( 'revision deleted', null === get_post( $rev ) );
rg( 'autosave kept', null !== get_post( $auto ) );

for ( $i = 0; $i < 60; $i++ ) {
	$wpdb->insert( $wpdb->postmeta, [ 'post_id' => 95000000 + $i, 'meta_key' => 'rg_orphan', 'meta_value' => 'x' ] );
}
add_filter( 'wpasb_cleanup_batch_size', function () { return 25; } );
$cut  = $call( 'cutoff_for', 'orphan_postmeta' );
$left = $call( 'measure', 'orphan_postmeta', $cut )['count'];
$q    = $wpdb->num_queries;
$r    = $call( 'run_step', 'orphan_postmeta', $cut, 0, $left );
rg( 'a full batch costs two queries', 2 === $wpdb->num_queries - $q, (string) ( $wpdb->num_queries - $q ) );
rg( 'remaining is carried', $left - 25 === $r['remaining'] );
$guard = 0;
while ( $r['remaining'] > 0 && $guard++ < 200 ) {
	$r = $call( 'run_step', 'orphan_postmeta', $cut, 0, $r['remaining'] );
}
rg( 'orphans all gone', 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = 'rg_orphan'" ) );

require_once ABSPATH . 'wp-admin/includes/user.php';
foreach ( [ $pid, $post, $own, $auto ] as $id ) {
	wp_delete_post( $id, true );
}
wp_delete_user( $c );
foreach ( $keep as $o => $v ) {
	delete_option( $o );
	if ( null !== $v ) {
		add_option( $o, $v );
	}
}

echo "{$rg[0]} passed, {$rg[1]} failed\n";
