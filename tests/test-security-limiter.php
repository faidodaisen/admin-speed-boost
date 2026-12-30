<?php
/**
 * Login limiter against a REAL database: lock math, escalation, IP-wide
 * threshold, allowlist, success reset, per-request dedupe, race guard,
 * prune + row cap, fail-open, and "no password hash while locked".
 *
 * Needs WordPress with this plugin active (it uses the real attempts table):
 *
 *   wp --path=C:/path/to/scratch-wp eval-file tests/test-security-limiter.php
 *
 * Uses documentation IPs (203.0.113.0/24, 2001:db8::/32) and a fake clock,
 * and deletes its rows afterwards. Run it on a throwaway site: the prune/cap
 * section trims the whole table.
 */

if ( ! defined( 'ABSPATH' ) ) {
	fwrite( STDERR, "Run through WP-CLI: wp eval-file tests/test-security-limiter.php\n" );
	exit( 1 );
}

global $wpdb, $fail, $pass, $table, $test_ips;

$fail = 0;
$pass = 0;

function sl_check( $label, $cond, $detail = '' ) {
	global $fail, $pass;
	if ( $cond ) {
		$pass++;
	} else {
		$fail++;
		echo "FAIL: $label" . ( '' !== $detail ? " ($detail)" : '' ) . "\n";
	}
}

require_once WPASB_DIR . 'includes/security/class-security-install.php';
require_once WPASB_DIR . 'includes/security/class-login-limiter.php';

$L     = 'WPASB_Login_Limiter';
$table = WPASB_Security::table();

if ( ! WPASB_Security_Install::table_exists() ) {
	WPASB_Security_Install::create_table();
}
sl_check( 'attempts table exists', WPASB_Security_Install::table_exists() );

$test_ips = [];
function sl_ip( $ip ) {
	global $test_ips;
	$test_ips[] = $ip;
	return $ip;
}
function sl_cleanup() {
	global $wpdb, $test_ips, $table;
	foreach ( array_unique( $test_ips ) as $ip ) {
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE ip = UNHEX(%s)", bin2hex( inet_pton( WPASB_Security_IP::bucket( $ip ) ) ) ) );
	}
}
function sl_row( $ip, $user ) {
	global $wpdb, $table;
	return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE ip = UNHEX(%s) AND username = %s", bin2hex( inet_pton( WPASB_Security_IP::bucket( $ip ) ) ), $user ), ARRAY_A );
}
/** One simulated login request: new limiter instance, as WordPress would build. */
function sl_req( $ip, $settings = [] ) {
	return new WPASB_Login_Limiter( $settings, $ip );
}
function sl_fail( $ip, $user, $settings = [] ) {
	$l = sl_req( $ip, $settings );
	$l->gate( null, $user, 'wrong-password' );
	return $l->record_failure( $user );
}

$t0 = 2000000000; // Fixed fake clock (2033), far from real rows.
$L::$clock = $t0;
$p = $L::policy();

sl_check( 'default policy 5 / 20 / 15 min / 15 min / 4th lockout -> 24 h', 5 === $p['user_limit'] && 20 === $p['ip_limit'] && 900 === $p['window'] && 900 === $p['lock'] && 4 === $p['long_after'] && 86400 === $p['long_lock'] && 86400 === $p['long_window'] );

// ------------------------------------------------------------------ basic lock
$ipA = sl_ip( '203.0.113.10' );
sl_cleanup();

$r = sl_fail( $ipA, 'alice' );
sl_check( '1st fail: 4 remaining', is_array( $r ) && 4 === $r['remaining'] && ! $r['locked'], wp_json_encode( $r ) );
for ( $i = 2; $i <= 4; $i++ ) {
	$L::$clock = $t0 + $i * 10;
	$r = sl_fail( $ipA, 'alice' );
}
sl_check( '4th fail: not locked, 1 remaining', ! $r['locked'] && 1 === $r['remaining'], wp_json_encode( $r ) );
$row = sl_row( $ipA, 'alice' );
sl_check( 'row counts 4 fails, first_fail kept', 4 === (int) $row['fails'] && $t0 === (int) $row['first_fail'] );

