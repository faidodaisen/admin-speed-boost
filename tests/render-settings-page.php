<?php
/**
 * Standalone render smoke test.
 *
 * Renders the settings page markup with stubbed WordPress functions so the
 * template is genuinely executed (no WordPress install required), then checks
 * the structural contract the CSS and JS depend on.
 *
 * Run: php tests/render-settings-page.php
 */

define( 'ABSPATH', __DIR__ . '/' );
define( 'WPASB_OPTION', 'wpasb_modules' );
define( 'WPASB_VERSION', '1.1.0' );
define( 'WPASB_URL', 'http://example.test/wp-content/plugins/admin-speed-boost/' );
define( 'WPASB_DIR', dirname( __DIR__ ) . '/' );
define( 'MINUTE_IN_SECONDS', 60 );

$GLOBALS['wpasb_options'] = [
	'wpasb_login_slug'     => 'control',
	'wpasb_login_redirect' => '404',
	'wpasb_login_splash'   => 0,
	'permalink_structure'  => '/%postname%/',
];

function get_option( $name, $default = false ) {
	return array_key_exists( $name, $GLOBALS['wpasb_options'] ) ? $GLOBALS['wpasb_options'][ $name ] : $default;
}
function current_user_can( $cap ) { return true; }
function esc_html( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES ); }
function esc_attr( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES ); }
function esc_url( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES ); }
function esc_url_raw( $t ) { return $t; }
function esc_html__( $t, $d = '' ) { return esc_html( $t ); }
function esc_attr__( $t, $d = '' ) { return esc_attr( $t ); }
function esc_html_e( $t, $d = '' ) { echo esc_html( $t ); }
function esc_attr_e( $t, $d = '' ) { echo esc_attr( $t ); }
function __( $t, $d = '' ) { return $t; }
function _e( $t, $d = '' ) { echo $t; }
function checked( $a, $b = true, $echo = true ) {
	$out = ( $a == $b ) ? ' checked="checked"' : '';
	if ( $echo ) { echo $out; }
	return $out;
}
function admin_url( $p = '' ) { return 'http://example.test/wp-admin/' . ltrim( $p, '/' ); }
function home_url( $p = '' ) { return 'http://example.test/' . ltrim( $p, '/' ); }
function trailingslashit( $s ) { return rtrim( $s, '/' ) . '/'; }
function settings_fields( $g ) { echo '<input type="hidden" name="option_page" value="' . esc_attr( $g ) . '">'; }
function wp_nonce_field( $a, $n ) { echo '<input type="hidden" name="' . esc_attr( $n ) . '" value="nonce">'; }
function wp_create_nonce( $a ) { return 'nonce'; }
function wp_get_attachment_image_url( $id, $size ) { return false; }
function number_format_i18n( $n ) { return number_format( (float) $n ); }
function add_action() {}
function do_action( $tag ) { if ( 'wpasb_settings_header' === $tag ) { WPASB_Updater::render_status_panel(); } }
function add_options_page() { return 'settings_page_wp-admin-speedboost'; }
function add_menu_page() { return 'toplevel_page_wp-admin-speedboost'; }
function add_submenu_page() { return 'toplevel_page_wp-admin-speedboost'; }
function settings_errors() {}
function register_setting() {}
function wp_die( $m ) { throw new RuntimeException( $m ); }
function selected( $a, $b = true, $echo = true ) {
	$out = ( (string) $a === (string) $b ) ? ' selected="selected"' : '';
	if ( $echo ) { echo $out; }
	return $out;
}
function esc_textarea( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES ); }
function is_multisite() { return false; }
function get_site_option( $n, $d = false ) { return $d; }
function apply_filters( $tag, $value ) { return $value; }
$_SERVER['REMOTE_ADDR'] = '203.0.113.9';

