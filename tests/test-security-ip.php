<?php
/**
 * Security Lite, pure logic: IP resolver (Cloudflare ranges, spoofed
 * headers), CIDR matching, allowlist cleaning, settings cleaning, header set,
 * username keys, limiter policy and the asset-version hash.
 *
 * No WordPress. Run: php tests/test-security-ip.php
 */

define( 'ABSPATH', __DIR__ . '/' );
define( 'WPASB_DIR', dirname( __DIR__ ) . '/' );

$GLOBALS['wpasb_filters'] = [];
function apply_filters( $tag, $value ) {
	return isset( $GLOBALS['wpasb_filters'][ $tag ] ) ? call_user_func( $GLOBALS['wpasb_filters'][ $tag ], $value ) : $value;
}
function get_option( $n, $d = false ) { return $d; }

require WPASB_DIR . 'includes/security/class-ip.php';
require WPASB_DIR . 'includes/security/class-security.php';
require WPASB_DIR . 'includes/security/class-security-headers.php';
require WPASB_DIR . 'includes/security/class-hide-wp-version.php';

$fail = 0;
$pass = 0;
function check( $label, $cond ) {
	global $fail, $pass;
	if ( $cond ) {
		$pass++;
	} else {
		$fail++;
		echo "FAIL: $label\n";
	}
}

$I  = 'WPASB_Security_IP';
$CF = $I::MODE_CLOUDFLARE;
$RM = $I::MODE_REMOTE;

// ------------------------------------------------------------------ normalize
check( 'normalize v4', '203.0.113.7' === $I::normalize( ' 203.0.113.7 ' ) );
check( 'normalize v6 compresses', '2001:db8::1' === $I::normalize( '2001:0db8:0000:0000:0000:0000:0000:0001' ) );
check( 'normalize rejects junk', '' === $I::normalize( 'not-an-ip' ) );
check( 'normalize rejects host:port', '' === $I::normalize( '1.2.3.4:80' ) );
check( 'normalize rejects list', '' === $I::normalize( '1.2.3.4, 5.6.7.8' ) );
check( 'binary v4 is 4 bytes', 4 === strlen( $I::to_binary( '1.2.3.4' ) ) );
check( 'binary v6 is 16 bytes', 16 === strlen( $I::to_binary( '::1' ) ) );
check( 'binary of junk is empty', '' === $I::to_binary( 'x' ) );

// ------------------------------------------------------------------ CIDR
check( 'v4 inside /20', $I::in_cidr( '173.245.63.255', '173.245.48.0/20' ) );
check( 'v4 outside /20', ! $I::in_cidr( '173.245.64.0', '173.245.48.0/20' ) );
check( 'v4 /13 edge low', $I::in_cidr( '104.16.0.0', '104.16.0.0/13' ) );
check( 'v4 /13 edge high', $I::in_cidr( '104.23.255.255', '104.16.0.0/13' ) );
check( 'v4 /13 just past', ! $I::in_cidr( '104.24.0.0', '104.16.0.0/13' ) );
check( 'v4 /32 bare ip', $I::in_cidr( '10.0.0.1', '10.0.0.1' ) && ! $I::in_cidr( '10.0.0.2', '10.0.0.1' ) );
check( 'v4 /0 matches all v4', $I::in_cidr( '8.8.8.8', '0.0.0.0/0' ) );
check( 'v6 inside /32', $I::in_cidr( '2606:4700:10::6816:1', '2606:4700::/32' ) );
check( 'v6 outside /32', ! $I::in_cidr( '2606:4701::1', '2606:4700::/32' ) );
check( 'v6 /29 boundary in', $I::in_cidr( '2a06:98c7:ffff::1', '2a06:98c0::/29' ) );
check( 'v6 /29 boundary out', ! $I::in_cidr( '2a06:98c8::1', '2a06:98c0::/29' ) );
check( 'v4 never matches v6 range', ! $I::in_cidr( '1.2.3.4', '::/0' ) );
check( 'v4-mapped v6 is not v4', ! $I::in_cidr( '::ffff:104.16.0.1', '104.16.0.0/13' ) );
check( 'bad prefix rejected', ! $I::in_cidr( '1.2.3.4', '1.2.3.0/33' ) && ! $I::in_cidr( '1.2.3.4', '1.2.3.0/x' ) );