$L::$clock = $t0 + 50;
$r = sl_fail( $ipA, 'alice' );
sl_check( '5th fail trips the lock', $r['locked'] && $t0 + 50 + 900 === $r['until'], wp_json_encode( $r ) );
$row = sl_row( $ipA, 'alice' );
sl_check( 'DB locked_until = now + 15 min', $t0 + 50 + 900 === (int) $row['locked_until'], $row['locked_until'] );
sl_check( 'DB lockouts_24h = 1, window started', 1 === (int) $row['lockouts_24h'] && $t0 + 50 === (int) $row['lockout_window'] );
sl_check( 'expires covers the lockout window', (int) $row['expires'] >= $t0 + 50 + 86400 );

// Locked: gate refuses and detaches core password checks.
$L::$clock = $t0 + 60;
$l   = sl_req( $ipA );
$err = $l->gate( null, 'Alice', 'anything' );
sl_check( 'locked: gate returns wpasb_locked (username case-insensitive)', is_wp_error( $err ) && 'wpasb_locked' === $err->get_error_code() );
sl_check( 'locked: error carries status 429', 429 === ( $err->get_error_data()['status'] ?? 0 ) );
sl_check( 'locked: core username/password check detached', false === has_filter( 'authenticate', 'wp_authenticate_username_password' ) );
sl_check( 'locked: core email/password check detached', false === has_filter( 'authenticate', 'wp_authenticate_email_password' ) );
sl_check( 'locked: app password check detached', false === has_filter( 'authenticate', 'wp_authenticate_application_password' ) );
$L::reattach_core_auth( null );
sl_check( 'core checks re-attached afterwards', 20 === has_filter( 'authenticate', 'wp_authenticate_username_password' ) && 20 === has_filter( 'authenticate', 'wp_authenticate_application_password' ) );

// A locked attempt is not counted again.
$l->on_login_failed( 'alice', $err );
$row = sl_row( $ipA, 'alice' );
sl_check( 'locked attempt is not counted', 5 === (int) $row['fails'] && 1 === (int) $row['lockouts_24h'] );

// Another username from the same IP is not locked (only 5 IP-wide fails).
sl_check( 'other username on same IP not locked', null === sl_req( $ipA )->gate( null, 'bob', 'x' ) );
$L::reattach_core_auth( null );

// ------------------------------------------------------------------ expiry + reset
$L::$clock = $t0 + 50 + 900;
sl_check( 'lock ends at locked_until', null === sl_req( $ipA )->gate( null, 'alice', 'x' ) );
$L::$clock = $t0 + 50 + 901;
$r   = sl_fail( $ipA, 'alice' );
$row = sl_row( $ipA, 'alice' );
sl_check( 'after lock: window restarts at 1 fail', 1 === (int) $row['fails'] && $t0 + 50 + 901 === (int) $row['first_fail'] && 4 === $r['remaining'] );

// ------------------------------------------------------------------ escalation
$ipE = sl_ip( '2001:db8::e5' );
sl_cleanup();
$now       = $t0;
$durations = [];
$counts    = [];
for ( $lock = 1; $lock <= 5; $lock++ ) {
	for ( $f = 1; $f <= 5; $f++ ) {
		$L::$clock = ++$now;
		$r = sl_fail( $ipE, 'eve' );
	}
	$row         = sl_row( $ipE, 'eve' );
	$durations[] = (int) $row['locked_until'] - $now;
	$counts[]    = (int) $row['lockouts_24h'];
	$now         = (int) $row['locked_until'] + 1; // wait it out
	if ( $lock < 4 ) {
		// Stay inside 24 h for the first four lockouts.
		sl_check( "lockout $lock still within the day", $now < $t0 + 86400 );
	}
}
sl_check( 'lockouts 1-3 last 15 min, 4th lasts 24 h (IPv6)', [ 900, 900, 900, 86400 ] === array_slice( $durations, 0, 4 ), wp_json_encode( $durations ) );
sl_check( 'lockout counter 1,2,3,4 then a new day restarts at 1', [ 1, 2, 3, 4, 1 ] === $counts, wp_json_encode( $counts ) );
sl_check( '5th lockout (next day) is 15 min again', 900 === $durations[4], wp_json_encode( $durations ) );
$ipE2  = sl_ip( '2001:db8:0:1::e6' );
$now   = $t0;
$until = [];
for ( $lock = 1; $lock <= 4; $lock++ ) {
	for ( $f = 1; $f <= 5; $f++ ) {
		$L::$clock = ++$now;
		$r = sl_fail( $ipE2, 'eve' );
	}
	$until[] = $r['until'] - $now;
	$now     = $r['until'] + 1;
}
sl_check( 'reported lock length matches the stored one (15m x3, then 24h)', [ 900, 900, 900, 86400 ] === $until, wp_json_encode( $until ) );