class WPASB_Plugin {
	public static function first_active( $files ) { return ''; }
	public static function plugin_name( $file ) { return $file; }
}
class WPASB_Hide_Login {
	const OPT_SLUG     = 'wpasb_login_slug';
	const OPT_REDIRECT = 'wpasb_login_redirect';
	public static function default_slug() { return 'control'; }
	public static function default_redirect() { return '404'; }
	public static function url_prefix() { return 'https://example.test/'; }
	public static function suggested_slug() { return 'login-test'; }
}

class WPASB_Custom_Login {
	const OPT_SPLASH = 'wpasb_login_splash';
	public static function default_splash_url() { return WPASB_URL . 'assets/login-splash.jpg'; }
}

class WPASB_Updater {
	public static function render_status_panel() {
		echo '<div class="wpasb-update-strip wpasb-update-strip--current"><p class="wpasb-update-state">'
			. '<span class="wpasb-update-version">Version ' . WPASB_VERSION . '</span></p>'
			. '<p class="wpasb-update-actions"><a class="wpasb-btn" href="#">Check again</a></p></div>';
	}
}

require __DIR__ . '/../includes/module-labels.php';

class WPASB_Module_Loader {
	public function get_modules() {
		$labels  = wpasb_module_labels();
		$modules = [];
		foreach ( $labels as $slug => $label ) {
			$modules[ $slug ] = [
				'name'        => $label['name'],
				'description' => $label['description'],
			];
		}
		return $modules;
	}
	public function get_settings() {
		$on = [ 'heartbeat', 'emoji-oembed', 'hide-login', 'custom-login', 'disable-xmlrpc' ];
		$s  = [];
		foreach ( array_keys( $this->get_modules() ) as $slug ) {
			$s[ $slug ] = in_array( $slug, $on, true );
		}
		return $s;
	}
	public function get_defaults() { return $this->get_settings(); }
}

require __DIR__ . '/../includes/class-settings-page.php';

$page = new WPASB_Settings_Page( new WPASB_Module_Loader() );

ob_start();
$page->render();
$html = ob_get_clean();

// ------------------------------------------------------------------
// Assertions
// ------------------------------------------------------------------
$failures = [];

function expect( $cond, $label, array &$failures ) {
	if ( ! $cond ) {
		$failures[] = $label;
	}
}

$loader  = new WPASB_Module_Loader();
$modules = $loader->get_modules();
$enabled = $loader->get_settings();
$total   = count( $modules );
$active  = count( array_filter( $enabled ) );

// Structure required by admin.css / admin.js.
foreach ( [
	'wpasb-page', 'wpasb-shell', 'wpasb-header', 'wpasb-update-strip',
	'wpasb-module-toolbar', 'wpasb-module-list', 'wpasb-module-row',
	'wpasb-list-group', 'wpasb-toggle-all',
	'wpasb-savebar', 'wpasb-cleanup', 'wpasb-server',
] as $cls ) {
	expect( false !== strpos( $html, 'class="' . $cls ) || false !== strpos( $html, $cls . '"' ) || false !== strpos( $html, $cls . ' ' ), "missing section class .$cls", $failures );
}

foreach ( [
	'wpasb-settings-form', 'wpasb-summary-count', 'wpasb-summary-state', 'wpasb-search',
	'wpasb-search-clear', 'wpasb-search-empty', 'wpasb-savebar', 'wpasb-discard', 'wpasb-save',
	'wpasb-cleanup', 'wpasb-cleanup-scan', 'wpasb-cleanup-scanning', 'wpasb-cleanup-review',
	'wpasb-cleanup-review-title', 'wpasb-cleanup-summary', 'wpasb-cleanup-cats', 'wpasb-cleanup-consent',
	'wpasb-cleanup-actions', 'wpasb-cleanup-cancel', 'wpasb-cleanup-run', 'wpasb-cleanup-gate',
	'wpasb-cleanup-progress', 'wpasb-cleanup-progress-title', 'wpasb-cleanup-percent', 'wpasb-cleanup-bar',
	'wpasb-cleanup-bar-fill', 'wpasb-cleanup-steps', 'wpasb-cleanup-status',
	'wpasb-cleanup-result', 'wpasb-cleanup-result-title', 'wpasb-cleanup-again',
	'wpasb-cleanup-announcement', 'wpasb-panel-hide-login', 'wpasb-panel-custom-login',
	'wpasb-login-slug', 'wpasb-login-redirect', 'wpasb-login-preview', 'wpasb-splash-id',
	'wpasb-splash-preview-img', 'wpasb-splash-choose', 'wpasb-splash-reset', 'wpasb-splash-error',
	'wpasb-config-code', 'wpasb-php-code',
	'wpasb-panel-login-limiter', 'wpasb-panel-user-enum-block', 'wpasb-panel-security-headers',
	'wpasb-sec-allowlist', 'wpasb-sec-proxy', 'wpasb-sec-limiter-remaining', 'wpasb-sec-author-archives', 'wpasb-sec-hsts',
] as $id ) {
	expect( false !== strpos( $html, 'id="' . $id . '"' ), "missing #$id", $failures );
}