foreach ( $I::cloudflare_ranges() as $range ) {
	list( $net ) = explode( '/', $range );
	check( "cloudflare range $range contains its network address", $I::in_cidr( $net, $range ) );
}
check( 'cloudflare list has v4 and v6', 15 === count( array_filter( $I::cloudflare_ranges(), function ( $r ) { return false === strpos( $r, ':' ); } ) ) && 7 === count( array_filter( $I::cloudflare_ranges(), function ( $r ) { return false !== strpos( $r, ':' ); } ) ) );

// ------------------------------------------------------------------ resolve
$cf_edge_v4 = '172.70.1.2';     // 172.64.0.0/13
$cf_edge_v6 = '2400:cb00:1::5'; // 2400:cb00::/32
$attacker   = '198.51.100.23';

check( 'remote mode uses REMOTE_ADDR', $attacker === $I::resolve( $RM, [ 'REMOTE_ADDR' => $attacker, 'HTTP_CF_CONNECTING_IP' => '1.1.1.1' ] ) );
check( 'remote mode ignores CF header even from a CF edge', $cf_edge_v4 === $I::resolve( $RM, [ 'REMOTE_ADDR' => $cf_edge_v4, 'HTTP_CF_CONNECTING_IP' => '203.0.113.5' ] ) );
check( 'cloudflare mode trusts header from CF v4 edge', '203.0.113.5' === $I::resolve( $CF, [ 'REMOTE_ADDR' => $cf_edge_v4, 'HTTP_CF_CONNECTING_IP' => '203.0.113.5' ] ) );
check( 'cloudflare mode trusts header from CF v6 edge', '2001:db8::77' === $I::resolve( $CF, [ 'REMOTE_ADDR' => $cf_edge_v6, 'HTTP_CF_CONNECTING_IP' => '2001:DB8::77' ] ) );
check( 'SPOOF: header from non-CF REMOTE_ADDR ignored', $attacker === $I::resolve( $CF, [ 'REMOTE_ADDR' => $attacker, 'HTTP_CF_CONNECTING_IP' => '203.0.113.5' ] ) );
check( 'SPOOF: header from non-CF v6 ignored', '2001:db8:dead::1' === $I::resolve( $CF, [ 'REMOTE_ADDR' => '2001:db8:dead::1', 'HTTP_CF_CONNECTING_IP' => '203.0.113.5' ] ) );
check( 'invalid header from CF falls back to REMOTE_ADDR', $cf_edge_v4 === $I::resolve( $CF, [ 'REMOTE_ADDR' => $cf_edge_v4, 'HTTP_CF_CONNECTING_IP' => 'evil, 1.2.3.4' ] ) );
check( 'missing header falls back', $cf_edge_v4 === $I::resolve( $CF, [ 'REMOTE_ADDR' => $cf_edge_v4 ] ) );
check( 'X-Forwarded-For is never read', $attacker === $I::resolve( $CF, [ 'REMOTE_ADDR' => $attacker, 'HTTP_X_FORWARDED_FOR' => '203.0.113.5' ] ) );
check( 'no REMOTE_ADDR gives empty', '' === $I::resolve( $CF, [ 'HTTP_CF_CONNECTING_IP' => '203.0.113.5' ] ) );
check( 'garbage REMOTE_ADDR gives empty', '' === $I::resolve( $RM, [ 'REMOTE_ADDR' => 'unknown' ] ) );