// ------------------------------------------------------------------ IP-wide threshold
$ipB = sl_ip( '203.0.113.20' );
$ipC = sl_ip( '203.0.113.21' );
sl_cleanup();
$L::$clock = $t0;
for ( $i = 1; $i <= 19; $i++ ) {
	$r = sl_fail( $ipB, 'user' . $i );
}
sl_check( '19 fails over 19 usernames: not locked, 1 left', ! $r['locked'] && 1 === $r['remaining'], wp_json_encode( $r ) );
$r = sl_fail( $ipB, 'user20' );
sl_check( '20th fail on the IP trips the IP-wide lock', $r['locked'] );
$ip_row = sl_row( $ipB, '' );
sl_check( 'IP row (empty username) holds the lock', 20 === (int) $ip_row['fails'] && (int) $ip_row['locked_until'] > $t0 );
$e = sl_req( $ipB )->gate( null, 'brand-new-user', 'x' );
sl_check( 'IP lock blocks every username from that IP', is_wp_error( $e ) && 'wpasb_locked' === $e->get_error_code() );
$L::reattach_core_auth( null );
sl_check( 'same username from another IP is not locked', null === sl_req( $ipC )->gate( null, 'user1', 'x' ) );
$L::reattach_core_auth( null );

// ------------------------------------------------------------------ allowlist
$ipD = sl_ip( '203.0.113.30' );
sl_cleanup();
$allow = [ 'allowlist' => "198.51.100.0/24\n203.0.113.30" ];
for ( $i = 0; $i < 10; $i++ ) {
	$r = sl_fail( $ipD, 'admin', $allow );
}
sl_check( 'allowlisted IP: failures not recorded', null === $r && null === sl_row( $ipD, 'admin' ) && null === sl_row( $ipD, '' ) );
sl_check( 'allowlisted IP: never gated', null === sl_req( $ipD, $allow )->gate( null, 'admin', 'x' ) );
sl_check( 'allowlisted IP: exempt', sl_req( $ipD, $allow )->is_exempt() );

// ------------------------------------------------------------------ success clears
$ipF = sl_ip( '203.0.113.40' );
sl_cleanup();
$L::$clock = $t0;
sl_fail( $ipF, 'bob' );
sl_fail( $ipF, 'bob' );
$ok = sl_req( $ipF );
$ok->gate( null, 'bob', 'right-password' );
$ok->on_login( 'bob' );
sl_check( 'successful login deletes the IP+username row', null === sl_row( $ipF, 'bob' ) );
sl_check( 'IP-wide row is kept', null !== sl_row( $ipF, '' ) );
$q0 = $wpdb->num_queries;
$clean = sl_req( '203.0.113.41' );
$clean->gate( null, 'nobody', 'pw' );
$q1 = $wpdb->num_queries;
$cleared = $clean->clear( WPASB_Login_Limiter::user_key( 'nobody' ) );
sl_check( 'success without a row: no DELETE issued', false === $cleared && $wpdb->num_queries === $q1 );
sl_check( 'a login check costs exactly 1 query', 1 === $q1 - $q0, (string) ( $q1 - $q0 ) );