// Every module must render exactly one row and one checkbox.
expect(
	substr_count( $html, 'class="wpasb-module-row' ) === $total,
	'module row count != ' . $total,
	$failures
);
expect(
	substr_count( $html, 'class="wpasb-module-input"' ) === $total,
	'module input count != ' . $total,
	$failures
);
foreach ( array_keys( $modules ) as $slug ) {
	expect(
		false !== strpos( $html, 'name="' . WPASB_OPTION . '[' . $slug . ']"' ),
		"module $slug has no form field",
		$failures
	);
}

// Header counter must report real numbers, not placeholders.
expect(
	false !== strpos( $html, "$active of $total modules enabled" ),
	'header summary does not report the real enabled count',
	$failures
);

// Cleanup must be outside the settings form, or running it would submit it.
$form_start = strpos( $html, 'id="wpasb-settings-form"' );
$form_end   = strpos( $html, '</form>', $form_start );
$cleanup_at = strpos( $html, 'id="wpasb-cleanup"' );
expect( $cleanup_at > $form_end, 'cleanup section is inside the settings form', $failures );

// Deleting is only reachable through scan -> review -> consent, which needs
// JavaScript. There must be no blind no-JS delete button left behind, only a
// notice that says why the section needs scripts.
expect( substr_count( $html, '<noscript>' ) >= 1, 'no no-JS notice for the cleanup', $failures );
expect( false === strpos( $html, 'name="action" value="wpasb_cleanup"' ), 'a no-JS delete form is still rendered', $failures );
expect( false === strpos( $html, 'wpasb_cleanup_nonce' ), 'a no-JS delete nonce is still rendered', $failures );

// The scan button ships hidden (shown by the script), and every panel after it
// starts hidden: nothing destructive is visible or focusable on first paint.
foreach ( [ 'wpasb-cleanup-scan', 'wpasb-cleanup-review', 'wpasb-cleanup-progress', 'wpasb-cleanup-result', 'wpasb-cleanup-scanning' ] as $id ) {
	expect( 1 === preg_match( '/id="' . $id . '"[^>]*\bhidden\b/', $html ), "#$id is not hidden on first paint", $failures );
}

// Consent gates the delete button: unticked and disabled on first paint.
expect( 1 === preg_match( '/<input type="checkbox"[^>]*id="wpasb-cleanup-consent"(?![^>]*checked)/', $html ), 'the consent checkbox starts ticked or is missing', $failures );
expect( 1 === preg_match( '/id="wpasb-cleanup-run"[^>]*\bdisabled\b/', $html ), 'the Clean up button starts enabled', $failures );
expect( 1 === preg_match( '/id="wpasb-cleanup-bar"[^>]*role="progressbar"[^>]*aria-valuenow="0"/', $html ), 'the progress bar has no progressbar role', $failures );