$GLOBALS['wpasb_filters']['wpasb_trusted_proxies'] = function ( $r ) { return array_merge( $r, [ '10.0.0.0/8' ] ); };
check( 'filter adds a trusted proxy', '203.0.113.9' === $I::resolve( $CF, [ 'REMOTE_ADDR' => '10.1.2.3', 'HTTP_CF_CONNECTING_IP' => '203.0.113.9' ] ) );
$GLOBALS['wpasb_filters']['wpasb_trusted_proxies'] = function ( $r ) { return []; };
check( 'filter can empty the trusted list', $cf_edge_v4 === $I::resolve( $CF, [ 'REMOTE_ADDR' => $cf_edge_v4, 'HTTP_CF_CONNECTING_IP' => '203.0.113.9' ] ) );
$GLOBALS['wpasb_filters']['wpasb_trusted_proxies'] = function ( $r ) { return 'junk'; };
check( 'non-array filter result is safe', $cf_edge_v4 === $I::resolve( $CF, [ 'REMOTE_ADDR' => $cf_edge_v4, 'HTTP_CF_CONNECTING_IP' => '203.0.113.9' ] ) );
unset( $GLOBALS['wpasb_filters']['wpasb_trusted_proxies'] );

// ------------------------------------------------------------------ allowlist
$list = $I::clean_list( "203.0.113.7\n 198.51.100.0/24 ,bogus\n2001:DB8::/32\n203.0.113.7\n10.0.0.0/40\n1.2.3.4/abc" );
check( 'allowlist keeps valid entries, dedupes, canonicalises', [ '203.0.113.7', '198.51.100.0/24', '2001:db8::/32' ] === $list );
check( 'allowlist from array', [ '1.1.1.1' ] === $I::clean_list( [ '1.1.1.1', [ 'x' ], 5 ] ) );
$many = [];
for ( $i = 0; $i < 150; $i++ ) {
	$many[] = '10.0.' . intdiv( $i, 250 ) . '.' . ( $i % 250 );
}
check( 'allowlist capped at 100', 100 === count( $I::clean_list( $many, 100 ) ) );
check( 'allowlisted single ip matches', $I::in_list( '203.0.113.7', $list ) );
check( 'allowlisted range matches', $I::in_list( '198.51.100.200', $list ) );
check( 'allowlisted v6 range matches', $I::in_list( '2001:db8:1::9', $list ) );
check( 'non-allowlisted ip does not match', ! $I::in_list( '203.0.113.8', $list ) );
check( 'empty list never matches', ! $I::in_list( '1.1.1.1', [] ) );

// ------------------------------------------------------------------ settings
$S = 'WPASB_Security';
$d = $S::clean( null );
check( 'settings defaults', true === $d['limiter_remaining'] && [] === $d['allowlist'] && 'auto' === $d['proxy_mode'] && false === $d['cf_seen'] && false === $d['hsts'] && false === $d['author_archives'] );
$c = $S::clean( [ 'proxy_mode' => 'x-forwarded-for', 'hsts' => '1', 'allowlist' => "1.2.3.4\nnope", 'extra' => 1 ] );
check( 'unknown proxy mode falls back to auto', 'auto' === $c['proxy_mode'] );
foreach ( [ 'auto', 'cloudflare', 'remote' ] as $m ) {
	check( "proxy mode $m kept", $m === $S::clean( [ 'proxy_mode' => $m ] )['proxy_mode'] );
}
check( 'cf_seen kept', true === $S::clean( [ 'cf_seen' => 1 ] )['cf_seen'] );