// ------------------------------------------------------------------ dedupe / race
$ipG = sl_ip( '203.0.113.50' );
sl_cleanup();
$x = sl_req( $ipG );
$x->gate( null, 'carol', 'x' );
$x->on_login_failed( 'carol', new WP_Error( 'incorrect_password', 'no' ) );
$x->on_app_password_failed( new WP_Error( 'incorrect_password', 'no' ) );
sl_check( 'one request (XML-RPC + app password) counts once', 1 === (int) sl_row( $ipG, 'carol' )['fails'] );
$L::$prune_odds = 0; // Opportunistic prune off: count queries deterministically.
$q0 = $wpdb->num_queries;
sl_req( $ipG )->record_failure( 'carol' );
$L::$prune_odds = WPASB_Login_Limiter::PRUNE_ODDS;
sl_check( 'a failed attempt below the limit costs 2 queries (SELECT + upsert)', 2 === $wpdb->num_queries - $q0, (string) ( $wpdb->num_queries - $q0 ) );

for ( $i = 0; $i < 2; $i++ ) {
	sl_req( $ipG )->record_failure( 'carol' );
}
// Two concurrent requests that both saw 4 fails.
$y = sl_req( $ipG );
$z = sl_req( $ipG );
$y->lookup( 'carol' );
$z->lookup( 'carol' );
$ry = $y->record_failure( 'carol' );
$rz = $z->record_failure( 'carol' );
$row = sl_row( $ipG, 'carol' );
sl_check( 'race: both requests counted', 6 === (int) $row['fails'] );
sl_check( 'race: the lock was applied once', 1 === (int) $row['lockouts_24h'] && $ry['locked'] );

$msg = new WP_Error( 'incorrect_password', 'bad' );
$ipH = sl_ip( '203.0.113.51' );
sl_req( $ipH )->on_login_failed( 'dave', $msg );
sl_check( 'remaining-attempts note added', in_array( '4 attempts remaining.', $msg->get_error_messages(), true ), wp_json_encode( $msg->get_error_messages() ) );
$msg2 = new WP_Error( 'incorrect_password', 'bad' );
sl_req( $ipH, [ 'limiter_remaining' => false ] )->on_login_failed( 'dave', $msg2 );
sl_check( 'remaining-attempts note can be switched off', 1 === count( $msg2->get_error_messages() ) );

// ------------------------------------------------------------------ hash avoided
$admin = get_userdata( 1 );
$ipK   = sl_ip( '203.0.113.60' );
sl_cleanup();
$L::$clock = null; // Real time: wp_authenticate path below.
$hashes = 0;
$count  = function ( $check ) use ( &$hashes ) {
	$hashes++;
	return $check;
};
add_filter( 'check_password', $count );
$k = sl_req( $ipK );
add_filter( 'authenticate', [ $k, 'gate' ], 1, 3 );
add_action( 'wp_login_failed', [ $k, 'on_login_failed' ], 10, 2 );
$res = wp_authenticate( $admin->user_login, 'definitely-wrong' );
sl_check( 'unlocked wrong password: password hashed once', 1 === $hashes && is_wp_error( $res ), (string) $hashes );
remove_filter( 'authenticate', [ $k, 'gate' ], 1 );
remove_action( 'wp_login_failed', [ $k, 'on_login_failed' ], 10 );
for ( $i = 0; $i < 5; $i++ ) {
	$k2 = sl_req( $ipK );
	$k2->gate( null, $admin->user_login, 'x' );
	$k2->record_failure( $admin->user_login );
}
$L::reattach_core_auth( null );
$hashes = 0;
$k3     = sl_req( $ipK );
add_filter( 'authenticate', [ $k3, 'gate' ], 1, 3 );
add_action( 'wp_login_failed', [ $k3, 'on_login_failed' ], 10, 2 );
$t   = microtime( true );
$res = wp_authenticate( $admin->user_login, 'definitely-wrong' );
$ms  = ( microtime( true ) - $t ) * 1000;
sl_check( 'locked: wp_authenticate returns the lock error', is_wp_error( $res ) && 'wpasb_locked' === $res->get_error_code() );
sl_check( 'locked: ZERO password hashes', 0 === $hashes, (string) $hashes );
echo sprintf( "  info: locked wp_authenticate took %.1f ms, 0 hashes\n", $ms );
remove_filter( 'authenticate', [ $k3, 'gate' ], 1 );
remove_action( 'wp_login_failed', [ $k3, 'on_login_failed' ], 10 );
remove_filter( 'check_password', $count );
sl_check( 'core checks back after the locked call', 20 === has_filter( 'authenticate', 'wp_authenticate_username_password' ) );