// Security sub-fields post into the wpasb_security option, with the marker
// that lets an unticked box save as off.
foreach ( [ 'present', 'limiter_remaining', 'allowlist', 'proxy_mode', 'author_archives', 'hsts' ] as $key ) {
	expect( false !== strpos( $html, 'name="wpasb_security[' . $key . ']"' ), "security field $key missing", $failures );
}
foreach ( [ 'login-limiter', 'user-enum-block', 'disable-file-editor', 'hide-wp-version', 'registration-guard', 'security-headers' ] as $slug ) {
	expect( 1 === preg_match( '/data-slug="' . $slug . '"[^>]*data-group-name="Security &amp; access"/', $html ), "$slug is not in the Security group", $failures );
}
// New security modules are off here, so their panels start hidden.
expect( 1 === preg_match( '/id="wpasb-panel-login-limiter"[^>]*\bhidden\b/', $html ), 'login-limiter panel visible while off', $failures );
expect( false !== strpos( $html, 'Your IP: <code>203.0.113.9</code>' ), 'detected IP hint missing', $failures );

// Hidden panels must start hidden when their module is off.
expect( preg_match( '/id="wpasb-panel-hide-login"[^>]*>/', $html, $m ) === 1, 'hide-login panel missing', $failures );

// Balanced tags for the elements JS queries by structure.
foreach ( [ 'form', 'section', 'div' ] as $tag ) {
	$open  = preg_match_all( '/<' . $tag . '[\s>]/', $html );
	$close = substr_count( $html, '</' . $tag . '>' );
	expect( $open === $close, "unbalanced <$tag>: $open open vs $close close", $failures );
}

// No external *asset* may be referenced. A plain anchor is fine — the footer
// credit links to the author's site — but anything the browser would fetch
// (stylesheet, script, image, font) must stay local.
$asset_tags = [ 'link', 'script', 'img', 'iframe', 'source', 'audio', 'video' ];
foreach ( $asset_tags as $tag ) {
	if ( preg_match_all( '/<' . $tag . '\b[^>]*>/i', $html, $m ) ) {
		foreach ( $m[0] as $element ) {
			expect(
				! preg_match( '#(src|href)\s*=\s*["\']https?://(?!example\.test)#i', $element ),
				"external asset referenced in <$tag>: " . substr( $element, 0, 120 ),
				$failures
			);
		}
	}
}

// The only outbound link on the page is the footer credit.
expect(
	0 === preg_match( '#<a\b[^>]*href="https?://(?!fidodesign\.net)#i', $html ),
	'anchors must not point anywhere except the fidodesign.net credit',
	$failures
);

echo 'Rendered ' . strlen( $html ) . " bytes, $total modules, $active enabled.\n";

// Optional: write a standalone preview page for visual inspection.
if ( in_array( '--dump', $argv, true ) ) {
	$css  = file_get_contents( __DIR__ . '/../assets/admin.css' );
	$js   = file_get_contents( __DIR__ . '/../assets/admin.js' );
	// The real page gets wpasbData from wp_localize_script; the preview needs
	// the same shape or the script aborts before binding anything.
	$boot = 'var wpasbData=' . json_encode(
		[
			'ajaxUrl' => 'about:blank',
			'nonce'   => 'preview',
			'i18n'    => [],
		]
	) . ';var wpasbLogin={frameTitle:"",frameButton:"",defaultUrl:""};';
	$out  = "<!doctype html><html><head><meta charset=\"utf-8\">"
		. "<meta name=\"viewport\" content=\"width=device-width, initial-scale=1\">"
		. "<title>Admin Speedboost preview</title>"
		. "<style>body{margin:0;padding:0 0 0 20px;background:#F5F5F5;"
		. "font-family:-apple-system,'Segoe UI',Roboto,sans-serif}"
		. ".screen-reader-text{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(1px,1px,1px,1px)}</style>"
		. "<style>{$css}</style></head><body>{$html}"
		. "<script>{$boot}</script><script>{$js}</script></body></html>";
	$path = __DIR__ . '/preview.html';
	file_put_contents( $path, $out );
	echo "Preview written: $path\n";
}

if ( $failures ) {
	echo "FAIL:\n - " . implode( "\n - ", $failures ) . "\n";
	exit( 1 );
}

echo "PASS: settings page markup contract OK.\n";