// ------------------------------------------------------------------ auto proxy mode
check( 'auto, not seen => remote', 'remote' === $S::effective_proxy_mode( [ 'proxy_mode' => 'auto', 'cf_seen' => false ] ) );
check( 'auto, seen => cloudflare', 'cloudflare' === $S::effective_proxy_mode( [ 'proxy_mode' => 'auto', 'cf_seen' => true ] ) );
check( 'cloudflare always => cloudflare', 'cloudflare' === $S::effective_proxy_mode( [ 'proxy_mode' => 'cloudflare', 'cf_seen' => false ] ) );
check( 'remote ignores seen', 'remote' === $S::effective_proxy_mode( [ 'proxy_mode' => 'remote', 'cf_seen' => true ] ) );
check( 'missing mode => remote', 'remote' === $S::effective_proxy_mode( [] ) );
check( 'via CF: edge v4 + header', $S::via_cloudflare( [ 'REMOTE_ADDR' => '172.70.1.2', 'HTTP_CF_CONNECTING_IP' => '203.0.113.5' ] ) );
check( 'via CF: edge v6 + header', $S::via_cloudflare( [ 'REMOTE_ADDR' => '2a06:98c0:3600::103', 'HTTP_CF_CONNECTING_IP' => '2001:db8::1' ] ) );
check( 'not via CF: edge, no header', ! $S::via_cloudflare( [ 'REMOTE_ADDR' => '172.70.1.2' ] ) );
check( 'not via CF: edge, junk header', ! $S::via_cloudflare( [ 'REMOTE_ADDR' => '172.70.1.2', 'HTTP_CF_CONNECTING_IP' => 'evil' ] ) );
check( 'not via CF: direct + forged header', ! $S::via_cloudflare( [ 'REMOTE_ADDR' => '198.51.100.4', 'HTTP_CF_CONNECTING_IP' => '203.0.113.5' ] ) );
check( 'not via CF: WARP exit is outside the edge list', ! $S::via_cloudflare( [ 'REMOTE_ADDR' => '104.28.209.115', 'HTTP_CF_CONNECTING_IP' => '203.0.113.5' ] ) );
check( 'not via CF: no REMOTE_ADDR', ! $S::via_cloudflare( [ 'HTTP_CF_CONNECTING_IP' => '203.0.113.5' ] ) );
check( 'not via CF: array header', ! $S::via_cloudflare( [ 'REMOTE_ADDR' => '172.70.1.2', 'HTTP_CF_CONNECTING_IP' => [ 'x' ] ] ) );
check( 'hsts truthy', true === $c['hsts'] );
check( 'allowlist cleaned in settings', [ '1.2.3.4' ] === $c['allowlist'] );
check( 'unknown keys dropped', ! isset( $c['extra'] ) );
check( 'clean is idempotent', $c === $S::clean( $c ) );

// ------------------------------------------------------------------ headers
$h = WPASB_Security_Headers::headers( false, false, true );
check( 'nosniff', 'nosniff' === $h['X-Content-Type-Options'] );
check( 'XFO sameorigin', 'SAMEORIGIN' === $h['X-Frame-Options'] );
check( 'referrer policy', 'strict-origin-when-cross-origin' === $h['Referrer-Policy'] );
check( 'permissions policy minimal', isset( $h['Permissions-Policy'] ) );
check( 'no HSTS over http even when on', ! isset( $h['Strict-Transport-Security'] ) );
check( 'HSTS over https when on', isset( WPASB_Security_Headers::headers( false, true, true )['Strict-Transport-Security'] ) );
check( 'no HSTS when off', ! isset( WPASB_Security_Headers::headers( false, true, false )['Strict-Transport-Security'] ) );
check( 'embeds may be framed', ! isset( WPASB_Security_Headers::headers( true, false, false )['X-Frame-Options'] ) );
check( 'no CSP', ! isset( $h['Content-Security-Policy'] ) );

// ------------------------------------------------------------------ version hash
$t1 = WPASB_Hide_WP_Version::token( '7.1.3', 'salt' );
check( 'version token is 8 hex', 1 === preg_match( '/^[0-9a-f]{8}$/', $t1 ) );
check( 'version token hides the version', false === strpos( $t1, '7.1' ) );
check( 'token changes when WP version changes', $t1 !== WPASB_Hide_WP_Version::token( '7.1.4', 'salt' ) );
check( 'token stable for same version', $t1 === WPASB_Hide_WP_Version::token( '7.1.3', 'salt' ) );
check( 'token differs per site salt', $t1 !== WPASB_Hide_WP_Version::token( '7.1.3', 'other' ) );

echo "\n$pass passed, $fail failed\n";
exit( $fail ? 1 : 0 );
