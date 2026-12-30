<?php
/**
 * Admin settings page: the top-level Speedboost menu, Modules screen.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once WPASB_DIR . 'includes/security/class-security.php';

class WPASB_Settings_Page {

	const SLUG = 'wp-admin-speedboost';

	private $loader;
	private $hook_suffix = '';

	public function __construct( WPASB_Module_Loader $loader ) {
		$this->loader = $loader;
		add_action( 'admin_menu', [ $this, 'add_menu' ] );
		add_action( 'admin_init', [ $this, 'register_settings' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_assets' ] );
	}

	/**
	 * Modules screen URL. Every link and redirect goes through here so the
	 * location is set in one place.
	 */
	public static function url( $args = [] ) {
		$url = admin_url( 'admin.php?page=' . self::SLUG );

		return $args ? add_query_arg( $args, $url ) : $url;
	}

	public function add_menu() {
		// Old bookmarks and links point at Settings > Admin Speedboost. Send
		// them to the new location with their query args (settings-updated,
		// wpasb-cleaned) intact. Runs before any output.
		global $pagenow;
		if ( 'options-general.php' === $pagenow && isset( $_GET['page'] ) && self::SLUG === $_GET['page'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$args = wp_unslash( $_GET ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			unset( $args['page'] );
			wp_safe_redirect( self::url( is_array( $args ) ? $args : [] ) );
			exit;
		}

		$this->hook_suffix = add_menu_page(
			__( 'FD Admin Speedboost', 'fd-admin-speedboost' ),
			__( 'Speedboost', 'fd-admin-speedboost' ),
			'manage_options',
			self::SLUG,
			[ $this, 'render' ],
			'dashicons-performance',
			81
		);

		// First submenu entry renames the auto-created duplicate of the parent.
		add_submenu_page(
			self::SLUG,
			__( 'FD Admin Speedboost', 'fd-admin-speedboost' ),
			__( 'Modules', 'fd-admin-speedboost' ),
			'manage_options',
			self::SLUG,
			[ $this, 'render' ]
		);
	}

	public function register_settings() {
		register_setting(
			'wpasb_settings',
			WPASB_OPTION,
			[
				'type'              => 'array',
				'sanitize_callback' => [ $this, 'sanitize' ],
				'default'           => $this->loader->get_defaults(),
				'show_in_rest'      => false,
			]
		);

		register_setting(
			'wpasb_settings',
			WPASB_Hide_Login::OPT_SLUG,
			[
				'type'              => 'string',
				'sanitize_callback' => [ $this, 'sanitize_login_slug' ],
				'default'           => '',
				'show_in_rest'      => false,
			]
		);

		register_setting(
			'wpasb_settings',
			WPASB_Hide_Login::OPT_REDIRECT,
			[
				'type'              => 'string',
				'sanitize_callback' => [ $this, 'sanitize_redirect_slug' ],
				'default'           => WPASB_Hide_Login::default_redirect(),
				'show_in_rest'      => false,
			]
		);

		// Sub-fields of the security modules (allowlist, proxy mode, ...).
		// Same form and Save button as the switches.
		register_setting(
			'wpasb_settings',
			WPASB_Security::OPTION,
			[
				'type'              => 'array',
				'sanitize_callback' => [ $this, 'sanitize_security' ],
				'default'           => WPASB_Security::defaults(),
				'show_in_rest'      => false,
			]
		);

		register_setting(
			'wpasb_settings',
			WPASB_Custom_Login::OPT_SPLASH,
			[
				'type'              => 'integer',
				'sanitize_callback' => [ $this, 'sanitize_splash_id' ],
				'default'           => 0,
				'show_in_rest'      => false,
			]
		);
	}

	/**
	 * Security sub-fields. options.php posts null for a registered option that
	 * is missing from the form; keep the stored value then, as for a user
	 * without the capability.
	 */
	public function sanitize_security( $input ) {
		$current = WPASB_Security::clean( get_option( WPASB_Security::OPTION, [] ) );

		if ( ! current_user_can( 'manage_options' ) || ! is_array( $input ) ) {
			return $current;
		}

		// Unticked checkboxes post nothing. The marker field says the form
		// was really submitted, so a missing box means "off".
		if ( isset( $input['present'] ) ) {
			// cf_seen is set only by detect_cloudflare(), never by the form.
			unset( $input['cf_seen'] );

			foreach ( [ 'limiter_remaining', 'author_archives', 'hsts' ] as $key ) {
				if ( ! isset( $input[ $key ] ) ) {
					$input[ $key ] = false;
				}
			}
			unset( $input['present'] );
		}

		$clean = WPASB_Security::clean( array_merge( $current, $input ) );
		WPASB_Security::flush_settings();

		return $clean;
	}

	/**
	 * The splash image is stored as a Media Library attachment ID. Reject
	 * anything that is not a real image attachment and fall back to 0 (bundled
	 * default).
	 */
	public function sanitize_splash_id( $input ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return (int) get_option( WPASB_Custom_Login::OPT_SPLASH, 0 );
		}

		$id = (int) $input;

		if ( $id <= 0 ) {
			return 0;
		}

		if ( 'attachment' !== get_post_type( $id ) || false === strpos( (string) get_post_mime_type( $id ), 'image/' ) ) {
			return 0;
		}

		return $id;
	}

	/**
	 * A bad login slug locks everyone out, so reject collisions and keep the old
	 * value. The module switches are saved before this field.
	 */
	public function sanitize_login_slug( $input ) {
		$stored = (string) get_option( WPASB_Hide_Login::OPT_SLUG, '' );

		if ( ! current_user_can( 'manage_options' ) ) {
			return $stored;
		}

		$slug = sanitize_title_with_dashes( (string) $input );

		if ( $slug === $stored && '' !== $slug ) {
			return $stored;
		}

		if ( '' !== $slug ) {
			$problem = WPASB_Hide_Login::slug_problem( $slug );

			if ( '' !== $problem ) {
				$this->add_error_once(
					WPASB_Hide_Login::OPT_SLUG,
					'wpasb_login_slug_invalid',
					'reserved' === $problem
						? __( 'That login path is reserved by WordPress, so it was not used.', 'fd-admin-speedboost' )
						: __( 'That login path is already used by a page, post, file or folder on this site, so it was not used.', 'fd-admin-speedboost' )
				);
				$slug = '';
			}
		}

		if ( '' === $slug ) {
			// Never fall back to a guessable address; the notice below names it.
			$slug = '' !== $stored ? $stored : WPASB_Hide_Login::suggested_slug();
		}

		$modules = $this->loader->get_settings();

		if ( $slug !== $stored && ! empty( $modules['hide-login'] ) ) {
			$this->add_error_once(
				WPASB_Hide_Login::OPT_SLUG,
				'wpasb_login_slug_updated',
				sprintf(
					/* translators: %s: the new login URL */
					__( 'Your login page is now at %s. Bookmark it.', 'fd-admin-speedboost' ),
					esc_url( WPASB_Hide_Login::url_prefix() . $slug )
				),
				'success'
			);
		}

		return $slug;
	}

	private function add_error_once( $setting, $code, $message, $type = 'error' ) {
		if ( ! $this->has_settings_error( $code ) ) {
			add_settings_error( $setting, $code, $message, $type );
		}
	}

	/**
	 * WordPress runs a setting's sanitize_callback more than once per request
	 * (register_setting + the options.php update), so the same notice can be
	 * queued twice. Bail if this code is already registered.
	 */
	private function has_settings_error( $code ) {
		global $wp_settings_errors;

		if ( empty( $wp_settings_errors ) || ! is_array( $wp_settings_errors ) ) {
			return false;
		}

		foreach ( $wp_settings_errors as $error ) {
			if ( isset( $error['code'] ) && $error['code'] === $code ) {
				return true;
			}
		}

		return false;
	}

	public function sanitize_redirect_slug( $input ) {
		$current = get_option( WPASB_Hide_Login::OPT_REDIRECT, WPASB_Hide_Login::default_redirect() );

		if ( ! current_user_can( 'manage_options' ) ) {
			return $current;
		}

		$slug = sanitize_title_with_dashes( (string) $input );

		if ( '' === $slug ) {
			return WPASB_Hide_Login::default_redirect();
		}

		// The login slug is saved just before this field. Sending visitors who
		// hit wp-admin to the login page would hand out its address.
		if ( get_option( WPASB_Hide_Login::OPT_SLUG ) === $slug ) {
			$this->add_error_once(
				WPASB_Hide_Login::OPT_REDIRECT,
				'wpasb_login_redirect_same',
				__( 'The redirect path cannot be the login path, because it would reveal it. It was set to 404 instead.', 'fd-admin-speedboost' )
			);

			return WPASB_Hide_Login::default_redirect();
		}

		return $slug;
	}

	/**
	 * Whitelist sanitiser: only known module slugs survive, always as booleans.
	 */
	public function sanitize( $input ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return $this->loader->get_settings();
		}

		if ( ! is_array( $input ) ) {
			$input = [];
		}

		$clean = [];
		foreach ( $this->loader->get_modules() as $slug => $module ) {
			$clean[ $slug ] = ! empty( $input[ $slug ] );
		}

		return $clean;
	}

	/**
	 * Module groups, in the order the page lists them.
	 *
	 * @return array<string, array{title:string, description:string,
	 * slugs:string[]}>
	 */
	private function module_groups() {
		return [
			'performance' => [
				'title'       => __( 'Performance', 'fd-admin-speedboost' ),
				'description' => __( 'Fewer background requests and scripts.', 'fd-admin-speedboost' ),
				'slugs'       => [ 'heartbeat', 'emoji-oembed', 'jquery-migrate', 'lazy-gravatars' ],
			],
			'noise'       => [
				'title'       => __( 'Less admin noise', 'fd-admin-speedboost' ),
				'description' => __( 'Hide the parts of wp-admin you never use.', 'fd-admin-speedboost' ),
				'slugs'       => [ 'dashboard-widgets', 'site-health-prune', 'admin-bar-prune', 'vendor-notices-hide', 'imagick-nag-silence', 'admin-menu-editor' ],
			],
			'security'    => [
				'title'       => __( 'Security & access', 'fd-admin-speedboost' ),
				'description' => __( 'Protect the login and show less to strangers.', 'fd-admin-speedboost' ),
				'slugs'       => [ 'login-limiter', 'user-enum-block', 'rest-lockdown', 'disable-app-passwords', 'disable-xmlrpc', 'hide-login', 'disable-file-editor', 'hide-wp-version', 'registration-guard', 'security-headers' ],
			],
			'editing'     => [
				'title'       => __( 'Editing & login', 'fd-admin-speedboost' ),
				'description' => __( 'Choose how editing and the login screen work.', 'fd-admin-speedboost' ),
				'slugs'       => [ 'disable-comments', 'classic-editor', 'duplicate-post', 'custom-login' ],
			],
		];
	}

	/**
	 * Splits a module description into its first sentence, which is always
	 * visible, and the rest, which goes under Details.
	 *
	 * @return array{0:string, 1:string}
	 */
	private function split_description( $description ) {
		$description = trim( (string) $description );

		if ( ! preg_match( '/^(.+?[.!?])(\s+)(\S.*)$/su', $description, $m ) ) {
			return [ $description, '' ];
		}

		return [ trim( $m[1] ), trim( $m[3] ) ];
	}

	public function enqueue_assets( $hook ) {
		if ( ! $this->hook_suffix || $hook !== $this->hook_suffix ) {
			return;
		}

		wp_enqueue_style(
			'wpasb-admin',
			WPASB_URL . 'assets/admin.css',
			[],
			WPASB_VERSION
		);

		// Media picker for the Custom Login splash image.
		wp_enqueue_media();
		wp_enqueue_script(
			'wpasb-admin',
			WPASB_URL . 'assets/admin.js',
			[ 'jquery' ],
			WPASB_VERSION,
			true
		);
		wp_localize_script(
			'wpasb-admin',
			'wpasbLogin',
			[
				'frameTitle'  => __( 'Select login splash image', 'fd-admin-speedboost' ),
				'frameButton' => __( 'Use this image', 'fd-admin-speedboost' ),
				'defaultUrl'  => esc_url_raw( WPASB_Custom_Login::default_splash_url() ),
			]
		);

		wp_localize_script(
			'wpasb-admin',
			'wpasbData',
			[
				'ajaxUrl' => esc_url_raw( admin_url( 'admin-ajax.php' ) ),
				'nonce'   => wp_create_nonce( 'wpasb_cleanup' ),
				'homeUrl' => trailingslashit( home_url() ) . ( get_option( 'permalink_structure' ) ? '' : '?' ),
				'i18n'    => [
					'saved'          => __( 'Saved configuration', 'fd-admin-speedboost' ),
					'unsaved'        => __( 'Unsaved changes', 'fd-admin-speedboost' ),
					/* translators: %1$d: selected count, %2$d: total modules */
					'selectedCount'  => __( '%1$d of %2$d selected', 'fd-admin-speedboost' ),
					/* translators: %1$d: enabled count, %2$d: total modules */
					'enabledCount'   => __( '%1$d of %2$d modules enabled', 'fd-admin-speedboost' ),
					'willEnable'     => __( 'Will enable when saved', 'fd-admin-speedboost' ),
					'willDisable'    => __( 'Will disable when saved', 'fd-admin-speedboost' ),
					'enabled'        => __( 'Enabled', 'fd-admin-speedboost' ),
					'disabled'       => __( 'Disabled', 'fd-admin-speedboost' ),
					'settingsMoved'  => __( 'Settings changed', 'fd-admin-speedboost' ),
					/* translators: %1$d: matching modules, %2$d: total modules */
					'searchStatus'   => __( 'Showing %1$d of %2$d modules.', 'fd-admin-speedboost' ),
					'saving'         => __( 'Saving...', 'fd-admin-speedboost' ),
					'cleaning'       => __( 'Cleaning database...', 'fd-admin-speedboost' ),
					'cleanStarted'   => __( 'Database cleanup started.', 'fd-admin-speedboost' ),
					'cleanSlow'      => __( 'Still working. Larger databases can take longer.', 'fd-admin-speedboost' ),
					'cleanDone'      => __( 'Cleanup complete', 'fd-admin-speedboost' ),
					'cleanDoneMsg'   => __( 'The database was cleaned. Here is what changed.', 'fd-admin-speedboost' ),
					'cleanFailed'    => __( 'Cleanup could not finish', 'fd-admin-speedboost' ),
					'cleanUnknown'   => __( 'Cleanup status unknown', 'fd-admin-speedboost' ),
					'cleanLost'      => __( 'The connection ended before a result arrived. The cleanup may still be running. Reload the page in a minute before trying again.', 'fd-admin-speedboost' ),
					'cleanGeneric'   => __( 'The cleanup could not be completed. Nothing further was deleted.', 'fd-admin-speedboost' ),
					'cleanPartial'   => __( 'The cleanup stopped part-way. Steps that already finished are not rolled back.', 'fd-admin-speedboost' ),
					'scanning'       => __( 'Scanning your database...', 'fd-admin-speedboost' ),
					'scanSlow'       => __( 'Still scanning. Larger databases can take longer.', 'fd-admin-speedboost' ),
					'scanFailed'     => __( 'The scan could not finish', 'fd-admin-speedboost' ),
					'scanGeneric'    => __( 'The scan could not be completed. Nothing was deleted.', 'fd-admin-speedboost' ),
					/* translators: %s: number of records found */
					'scanDone'       => __( 'Scan complete. %s found.', 'fd-admin-speedboost' ),
					'nothingFound'   => __( 'Nothing to clean.', 'fd-admin-speedboost' ),
					/* translators: %s: number of records */
					'recordsOne'     => __( '%s record', 'fd-admin-speedboost' ),
					/* translators: %s: number of records */
					'recordsMany'    => __( '%s records', 'fd-admin-speedboost' ),
					/* translators: %s: number of tables */
					'tablesOne'      => __( '%s table', 'fd-admin-speedboost' ),
					/* translators: %s: number of tables */
					'tablesMany'     => __( '%s tables', 'fd-admin-speedboost' ),
					/* translators: %s: a count of tables, e.g. "3 tables" */
					'tablesToDo'     => __( '%s to optimise', 'fd-admin-speedboost' ),
					/* translators: %s: a size such as 3.2 MB */
					'aboutSize'      => __( 'about %s', 'fd-admin-speedboost' ),
					'nothingToClean' => __( 'Nothing to clean', 'fd-admin-speedboost' ),
					'viewRecords'    => __( 'View records', 'fd-admin-speedboost' ),
					'hideRecords'    => __( 'Hide records', 'fd-admin-speedboost' ),
					/* translators: %s: number of records not yet shown */
					'showMoreLeft'   => __( 'Show more (%s left)', 'fd-admin-speedboost' ),
					'cancel'         => __( 'Cancel', 'fd-admin-speedboost' ),
					'close'          => __( 'Close', 'fd-admin-speedboost' ),
					'cleanSomeLeft'  => __( 'Some records could not be removed and are still there. Scan again to see which.', 'fd-admin-speedboost' ),
					'loadingMore'    => __( 'Loading...', 'fd-admin-speedboost' ),
					'listFailed'     => __( 'The records could not be loaded.', 'fd-admin-speedboost' ),
					/* translators: %s: category name, e.g. Post revisions */
					'includeCat'     => __( 'Include %s', 'fd-admin-speedboost' ),
					/* translators: %s: number of items */
					'runOne'         => __( 'Clean up %s item', 'fd-admin-speedboost' ),
					/* translators: %s: number of items */
					'runMany'        => __( 'Clean up %s items', 'fd-admin-speedboost' ),
					'runNone'        => __( 'Clean up', 'fd-admin-speedboost' ),
					'gatePick'       => __( 'Select at least one category.', 'fd-admin-speedboost' ),
					'gateConsent'    => __( 'Tick the confirmation first.', 'fd-admin-speedboost' ),
					'stepRevisions'  => __( 'Deleting post revisions', 'fd-admin-speedboost' ),
					'stepTransients' => __( 'Removing expired transients', 'fd-admin-speedboost' ),
					'stepOrphanPostmeta'    => __( 'Removing orphaned post meta', 'fd-admin-speedboost' ),
					'stepOrphanCommentmeta' => __( 'Removing orphaned comment meta', 'fd-admin-speedboost' ),
					'stepTables'     => __( 'Optimising database tables', 'fd-admin-speedboost' ),
					'stepFinish'     => __( 'Refreshing caches', 'fd-admin-speedboost' ),
					/* translators: %s: number of records waiting */
					'detailQueued'   => __( '%s waiting', 'fd-admin-speedboost' ),
					/* translators: 1: records done so far, 2: total records */
					'detailProgress' => __( '%1$s of %2$s', 'fd-admin-speedboost' ),
					/* translators: %s: number of records deleted */
					'detailDeleted'  => __( '%s deleted', 'fd-admin-speedboost' ),
					/* translators: %s: number of tables optimised */
					'detailOptimised' => __( '%s optimised', 'fd-admin-speedboost' ),
					/* translators: %s: name of the table being optimised */
					'detailOptimising' => __( 'Optimising %s', 'fd-admin-speedboost' ),
					/* translators: 1: records removed, 2: records that could not be removed */
					'detailPartial'  => __( '%1$s removed, %2$s could not be', 'fd-admin-speedboost' ),
					'detailDone'     => __( 'Done', 'fd-admin-speedboost' ),
					'detailFailed'   => __( 'Stopped', 'fd-admin-speedboost' ),
					/* translators: %s: name of the cleanup step that just finished */
					'stepFinished'   => __( '%s: done.', 'fd-admin-speedboost' ),
					'notAvailable'   => __( 'Not available', 'fd-admin-speedboost' ),
					'copied'         => __( 'Copied', 'fd-admin-speedboost' ),
					'copyCode'       => __( 'Copy code', 'fd-admin-speedboost' ),
					'copyFailed'     => __( 'Could not copy automatically. Select and copy the code below.', 'fd-admin-speedboost' ),
					'mediaFailed'    => __( 'The media library could not open. Reload this page and try again.', 'fd-admin-speedboost' ),
					'customImage'    => __( 'Custom image', 'fd-admin-speedboost' ),
					'defaultImage'   => __( 'Bundled default image', 'fd-admin-speedboost' ),
					/* translators: %s: the login URL that will apply after saving */
					'loginPreviewNew' => __( 'Login URL after saving: %s', 'fd-admin-speedboost' ),
					/* translators: %s: the currently active login URL */
					'loginPreviewNow' => __( 'Current login URL: %s', 'fd-admin-speedboost' ),
				],
			]
		);
	}

	/**
	 * Inline monochrome icons. Kept here so no external asset is ever fetched.
	 */
	private function icon( $name ) {
		$paths = [
			'check'   => '<path d="M3.5 8.5 6.5 11.5 12.5 4.5"/>',
			'circle'  => '<circle cx="8" cy="8" r="4.75"/>',
			'warn'    => '<path d="M8 2.75 14.5 13.5H1.5L8 2.75Z"/><path d="M8 6.75v3"/><path d="M8 11.75h.01"/>',
			'search'  => '<circle cx="7.25" cy="7.25" r="4.5"/><path d="M10.6 10.6 13.5 13.5"/>',
			'clear'   => '<path d="M4 4 12 12"/><path d="M12 4 4 12"/>',
			'copy'    => '<rect x="5.5" y="5.5" width="8" height="8" rx="1.5"/><path d="M10.5 3.5h-6a1 1 0 0 0-1 1v6"/>',
			'trash'   => '<path d="M3 4.5h10"/><path d="M6.5 4.5V3h3v1.5"/><path d="M4.5 4.5 5 13.5h6l.5-9"/>',
			'refresh' => '<path d="M13 8a5 5 0 1 1-1.6-3.65"/><path d="M13.25 2v3h-3"/>',
		];

		if ( empty( $paths[ $name ] ) ) {
			return '';
		}

		return '<svg class="wpasb-icon wpasb-icon--' . esc_attr( $name ) . '" viewBox="0 0 16 16" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $paths[ $name ] . '</svg>';
	}

	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'fd-admin-speedboost' ) );
		}

		// Settings > * screens get this from options-head.php; a top-level
		// menu page has to print its own save notices.
		settings_errors();

		$modules = $this->loader->get_modules();
		$enabled = $this->loader->get_settings();
		$groups  = $this->module_groups();

		$total  = count( $modules );
		$active = 0;
		foreach ( $modules as $slug => $module ) {
			if ( ! empty( $enabled[ $slug ] ) ) {
				$active++;
			}
		}

		// One list, ordered by group.
		$ordered = [];
		$claimed = [];
		foreach ( $groups as $key => $group ) {
			foreach ( $group['slugs'] as $slug ) {
				if ( isset( $modules[ $slug ] ) ) {
					$ordered[ $slug ] = [
						'module' => $modules[ $slug ],
						'group'  => $group['title'],
					];
					$claimed[ $slug ] = true;
				}
			}
		}
		// Any module added later without a group still has to appear somewhere.
		foreach ( $modules as $slug => $module ) {
			if ( empty( $claimed[ $slug ] ) ) {
				$ordered[ $slug ] = [
					'module' => $module,
					'group'  => $groups['performance']['title'],
				];
			}
		}
		?>
		<div class="wpasb-page">
			<div class="wpasb-shell">

				<header class="wpasb-header">
					<div class="wpasb-header-identity">
						<h1 class="wpasb-header-title"><?php esc_html_e( 'FD Admin Speedboost', 'fd-admin-speedboost' ); ?></h1>
						<p class="wpasb-header-subtitle"><?php esc_html_e( 'Less clutter in wp-admin and a safer login.', 'fd-admin-speedboost' ); ?></p>
					</div>
					<div class="wpasb-header-summary" id="wpasb-summary">
						<p class="wpasb-summary-count" id="wpasb-summary-count"
							data-total="<?php echo esc_attr( $total ); ?>">
							<?php
							printf(
								/* translators: %1$d: enabled modules, %2$d: total modules */
								esc_html__( '%1$d of %2$d modules enabled', 'fd-admin-speedboost' ),
								(int) $active,
								(int) $total
							);
							?>
						</p>
						<p class="wpasb-summary-state" id="wpasb-summary-state"><?php esc_html_e( 'Saved configuration', 'fd-admin-speedboost' ); ?></p>
					</div>
				</header>

				<?php
				/** Fires under the page header of the Modules screen. */
				do_action( 'wpasb_settings_header' );
				?>

				<?php if ( WPASB_Security::safe_mode() ) : ?>
					<div class="notice notice-warning inline"><p>
						<?php
						printf(
							/* translators: %s: constant name */
							esc_html__( 'Security safe mode is on (%s in wp-config.php): the login limiter and the other new security modules are not running, whatever their switches say.', 'fd-admin-speedboost' ),
							'<code>WPASB_SECURITY_SAFE_MODE</code>'
						);
						?>
					</p></div>
				<?php endif; ?>

				<form method="post" action="options.php" class="wpasb-form" id="wpasb-settings-form">
					<?php settings_fields( 'wpasb_settings' ); ?>

					<div class="wpasb-module-toolbar">
						<div class="wpasb-module-toolbar-text">
							<h2 class="wpasb-section-title"><?php esc_html_e( 'Modules', 'fd-admin-speedboost' ); ?></h2>
							<p class="wpasb-section-desc"><?php esc_html_e( 'Switches take effect only after you save.', 'fd-admin-speedboost' ); ?></p>
						</div>
						<div class="wpasb-module-tools">
							<div class="wpasb-search-control">
								<label class="screen-reader-text" for="wpasb-search"><?php esc_html_e( 'Find a module', 'fd-admin-speedboost' ); ?></label>
								<?php echo $this->icon( 'search' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
								<input type="search" id="wpasb-search" class="wpasb-search-input" autocomplete="off"
									placeholder="<?php esc_attr_e( 'Find a module...', 'fd-admin-speedboost' ); ?>">
								<button type="button" class="wpasb-search-clear" id="wpasb-search-clear" hidden>
									<span class="screen-reader-text"><?php esc_html_e( 'Clear search', 'fd-admin-speedboost' ); ?></span>
									<?php echo $this->icon( 'clear' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
								</button>
							</div>
							<?php
							// Enables everything, or disables everything when
							// all modules are on.
							$all_on = ( $active === $total );
							?>
							<button type="button" class="wpasb-btn wpasb-btn--quiet" id="wpasb-toggle-all"
								data-enable-label="<?php esc_attr_e( 'Enable all', 'fd-admin-speedboost' ); ?>"
								data-disable-label="<?php esc_attr_e( 'Disable all', 'fd-admin-speedboost' ); ?>">
								<?php echo $all_on ? esc_html__( 'Disable all', 'fd-admin-speedboost' ) : esc_html__( 'Enable all', 'fd-admin-speedboost' ); ?>
							</button>
						</div>
						<p class="wpasb-search-status screen-reader-text" id="wpasb-search-status" role="status" aria-live="polite"></p>
					</div>

					<p class="wpasb-search-empty" id="wpasb-search-empty" hidden>
						<?php esc_html_e( 'No modules match your search.', 'fd-admin-speedboost' ); ?>
						<button type="button" class="wpasb-link-button" data-wpasb-clear-search><?php esc_html_e( 'Clear search', 'fd-admin-speedboost' ); ?></button>
					</p>

					<div class="wpasb-module-list">
						<?php
						$last_group = '';
						foreach ( $ordered as $slug => $entry ) :
							$module = $entry['module'];
							$is_on  = ! empty( $enabled[ $slug ] );
							$wide   = in_array( $slug, [ 'hide-login', 'custom-login', 'login-limiter', 'user-enum-block', 'security-headers' ], true );
							// The row shows only the first sentence.
							list( $lead ) = $this->split_description( $module['description'] );
							$new_group    = ( $entry['group'] !== $last_group );
							$last_group   = $entry['group'];
							?>
							<?php if ( $new_group ) : ?>
								<p class="wpasb-list-group" data-group-label="<?php echo esc_attr( $entry['group'] ); ?>">
									<?php echo esc_html( $entry['group'] ); ?>
								</p>
							<?php endif; ?>

							<div class="wpasb-module-row<?php echo $wide ? ' wpasb-module-row--expandable' : ''; ?>"
								data-slug="<?php echo esc_attr( $slug ); ?>"
								data-initial="<?php echo $is_on ? '1' : '0'; ?>"
								data-group-name="<?php echo esc_attr( $entry['group'] ); ?>">
								<label class="wpasb-toggle" for="wpasb-<?php echo esc_attr( $slug ); ?>">
									<span class="screen-reader-text">
										<?php
										printf(
											/* translators: %s: module name */
											esc_html__( 'Enable %s', 'fd-admin-speedboost' ),
											esc_html( $module['name'] )
										);
										?>
									</span>
									<input
										type="checkbox"
										id="wpasb-<?php echo esc_attr( $slug ); ?>"
										class="wpasb-module-input"
										name="<?php echo esc_attr( WPASB_OPTION ); ?>[<?php echo esc_attr( $slug ); ?>]"
										value="1"
										<?php echo $wide ? 'aria-controls="wpasb-panel-' . esc_attr( $slug ) . '"' : ''; ?>
										<?php checked( $is_on ); ?>
									>
									<span class="wpasb-toggle-slider" aria-hidden="true"></span>
								</label>

								<div class="wpasb-row-text">
									<span class="wpasb-row-name"><?php echo esc_html( $module['name'] ); ?></span>
									<span class="wpasb-row-desc"><?php echo esc_html( $lead ); ?></span>
									<?php if ( 'admin-menu-editor' === $slug && $is_on ) : ?>
										<a class="wpasb-row-link" href="<?php echo esc_url( admin_url( 'admin.php?page=wpasb-admin-menu' ) ); ?>"><?php esc_html_e( 'Manage menu', 'fd-admin-speedboost' ); ?></a>
									<?php endif; ?>
								</div>

								<span class="wpasb-row-state" data-state="<?php echo $is_on ? 'on' : 'off'; ?>"></span>

								<?php if ( 'hide-login' === $slug ) : ?>
									<?php $this->render_login_fields( $is_on ); ?>
								<?php elseif ( 'custom-login' === $slug ) : ?>
									<?php $this->render_custom_login_fields( $is_on ); ?>
								<?php elseif ( 'login-limiter' === $slug ) : ?>
									<?php $this->render_limiter_fields( $is_on ); ?>
								<?php elseif ( 'user-enum-block' === $slug ) : ?>
									<?php $this->render_enum_fields( $is_on ); ?>
								<?php elseif ( 'security-headers' === $slug ) : ?>
									<?php $this->render_headers_fields( $is_on ); ?>
								<?php endif; ?>
							</div>
						<?php endforeach; ?>
					</div>

					<div class="wpasb-savebar" id="wpasb-savebar">
						<p class="wpasb-savebar-status"><?php esc_html_e( 'Unsaved changes', 'fd-admin-speedboost' ); ?></p>
						<div class="wpasb-savebar-actions">
							<button type="button" class="wpasb-btn wpasb-btn--ghost" id="wpasb-discard"><?php esc_html_e( 'Discard changes', 'fd-admin-speedboost' ); ?></button>
							<button type="submit" class="wpasb-btn wpasb-btn--primary" id="wpasb-save"><?php esc_html_e( 'Save changes', 'fd-admin-speedboost' ); ?></button>
						</div>
					</div>
				</form>

				<?php $this->render_cleanup_section(); ?>

				<section class="wpasb-server">
					<h2 class="wpasb-section-title"><?php esc_html_e( 'Server recommendations', 'fd-admin-speedboost' ); ?></h2>
					<p class="wpasb-section-desc"><?php esc_html_e( 'These are managed on your server, not by the module switches above.', 'fd-admin-speedboost' ); ?></p>

					<div class="wpasb-server-grid">
						<div class="wpasb-panel wpasb-config-card">
							<h3 class="wpasb-panel-title"><?php esc_html_e( 'WordPress configuration', 'fd-admin-speedboost' ); ?></h3>
							<p class="wpasb-panel-desc">
								<?php
								printf(
									/* translators: %s: the wp-config.php marker comment */
									esc_html__( 'A recommendation to review, not something this plugin applies. Add it above the %s line.', 'fd-admin-speedboost' ),
									'<code>' . esc_html( "/* That's all, stop editing! */" ) . '</code>'
								);
								?>
							</p>
							<div class="wpasb-code-toolbar">
								<span class="wpasb-code-filename">wp-config.php</span>
								<button type="button" class="wpasb-btn wpasb-btn--quiet wpasb-copy" data-copy-target="wpasb-config-code">
									<?php echo $this->icon( 'copy' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
									<span class="wpasb-copy-label"><?php esc_html_e( 'Copy code', 'fd-admin-speedboost' ); ?></span>
								</button>
							</div>
							<pre class="wpasb-code" id="wpasb-config-code"><?php echo esc_html(
								"define( 'WP_POST_REVISIONS', 5 );\n"
								. "define( 'EMPTY_TRASH_DAYS', 7 );\n"
								. "define( 'AUTOSAVE_INTERVAL', 120 );\n"
								. "define( 'WP_CRON_LOCK_TIMEOUT', 60 );\n"
								. "define( 'DISALLOW_FILE_EDIT', true );\n"
								. "define( 'CONCATENATE_SCRIPTS', true );\n"
								. "define( 'COMPRESS_SCRIPTS', true );\n"
								. "define( 'COMPRESS_CSS', true );"
							); ?></pre>
							<p class="wpasb-copy-status screen-reader-text" role="status" aria-live="polite"></p>
						</div>

						<?php $this->render_opcache_card(); ?>
					</div>
				</section>

				<footer class="wpasb-footer">
					<p class="wpasb-footer-credit">
						<?php
						printf(
							/* translators: %s: link to the plugin author's website */
							esc_html__( 'FD Admin Speedboost by %s', 'fd-admin-speedboost' ),
							'<a href="https://fidodesign.net/" target="_blank" rel="noopener noreferrer">Fido Design</a>'
						);
						?>
					</p>
				</footer>

			</div>
		</div>
		<?php
	}

	/**
	 * Database cleanup. The whole flow lives outside the settings form so a
	 * cleanup can never submit or discard unsaved module edits.
	 */
	private function render_cleanup_section() {
		?>
		<section class="wpasb-cleanup" id="wpasb-cleanup" data-state="idle">
			<div class="wpasb-cleanup-intro">
				<div class="wpasb-cleanup-text">
					<h2 class="wpasb-cleanup-title"><?php esc_html_e( 'Database cleanup', 'fd-admin-speedboost' ); ?></h2>
					<p class="wpasb-cleanup-desc"><?php esc_html_e( 'Delete revisions and expired transients, remove orphaned metadata, optimise tables.', 'fd-admin-speedboost' ); ?></p>
					<p class="wpasb-cleanup-hint"><?php esc_html_e( 'Start with a scan. It only reads your database, and nothing is deleted until you have reviewed the results and confirmed.', 'fd-admin-speedboost' ); ?></p>
					<p class="wpasb-cleanup-warning">
						<?php echo $this->icon( 'warn' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
						<span><?php esc_html_e( 'Permanently deletes data. Back up first.', 'fd-admin-speedboost' ); ?></span>
					</p>
				</div>
				<div class="wpasb-cleanup-launch">
					<?php /* Hidden until the script runs: without JavaScript there is no scan, so no button. */ ?>
					<button type="button" class="wpasb-btn wpasb-btn--light" id="wpasb-cleanup-scan" hidden><?php esc_html_e( 'Scan database', 'fd-admin-speedboost' ); ?></button>
				</div>
			</div>

			<noscript>
				<p class="wpasb-cleanup-nojs"><?php esc_html_e( 'JavaScript is required to scan and review the cleanup before anything is deleted. Turn it on for this page to use database cleanup.', 'fd-admin-speedboost' ); ?></p>
			</noscript>

			<p class="wpasb-cleanup-scanning" id="wpasb-cleanup-scanning" role="status" hidden>
				<span class="wpasb-spinner" aria-hidden="true"></span>
				<span class="wpasb-cleanup-scanning-text"><?php esc_html_e( 'Scanning your database...', 'fd-admin-speedboost' ); ?></span>
			</p>

			<div class="wpasb-cleanup-review" id="wpasb-cleanup-review" hidden>
				<h3 class="wpasb-cleanup-review-title" id="wpasb-cleanup-review-title" tabindex="-1"><?php esc_html_e( 'Review what will be cleaned', 'fd-admin-speedboost' ); ?></h3>
				<p class="wpasb-cleanup-summary" id="wpasb-cleanup-summary"></p>

				<ul class="wpasb-cats" id="wpasb-cleanup-cats"></ul>

				<p class="wpasb-cleanup-note" id="wpasb-cleanup-note" hidden></p>

				<div class="wpasb-cleanup-consent" id="wpasb-cleanup-consent-wrap">
					<label class="wpasb-check wpasb-check--consent">
						<input type="checkbox" class="wpasb-check-input" id="wpasb-cleanup-consent">
						<span class="wpasb-check-box" aria-hidden="true"></span>
						<span class="wpasb-check-label"><?php esc_html_e( 'I have reviewed the list above, I have a backup, and I understand the selected records will be permanently deleted.', 'fd-admin-speedboost' ); ?></span>
					</label>
					<p class="wpasb-cleanup-note"><?php esc_html_e( 'This does not save your module settings. Anything unsaved above stays unsaved.', 'fd-admin-speedboost' ); ?></p>
				</div>

				<div class="wpasb-cleanup-actions" id="wpasb-cleanup-actions">
					<button type="button" class="wpasb-btn wpasb-btn--outline-dark" id="wpasb-cleanup-cancel"><?php esc_html_e( 'Cancel', 'fd-admin-speedboost' ); ?></button>
					<button type="button" class="wpasb-btn wpasb-btn--light" id="wpasb-cleanup-run" disabled aria-describedby="wpasb-cleanup-gate"><?php esc_html_e( 'Clean up', 'fd-admin-speedboost' ); ?></button>
					<p class="wpasb-cleanup-gate" id="wpasb-cleanup-gate"></p>
				</div>
			</div>

			<div class="wpasb-cleanup-progress" id="wpasb-cleanup-progress" hidden>
				<div class="wpasb-progress-head">
					<h3 class="wpasb-progress-title" id="wpasb-cleanup-progress-title" tabindex="-1"><?php esc_html_e( 'Cleaning database...', 'fd-admin-speedboost' ); ?></h3>
					<span class="wpasb-progress-percent" id="wpasb-cleanup-percent" aria-hidden="true">0%</span>
				</div>
				<div class="wpasb-progress-track" id="wpasb-cleanup-bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" aria-labelledby="wpasb-cleanup-progress-title">
					<div class="wpasb-progress-fill" id="wpasb-cleanup-bar-fill"></div>
				</div>
				<ul class="wpasb-steps" id="wpasb-cleanup-steps"></ul>
				<p class="wpasb-progress-status" id="wpasb-cleanup-status"></p>
			</div>

			<section class="wpasb-cleanup-result" id="wpasb-cleanup-result" aria-labelledby="wpasb-cleanup-result-title" hidden>
				<div class="wpasb-cleanup-result-heading">
					<span class="wpasb-cleanup-result-icon" aria-hidden="true"></span>
					<h3 id="wpasb-cleanup-result-title" tabindex="-1"></h3>
				</div>
				<p class="wpasb-cleanup-result-message"></p>
				<dl class="wpasb-cleanup-result-grid">
					<div class="wpasb-cleanup-result-item" data-key="revisions">
						<dt class="wpasb-cleanup-result-label"><?php esc_html_e( 'Revisions deleted', 'fd-admin-speedboost' ); ?></dt>
						<dd class="wpasb-cleanup-result-value">-</dd>
					</div>
					<div class="wpasb-cleanup-result-item" data-key="transients">
						<dt class="wpasb-cleanup-result-label"><?php esc_html_e( 'Expired transients deleted', 'fd-admin-speedboost' ); ?></dt>
						<dd class="wpasb-cleanup-result-value">-</dd>
					</div>
					<div class="wpasb-cleanup-result-item" data-key="orphan_meta">
						<dt class="wpasb-cleanup-result-label"><?php esc_html_e( 'Orphaned meta rows removed', 'fd-admin-speedboost' ); ?></dt>
						<dd class="wpasb-cleanup-result-value">-</dd>
					</div>
					<div class="wpasb-cleanup-result-item" data-key="tables">
						<dt class="wpasb-cleanup-result-label"><?php esc_html_e( 'Tables optimised', 'fd-admin-speedboost' ); ?></dt>
						<dd class="wpasb-cleanup-result-value">-</dd>
					</div>
					<div class="wpasb-cleanup-result-item wpasb-cleanup-result-item--full" data-key="skipped_innodb">
						<dt class="wpasb-cleanup-result-label"><?php esc_html_e( 'InnoDB tables skipped', 'fd-admin-speedboost' ); ?></dt>
						<dd class="wpasb-cleanup-result-value">-</dd>
					</div>
				</dl>
				<p class="wpasb-cleanup-result-note"></p>
				<div class="wpasb-cleanup-result-actions">
					<button type="button" class="wpasb-btn wpasb-btn--outline-dark" id="wpasb-cleanup-again"><?php esc_html_e( 'Scan again', 'fd-admin-speedboost' ); ?></button>
				</div>
			</section>

			<p class="wpasb-cleanup-announcement screen-reader-text" id="wpasb-cleanup-announcement" role="status" aria-live="polite" aria-atomic="true"></p>
		</section>
		<?php
	}

	/**
	 * Login slug fields, attached under the Hide Login URL module card.
	 */
	private function render_login_fields( $active ) {
		$prefix    = WPASB_Hide_Login::url_prefix();
		$slug      = (string) get_option( WPASB_Hide_Login::OPT_SLUG, '' );
		if ( '' === $slug ) {
			$slug = $active ? WPASB_Hide_Login::default_slug() : WPASB_Hide_Login::suggested_slug();
		}
		$redirect  = get_option( WPASB_Hide_Login::OPT_REDIRECT, WPASB_Hide_Login::default_redirect() );
		?>
		<div class="wpasb-module-settings wpasb-login-settings" id="wpasb-panel-hide-login" <?php echo $active ? '' : 'hidden'; ?>>
			<div class="wpasb-field-row">
				<p class="wpasb-field">
					<label class="wpasb-field-label" for="wpasb-login-slug"><?php esc_html_e( 'Login path', 'fd-admin-speedboost' ); ?></label>
					<span class="wpasb-url-field">
						<span class="wpasb-url-prefix"><?php echo esc_html( $prefix ); ?></span>
						<input
							type="text"
							id="wpasb-login-slug"
							name="<?php echo esc_attr( WPASB_Hide_Login::OPT_SLUG ); ?>"
							value="<?php echo esc_attr( $slug ); ?>"
						>
					</span>
				</p>

				<p class="wpasb-field">
					<label class="wpasb-field-label" for="wpasb-login-redirect"><?php esc_html_e( 'Redirect path', 'fd-admin-speedboost' ); ?></label>
					<span class="wpasb-url-field">
						<span class="wpasb-url-prefix"><?php echo esc_html( $prefix ); ?></span>
						<input
							type="text"
							id="wpasb-login-redirect"
							name="<?php echo esc_attr( WPASB_Hide_Login::OPT_REDIRECT ); ?>"
							value="<?php echo esc_attr( $redirect ); ?>"
						>
					</span>
				</p>
			</div>

			<p class="wpasb-url-preview" id="wpasb-login-preview" data-initial-slug="<?php echo esc_attr( $slug ); ?>" data-active="<?php echo $active ? '1' : '0'; ?>">
				<?php
				if ( $active ) {
					printf(
						/* translators: %s: current login URL */
						esc_html__( 'Current login URL: %s', 'fd-admin-speedboost' ),
						'<strong>' . esc_html( $prefix . $slug ) . '</strong>'
					);
				} else {
					printf(
						/* translators: %s: login URL that will apply after saving */
						esc_html__( 'Login URL after saving: %s', 'fd-admin-speedboost' ),
						'<strong>' . esc_html( $prefix . $slug ) . '</strong>'
					);
				}
				?>
			</p>

			<p class="wpasb-field-warning">
				<?php echo $this->icon( 'warn' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
				<span><?php esc_html_e( 'Bookmark your new login URL before you sign out.', 'fd-admin-speedboost' ); ?></span>
			</p>

			<p class="wpasb-field-help"><?php esc_html_e( 'Logged-out visitors who open wp-admin are sent to the redirect path. wp-login.php always answers 404.', 'fd-admin-speedboost' ); ?></p>
		</div>

		<p class="wpasb-module-settings-hint" data-hint-for="hide-login" <?php echo $active ? 'hidden' : ''; ?>>
			<?php esc_html_e( 'Switch this module on to see its settings.', 'fd-admin-speedboost' ); ?>
		</p>
		<?php
	}

	/**
	 * Splash image picker, attached under the Custom Login Page module card.
	 */
	private function render_custom_login_fields( $active ) {
		$splash_id = (int) get_option( WPASB_Custom_Login::OPT_SPLASH, 0 );

		$preview_url = '';
		if ( $splash_id > 0 ) {
			$preview_url = wp_get_attachment_image_url( $splash_id, 'medium' );
		}

		// The stored attachment may have been deleted from the Media Library.
		// Drop back to 0 so the hidden field and preview both reflect reality.
		if ( $splash_id > 0 && ! $preview_url ) {
			$splash_id = 0;
		}

		$is_default = ! $preview_url;
		if ( $is_default ) {
			$preview_url = WPASB_Custom_Login::default_splash_url();
		}
		?>
		<div class="wpasb-module-settings wpasb-splash-settings" id="wpasb-panel-custom-login" <?php echo $active ? '' : 'hidden'; ?>>
			<div class="wpasb-splash-picker">
				<div class="wpasb-splash-preview">
					<img
						id="wpasb-splash-preview-img"
						src="<?php echo esc_url( $preview_url ); ?>"
						alt="<?php esc_attr_e( 'Login splash preview', 'fd-admin-speedboost' ); ?>"
					>
				</div>

				<div class="wpasb-splash-controls">
					<p class="wpasb-splash-source" id="wpasb-splash-default-note" data-default-label="<?php esc_attr_e( 'Bundled default image', 'fd-admin-speedboost' ); ?>" data-custom-label="<?php esc_attr_e( 'Custom image', 'fd-admin-speedboost' ); ?>">
						<?php echo $is_default ? esc_html__( 'Bundled default image', 'fd-admin-speedboost' ) : esc_html__( 'Custom image', 'fd-admin-speedboost' ); ?>
					</p>

					<input
						type="hidden"
						id="wpasb-splash-id"
						name="<?php echo esc_attr( WPASB_Custom_Login::OPT_SPLASH ); ?>"
						value="<?php echo esc_attr( $splash_id ); ?>"
					>

					<div class="wpasb-splash-buttons">
						<button type="button" class="wpasb-btn wpasb-btn--outline" id="wpasb-splash-choose"><?php esc_html_e( 'Choose image', 'fd-admin-speedboost' ); ?></button>
						<button
							type="button"
							class="wpasb-link-button"
							id="wpasb-splash-reset"
							<?php echo $splash_id > 0 ? '' : 'hidden'; ?>
						><?php esc_html_e( 'Reset to default', 'fd-admin-speedboost' ); ?></button>
					</div>

					<p class="wpasb-field-help wpasb-splash-error" id="wpasb-splash-error" hidden></p>
					<p class="wpasb-field-help"><?php esc_html_e( 'The site logo beside the form comes from your theme logo or site icon. Set it under Appearance > Customize.', 'fd-admin-speedboost' ); ?></p>
				</div>
			</div>
		</div>

		<p class="wpasb-module-settings-hint" data-hint-for="custom-login" <?php echo $active ? 'hidden' : ''; ?>>
			<?php esc_html_e( 'Switch this module on to see its settings.', 'fd-admin-speedboost' ); ?>
		</p>
		<?php
	}

	/**
	 * Hidden marker so sanitize_security() can tell a submitted form (where an
	 * unticked box means off) from any other write.
	 */
	private function security_name( $key ) {
		return WPASB_Security::OPTION . '[' . $key . ']';
	}

	private function render_security_hint( $slug, $active ) {
		?>
		<p class="wpasb-module-settings-hint" data-hint-for="<?php echo esc_attr( $slug ); ?>" <?php echo $active ? 'hidden' : ''; ?>>
			<?php esc_html_e( 'Switch this module on to see its settings.', 'fd-admin-speedboost' ); ?>
		</p>
		<?php
	}

	private function render_option_check( $key, $label, $checked, $help = '' ) {
		$id = 'wpasb-sec-' . str_replace( '_', '-', $key );
		?>
		<p class="wpasb-opt">
			<label for="<?php echo esc_attr( $id ); ?>">
				<input type="checkbox" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $this->security_name( $key ) ); ?>" value="1" <?php checked( $checked ); ?>>
				<span><?php echo esc_html( $label ); ?></span>
			</label>
			<?php if ( '' !== $help ) : ?>
				<span class="wpasb-field-help wpasb-opt-help"><?php echo esc_html( $help ); ?></span>
			<?php endif; ?>
		</p>
		<?php
	}

	/**
	 * Login limiter: remaining-attempts message, IP allowlist, proxy mode.
	 */
	private function render_limiter_fields( $active ) {
		// Settles auto mode before showing it, even while the limiter is off.
		WPASB_Security::detect_cloudflare();

		$settings = WPASB_Security::settings();
		$conflict = WPASB_Security::conflict();
		$proxied  = WPASB_Security::behind_unknown_proxy();
		$proxy    = $settings['proxy_mode'];
		$your_ip  = WPASB_Security::client_ip();
		$via_cf   = WPASB_Security::via_cloudflare();
		?>
		<div class="wpasb-module-settings wpasb-security-settings" id="wpasb-panel-login-limiter" <?php echo $active ? '' : 'hidden'; ?>>
			<input type="hidden" name="<?php echo esc_attr( $this->security_name( 'present' ) ); ?>" value="1">

			<?php if ( '' !== $conflict ) : ?>
				<p class="wpasb-field-warning">
					<?php echo $this->icon( 'warn' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
					<span>
						<?php
						/* translators: %s: name of another security plugin */
						printf( esc_html__( '%s is active and already limits logins, so this module stays off while it is.', 'fd-admin-speedboost' ), esc_html( WPASB_Plugin::plugin_name( $conflict ) ) );
						?>
					</span>
				</p>
			<?php endif; ?>

			<p class="wpasb-field-help wpasb-security-policy"><?php esc_html_e( '5 failed logins in 15 minutes for one IP and username, or 20 for one IP across all usernames, lock that IP for 15 minutes. The 4th lockout within 24 hours locks for 24 hours.', 'fd-admin-speedboost' ); ?></p>

			<?php $this->render_option_check( 'limiter_remaining', __( 'Tell the visitor how many attempts are left', 'fd-admin-speedboost' ), ! empty( $settings['limiter_remaining'] ) ); ?>

			<div class="wpasb-field-row">
				<p class="wpasb-field">
					<label class="wpasb-field-label" for="wpasb-sec-allowlist"><?php esc_html_e( 'Never lock these IPs', 'fd-admin-speedboost' ); ?></label>
					<textarea class="wpasb-textarea" id="wpasb-sec-allowlist" name="<?php echo esc_attr( $this->security_name( 'allowlist' ) ); ?>" rows="3" spellcheck="false" placeholder="<?php esc_attr_e( 'e.g. 203.0.113.7', 'fd-admin-speedboost' ); ?>"><?php echo esc_textarea( implode( "
", $settings['allowlist'] ) ); ?></textarea>
					<span class="wpasb-field-help">
						<?php
						/* translators: %d: maximum number of entries */
						printf( esc_html__( 'One IP or CIDR range per line, up to %d.', 'fd-admin-speedboost' ), (int) WPASB_Security::ALLOWLIST_MAX );
						if ( '' !== $your_ip ) {
							echo ' ';
							/* translators: %s: the visitor's IP address */
							printf( esc_html__( 'Your IP: %s', 'fd-admin-speedboost' ), '<code>' . esc_html( $your_ip ) . '</code>' );
						}
						?>
					</span>
				</p>

				<p class="wpasb-field">
					<label class="wpasb-field-label" for="wpasb-sec-proxy"><?php esc_html_e( 'Visitor IP comes from', 'fd-admin-speedboost' ); ?></label>
					<select class="wpasb-select" id="wpasb-sec-proxy" name="<?php echo esc_attr( $this->security_name( 'proxy_mode' ) ); ?>">
						<option value="auto" <?php selected( 'auto', $proxy ); ?>><?php esc_html_e( 'Automatic (detect Cloudflare)', 'fd-admin-speedboost' ); ?></option>
						<option value="cloudflare" <?php selected( 'cloudflare', $proxy ); ?>><?php esc_html_e( 'Cloudflare (CF-Connecting-IP)', 'fd-admin-speedboost' ); ?></option>
						<option value="remote" <?php selected( 'remote', $proxy ); ?>><?php esc_html_e( 'The connection only (REMOTE_ADDR)', 'fd-admin-speedboost' ); ?></option>
					</select>
					<span class="wpasb-field-help">
						<?php
						if ( 'auto' === $proxy ) {
							if ( ! empty( $settings['cf_seen'] ) ) {
								esc_html_e( 'Cloudflare detected on your admin visits, so the visitor IP is read from CF-Connecting-IP.', 'fd-admin-speedboost' );
							} else {
								esc_html_e( 'Cloudflare not detected, so the visitor IP is the connection address.', 'fd-admin-speedboost' );
							}
							echo ' ';
						}
						esc_html_e( 'CF-Connecting-IP is only read from Cloudflare addresses.', 'fd-admin-speedboost' );
						?>
					</span>
					<?php if ( 'remote' === $proxy && $via_cf ) : ?>
						<span class="wpasb-field-warning">
							<?php echo $this->icon( 'warn' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
							<span><?php esc_html_e( 'This site is behind Cloudflare. With this setting every visitor counts as a Cloudflare address, so one attacker can lock everyone out. Choose Automatic or Cloudflare.', 'fd-admin-speedboost' ); ?></span>
						</span>
					<?php elseif ( $proxied ) : ?>
						<span class="wpasb-field-warning">
							<?php echo $this->icon( 'warn' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
							<span><?php esc_html_e( 'Your connection reaches PHP from a private address, which usually means a proxy on the server. Every visitor may then share one IP, so one attacker can lock everyone out. Ask your host to pass the real visitor IP as REMOTE_ADDR before you use the limiter.', 'fd-admin-speedboost' ); ?></span>
						</span>
					<?php endif; ?>
				</p>
			</div>

			<p class="wpasb-field-help">
				<?php
				printf(
					/* translators: %s: wp-config.php constant */
					esc_html__( 'Locked out? Add %s to wp-config.php to switch every security module off.', 'fd-admin-speedboost' ),
					'<code>' . esc_html( "define( 'WPASB_SECURITY_SAFE_MODE', true );" ) . '</code>'
				);
				?>
			</p>
		</div>
		<?php
		$this->render_security_hint( 'login-limiter', $active );
	}

	private function render_enum_fields( $active ) {
		$settings = WPASB_Security::settings();
		?>
		<div class="wpasb-module-settings wpasb-security-settings" id="wpasb-panel-user-enum-block" <?php echo $active ? '' : 'hidden'; ?>>
			<input type="hidden" name="<?php echo esc_attr( $this->security_name( 'present' ) ); ?>" value="1">
			<?php
			$this->render_option_check(
				'author_archives',
				__( 'Also return a 404 for author archives to logged-out visitors', 'fd-admin-speedboost' ),
				! empty( $settings['author_archives'] ),
				__( 'Author archive URLs contain the author slug, which is often the login name. Leave this off if your theme links to author pages.', 'fd-admin-speedboost' )
			);
			?>
		</div>
		<?php
		$this->render_security_hint( 'user-enum-block', $active );
	}

	private function render_headers_fields( $active ) {
		$settings = WPASB_Security::settings();
		?>
		<div class="wpasb-module-settings wpasb-security-settings" id="wpasb-panel-security-headers" <?php echo $active ? '' : 'hidden'; ?>>
			<input type="hidden" name="<?php echo esc_attr( $this->security_name( 'present' ) ); ?>" value="1">
			<?php
			$this->render_option_check(
				'hsts',
				__( 'Send Strict-Transport-Security (HSTS) over HTTPS', 'fd-admin-speedboost' ),
				! empty( $settings['hsts'] ),
				__( 'Browsers will then refuse plain HTTP for this domain for a year. Turn on only when the whole site works on HTTPS.', 'fd-admin-speedboost' )
			);
			?>
		</div>
		<?php
		$this->render_security_hint( 'security-headers', $active );
	}

	private function render_opcache_card() {
		$status = function_exists( 'opcache_get_status' ) ? @opcache_get_status( false ) : false;

		$available  = is_array( $status );
		$opc_on     = $available && ! empty( $status['opcache_enabled'] );
		$jit_on     = $opc_on && ! empty( $status['jit']['enabled'] );
		$num_cached = $opc_on ? (int) ( $status['opcache_statistics']['num_cached_scripts'] ?? 0 ) : null;

		$rows = [
			[
				'label' => __( 'OPcache', 'fd-admin-speedboost' ),
				'state' => $available ? ( $opc_on ? 'on' : 'off' ) : 'unknown',
			],
			[
				'label' => __( 'Cached scripts', 'fd-admin-speedboost' ),
				'state' => null === $num_cached ? 'unknown' : 'value',
				'value' => null === $num_cached ? '' : number_format_i18n( $num_cached ),
			],
			[
				'label' => __( 'JIT', 'fd-admin-speedboost' ),
				'state' => $available ? ( $jit_on ? 'on' : 'off' ) : 'unknown',
			],
		];
		?>
		<div class="wpasb-panel wpasb-runtime-card">
			<h3 class="wpasb-panel-title"><?php esc_html_e( 'PHP runtime', 'fd-admin-speedboost' ); ?></h3>

			<dl class="wpasb-runtime-list">
				<?php foreach ( $rows as $row ) : ?>
					<div class="wpasb-runtime-row">
						<dt><?php echo esc_html( $row['label'] ); ?></dt>
						<dd class="wpasb-runtime-value wpasb-runtime-value--<?php echo esc_attr( $row['state'] ); ?>">
							<?php
							if ( 'value' === $row['state'] ) {
								echo esc_html( $row['value'] );
							} elseif ( 'on' === $row['state'] ) {
								echo $this->icon( 'check' ); // phpcs:ignore WordPress.Security.EscapeOutput
								esc_html_e( 'Active', 'fd-admin-speedboost' );
							} elseif ( 'off' === $row['state'] ) {
								echo $this->icon( 'circle' ); // phpcs:ignore WordPress.Security.EscapeOutput
								esc_html_e( 'Inactive', 'fd-admin-speedboost' );
							} else {
								esc_html_e( 'Unavailable', 'fd-admin-speedboost' );
							}
							?>
						</dd>
					</div>
				<?php endforeach; ?>
			</dl>

			<p class="wpasb-runtime-footnote"><?php esc_html_e( 'Reported by this server when the page loaded.', 'fd-admin-speedboost' ); ?></p>

			<?php if ( ! $opc_on || ! $jit_on ) : ?>
				<p class="wpasb-panel-desc">
					<?php
					printf(
						/* translators: %s: php.ini filename */
						esc_html__( 'Ask your host to add this to %s:', 'fd-admin-speedboost' ),
						'<code>php.ini</code>'
					);
					?>
				</p>
				<div class="wpasb-code-toolbar">
					<span class="wpasb-code-filename">php.ini</span>
					<button type="button" class="wpasb-btn wpasb-btn--quiet wpasb-copy" data-copy-target="wpasb-php-code">
						<?php echo $this->icon( 'copy' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
						<span class="wpasb-copy-label"><?php esc_html_e( 'Copy code', 'fd-admin-speedboost' ); ?></span>
					</button>
				</div>
				<pre class="wpasb-code" id="wpasb-php-code"><?php echo esc_html(
					"zend_extension=opcache\n"
					. "opcache.enable=1\n"
					. "opcache.memory_consumption=256\n"
					. "opcache.interned_strings_buffer=16\n"
					. "opcache.max_accelerated_files=20000\n"
					. "opcache.validate_timestamps=1\n"
					. "opcache.jit=tracing\n"
					. "opcache.jit_buffer_size=128M"
				); ?></pre>
				<p class="wpasb-copy-status screen-reader-text" role="status" aria-live="polite"></p>
			<?php endif; ?>
		</div>
		<?php
	}
}