// ------------------------------------------------------------------ fail-open
$wpdb->query( "RENAME TABLE {$table} TO {$table}_bak" );
$fo  = sl_req( '203.0.113.70' );
$out = $fo->gate( null, 'frank', 'x' );
$rec = $fo->record_failure( 'frank' );
$wpdb->query( "RENAME TABLE {$table}_bak TO {$table}" );
sl_check( 'table missing: login is let through (fail-open)', null === $out && null === $rec );
sl_check( 'table restored', WPASB_Security_Install::table_exists() );

// ------------------------------------------------------------------ prune + cap
sl_cleanup();
$L::$clock = $t0;
$before = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
// Rows already in the table that have expired (left by manual testing) are
// pruned too, so they are part of the expected count.
$stale  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE expires < %d", $t0 ) );
$values = [];
for ( $i = 0; $i < 130; $i++ ) {
	$ip = '203.0.' . ( 114 + intdiv( $i, 250 ) ) . '.' . ( $i % 250 );
	sl_ip( $ip );
	// 30 expired rows, 100 live ones with increasing expiry.
	$exp      = $i < 30 ? $t0 - 10 - $i : $t0 + 1000 + $i;
	$values[] = $wpdb->prepare( '(UNHEX(%s), %s, 1, %d, %d)', bin2hex( inet_pton( WPASB_Security_IP::bucket( $ip ) ) ), 'u', $t0, $exp );
}
$wpdb->query( "INSERT INTO {$table} (ip, username, fails, first_fail, expires) VALUES " . implode( ',', $values ) );
$removed = $L::prune( 500, 1 );
$left    = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
sl_check( 'prune removes exactly the expired rows', 30 + $stale === $removed && $before - $stale + 100 === $left, "$removed / $left" );

$cap = function () {
	return 100;
};
add_filter( 'wpasb_login_attempts_cap', $cap );
// 100 live test rows + 50 more = 150 > cap 100.
$values = [];
for ( $i = 130; $i < 180; $i++ ) {
	$ip = '203.0.' . ( 114 + intdiv( $i, 250 ) ) . '.' . ( $i % 250 );
	sl_ip( $ip );
	$values[] = $wpdb->prepare( '(UNHEX(%s), %s, 1, %d, %d)', bin2hex( inet_pton( WPASB_Security_IP::bucket( $ip ) ) ), 'u', $t0, $t0 + 5000 + $i );
}
$wpdb->query( "INSERT INTO {$table} (ip, username, fails, first_fail, expires) VALUES " . implode( ',', $values ) );
$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
$L::prune( 500, 1 );
$left   = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
$oldest = (int) $wpdb->get_var( "SELECT MIN(expires) FROM {$table}" );
remove_filter( 'wpasb_login_attempts_cap', $cap );
sl_check( 'row cap enforced', 100 === $left, "$total -> $left" );
if ( 0 === $before ) {
	sl_check( 'cap removes the oldest-expiring rows first', $t0 + 1080 === $oldest, (string) ( $oldest - $t0 ) );
}
sl_check( 'default cap is 50,000', 50000 === WPASB_Login_Limiter::ROW_CAP );

// ------------------------------------------------------------------ keys
sl_check( 'user key lowercases ASCII', 'alice@example.com' === $L::user_key( ' Alice@Example.com ' ) );
sl_check( 'user key hashes non-ASCII', 0 === strpos( $L::user_key( 'Ådmin' ), 'h:' ) && 34 === strlen( $L::user_key( 'Ådmin' ) ) );
sl_check( 'user key hashes > 60 chars', 0 === strpos( $L::user_key( str_repeat( 'a', 61 ) ), 'h:' ) );

sl_cleanup();
$L::$clock = null;
$leftover = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
echo "  info: rows left in table after cleanup: $leftover\n";

echo "\n$pass passed, $fail failed\n";
if ( $fail ) {
	exit( 1 );
}
