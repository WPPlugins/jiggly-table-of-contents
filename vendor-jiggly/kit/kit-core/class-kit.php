<?php
/**
 * kit-core main API (STEP-0-CONTRACTS 2.2 - 2.4).
 *
 * Public surface (the only things a plugin calls):
 *   \Jiggly\Kit\V1\Kit::register_plugin( array $args )   2.2
 *   \Jiggly\Kit\V1\Kit::get( $id, $key = null )          2.2
 *   \Jiggly\Kit\V1\Kit::defaults( $id )                  2.2
 *   the jiggly/{id}/* hooks                                2.4
 * Everything else here is @internal and may change in any release.
 *
 * Storage: the free plugin's values live in ONE array option ('option'),
 * keyed by setting id. Values of real Pro fields (tier pro, not teaser) live in Pro's own option, never in the
 * free option. Saves are per tab: a submitted tab's keys are sanitized and merged over what is stored, so
 * other tabs keep their values.
 *
 * kit-core makes no outbound HTTP request of any kind (contract 2.6).
 *
 * @package Jiggly\Kit
 */

namespace Jiggly\Kit\V1;

defined( 'ABSPATH' ) || exit;

/**
 * The kit registry and admin screens.
 */
class Kit {

	const VERSION       = '1.13.30';
	const SECRET_HIDDEN = '(hidden)';
	const MEDIA_BASE   = 'https://jiggly-media.b-cdn.net/jiggly/video/';
	const MENU          = 'jiggly';
	const MODE_META     = 'jiggly_kit_mode';
	const VIDEO_META    = 'jiggly_kit_video_collapsed';
	const SETUP_STATE   = 'jiggly_kit_setup_state';
	const PLUGIN_MAP    = 'jiggly_kit_plugin_map';
	const SUPPORT       = 'support@jigglysoftware.com';
	const RESERVED_TABS   = array( 'plugin-overview', 'easy', 'setup', 'go-pro', 'license', 'tools', 'support' );
	const EASY_CARD_TYPES = array( 'status', 'toggle', 'choice', 'action', 'form', 'stat', 'preview', 'teaser', 'video', 'custom' );
	const SETUP_CARD_TYPES = array( 'toggle', 'choice' );

	/**
	 * Kit 1.8.0: default Overview card icon per known Jiggly plugin id (one distinct dashicon each). The position in
	 * this list also picks the badge color from the logo palette (position mod 7). A registered 'icon' wins, and the
	 * jiggly/{id}/overview/icon filter can change the result.
	 */
	const OVERVIEW_ICONS = array(
		'share-buttons'      => 'dashicons-share',
		'dark-mode'          => 'dashicons-lightbulb',
		'media-folders'      => 'dashicons-portfolio',
		'table-of-contents'  => 'dashicons-list-view',
		'preloader'          => 'dashicons-update',
		'popups'             => 'dashicons-format-chat',
		'duplicate-post'     => 'dashicons-admin-page',
		'post-grid'          => 'dashicons-grid-view',
		'post-order'         => 'dashicons-sort',
		'reading-progress'   => 'dashicons-book',
		'quick-view'         => 'dashicons-visibility',
		'product-image-zoom' => 'dashicons-search',
		'product-faq-tabs'   => 'dashicons-index-card',
		'faq-schema'         => 'dashicons-editor-help',
		'testimonials'       => 'dashicons-format-quote',
		'before-after'       => 'dashicons-image-flip-horizontal',
		'site-cleanup'       => 'dashicons-admin-tools',
	);

	/** Kit 1.8.0: number of logo palette colors (--jiggly-bean-1 .. --jiggly-bean-7 in kit-admin.css). */
	const BEAN_COLORS = 7;

	/** Palette slots a fallback jelly-bean badge may use (not magenta 4 or orange 5, the colors of the bean art). */
	const FALLBACK_BADGE_COLORS = array( 1, 2, 3, 6, 7 );

	/** @var array id => registration args */
	private static $plugins = array();

	/** @var array id => own (unfiltered) schema, cached per request */
	private static $own_schema = array();

	/** @var array id => lint problems */
	private static $lint          = array();
	private static $lint_warnings = array();

	/** @var array id => array( tab => kit tab args ) */
	private static $kit_tabs = array();

	/**
	 * Hooks. Called once by the loader.
	 *
	 * @internal
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'load_textdomain' ) );
		add_action( 'admin_menu', array( __CLASS__, 'admin_menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'admin_init' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_action( 'admin_post_jiggly_kit_import', array( __CLASS__, 'handle_import' ) );
		add_action( 'admin_post_jiggly_kit_reset', array( __CLASS__, 'handle_reset' ) );
		add_action( 'admin_post_jiggly_setup_skip', array( __CLASS__, 'handle_setup_skip' ) );
		add_action( 'admin_post_jiggly_kit_easy_form', array( __CLASS__, 'handle_easy_form' ) );
		add_action( 'wp_ajax_jiggly_kit_video_state', array( __CLASS__, 'handle_video_state' ) );
	}

	/**
	 * Load the jiggly-kit text domain for the loaded kit copy.
	 *
	 * @internal
	 */
	public static function load_textdomain() {
		$locale = function_exists( 'determine_locale' ) ? determine_locale() : get_locale();
		$domain = 'jiggly-table-of-contents';
		$mofile = $domain . '-' . $locale . '.mo';
		if ( defined( 'WP_LANG_DIR' ) ) {
			$global = WP_LANG_DIR . '/plugins/' . $mofile;
			if ( is_readable( $global ) ) {
				load_textdomain( $domain, $global );
				return;
			}
		}
		$local = __DIR__ . '/languages/' . $mofile;
		if ( is_readable( $local ) ) {
			load_textdomain( $domain, $local );
		}
	}

	/**
	 * Register a plugin with the kit (contract 2.2). Call on jiggly_kit_ready.
	 *
	 * Optional brand/overview keys (kit 1.4.0 / 1.5.0):
	 * - icon           (string)              URL of a bundled image or a dashicons-* class. Fallback (kit 1.8.0): the Kit::OVERVIEW_ICONS
	 *                                        dashicon for a known id, else the jelly-bean svg, both in a colored badge.
	 * - tagline        (string|callable)     Short description or callable returning one. Fallback: plugin header Description on Overview.
	 * - features       (string[]|callable)   Up to 4 short feature strings or callable returning them. Fallback: empty array.

	 * - overview_video (array|string|null)   Direct-file config or a YouTube URL or 11-character id for Plugin overview. Default null.
	 * - video          (array|string|null)   Direct-file config or a YouTube URL or 11-character id for Easy. Default null.
	 *
	 * Optional AI assistant key (kit 1.7.0): abilities (array) = slug => array( label, description, callback, input_schema?, output_schema?,
	 * readonly?, destructive? ). Each becomes the ability jiggly-{id}/{slug}; a destructive action must declare 'confirm' in its input.
	 *
	 * @param array $args See contract 2.2.
	 * @return bool
	 */
	public static function register_plugin( array $args ) {
		foreach ( array( 'id', 'file', 'version', 'name', 'text_domain', 'option', 'settings' ) as $req ) {
			if ( empty( $args[ $req ] ) ) {
				_doing_it_wrong( __METHOD__, esc_html( "Missing required key '$req'." ), '1.0.0' );
				return false;
			}
		}
		$id = sanitize_key( $args['id'] );
		if ( isset( self::$plugins[ $id ] ) ) {
			_doing_it_wrong( __METHOD__, esc_html( "Plugin id '$id' is already registered." ), '1.0.0' );
			return false;
		}
		if ( ! empty( $args['pro'] ) && empty( $args['pro']['option'] ) ) {
			_doing_it_wrong( __METHOD__, esc_html( "Missing required key 'pro.option'." ), '1.0.0' );
			return false;
		}
		foreach ( array( 'overview_video', 'video' ) as $video_key ) {
			if ( isset( $args[ $video_key ] ) && is_string( $args[ $video_key ] ) ) {
				$args[ $video_key ] = array( 'url' => $args[ $video_key ] );
			}
		}
		self::$plugins[ $id ] = wp_parse_args(
			$args,
			array(
				'capability'    => null,
				'tabs'          => array(),
				'easy'          => null,
				'easy_sanitize' => null,
				'pro'            => null,
				'video'          => null,
				'overview_video' => null,
				'competitors'    => array(),
				'requires_kit'  => null,
				'uninstall'     => null,
				'icon'          => '',
				'tagline'       => '',
				'features'      => array(),

				'abilities'     => array(),
				'auto_update_switch' => true,
				'front_end'          => true,
			)
		);
		// The id always comes from the registration call.
		self::$plugins[ $id ]['id']   = $id;

		add_filter(
			'plugin_action_links_' . plugin_basename( $args['file'] ),
			function ( $links ) use ( $id ) {
				array_unshift( $links, '<a href="' . esc_url( Kit::screen_url( $id ) ) . '">' . esc_html__( 'Settings', 'jiggly-table-of-contents' ) . '</a>' );
				return $links;
			}
		);
		return true;
	}

	/* ------------------------------------------------------------ internals: data */

	/** @internal */
	public static function plugins() {
		return self::$plugins;
	}

	/**
	 * Register the shared color tokens stylesheet once and return its handle, for use as a style dependency.
	 * The tokens (--jiggly-ui-bg, -surface, -text, -link, -muted, -border) follow the page brightness.
	 */
	public static function ui_tokens() {
		if ( ! wp_style_is( 'jiggly-ui-tokens', 'registered' ) ) {
			wp_register_style( 'jiggly-ui-tokens', false, array(), self::VERSION );
			wp_add_inline_style( 'jiggly-ui-tokens', (string) file_get_contents( __DIR__ . '/assets/ui-tokens.css' ) );
		}
		return 'jiggly-ui-tokens';
	}

	/** @internal Loaded kit version. */
	public static function version() {
		return isset( $GLOBALS['jiggly_kit_loaded'][1]['version'] ) ? $GLOBALS['jiggly_kit_loaded'][1]['version'] : '';
	}

	/** @internal */
	public static function screen_url( $id, $tab = '' ) {
		$args = array( 'page' => self::MENU . '-' . $id );
		if ( $tab ) {
			$args['tab'] = $tab;
		}
		return add_query_arg( $args, admin_url( 'admin.php' ) );
	}

	/**
	 * URL of an Advanced tab that also records Advanced as the user's mode (kit 1.13.4).
	 * Plain screen_url() links to an Advanced tab show it without changing the remembered mode.
	 */
	public static function advanced_url( $id, $tab ) {
		return add_query_arg( array( 'jiggly_mode' => 'advanced', '_wpnonce' => wp_create_nonce( 'jiggly_mode_' . $id ) ), self::screen_url( $id, $tab ) );
	}

	/** URL of the Easy tab that also records Easy as the user's mode. */
	public static function easy_url( $id ) {
		return add_query_arg( '_wpnonce', wp_create_nonce( 'jiggly_mode_' . $id ), self::screen_url( $id, 'easy' ) );
	}

	/** @internal Is the current admin request one of our screens? */
	public static function is_own_screen() {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only screen check.
		if ( self::MENU === $page ) {
			return true;
		}
		foreach ( array_keys( self::$plugins ) as $id ) {
			if ( self::MENU . '-' . $id === $page ) {
				return true;
			}
		}
		return false;
	}

	/** @internal Capability for a plugin's screen. */
	public static function cap( $id ) {
		$c = self::$plugins[ $id ]['capability'];
		if ( is_callable( $c ) ) {
			$c = call_user_func( $c );
		}
		return ( is_string( $c ) && '' !== $c ) ? $c : 'manage_options';
	}

	/**
	 * Pro's option name (contract 2.2: pro.option is required whenever pro is given).
	 *
	 * @internal
	 */
	public static function pro_option( $id ) {
		$p = self::$plugins[ $id ];
		return ! empty( $p['pro']['option'] ) ? $p['pro']['option'] : '';
	}

	/** @internal The plugin's own schema, before any filter. */
	public static function own_schema( $id ) {
		if ( ! isset( self::$own_schema[ $id ] ) ) {
			$cb     = self::$plugins[ $id ]['settings'];
			$schema = is_callable( $cb ) ? call_user_func( $cb ) : array();
			self::$own_schema[ $id ] = is_array( $schema ) ? $schema : array();
		}
		return self::$own_schema[ $id ];
	}

	/** @internal The schema after Pro (or anything else) has filtered it. */
	public static function schema( $id ) {
		$schema = apply_filters( "jiggly/{$id}/settings", self::own_schema( $id ) );
		return is_array( $schema ) ? $schema : array();
	}

	/** @internal Plugin display name, resolving callables lazily on or after init. */
	public static function name( $id ) {
		if ( ! isset( self::$plugins[ $id ] ) ) {
			return '';
		}
		$name = self::$plugins[ $id ]['name'];
		if ( is_callable( $name ) ) {
			$name = call_user_func( $name );
		}
		return (string) $name;
	}

	/** @internal */
	public static function own_tabs( $id ) {
		if ( ! isset( self::$plugins[ $id ] ) ) {
			return array();
		}
		$raw = self::$plugins[ $id ]['tabs'];
		if ( is_callable( $raw ) ) {
			$raw = call_user_func( $raw );
		}
		return is_array( $raw ) ? $raw : array();
	}

	/** @internal */
	public static function tabs( $id ) {
		$tabs = apply_filters( "jiggly/{$id}/tabs", self::own_tabs( $id ) );
		return is_array( $tabs ) ? $tabs : array();
	}

	/**
	 * Normalize one tab entry (string label or array with label, icon, desc) per CR-013.
	 *
	 * @internal
	 * @param string|array $entry        Tab entry from tabs().
	 * @param string       $default_icon Fallback icon HTML if none supplied.
	 * @return array{label:string,icon:string,desc:string}
	 */
	public static function normalize_tab( $entry, $default_icon = '' ) {
		if ( is_array( $entry ) ) {
			$label = isset( $entry['label'] ) ? (string) $entry['label'] : '';
			$icon  = isset( $entry['icon'] ) ? (string) $entry['icon'] : $default_icon;
			$desc  = isset( $entry['desc'] ) ? (string) $entry['desc'] : '';
		} else {
			$label = (string) $entry;
			$icon  = $default_icon;
			$desc  = '';
		}
		return array(
			'label' => $label,
			'icon'  => $icon,
			'desc'  => $desc,
		);
	}

	/**
	 * Render a tab icon (dashicons-* class or inline SVG sanitized with wp_kses).
	 *
	 * @internal
	 * @param string $icon Icon string.
	 * @return string Safe HTML.
	 */
	public static function render_tab_icon( $icon ) {
		$icon = trim( (string) $icon );
		if ( '' === $icon ) {
			return '';
		}
		if ( 0 === strpos( $icon, 'dashicons-' ) ) {
			return '<span class="dashicons ' . esc_attr( sanitize_html_class( $icon ) ) . ' jiggly-nav-icon" aria-hidden="true"></span>';
		}
		$geom = array(
			'cx'           => true,
			'cy'           => true,
			'r'            => true,
			'x'            => true,
			'y'            => true,
			'x1'           => true,
			'y1'           => true,
			'x2'           => true,
			'y2'           => true,
			'width'        => true,
			'height'       => true,
			'rx'           => true,
			'ry'           => true,
			'd'            => true,
			'points'       => true,
			'fill'         => true,
			'stroke'       => true,
			'stroke-width' => true,
			'stroke-linecap'  => true,
			'stroke-linejoin' => true,
			'transform'    => true,
			'opacity'      => true,
		);
		$allowed = array(
			'svg'      => array(
				'viewbox'     => true,
				'viewBox'     => true,
				'width'       => true,
				'height'      => true,
				'fill'        => true,
				'stroke'      => true,
				'class'       => true,
				'aria-hidden' => true,
				'focusable'   => true,
				'xmlns'       => true,
			),
			'path'     => $geom,
			'circle'   => $geom,
			'rect'     => $geom,
			'g'        => $geom,
			'line'     => $geom,
			'polyline' => $geom,
			'polygon'  => $geom,
		);
		return wp_kses( $icon, $allowed );
	}

	/**
	 * Built-in SVG icons for kit tabs (plugin-overview, easy, go-pro, tools, support).
	 *
	 * @internal
	 * @param string $key Tab key.
	 * @return string
	 */
	private static function kit_tab_icon( $key ) {
		switch ( $key ) {
			case 'plugin-overview':
				return '<svg class="jiggly-nav-icon" viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" focusable="false"><rect x="3" y="4" width="18" height="16" rx="2" fill="none" stroke="currentColor" stroke-width="2"/><path d="M7 9h10M7 13h6" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>';
			case 'easy':
				return '<svg class="jiggly-nav-icon" viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" focusable="false"><path d="M12 3l2.4 5 5.6.8-4 3.9.9 5.5-4.9-2.6-4.9 2.6.9-5.5-4-3.9 5.6-.8z" fill="currentColor"/></svg>';
			case 'go-pro':
				return '<svg class="jiggly-nav-icon" viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" focusable="false"><path d="M5 16L3 7l5.5 4L12 5l3.5 6L21 7l-2 9H5zm0 2h14v2H5v-2z" fill="currentColor"/></svg>';
			case 'tools':
				return '<svg class="jiggly-nav-icon" viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" focusable="false"><path d="M14 3l7 7-3 3-7-7 3-3zm-9 9l7 7-2 2-7-7 2-2z" fill="currentColor"/></svg>';
			case 'support':
				return '<svg class="jiggly-nav-icon" viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="9" fill="none" stroke="currentColor" stroke-width="2"/><path d="M9.5 9.5a2.5 2.5 0 014.5 1.5c0 1.5-2 2-2 3.5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/><circle cx="12" cy="17.2" r="1.1" fill="currentColor"/></svg>';
			default:
				return '';
		}
	}

	/** @internal Does the filtered schema hold any stored Pro field? */
	public static function has_pro_fields( $id ) {
		foreach ( self::schema( $id ) as $field ) {
			if ( Fields::stores( $field ) && 'pro' === Fields::tier( $field ) ) {
				return true;
			}
		}
		return false;
	}

	/** @internal Option name for a tier. */
	public static function option_for( $id, $tier ) {
		return 'pro' === $tier ? self::pro_option( $id ) : self::$plugins[ $id ]['option'];
	}

	/**
	 * Stored values of one tier merged over the schema defaults.
	 *
	 * @internal
	 */
	public static function values( $id, $tier = 'free' ) {
		$stored = get_option( self::option_for( $id, $tier ), array() );
		return array_merge( Fields::defaults( self::schema( $id ), $tier ), is_array( $stored ) ? $stored : array() );
	}

	/** @internal Is Pro active and entitled? Pro answers through jiggly/{id}/go_pro/active. */
	public static function pro_active( $id ) {
		return (bool) apply_filters( "jiggly/{$id}/go_pro/active", false );
	}

	/**
	 * @internal Can this Pro setting be read and changed? True while Pro is active. A Pro add-on that provides some
	 * settings without switching Pro on for the whole plugin answers per setting through
	 * jiggly/{id}/go_pro/field_available ($available, $key, $field).
	 */
	public static function pro_field_available( $id, $key, array $field = array() ) {
		return self::pro_active( $id ) || (bool) apply_filters( "jiggly/{$id}/go_pro/field_available", false, (string) $key, $field );
	}

	/**
	 * Public getter: stored values merged over schema defaults (contract 2.2).
	 * Free and Pro are merged; Pro values are included only while pro_active( $id ) is true.
	 *
	 * @param string      $id  Plugin id.
	 * @param string|null $key Optional setting key.
	 * @return mixed Full array when $key is null, single value when $key is given, or empty array / null for unknown id.
	 */
	public static function get( $id, $key = null ) {
		if ( ! isset( self::$plugins[ $id ] ) ) {
			return null === $key ? array() : null;
		}
		$all = self::values( $id, 'free' );
		if ( self::pro_active( $id ) ) {
			$all = array_merge( $all, self::values( $id, 'pro' ) );
		}
		if ( null === $key ) {
			return $all;
		}
		return array_key_exists( $key, $all ) ? $all[ $key ] : null;
	}

	/**
	 * Public getter: defaults table from the (filtered) schema (contract 2.2).
	 *
	 * @param string $id Plugin id.
	 * @return array Empty array for unknown id.
	 */
	public static function defaults( $id ) {
		if ( ! isset( self::$plugins[ $id ] ) ) {
			return array();
		}
		$schema = self::schema( $id );
		return array_merge( Fields::defaults( $schema, 'free' ), Fields::defaults( $schema, 'pro' ) );
	}

	/**
	 * Return the two standard Advanced position nudge fields.
	 *
	 * @param string $prefix Field key prefix.
	 * @param string $group  Advanced group id.
	 * @param array  $args   Optional mobile boolean and tab id.
	 * @return array
	 */
	public static function nudge_fields( $prefix, $group, $args = array() ) {
		$prefix = sanitize_key( $prefix );
		$group  = sanitize_key( $group );
		$args   = wp_parse_args( $args, array( 'mobile' => false, 'tab' => '' ) );
		$help   = __( 'Fine-tune the position in pixels, for example 7 right and 5 up is X 7, Y -5. Desktop only (1024 px and wider). Right means the right side of the screen in every language.', 'jiggly-table-of-contents' );
		if ( ! empty( $args['mobile'] ) ) {
			$help = __( 'Fine-tune the position in pixels, for example 7 right and 5 up is X 7, Y -5. Right means the right side of the screen in every language.', 'jiggly-table-of-contents' );
		}
		$common = array(
			'tab'     => (string) $args['tab'],
			'group'   => $group,
			'type'    => 'number',
			'tier'    => 'free',
			'default' => 0,
			'min'     => -500,
			'max'     => 500,
			'step'    => 1,
			'unit'    => 'px',
			'help'    => $help,
		);
		return array(
			$prefix . '_nudge_x' => array_merge( $common, array( 'label' => __( 'Move right (negative moves left)', 'jiggly-table-of-contents' ) ) ),
			$prefix . '_nudge_y' => array_merge( $common, array( 'label' => __( 'Move down (negative moves up)', 'jiggly-table-of-contents' ) ) ),
		);
	}

	/* ------------------------------------------------------------ admin wiring */

	/** @internal */
	public static function admin_menu() {
		if ( empty( self::$plugins ) ) {
			return;
		}
		$first = array_keys( self::$plugins )[0];
		$title = __( 'Jiggly Software Plugin Framework', 'jiggly-table-of-contents' );
		$icon  = plugins_url( 'assets/img/jiggly-menu.svg', __FILE__ );
		add_menu_page( $title, 'Jiggly', self::cap( $first ), self::MENU, array( __CLASS__, 'overview' ), $icon, 81 );
		add_submenu_page( self::MENU, $title, __( 'Overview', 'jiggly-table-of-contents' ), self::cap( $first ), self::MENU, array( __CLASS__, 'overview' ) );
		foreach ( self::$plugins as $id => $p ) {
			$name = self::name( $id );
			add_submenu_page( self::MENU, $name, $name, self::cap( $id ), self::MENU . '-' . $id, array( __CLASS__, 'page' ) );
		}
	}

	/**
	 * Label for a schema lint notice: "[id] (plugin-folder)", so a log filtered by plugin folder finds it.
	 *
	 * @internal
	 * @param string $id Registered plugin id.
	 * @return string
	 */
	public static function lint_tag( $id ) {
		$tag = '[' . $id . ']';
		if ( isset( self::$plugins[ $id ]['file'] ) && function_exists( 'plugin_basename' ) ) {
			$folder = dirname( plugin_basename( self::$plugins[ $id ]['file'] ) );
			if ( '' !== $folder && '.' !== $folder ) {
				$tag .= ' (' . $folder . ')';
			}
		}
		return $tag;
	}

	/** @internal Settings API registration and lint. */
	public static function admin_init() {
		foreach ( self::$plugins as $id => $p ) {
			$group = 'jiggly_' . $id;
			register_setting(
				$group,
				$p['option'],
				array(
					'type'              => 'array',
					'sanitize_callback' => function ( $input ) use ( $id ) {
						return Kit::sanitize_option( $id, 'free', $input );
					},
				)
			);
			if ( self::has_pro_fields( $id ) ) {
				register_setting(
					$group,
					self::pro_option( $id ),
					array(
						'type'              => 'array',
						'sanitize_callback' => function ( $input ) use ( $id ) {
							return Kit::sanitize_option( $id, 'pro', $input );
						},
					)
				);
			}
			$schema_problems = Fields::lint( self::own_schema( $id ), self::own_tabs( $id ) );
			if ( $schema_problems && defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				foreach ( $schema_problems as $problem ) {
					_doing_it_wrong( 'Jiggly kit schema lint', esc_html( self::lint_tag( $id ) . ' ' . $problem ), '1.0.0' );
				}
			}
		}
		global $pagenow;
		$cur_page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only screen check.
		foreach ( self::$plugins as $id => $p ) {
			if ( self::kit_too_old( $id ) && self::MENU . '-' . $id === $cur_page ) {
				add_action(
					'admin_notices',
					function () use ( $id ) {
						if ( ! self::is_own_screen() || ! current_user_can( 'activate_plugins' ) ) {
							return;
						}
						// Dismissal is per user and tied to the loaded kit version, so a different older copy warns again.
						$notice    = Notices::OLD_KIT_PREFIX . $id . '_' . sanitize_key( str_replace( '.', '-', self::version() ) );
						$dismissed = (array) get_user_meta( get_current_user_id(), Notices::USER_META, true );
						if ( in_array( $notice, $dismissed, true ) ) {
							return;
						}
						$msg = sprintf(
							/* translators: 1: plugin name, 2: required kit version, 3: loaded kit version. */
							__( '%1$s needs Jiggly kit %2$s or newer, but an older copy (%3$s) was loaded by another Jiggly plugin. Update your other Jiggly plugins.', 'jiggly-table-of-contents' ),
							self::name( $id ),
							(string) self::$plugins[ $id ]['requires_kit'],
							self::version()
						);
						$url = wp_nonce_url(
							add_query_arg(
								array(
									'action' => Notices::DISMISS_ACTION,
									'notice' => $notice,
								),
								admin_url( 'admin-post.php' )
							),
							Notices::DISMISS_ACTION . '_' . $notice
						);
						echo '<div class="notice notice-error"><p>' . esc_html( $msg ) . ' <a class="jiggly-dismiss" href="' . esc_url( $url ) . '">' . esc_html__( 'Dismiss', 'jiggly-table-of-contents' ) . '</a></p></div>';
					}
				);
			}
		}
		// The footprint notice shows on the plugin's own screens only (kit 1.13.5, WordPress.org guideline 11:
		// it used to show on the Plugins screen too), never admin-wide.
		if ( self::is_own_screen() ) {
			self::register_footprint_notices();
		}
		// Quick setup stays on the plugin's own screen. It is never hooked into an admin-wide notice area.
	}

	/**
	 * Plugin ids whose Quick setup is still pending for the current user: capable user, the plugin has setup,
	 * its state is unset and the user has not dismissed its notice. Registration order.
	 *
	 * @internal
	 * @return string[]
	 */
	public static function pending_setup_ids() {
		$dismissed = (array) get_user_meta( get_current_user_id(), Notices::USER_META, true );
		$ids       = array();
		foreach ( array_keys( self::$plugins ) as $id ) {
			$id = (string) $id;
			if ( ! current_user_can( self::cap( $id ) ) ) {
				continue;
			}
			if ( in_array( 'setup_' . $id, $dismissed, true ) ) {
				continue;
			}
			if ( ! self::has_setup( $id ) || '' !== self::setup_state( $id ) ) {
				continue;
			}
			$ids[] = $id;
		}
		return $ids;
	}

	/**
	 * The nonce'd admin-post URL that records Skip for one plugin's Quick setup.
	 *
	 * @internal
	 * @param string $id Plugin id.
	 * @return string
	 */
	public static function setup_skip_url( $id ) {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action' => 'jiggly_setup_skip',
					'plugin' => $id,
					'from'   => 'notice',
				),
				admin_url( 'admin-post.php' )
			),
			'jiggly_setup_skip_' . $id
		);
	}

	/**
	 * Render the one Quick setup notice (kit 1.8.0). Plugins screen only, never on a Jiggly screen.
	 * One pending plugin: the single-plugin sentence with Start quick setup, Skip and Dismiss.
	 * Two or more: a heading, one row per plugin (name, Start quick setup, Skip) and one Dismiss for all of them.
	 *
	 * @internal
	 */
	public static function render_setup_notices() {
		if ( self::is_own_screen() ) {
			return;
		}
		$ids = self::pending_setup_ids();
		if ( empty( $ids ) ) {
			return;
		}
		if ( 1 === count( $ids ) ) {
			$id          = $ids[0];
			$name        = self::name( $id );
			$dismiss_url = wp_nonce_url(
				add_query_arg(
					array(
						'action' => Notices::DISMISS_ACTION,
						'notice' => 'setup_' . $id,
					),
					admin_url( 'admin-post.php' )
				),
				Notices::DISMISS_ACTION . '_setup_' . $id
			);
			/* translators: %s: plugin name. */
			$msg = sprintf( __( '%s is active. Run quick setup.', 'jiggly-table-of-contents' ), $name );
			echo '<div class="notice notice-info jiggly-setup-notice" data-plugin="' . esc_attr( $id ) . '"><p>';
			echo esc_html( $msg ) . ' ';
			echo '<a class="button button-primary" href="' . esc_url( self::setup_url( $id ) ) . '">' . esc_html__( 'Start quick setup', 'jiggly-table-of-contents' ) . '</a> ';
			echo '<a class="button" href="' . esc_url( self::setup_skip_url( $id ) ) . '">' . esc_html__( 'Skip', 'jiggly-table-of-contents' ) . '</a> ';
			echo '<a class="jiggly-dismiss" href="' . esc_url( $dismiss_url ) . '">' . esc_html__( 'Dismiss', 'jiggly-table-of-contents' ) . '</a>';
			echo '</p></div>';
			return;
		}
		$list        = implode( ',', $ids );
		$dismiss_url = wp_nonce_url(
			add_query_arg(
				array(
					'action'  => Notices::DISMISS_ACTION,
					'notice'  => Notices::SETUP_ALL,
					'plugins' => $list,
				),
				admin_url( 'admin-post.php' )
			),
			Notices::setup_all_nonce_action( $ids )
		);
		$count = count( $ids );
		/* translators: %d: number of Jiggly plugins waiting for Quick setup (always 2 or more here). */
		$heading = sprintf( _n( '%d Jiggly plugin is ready to set up', '%d Jiggly plugins are ready to set up', $count, 'jiggly-table-of-contents' ), $count );
		echo '<div class="notice notice-info jiggly-setup-notice jiggly-setup-notice-multi" data-plugins="' . esc_attr( $list ) . '">';
		echo '<h2 class="jiggly-setup-notice-title">' . esc_html( $heading ) . '</h2>';
		echo '<ul class="jiggly-setup-notice-list">';
		foreach ( $ids as $id ) {
			$name = self::name( $id );
			echo '<li class="jiggly-setup-notice-row" data-plugin="' . esc_attr( $id ) . '">';
			echo '<span class="jiggly-setup-notice-name">' . esc_html( $name ) . '</span> ';
			/* translators: %s: plugin name. */
			echo '<a class="button button-primary" href="' . esc_url( self::setup_url( $id ) ) . '" aria-label="' . esc_attr( sprintf( __( 'Start quick setup for %s', 'jiggly-table-of-contents' ), $name ) ) . '">' . esc_html__( 'Start quick setup', 'jiggly-table-of-contents' ) . '</a> ';
			/* translators: %s: plugin name. */
			echo '<a class="button" href="' . esc_url( self::setup_skip_url( $id ) ) . '" aria-label="' . esc_attr( sprintf( __( 'Skip quick setup for %s', 'jiggly-table-of-contents' ), $name ) ) . '">' . esc_html__( 'Skip', 'jiggly-table-of-contents' ) . '</a>';
			echo '</li>';
		}
		echo '</ul>';
		echo '<p><a class="jiggly-dismiss" href="' . esc_url( $dismiss_url ) . '">' . esc_html__( 'Dismiss', 'jiggly-table-of-contents' ) . '</a></p>';
		echo '</div>';
	}

	/**
	 * The few rules that make the Quick setup notice a kit card on the Plugins screen, where kit-admin.css is not
	 * loaded. Kit 1.13.5: added through the style API (a style handle with no file plus inline style), only when a
	 * notice will show.
	 *
	 * @internal
	 */
	public static function enqueue_setup_notice_style() {
		if ( self::is_own_screen() || empty( self::pending_setup_ids() ) || wp_style_is( 'jiggly-setup-notice', 'enqueued' ) ) {
			return;
		}
		wp_register_style( 'jiggly-setup-notice', false, array(), self::VERSION );
		wp_enqueue_style( 'jiggly-setup-notice' );
		wp_add_inline_style( 'jiggly-setup-notice', self::setup_notice_css() );
	}

	/**
	 * The Quick setup notice CSS (kit 1.13.5: returned, never echoed).
	 *
	 * @internal
	 * @return string
	 */
	public static function setup_notice_css() {
		return '.notice.jiggly-setup-notice{border-left:4px solid #2271b1;border-radius:12px;padding:10px 16px;box-shadow:0 1px 4px rgba(0,0,0,.08);}'
			. '.jiggly-setup-notice .jiggly-setup-notice-title{margin:.4em 0 .5em;font-size:14px;line-height:1.4;color:#1d2327;}'
			. '.jiggly-setup-notice .jiggly-setup-notice-list{margin:0;padding:0;list-style:none;}'
			. '.jiggly-setup-notice .jiggly-setup-notice-row{display:flex;flex-wrap:wrap;align-items:center;gap:8px;margin:0;padding:8px 0;border-top:1px solid #dcdcde;}'
			. '.jiggly-setup-notice .jiggly-setup-notice-name{flex:1 1 12em;min-width:0;font-weight:600;color:#1d2327;}'
			. '.jiggly-setup-notice .jiggly-dismiss{color:#2271b1;}';
	}

	/**
	 * Read a plugin's Quick setup state ('done', 'skipped', or '' when unset).
	 *
	 * @internal
	 * @param string $id Plugin id.
	 * @return string
	 */
	public static function setup_state( $id ) {
		$all = get_option( self::SETUP_STATE, array() );
		if ( ! is_array( $all ) || empty( $all[ $id ] ) ) {
			return '';
		}
		return in_array( $all[ $id ], array( 'done', 'skipped' ), true ) ? $all[ $id ] : '';
	}

	/**
	 * Store or clear a plugin's Quick setup state ('done', 'skipped', or '' to clear).
	 *
	 * @internal
	 * @param string $id    Plugin id.
	 * @param string $state 'done' | 'skipped' | ''.
	 */
	public static function set_setup_state( $id, $state ) {
		$all = get_option( self::SETUP_STATE, array() );
		if ( ! is_array( $all ) ) {
			$all = array();
		}
		if ( in_array( $state, array( 'done', 'skipped' ), true ) ) {
			$all[ $id ] = $state;
			update_option( self::SETUP_STATE, $all, false );
			if ( isset( self::$plugins[ $id ]['file'] ) ) {
				$bn  = plugin_basename( self::$plugins[ $id ]['file'] );
				$map = get_option( self::PLUGIN_MAP, array() );
				if ( ! is_array( $map ) ) {
					$map = array();
				}
				if ( ! isset( $map[ $bn ] ) || $map[ $bn ] !== $id ) {
					$map[ $bn ] = $id;
					update_option( self::PLUGIN_MAP, $map, false );
				}
			}
		} else {
			unset( $all[ $id ] );
			if ( empty( $all ) ) {
				delete_option( self::SETUP_STATE );
			} else {
				update_option( self::SETUP_STATE, $all, false );
			}
		}
	}

	/**
	 * Resolve the ordered list of Quick setup cards for a plugin (0 to 4 cards).
	 *
	 * @internal
	 * @param string $id Plugin id.
	 * @return array
	 */
	public static function setup_cards( $id ) {
		if ( ! isset( self::$plugins[ $id ] ) || ! self::is_declarative_easy( $id ) ) {
			return array();
		}
		$easy       = self::$plugins[ $id ]['easy'];
		$visible    = self::easy_cards( $id );
		$pro_active = self::pro_active( $id );
		$eligible   = array();
		foreach ( $visible as $card ) {
			if ( ! is_array( $card ) ) {
				continue;
			}
			$type = isset( $card['type'] ) ? (string) $card['type'] : '';
			if ( ! in_array( $type, self::SETUP_CARD_TYPES, true ) ) {
				continue;
			}
			if ( ! empty( $card['pro'] ) && ! $pro_active ) {
				continue;
			}
			$cid = isset( $card['id'] ) ? (string) $card['id'] : '';
			if ( '' !== $cid ) {
				$eligible[ $cid ] = $card;
			}
		}
		if ( array_key_exists( 'setup', $easy ) && null !== $easy['setup'] ) {
			if ( ! is_array( $easy['setup'] ) ) {
				return array();
			}
			$picked = array();
			foreach ( $easy['setup'] as $sid ) {
				if ( is_string( $sid ) && isset( $eligible[ $sid ] ) ) {
					$picked[] = $eligible[ $sid ];
					if ( count( $picked ) >= 4 ) {
						break;
					}
				}
			}
			return $picked;
		}
		return array_slice( array_values( $eligible ), 0, 3 );
	}

	/**
	 * Whether a plugin has at least one Quick setup step.
	 *
	 * @internal
	 * @param string $id Plugin id.
	 * @return bool
	 */
	public static function has_setup( $id ) {
		return ! empty( self::setup_cards( $id ) );
	}

	/**
	 * Whether the loaded kit version is older than the plugin's requires_kit declaration.
	 *
	 * @internal
	 * @param string $id Plugin id.
	 * @return bool
	 */
	public static function kit_too_old( $id ) {
		if ( ! isset( self::$plugins[ $id ] ) || empty( self::$plugins[ $id ]['requires_kit'] ) ) {
			return false;
		}
		return version_compare( self::version(), (string) self::$plugins[ $id ]['requires_kit'], '<' );
	}

	/** @internal Lint problems found for a plugin (lab tests read this). */
	public static function lint_problems( $id ) {
		self::compute_lint( $id );
		return isset( self::$lint[ $id ] ) ? self::$lint[ $id ] : array();
	}

	/** Compute and cache both lint problems and warnings for a plugin once per request. */
	private static function compute_lint( $id ) {
		if ( isset( self::$lint[ $id ] ) && isset( self::$lint_warnings[ $id ] ) ) {
			return;
		}
		if ( ! isset( self::$plugins[ $id ] ) ) {
			return;
		}
		$p        = self::$plugins[ $id ];
		$problems = Fields::lint( self::own_schema( $id ), self::own_tabs( $id ) );
		$warnings = array();
		foreach ( self::own_tabs( $id ) as $tab_id => $entry ) {
			if ( is_array( $entry ) ) {
				if ( empty( $entry['desc'] ) ) {
					$warnings[] = "Tab '{$tab_id}' has no desc.";
				}
				if ( empty( $entry['icon'] ) ) {
					$warnings[] = "Tab '{$tab_id}' has no icon.";
				}
			} else {
				$warnings[] = "Tab '{$tab_id}' has no desc.";
				$warnings[] = "Tab '{$tab_id}' has no icon.";
			}
		}
		if ( ! empty( $p['easy'] ) && is_callable( $p['easy'] ) ) {
			$warnings[] = 'Easy mode uses the legacy callable; declare easy cards (kit 1.3).';
		} else {
			self::lint_easy_cards( $id, $problems, $warnings );
		}
		if ( empty( $p['uninstall'] ) ) {
			if ( ! empty( $p['option'] ) ) {
				$warnings[] = 'Plugin has an option but no uninstall manifest.';
			}
		} elseif ( is_callable( $p['uninstall'] ) ) {
			$manifest = call_user_func( $p['uninstall'] );
			if ( ! is_array( $manifest ) || empty( $manifest['delete_setting'] ) ) {
				$warnings[] = 'Uninstall manifest has no delete_setting.';
			}
		}
		foreach ( Abilities::lint( $id ) as $abilities_problem ) {
			$problems[] = $abilities_problem;
		}
		self::$lint[ $id ]          = $problems;
		self::$lint_warnings[ $id ] = $warnings;
	}

	/** Lint declarative Easy cards for errors and warnings. */
	private static function lint_easy_cards( $id, array &$problems, array &$warnings ) {
		if ( ! self::is_declarative_easy( $id ) ) {
			return;
		}
		$cards    = self::easy_cards_filtered( $id );
		$schema   = self::schema( $id );
		$seen_ids = array();

		foreach ( $cards as $idx => $card ) {
			if ( ! is_array( $card ) ) {
				continue;
			}
			$cid = isset( $card['id'] ) ? (string) $card['id'] : '';
			if ( '' === $cid ) {
				$problems[] = "Easy card #$idx: missing 'id'.";
			} else {
				if ( isset( $seen_ids[ $cid ] ) ) {
					$problems[] = "Easy card '$cid': duplicate 'id'.";
				}
				$seen_ids[ $cid ] = true;
			}
			$label_id = '' !== $cid ? $cid : "#$idx";
			$type     = isset( $card['type'] ) ? (string) $card['type'] : '';
			if ( ! in_array( $type, self::EASY_CARD_TYPES, true ) ) {
				$problems[] = "Easy card '$label_id': unknown type '$type'.";
			}
			if ( empty( $card['title'] ) ) {
				$problems[] = "Easy card '$label_id': empty 'title'.";
			}
			if ( isset( $card['help'] ) && is_string( $card['help'] ) && strlen( $card['help'] ) > 160 ) {
				$warnings[] = "Easy card '$label_id': 'help' is over 160 characters.";
			}
			if ( 'custom' === $type ) {
				$warnings[] = "Easy card '$label_id' is custom; use a typed card or ask for one.";
			}
			self::lint_card_dashes( $card, $label_id, $problems );
			if ( 'status' === $type && isset( $card['toggle'] ) && '' !== $card['toggle'] && ! is_string( $card['toggle'] ) ) {
				$problems[] = "Easy card '$label_id' in plugin '$id': 'toggle' must be a setting id string.";
			}
			if ( 'choice' === $type ) {
				$setting = isset( $card['setting'] ) ? (string) $card['setting'] : '';
				if ( '' === $setting || ! isset( $schema[ $setting ] ) ) {
					$problems[] = "Easy card '$label_id': setting '$setting' is not in the schema.";
				} elseif ( array_key_exists( 'default', $card ) && array_key_exists( 'default', $schema[ $setting ] ) && $card['default'] !== $schema[ $setting ]['default'] ) {
					$problems[] = "Easy card '$label_id': default for '$setting' differs from schema default.";
				}
				if ( ! empty( $card['options'] ) && is_array( $card['options'] ) ) {
					if ( isset( $card['layout'] ) && 'corners' === $card['layout'] && 4 !== count( $card['options'] ) ) {
						$problems[] = "Easy card '$label_id': corners layout needs exactly four options.";
					}
					foreach ( $card['options'] as $opt_item ) {
						if ( is_array( $opt_item ) && isset( $opt_item['label'] ) && Fields::has_dash( (string) $opt_item['label'] ) ) {
							$problems[] = "Easy card '$label_id': option label contains an em dash or en dash.";
						}
					}
				}
			}
			if ( 'toggle' === $type && ! empty( $card['rows'] ) && is_array( $card['rows'] ) ) {
				foreach ( $card['rows'] as $row ) {
					if ( ! is_array( $row ) ) {
						continue;
					}
					$r_id = isset( $row['id'] ) ? (string) $row['id'] : '';
					if ( '' === $r_id || ! isset( $schema[ $r_id ] ) ) {
						$problems[] = "Easy card '$label_id': toggle setting '$r_id' is not in the schema.";
					} elseif ( array_key_exists( 'default', $row ) && array_key_exists( 'default', $schema[ $r_id ] ) && $row['default'] != $schema[ $r_id ]['default'] ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseNotEqual -- 1 vs true.
						$problems[] = "Easy card '$label_id': default for '$r_id' differs from schema default.";
					}
					if ( isset( $row['label'] ) && Fields::has_dash( (string) $row['label'] ) ) {
						$problems[] = "Easy card '$label_id': row '$r_id' label contains an em dash or en dash.";
					}
					if ( isset( $row['help'] ) && Fields::has_dash( (string) $row['help'] ) ) {
						$problems[] = "Easy card '$label_id': row '$r_id' help contains an em dash or en dash.";
					}
				}
			}
			if ( 'form' === $type ) {
				$fields = isset( $card['fields'] ) && is_array( $card['fields'] ) ? $card['fields'] : array();
				if ( count( $fields ) < 1 || count( $fields ) > 2 ) {
					$problems[] = "Easy card '$label_id': form must declare one or two fields.";
				}
				if ( empty( $card['callback'] ) || ! is_callable( $card['callback'] ) ) {
					$problems[] = "Easy card '$label_id': form callback is not callable.";
				}
				if ( empty( $card['button']['label'] ) ) {
					$problems[] = "Easy card '$label_id': form button needs a label.";
				}
				foreach ( $fields as $field ) {
					$f_name = is_array( $field ) ? (string) ( $field['name'] ?? '' ) : '';
					$f_type = is_array( $field ) ? (string) ( $field['type'] ?? 'text' ) : '';
					if ( ! is_array( $field ) || '' === $f_name || empty( $field['label'] ) || ! in_array( $f_type, array( 'text', 'file' ), true ) ) {
						$problems[] = "Easy card '$label_id': every form field needs a name, label, and text or file type.";
					}
				}
			}
			foreach ( array( 'label', 'help', 'title', 'desc', 'sentence', 'text', 'toggle_label' ) as $str_key ) {
				if ( isset( $card[ $str_key ] ) && is_string( $card[ $str_key ] ) && Fields::has_dash( $card[ $str_key ] ) ) {
					$problems[] = "Easy card '$label_id': '$str_key' contains an em dash or en dash.";
				}
			}
			$link_btns = ! empty( $card['actions'] ) && is_array( $card['actions'] ) ? $card['actions'] : array();
			if ( ! empty( $card['button'] ) && is_array( $card['button'] ) ) {
				$link_btns[] = $card['button'];
			}
			foreach ( $link_btns as $btn ) {
				if ( is_array( $btn ) && ! empty( $btn['url'] ) && empty( $btn['href'] ) ) {
					$btn_label   = isset( $btn['label'] ) ? (string) $btn['label'] : '';
					$problems[] = "Easy card '$label_id': action '$btn_label' has 'url' but no 'href'; use 'href' so it renders as a link.";
				}
			}
		}

		$easy = self::$plugins[ $id ]['easy'];
		if ( is_array( $easy ) && array_key_exists( 'setup', $easy ) && null !== $easy['setup'] ) {
			if ( ! is_array( $easy['setup'] ) ) {
				$problems[] = "Easy setup: 'setup' must be an array.";
			} else {
				if ( empty( $easy['setup'] ) ) {
					$problems[] = "Easy setup: 'setup' must contain 1 to 4 card ids.";
				}
				if ( count( $easy['setup'] ) > 4 ) {
					$problems[] = 'Easy setup: at most 4 card ids are allowed.';
				}
				$cards_by_id = array();
				foreach ( $cards as $card ) {
					if ( is_array( $card ) && ! empty( $card['id'] ) ) {
						$cards_by_id[ (string) $card['id'] ] = $card;
					}
				}
				foreach ( $easy['setup'] as $sid ) {
					$sid_str = is_scalar( $sid ) ? (string) $sid : '';
					if ( '' === $sid_str || ! isset( $cards_by_id[ $sid_str ] ) ) {
						$problems[] = "Easy setup: card '$sid_str' is not a declared Easy card.";
						continue;
					}
					$ctype = isset( $cards_by_id[ $sid_str ]['type'] ) ? (string) $cards_by_id[ $sid_str ]['type'] : '';
					if ( ! in_array( $ctype, self::SETUP_CARD_TYPES, true ) ) {
						$problems[] = "Easy setup: card '$sid_str' has type '$ctype'; only toggle and choice are allowed.";
					}
				}
			}
		}
	}

	/** Recursively check card strings for em/en dashes, skipping identifier/URL/icon/callable keys. */
	private static function lint_card_dashes( array $data, $label_id, array &$problems ) {
		static $skip = array( 'id', 'type', 'setting', 'href', 'action', 'endpoint', 'icon', 'thumb', 'swatch' );
		foreach ( $data as $key => $val ) {
			if ( in_array( (string) $key, $skip, true ) || is_callable( $val ) ) {
				continue;
			}
			if ( is_string( $val ) ) {
				if ( Fields::has_dash( $val ) ) {
					$problems[] = "Easy card '$label_id': '$key' contains an em dash or en dash.";
				}
			} elseif ( is_array( $val ) ) {
				self::lint_card_dashes( $val, $label_id, $problems );
			}
		}
	}

	/** @internal Build warnings for a plugin (CR-004). */
	public static function lint_warnings( $id ) {
		self::compute_lint( $id );
		return isset( self::$lint_warnings[ $id ] ) ? self::$lint_warnings[ $id ] : array();
	}

	/**
	 * Verify capability and nonce for a declarative Easy action-card submission.
	 *
	 * Both admin-post handlers and wp_ajax_* endpoints for action cards must call
	 * Kit::verify_easy_action( $id, $card ); it reads $_REQUEST['_wpnonce'] and
	 * checks the plugin's screen capability.
	 *
	 * @param string $id   Plugin id.
	 * @param string $card Card id.
	 * @return bool True when the current user has the plugin's screen capability and a valid nonce.
	 */
	public static function verify_easy_action( $id, $card ) {
		if ( ! isset( self::$plugins[ $id ] ) ) {
			return false;
		}
		if ( ! current_user_can( self::cap( $id ) ) ) {
			return false;
		}
		$nonce = isset( $_REQUEST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ) ) : '';
		return '' !== $nonce && false !== wp_verify_nonce( $nonce, 'jiggly_easy_' . $id . '_' . $card );
	}

	/**
	 * Verify and run a declarative Easy form card callback.
	 *
	 * @param string $id   Plugin id.
	 * @param string $card Card id.
	 * @return mixed Callback result or WP_Error on refusal.
	 */
	public static function run_easy_form( $id, $card ) {
		$id   = sanitize_key( (string) $id );
		$card = sanitize_key( (string) $card );
		if ( ! isset( self::$plugins[ $id ] ) ) {
			return new \WP_Error( 'jiggly_easy_form_unknown_plugin', __( 'Unknown plugin.', 'jiggly-table-of-contents' ), array( 'status' => 400 ) );
		}
		if ( ! current_user_can( self::cap( $id ) ) ) {
			return new \WP_Error( 'jiggly_easy_form_forbidden', __( 'You are not allowed to run this action.', 'jiggly-table-of-contents' ), array( 'status' => 403 ) );
		}
		if ( ! self::verify_easy_action( $id, $card ) ) {
			return new \WP_Error( 'jiggly_easy_form_nonce', __( 'The security check failed. Refresh the page and try again.', 'jiggly-table-of-contents' ), array( 'status' => 403 ) );
		}

		$found = null;
		foreach ( self::easy_cards_filtered( $id ) as $candidate ) {
			if ( is_array( $candidate ) && 'form' === ( $candidate['type'] ?? '' ) && $card === sanitize_key( (string) ( $candidate['id'] ?? '' ) ) ) {
				$found = $candidate;
				break;
			}
		}
		if ( ! is_array( $found ) || empty( $found['callback'] ) || ! is_callable( $found['callback'] ) ) {
			return new \WP_Error( 'jiggly_easy_form_unknown_card', __( 'Unknown form action.', 'jiggly-table-of-contents' ), array( 'status' => 400 ) );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verify_easy_action() verified this card's nonce above.
		$posted = isset( $_POST['jiggly_form'] ) && is_array( $_POST['jiggly_form'] ) ? map_deep( wp_unslash( $_POST['jiggly_form'] ), 'sanitize_text_field' ) : array();
		$data   = array();
		$files  = array();
		foreach ( array_slice( (array) ( $found['fields'] ?? array() ), 0, 2 ) as $field ) {
			if ( ! is_array( $field ) ) {
				continue;
			}
			$name = sanitize_key( (string) ( $field['name'] ?? '' ) );
			$type = sanitize_key( (string) ( $field['type'] ?? 'text' ) );
			if ( '' === $name ) {
				continue;
			}
			if ( 'file' === $type ) {
				// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- verify_easy_action() verified this card's nonce above; each $_FILES member used below is sanitized or validated individually (absint, sanitize_file_name, sanitize_mime_type, is_uploaded_file).
				$upload = isset( $_FILES['jiggly_form'] ) && is_array( $_FILES['jiggly_form'] ) ? $_FILES['jiggly_form'] : array();
				$error  = isset( $upload['error'][ $name ] ) ? absint( $upload['error'][ $name ] ) : UPLOAD_ERR_NO_FILE;
				$tmp    = isset( $upload['tmp_name'][ $name ] ) ? (string) $upload['tmp_name'][ $name ] : '';
				if ( UPLOAD_ERR_OK !== $error || '' === $tmp || ! is_uploaded_file( $tmp ) ) {
					$files[ $name ] = array(
						'error' => UPLOAD_ERR_OK === $error ? UPLOAD_ERR_NO_FILE : $error,
					);
					continue;
				}
				$files[ $name ] = array(
					'name'     => isset( $upload['name'][ $name ] ) ? sanitize_file_name( wp_unslash( (string) $upload['name'][ $name ] ) ) : '',
					'type'     => isset( $upload['type'][ $name ] ) ? sanitize_mime_type( wp_unslash( (string) $upload['type'][ $name ] ) ) : '',
					'tmp_name' => $tmp,
					'error'    => $error,
					'size'     => isset( $upload['size'][ $name ] ) ? absint( $upload['size'][ $name ] ) : 0,
				);
			} else {
				$value         = isset( $posted[ $name ] ) && is_scalar( $posted[ $name ] ) ? (string) $posted[ $name ] : '';
				$data[ $name ] = sanitize_text_field( $value );
			}
		}

		$context = array(
			'plugin_id' => $id,
			'card_id'   => $card,
			'plugin'    => self::$plugins[ $id ],
			'values'    => self::values( $id, 'free' ),
			'pro_values' => self::values( $id, 'pro' ),
		);
		return call_user_func( $found['callback'], $data, $files, $context );
	}

	/** Handle the shared admin-post endpoint for declarative Easy form cards. */
	public static function handle_easy_form() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- run_easy_form() verifies the plugin and card nonce before invoking a callback.
		$id = isset( $_POST['jiggly_plugin'] ) && is_scalar( $_POST['jiggly_plugin'] ) ? sanitize_key( wp_unslash( (string) $_POST['jiggly_plugin'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- run_easy_form() verifies the plugin and card nonce before invoking a callback.
		$card   = isset( $_POST['jiggly_card'] ) && is_scalar( $_POST['jiggly_card'] ) ? sanitize_key( wp_unslash( (string) $_POST['jiggly_card'] ) ) : '';
		$result = self::run_easy_form( $id, $card );
		if ( is_wp_error( $result ) && in_array( $result->get_error_code(), array( 'jiggly_easy_form_unknown_plugin', 'jiggly_easy_form_forbidden', 'jiggly_easy_form_nonce', 'jiggly_easy_form_unknown_card' ), true ) ) {
			$data   = $result->get_error_data();
			$status = is_array( $data ) && isset( $data['status'] ) ? absint( $data['status'] ) : 400;
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- 'response' is an integer HTTP status code (absint), not output.
			wp_die( esc_html( $result->get_error_message() ), esc_html__( 'Easy form error', 'jiggly-table-of-contents' ), array( 'response' => absint( $status ) ) );
		}

		if ( is_wp_error( $result ) ) {
			Notices::flash( $id, 'error', $result->get_error_message() );
		} elseif ( false === $result ) {
			Notices::flash( $id, 'error', __( 'The action could not be completed.', 'jiggly-table-of-contents' ) );
		} elseif ( is_array( $result ) && ! empty( $result['message'] ) ) {
			$type = isset( $result['type'] ) && in_array( $result['type'], array( 'success', 'info', 'warning', 'error' ), true ) ? $result['type'] : 'success';
			Notices::flash( $id, $type, (string) $result['message'] );
		} else {
			$message = is_string( $result ) && '' !== $result ? $result : __( 'Action completed.', 'jiggly-table-of-contents' );
			Notices::flash( $id, 'success', $message );
		}
		do_action( 'jiggly/cache/purge' );
		wp_safe_redirect( self::screen_url( $id, 'easy' ) );
		exit;
	}

	/**
	 * Sanitize one option on save. Keys present in the input are sanitized and merged over what is stored;
	 * everything else is kept as saved. Idempotent, so the add_option() second pass is harmless.
	 *
	 * @internal
	 */
	public static function sanitize_option( $id, $tier, $input ) {
		$stored  = get_option( self::option_for( $id, $tier ), array() );
		$current = is_array( $stored ) ? $stored : array();
		if ( ! is_array( $input ) ) {
			return $current;
		}
		$is_easy       = isset( $input['_tab'] ) && 'easy' === $input['_tab'];
		if ( 'free' === $tier && array_key_exists( '_jiggly_auto_update', $input ) && self::auto_updates_available() ) {
			Auto_Updates::save( $id, ! empty( $input['_jiggly_auto_update'] ) );
		}
		if ( 'free' === $tier && array_key_exists( '_jiggly_auto_update_pro', $input ) && self::auto_updates_available() ) {
			Auto_Updates::save( $id, ! empty( $input['_jiggly_auto_update_pro'] ), 'pro' );
		}
		$is_setup      = ! empty( $input['_jiggly_setup'] );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- options.php verified the settings nonce before this read-only setup marker is inspected.
		if ( ! $is_setup && 'free' !== $tier && isset( $_POST ) && is_array( $_POST ) ) {
			// The Pro option posts no marker of its own; the wizard prints it once, in the free option. Read it from
			// the request so both tiers are treated as one Quick setup save (merge below).
			$free_key = self::option_for( $id, 'free' );
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- the settings nonce was verified by options.php; this only validates the option array shape.
			$posted_free = isset( $_POST[ $free_key ] ) && is_array( $_POST[ $free_key ] ) ? map_deep( wp_unslash( $_POST[ $free_key ] ), 'sanitize_text_field' ) : array();
			$posted_setup = isset( $posted_free['_jiggly_setup'] ) && is_scalar( $posted_free['_jiggly_setup'] ) ? sanitize_key( (string) $posted_free['_jiggly_setup'] ) : '';
			if ( '1' === $posted_setup ) {
				$is_setup = true;
			}
		}
		unset( $input['_tab'], $input['_jiggly_setup'], $input['_jiggly_auto_update'], $input['_jiggly_auto_update_pro'] );
		$is_setup_save = (
			$is_easy
			&& $is_setup
			&& isset( $GLOBALS['pagenow'] )
			&& 'options.php' === $GLOBALS['pagenow']
			&& current_user_can( self::cap( $id ) )
		);
		$p             = self::$plugins[ $id ];
		$easy_sanitize = ( is_array( $p['easy'] ) && isset( $p['easy']['sanitize'] ) && is_callable( $p['easy']['sanitize'] ) )
			? $p['easy']['sanitize']
			: ( is_callable( $p['easy_sanitize'] ) ? $p['easy_sanitize'] : null );
		if ( $is_setup_save ) {
			// Wizard posts only its own cards' fields; preserve every other stored field before easy.sanitize runs.
			$input = array_merge( $current, self::values( $id, $tier ), $input );
		}
		if ( $is_easy && $easy_sanitize ) {
			$filtered = call_user_func( $easy_sanitize, $input, self::values( $id, $tier ) );
			if ( is_array( $filtered ) ) {
				$input = $filtered;
			}
		}
		$out = $current;
		foreach ( self::schema( $id ) as $key => $field ) {
			if ( ! Fields::stores( $field ) || Fields::tier( $field ) !== $tier || ! array_key_exists( $key, $input ) ) {
				continue;
			}
			$out[ $key ] = Fields::sanitize( $field, $input[ $key ], $input, isset( $current[ $key ] ) ? $current[ $key ] : null );
		}
		// Keys starting with an underscore are reserved for the plugin's own bookkeeping (for example Pro's copy of
		// the delete-data choice, CR-011). They are not settings, so the schema does not list them; scalars are kept.
		foreach ( $input as $key => $value ) {
			if ( is_string( $key ) && '_' === substr( $key, 0, 1 ) && is_scalar( $value ) ) {
				$out[ sanitize_key( $key ) ] = is_bool( $value ) ? (int) $value : sanitize_text_field( (string) $value );
			}
		}
		if ( $is_setup_save && 'free' === $tier ) {
			$redirect_cb = static function () use ( $id, &$redirect_cb ) {
				remove_filter( 'wp_redirect', $redirect_cb );
				$has_error = false;
				foreach ( get_settings_errors() as $err ) {
					if ( is_array( $err ) && isset( $err['type'] ) && 'error' === $err['type'] ) {
						$has_error = true;
						break;
					}
				}
				if ( ! $has_error ) {
					Kit::set_setup_state( $id, 'done' );
				}
				return add_query_arg( 'settings-updated', 'true', Kit::screen_url( $id, 'easy' ) );
			};
			add_filter( 'wp_redirect', $redirect_cb );
		}
		self::flush_easy_cache( $id );
		return $out;
	}

	/* ------------------------------------------------------------ screens */

	/** @internal Jiggly > Overview: Jiggly Software Plugin Framework. */
	/**
	 * Names the Jiggly plugins this user can manage, for the lines on the shared Overview screen.
	 * Four or more are not listed by name: the sentence points at the cards below.
	 * The result is never placed at the start of a sentence.
	 */
	private static function overview_subject() {
		$names = array();
		foreach ( array_keys( self::$plugins ) as $id ) {
			if ( current_user_can( self::cap( (string) $id ) ) ) {
				$names[] = self::name( (string) $id );
			}
		}
		if ( 1 === count( $names ) ) {
			return $names[0];
		}
		if ( 2 === count( $names ) ) {
			/* translators: 1: plugin name, 2: plugin name. */
			return sprintf( __( '%1$s and %2$s', 'jiggly-table-of-contents' ), $names[0], $names[1] );
		}
		if ( 3 === count( $names ) ) {
			/* translators: 1: plugin name, 2: plugin name, 3: plugin name. */
			return sprintf( __( '%1$s, %2$s, and %3$s', 'jiggly-table-of-contents' ), $names[0], $names[1], $names[2] );
		}
		return __( 'the Jiggly plugins listed below', 'jiggly-table-of-contents' );
	}

	public static function overview() {
		$subject        = self::overview_subject();
		$overview_video = apply_filters( 'jiggly/overview/video', array( 'mymedia' => 'jiggly-framework-overview' ) );
		$logo_url       = plugins_url( 'assets/img/jiggly-logo-256.png', __FILE__ );

		echo '<div class="wrap jiggly-wrap jiggly-overview-page">';
		// WordPress moves admin notices to just after .wp-header-end; without it they landed inside the dark hero.
		echo '<hr class="wp-header-end">';

		// Hero band.
		echo '<section class="jiggly-overview-hero" aria-labelledby="jiggly-overview-h1">';
		echo '<div class="jiggly-overview-hero-copy">';
		echo '<p class="jiggly-overview-eyebrow">' . esc_html__( 'Jiggly Software', 'jiggly-table-of-contents' ) . '</p>';
		echo '<h1 id="jiggly-overview-h1">' . esc_html__( 'Jiggly Software Plugin Framework', 'jiggly-table-of-contents' ) . '</h1>';
		/* translators: %s: plugin name or names. */
		echo '<p class="jiggly-overview-headline">' . esc_html( sprintf( __( 'A Jiggly menu and a clear layout for %s.', 'jiggly-table-of-contents' ), $subject ) ) . '</p>';
		/* translators: %s: plugin name or names. */
		echo '<p class="jiggly-overview-lead">' . esc_html( sprintf( __( 'Settings for %s live under Jiggly, with an Easy screen for the main choices and Advanced tabs for the rest.', 'jiggly-table-of-contents' ), $subject ) ) . '</p>';
		echo '<div class="jiggly-overview-actions">';
		echo '<a class="jiggly-btn jiggly-btn-primary" href="#jiggly-your-plugins">' . esc_html__( 'See your plugins', 'jiggly-table-of-contents' ) . '</a>';
		echo '<a class="jiggly-btn jiggly-btn-secondary" href="' . esc_url( 'https://jigglysoftware.com/' ) . '" target="_blank" rel="noopener">';
		echo esc_html__( 'Visit JigglySoftware.com', 'jiggly-table-of-contents' );
		echo '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'jiggly-table-of-contents' ) . '</span>';
		echo '</a>';
		echo '</div>';
		echo '</div>';

		echo '<div class="jiggly-overview-hero-media">';
		echo '<div class="jiggly-overview-logo-wrap">';
		echo '<img class="jiggly-overview-logo" src="' . esc_url( $logo_url ) . '" alt="" width="128" height="128">';
		echo '</div>';
		self::video_panel(
			'overview',
			array(
				'video' => is_array( $overview_video ) ? $overview_video : array(),

			),
			'',
			array(
				'overview'    => true,
				'placeholder' => true,
				'title'       => __( 'Meet Jiggly Software', 'jiggly-table-of-contents' ),
				'caption'     => __( 'A short tour of Jiggly. Nothing loads until you press play, then it streams from Bunny CDN.', 'jiggly-table-of-contents' ),
			)
		);
		echo '</div>';
		echo '</section>';

		// Why we built this.
		$problems = array(
			array(
				__( 'Plugins that break each other.', 'jiggly-table-of-contents' ),
				__( 'A conflict or a bad update can blank an admin screen or take a site offline.', 'jiggly-table-of-contents' ),
			),
			array(
				__( 'Settings hidden in different places.', 'jiggly-table-of-contents' ),
				__( 'One plugin under Settings, the next in its own top-level menu, a third inside the Customizer.', 'jiggly-table-of-contents' ),
			),
			array(
				__( 'A different interface for every plugin.', 'jiggly-table-of-contents' ),
				__( 'When every plugin has its own screens, each one is a new thing to learn.', 'jiggly-table-of-contents' ),
			),
			array(
				__( 'Slow, heavy code.', 'jiggly-table-of-contents' ),
				__( 'Large scripts loaded on every page slow a site, even when the feature is small.', 'jiggly-table-of-contents' ),
			),
			array(
				__( 'Data you cannot get back.', 'jiggly-table-of-contents' ),
				__( 'Folders and settings that vanish, or tables left behind, make a site hard to move.', 'jiggly-table-of-contents' ),
			),
			array(
				__( 'Privacy surprises.', 'jiggly-table-of-contents' ),
				__( 'An opt-in that sends your email address to a vendor, or a call home you did not agree to, is easy to miss.', 'jiggly-table-of-contents' ),
			),
		);
		echo '<section class="jiggly-overview-section jiggly-overview-why" aria-labelledby="jiggly-overview-why-h2">';
		echo '<h2 id="jiggly-overview-why-h2">' . esc_html__( 'Why we built this', 'jiggly-table-of-contents' ) . '</h2>';
		/* translators: %s: plugin name or names. */
		echo '<p class="jiggly-overview-section-lead">' . esc_html( sprintf( __( 'The Jiggly framework behind %s is designed to avoid common plugin problems.', 'jiggly-table-of-contents' ), $subject ) ) . '</p>';
		echo '<h3 class="jiggly-overview-subhead">' . esc_html__( 'Problems it is designed to avoid', 'jiggly-table-of-contents' ) . '</h3>';
		// Kit 1.8.0: the problems are tiles in the same 4-column grid as "What you can expect" (still a list).
		echo '<ul class="jiggly-overview-problems jiggly-overview-grid">';
		foreach ( $problems as $problem ) {
			echo '<li class="jiggly-overview-problem">';
			echo '<span class="jiggly-bean-bullet" aria-hidden="true"></span>';
			echo '<div class="jiggly-overview-problem-text"><strong class="jiggly-overview-problem-title">' . esc_html( $problem[0] ) . '</strong> ' . esc_html( $problem[1] ) . '</div>';
			echo '</li>';
		}
		echo '</ul>';
		echo '</section>';

		// What you can expect.
		$tiles = array(
			array( 'dashicons-menu-alt', __( 'Jiggly menu.', 'jiggly-table-of-contents' ), /* translators: %s: plugin name or names. */ sprintf( __( 'Settings for %s live under Jiggly. Content such as popups or timelines may have its own menu.', 'jiggly-table-of-contents' ), $subject ) ),
			array( 'dashicons-controls-play', __( 'Easy mode first.', 'jiggly-table-of-contents' ), __( 'An Easy screen covers the main choices. The full Advanced tabs are one click away.', 'jiggly-table-of-contents' ) ),
			array( 'dashicons-layout', __( 'Familiar screens.', 'jiggly-table-of-contents' ), /* translators: %s: plugin name or names. */ sprintf( __( 'Settings screens for %s use a shared layout, controls and a save bar.', 'jiggly-table-of-contents' ), $subject ) ),
			/* translators: %s: plugin name or names. */
			array( 'dashicons-networking', __( 'Shared framework.', 'jiggly-table-of-contents' ), sprintf( __( 'The Jiggly framework and style are behind %s.', 'jiggly-table-of-contents' ), $subject ) ),
			array( 'dashicons-translation', __( 'Ready to translate.', 'jiggly-table-of-contents' ), __( 'Screen text uses the standard WordPress translation system.', 'jiggly-table-of-contents' ) ),
			array( 'dashicons-database-export', __( 'Your data stays yours.', 'jiggly-table-of-contents' ), __( 'Uninstalling keeps your settings unless you choose to remove them. Export and import of settings are built in.', 'jiggly-table-of-contents' ) ),
			array( 'dashicons-shield', __( 'Privacy first.', 'jiggly-table-of-contents' ), __( 'No vendor tracking or hidden telemetry. Some features you use store data on your site or contact outside services.', 'jiggly-table-of-contents' ) ),
			array( 'dashicons-universal-access', __( 'Screen reader labels.', 'jiggly-table-of-contents' ), __( 'The shared settings screens include labels for screen readers.', 'jiggly-table-of-contents' ) ),
		);
		echo '<section class="jiggly-overview-section jiggly-overview-expect" aria-labelledby="jiggly-overview-expect-h2">';
		echo '<h2 id="jiggly-overview-expect-h2">' . esc_html__( 'What you can expect', 'jiggly-table-of-contents' ) . '</h2>';
		echo '<div class="jiggly-overview-tiles jiggly-overview-grid">';
		foreach ( $tiles as $tile ) {
			echo '<article class="jiggly-overview-tile">';
			echo '<span class="jiggly-tile-icon" aria-hidden="true"><span class="dashicons ' . esc_attr( $tile[0] ) . '"></span></span>';
			echo '<h3>' . esc_html( $tile[1] ) . '</h3>';
			echo '<p>' . esc_html( $tile[2] ) . '</p>';
			echo '</article>';
		}
		echo '</div>';
		echo '</section>';

		// Your Jiggly plugins.
		echo '<section id="jiggly-your-plugins" class="jiggly-overview-section jiggly-overview-plugins" aria-labelledby="jiggly-overview-plugins-h2">';
		echo '<h2 id="jiggly-overview-plugins-h2">' . esc_html__( 'Your Jiggly plugins', 'jiggly-table-of-contents' ) . '</h2>';
		echo '<p class="jiggly-overview-section-lead">' . esc_html__( 'These are the active Jiggly plugins you can manage on this site.', 'jiggly-table-of-contents' ) . '</p>';
		echo '<div class="jiggly-overview-plugin-grid">';
		$prev_color = 0;
		foreach ( self::$plugins as $id => $p ) {
			$id = (string) $id;
			if ( ! current_user_can( self::cap( $id ) ) ) {
				continue;
			}
			$name     = self::name( $id );

			$is_pro   = self::pro_active( $id );
			$tagline  = self::resolve_plugin_tagline( $p );
			$features = self::resolve_plugin_features( $p );
			$icon     = self::overview_icon( $id, $prev_color );
			$prev_color = (int) $icon['color'];

			echo '<article class="jiggly-overview-plugin-card" data-plugin="' . esc_attr( $id ) . '">';
			echo '<div class="jiggly-plugin-card-head">';
			echo self::render_overview_icon( $icon ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- every part escaped in render_overview_icon.
			echo '<div class="jiggly-plugin-card-meta">';
			echo '<div class="jiggly-plugin-card-title-row">';
			echo '<h3>' . esc_html( $name ) . '</h3>';



			if ( $is_pro ) {
				echo '<span class="jiggly-pill jiggly-pill-pro">' . esc_html__( 'Pro active', 'jiggly-table-of-contents' ) . '</span>';
			} elseif ( self::offers_pro( $id ) ) {
				// Pro is shown inline as a quiet chip, never as a banner.
				/* translators: %s: plugin name. */
				$pro_label = sprintf( __( 'See what Pro adds to %s', 'jiggly-table-of-contents' ), $name );
				echo '<a class="jiggly-pill jiggly-pill-pro-offer" href="' . esc_url( self::screen_url( $id, 'go-pro' ) ) . '" aria-label="' . esc_attr( $pro_label ) . '">' . esc_html__( 'Pro', 'jiggly-table-of-contents' ) . '</a>';
			}
			echo '</div>';
			/* translators: %s: plugin version string. */
			echo '<p class="jiggly-plugin-version">' . esc_html( sprintf( __( 'Version %s', 'jiggly-table-of-contents' ), $p['version'] ) ) . '</p>';
			echo '</div>';
			echo '</div>';

			if ( '' !== $tagline ) {
				echo '<p class="jiggly-plugin-tagline">' . esc_html( $tagline ) . '</p>';
			}
			if ( $features ) {
				// Kit 1.8.0: a jelly-bean bullet per feature, colored from the logo palette in kit-admin.css.
				echo '<ul class="jiggly-plugin-features jiggly-bean-list">';
				foreach ( $features as $feat ) {
					echo '<li><span class="jiggly-bean-bullet" aria-hidden="true"></span><span class="jiggly-plugin-feature-text">' . esc_html( $feat ) . '</span></li>';
				}
				echo '</ul>';
			}
			echo '<div class="jiggly-plugin-card-actions">';
			/* translators: %s: plugin name. */
			$open_label = sprintf( __( 'Open settings for %s', 'jiggly-table-of-contents' ), $name );
			echo '<a class="jiggly-btn jiggly-btn-primary jiggly-plugin-open" href="' . esc_url( self::screen_url( $id ) ) . '" aria-label="' . esc_attr( $open_label ) . '">' . esc_html__( 'Open settings', 'jiggly-table-of-contents' ) . '</a>';
			if ( self::has_setup( $id ) && '' === self::setup_state( $id ) ) {
				// Kit 1.8.0: the Quick setup notice no longer shows on Jiggly screens, so the card keeps it one click away.
				/* translators: %s: plugin name. */
				$setup_label = sprintf( __( 'Run quick setup for %s', 'jiggly-table-of-contents' ), $name );
				echo '<a class="jiggly-btn jiggly-btn-secondary jiggly-plugin-setup" href="' . esc_url( self::setup_url( $id ) ) . '" aria-label="' . esc_attr( $setup_label ) . '">' . esc_html__( 'Run quick setup', 'jiggly-table-of-contents' ) . '</a>';
			}
			echo '</div>';
			echo '</article>';
		}
		echo '</div>';
		echo '</section>';

		Abilities::render_connect_panel();

		if ( has_action( 'jiggly/overview/offers' ) ) {
			echo '<section class="jiggly-overview-section jiggly-overview-offers" aria-label="' . esc_attr__( 'Offers', 'jiggly-table-of-contents' ) . '">';
			do_action( 'jiggly/overview/offers' );
			echo '</section>';
		}

		echo '</div>';
	}

	/** Resolve a plugin tagline for the Overview screen, falling back to the plugin header Description. */
	public static function resolve_plugin_tagline( array $p ) {
		if ( ! empty( $p['tagline'] ) ) {
			$raw = is_callable( $p['tagline'] ) ? call_user_func( $p['tagline'] ) : $p['tagline'];
			return trim( (string) $raw );
		}
		if ( ! empty( $p['file'] ) && is_readable( $p['file'] ) ) {
			if ( ! function_exists( 'get_plugin_data' ) ) {
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
			}
			if ( function_exists( 'get_plugin_data' ) ) {
				$data = get_plugin_data( $p['file'], false, true );
				if ( ! empty( $data['Description'] ) ) {
					return trim( wp_strip_all_tags( (string) $data['Description'] ) );
				}
			}
		}
		return '';
	}

	/** Resolve up to 4 short feature strings for the Overview screen. */
	public static function resolve_plugin_features( array $p ) {
		if ( empty( $p['features'] ) ) {
			return array();
		}
		$raw = is_callable( $p['features'] ) ? call_user_func( $p['features'] ) : $p['features'];
		if ( ! is_array( $raw ) ) {
			return array();
		}
		$out = array();
		foreach ( $raw as $item ) {
			$s = trim( (string) $item );
			if ( '' !== $s ) {
				$out[] = $s;
			}
			if ( count( $out ) >= 4 ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * Resolve the Overview card icon for a plugin (kit 1.8.0).
	 *
	 * Returns array( 'type' => 'dashicon'|'image'|'bean', 'value' => dashicon class or image URL, 'color' => 1..7 ).
	 * A registered icon wins (a dashicons-* class goes in the colored badge, a URL stays a plain image); a known id
	 * gets its OVERVIEW_ICONS dashicon; an unknown id gets the jelly-bean svg on a color hashed from the id.
	 * When the color would equal the previous card's, the next palette color is used so neighbors differ.
	 * The jiggly/{id}/overview/icon filter receives the array and the id; an invalid return is ignored.
	 *
	 * @internal
	 * @param string $id         Plugin id.
	 * @param int    $avoid_color Palette slot of the previous card (0 for none).
	 * @return array
	 */
	public static function overview_icon( $id, $avoid_color = 0 ) {
		$id    = (string) $id;
		$p     = isset( self::$plugins[ $id ] ) ? self::$plugins[ $id ] : array();
		$own   = isset( $p['icon'] ) && is_string( $p['icon'] ) ? trim( $p['icon'] ) : '';
		$known = array_keys( self::OVERVIEW_ICONS );
		$pos   = array_search( $id, $known, true );
		if ( false !== $pos ) {
			$color = ( (int) $pos % self::BEAN_COLORS ) + 1;
		} else {
			$slots = self::FALLBACK_BADGE_COLORS;
			$color = $slots[ (int) ( sprintf( '%u', crc32( $id ) ) % count( $slots ) ) ];
		}
		if ( (int) $avoid_color === $color ) {
			$color = ( $color % self::BEAN_COLORS ) + 1;
		}
		if ( '' !== $own ) {
			$type  = 0 === strpos( $own, 'dashicons-' ) ? 'dashicon' : 'image';
			$value = $own;
		} elseif ( false !== $pos ) {
			$type  = 'dashicon';
			$value = self::OVERVIEW_ICONS[ $id ];
		} else {
			$type  = 'bean';
			$value = plugins_url( 'assets/img/jiggly-menu.svg', __FILE__ );
		}
		$icon     = array(
			'type'  => $type,
			'value' => $value,
			'color' => $color,
		);
		$filtered = apply_filters( "jiggly/{$id}/overview/icon", $icon, $id );
		if ( is_array( $filtered )
			&& isset( $filtered['type'], $filtered['value'] )
			&& in_array( $filtered['type'], array( 'dashicon', 'image', 'bean' ), true )
			&& is_string( $filtered['value'] ) && '' !== $filtered['value']
			&& ( 'dashicon' !== $filtered['type'] || 0 === strpos( $filtered['value'], 'dashicons-' ) ) ) {
			$f_color = isset( $filtered['color'] ) ? (int) $filtered['color'] : $color;
			$icon    = array(
				'type'  => $filtered['type'],
				'value' => $filtered['value'],
				'color' => ( $f_color >= 1 && $f_color <= self::BEAN_COLORS ) ? $f_color : $color,
			);
		}
		return $icon;
	}

	/**
	 * HTML for an Overview card icon from overview_icon(). Decorative (aria-hidden, empty alt): the card H3 names it.
	 *
	 * @internal
	 * @param array $icon type, value, color.
	 * @return string
	 */
	public static function render_overview_icon( array $icon ) {
		$color = isset( $icon['color'] ) ? (int) $icon['color'] : 1;
		$badge = 'jiggly-plugin-icon jiggly-plugin-badge jiggly-badge-c' . $color;
		if ( 'dashicon' === $icon['type'] ) {
			return '<span class="' . esc_attr( $badge ) . '" data-icon="' . esc_attr( $icon['value'] ) . '" aria-hidden="true"><span class="dashicons ' . esc_attr( $icon['value'] ) . '"></span></span>';
		}
		if ( 'bean' === $icon['type'] ) {
			return '<span class="' . esc_attr( $badge . ' jiggly-plugin-badge-bean' ) . '" data-icon="jiggly-bean" aria-hidden="true"><img src="' . esc_url( $icon['value'] ) . '" alt="" width="30" height="30"></span>';
		}
		return '<img class="jiggly-plugin-icon" src="' . esc_url( $icon['value'] ) . '" alt="" width="48" height="48">';
	}

	/** Resolve the optional overview video array for a plugin. */
	private static function resolve_overview_video( $id ) {
		$p     = isset( self::$plugins[ $id ] ) ? self::$plugins[ $id ] : array();
		$raw   = isset( $p['overview_video'] ) ? $p['overview_video'] : null;
		$video = apply_filters( "jiggly/{$id}/overview/video", $raw );
		if ( is_string( $video ) ) {
			$video = array( 'url' => $video );
		}
		return is_array( $video ) ? $video : null;
	}

	/** Validate a My Media folder name (3-64 lowercase letters, digits, hyphens). */
	private static function mymedia_folder( array $video ) {
		if ( ! isset( $video['mymedia'] ) || ! is_string( $video['mymedia'] ) ) {
			return '';
		}
		$folder = $video['mymedia'];
		$len    = strlen( $folder );
		if ( $len < 3 || $len > 64 ) {
			return '';
		}
		return strspn( $folder, 'abcdefghijklmnopqrstuvwxyz0123456789-' ) === $len ? $folder : '';
	}

	/** Whether a plugin has a resolved overview video URL. */
	private static function has_overview_video( $id ) {
		$video = self::resolve_overview_video( $id );
		return is_array( $video ) && (
			'' !== self::youtube_video_id( $video )
			|| '' !== self::mymedia_folder( $video )
			|| ( ! self::is_youtube_candidate( $video ) && ! isset( $video['mymedia'] ) && ! empty( $video['url'] ) )
		);
	}

	/**
	 * Register a kit-owned tab slot (contract r6).
	 *
	 * @param string $id   Plugin id.
	 * @param string $tab  Reserved tab slot id (only 'license' in 1.3.0 pass 1).
	 * @param array  $args { label, icon, desc, render, when }.
	 * @return bool
	 */
	public static function register_kit_tab( $id, $tab, array $args ) {
		$id  = sanitize_key( $id );
		$tab = sanitize_key( $tab );
		if ( 'license' !== $tab ) {
			_doing_it_wrong( __METHOD__, esc_html( "Kit tab slot '$tab' is not supported." ), '1.3.0' );
			return false;
		}
		if ( isset( self::$kit_tabs[ $id ][ $tab ] ) ) {
			return false;
		}
		if ( empty( $args['label'] ) || empty( $args['render'] ) || ! is_callable( $args['render'] ) ) {
			_doing_it_wrong( __METHOD__, esc_html( "Kit tab '$tab' requires 'label' and callable 'render'." ), '1.3.0' );
			return false;
		}
		if ( ! isset( self::$kit_tabs[ $id ] ) ) {
			self::$kit_tabs[ $id ] = array();
		}
		self::$kit_tabs[ $id ][ $tab ] = array(
			'label'  => (string) $args['label'],
			'icon'   => isset( $args['icon'] ) ? (string) $args['icon'] : '',
			'desc'   => isset( $args['desc'] ) ? (string) $args['desc'] : '',
			'render' => $args['render'],
			'when'   => ( isset( $args['when'] ) && is_callable( $args['when'] ) ) ? $args['when'] : null,
		);
		return true;
	}

	/**
	 * Reserved tab ids present in filtered tabs() that are dropped from the rail.
	 *
	 * @internal
	 * @param string $id Plugin id.
	 * @return string[]
	 */
	public static function dropped_tabs( $id ) {
		if ( ! isset( self::$plugins[ $id ] ) ) {
			return array();
		}
		$tabs    = self::tabs( $id );
		$dropped = array();
		$legacy  = self::legacy_license( $id );
		foreach ( $tabs as $k => $entry ) {
			$k = (string) $k;
			if ( ! in_array( $k, self::RESERVED_TABS, true ) ) {
				continue;
			}
			if ( 'license' === $k && $legacy ) {
				continue;
			}
			$dropped[] = $k;
		}
		return $dropped;
	}

	/**
	 * True when an older kit-pro added 'license' through the jiggly/{id}/tabs filter (and nothing registered the
	 * kit License slot). A 'license' tab in the plugin's OWN tabs is a clash, never the legacy path.
	 *
	 * @internal
	 * @param string $id Plugin id.
	 * @return bool
	 */
	public static function legacy_license( $id ) {
		if ( isset( self::$kit_tabs[ $id ]['license'] ) ) {
			return false;
		}
		return isset( self::tabs( $id )['license'] ) && ! isset( self::own_tabs( $id )['license'] );
	}

	/** Whether the plugin has an Easy tab (legacy callable or declarative array). */
	private static function has_easy( $id ) {
		if ( ! isset( self::$plugins[ $id ]['easy'] ) ) {
			return false;
		}
		$easy = self::$plugins[ $id ]['easy'];
		return is_callable( $easy ) || ( is_array( $easy ) && ( isset( $easy['cards'] ) || isset( $easy['summary'] ) ) );
	}

	/** Whether the plugin uses the declarative array shape for Easy mode. */
	private static function is_declarative_easy( $id ) {
		return isset( self::$plugins[ $id ]['easy'] ) && is_array( self::$plugins[ $id ]['easy'] );
	}

	/**
	 * Build the ordered navigation rail for a plugin screen without echoing.
	 *
	 * @internal
	 * @param string $id Plugin id.
	 * @return array<string, array{label:string,icon:string,desc:string}>
	 */
	public static function nav( $id ) {
		if ( ! isset( self::$plugins[ $id ] ) ) {
			return array();
		}
		$p            = self::$plugins[ $id ];
		$tabs         = self::tabs( $id );
		$nav          = array();
		$has_ov_video = self::has_overview_video( $id );
		$nav['plugin-overview'] = array(
			'label' => __( 'Plugin Overview', 'jiggly-table-of-contents' ),
			'icon'  => self::kit_tab_icon( 'plugin-overview' ),
			'desc'  => $has_ov_video
				? __( 'Overview of functionality, including video', 'jiggly-table-of-contents' )
				: __( 'Overview of functionality', 'jiggly-table-of-contents' ),
		);
		if ( self::has_easy( $id ) ) {
			$nav['easy'] = array(
				'label' => __( 'Easy', 'jiggly-table-of-contents' ),
				'icon'  => self::kit_tab_icon( 'easy' ),
				'desc'  => __( 'Main choices', 'jiggly-table-of-contents' ),
			);
		}
		foreach ( $tabs as $k => $entry ) {
			if ( in_array( (string) $k, self::RESERVED_TABS, true ) ) {
				continue;
			}
			$nav[ $k ] = self::normalize_tab( $entry );
		}
		if ( self::offers_pro( $id ) ) {
			$nav['go-pro'] = array(
				'label' => __( 'Go Pro', 'jiggly-table-of-contents' ),
				'icon'  => self::kit_tab_icon( 'go-pro' ),
				'desc'  => '',
			);
		}
		if ( isset( self::$kit_tabs[ $id ]['license'] ) ) {
			$kt   = self::$kit_tabs[ $id ]['license'];
			$show = ( null === $kt['when'] ) ? true : (bool) call_user_func( $kt['when'] );
			if ( $show ) {
				$nav['license'] = array(
					'label' => $kt['label'],
					'icon'  => $kt['icon'],
					'desc'  => $kt['desc'],
				);
			}
		} elseif ( self::legacy_license( $id ) ) {
			$nav['license'] = self::normalize_tab( $tabs['license'] );
		}
		$nav['tools']   = array(
			'label' => __( 'Export and import', 'jiggly-table-of-contents' ),
			'icon'  => self::kit_tab_icon( 'tools' ),
			'desc'  => '',
		);
		$nav['support'] = array(
			'label' => __( 'Get Support', 'jiggly-table-of-contents' ),
			'icon'  => self::kit_tab_icon( 'support' ),
			'desc'  => '',
		);
		return $nav;
	}

	/** @internal A plugin's settings screen. */
	public static function page() {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$id   = substr( $page, strlen( self::MENU ) + 1 );
		if ( ! isset( self::$plugins[ $id ] ) ) {
			return;
		}
		if ( ! current_user_can( self::cap( $id ) ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'jiggly-table-of-contents' ), '', array( 'response' => 403 ) );
		}
		$p           = self::$plugins[ $id ];
		$tabs        = self::tabs( $id );
		$plugin_tabs = array();
		foreach ( $tabs as $k => $entry ) {
			if ( ! in_array( (string) $k, self::RESERVED_TABS, true ) ) {
				$plugin_tabs[ $k ] = $entry;
			}
		}
		$nav     = self::nav( $id );
		$dropped = self::dropped_tabs( $id );

		$tab     = self::current_tab( $id, $nav, $plugin_tabs );
		$name    = self::name( $id );
		/* translators: %s: plugin name. */
		$h1_text = ( 'setup' === $tab ) ? sprintf( __( 'Quick setup: %s', 'jiggly-table-of-contents' ), $name ) : $name;

		echo '<div class="wrap jiggly-admin jiggly-wrap">';
		echo '<div class="jiggly-advanced-header"><h1>' . esc_html( $h1_text ) . '</h1>';
		$summary = self::easy_summary( $id );
		if ( is_array( $summary ) ) {
			$c_state  = isset( $summary['state'] ) && in_array( $summary['state'], array( 'on', 'off', 'warn' ), true ) ? $summary['state'] : 'off';
			$c_labels = array(
				'on'   => __( 'On', 'jiggly-table-of-contents' ),
				'off'  => __( 'Off', 'jiggly-table-of-contents' ),
				'warn' => __( 'Needs attention', 'jiggly-table-of-contents' ),
			);
			$c_label  = ! empty( $summary['label'] ) ? (string) $summary['label'] : $c_labels[ $c_state ];
			echo '<span class="jiggly-status-chip jiggly-status-' . esc_attr( $c_state ) . '"><span class="jiggly-status-dot" aria-hidden="true"></span><span>' . esc_html( $c_label ) . '</span></span>';
		}
		if ( 'easy' === $tab ) {
			$ov_btn_text = self::has_overview_video( $id )
				? __( 'See overview with video', 'jiggly-table-of-contents' )
				: __( 'See overview', 'jiggly-table-of-contents' );
			echo '<a class="jiggly-overview-switch" href="' . esc_url( self::screen_url( $id, 'plugin-overview' ) ) . '">';
			echo esc_html( $ov_btn_text ) . '</a>';
		} elseif ( self::has_easy( $id ) ) {
			echo '<a class="jiggly-mode-switch" href="' . esc_url( self::easy_url( $id ) ) . '">';
			echo '<svg class="jiggly-mode-switch-icon" viewBox="0 0 24 24" width="16" height="16" aria-hidden="true" focusable="false"><path d="M20 11H7.8l3.6-3.6L10 6l-6 6 6 6 1.4-1.4L7.8 13H20v-2z" fill="currentColor"/></svg>';
			// On Quick setup the same link reads "Exit quick setup".
			echo ( 'setup' === $tab ? esc_html__( 'Exit quick setup', 'jiggly-table-of-contents' ) : esc_html__( 'Back to Easy mode', 'jiggly-table-of-contents' ) ) . '</a>';
		}
		echo '</div>';
		echo '<hr class="wp-header-end">';

		foreach ( $dropped as $did ) {
			/* translators: 1: tab id, 2: plugin name. */
			echo '<div class="notice notice-error"><p>' . esc_html( sprintf( __( 'Jiggly kit: the tab "%1$s" in %2$s uses an id the kit reserves, so it is hidden. Rename the tab.', 'jiggly-table-of-contents' ), $did, $name ) ) . '</p></div>';
		}

		$lint = self::lint_problems( $id );
		if ( $lint && defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			echo '<div class="notice notice-error"><p><strong>Jiggly kit schema lint</strong></p><ul>';
			foreach ( $lint as $problem ) {
				echo '<li>' . esc_html( $problem ) . '</li>';
			}
			echo '</ul></div>';
		}
		settings_errors();
		Notices::render_flash( $id );
		Notices::render_inline( $id, $tab, 'top' );
		if ( 'easy' === $tab && ! self::easy_has_video_card( $id ) ) {
			self::video_panel( $id, $p );
		}

		echo '<div class="jiggly-window">';
		// A plain div, not <aside>: the labeled <nav> inside is the landmark, and a second unlabeled complementary
		// landmark beside the aside card failed axe landmark-unique (moderate).
		/* translators: %s: plugin name. */
		echo '<div class="jiggly-rail"><nav class="nav-tab-wrapper" aria-label="' . esc_attr( sprintf( __( '%s sections', 'jiggly-table-of-contents' ), $name ) ) . '">';
		foreach ( $nav as $k => $item ) {
			// Quick setup is not a rail entry; while it is open, the Easy entry marks the place (kit 1.8.0).
			$active = ( $k === $tab ) || ( 'setup' === $tab && 'easy' === $k );
			$cls    = 'nav-tab jiggly-nav-item' . ( $active ? ' nav-tab-active is-active' : '' );
			$curr   = $active ? ' aria-current="page"' : '';
			$k_url  = isset( $plugin_tabs[ $k ] ) ? self::advanced_url( $id, $k ) : ( 'easy' === $k ? self::easy_url( $id ) : self::screen_url( $id, $k ) );
			echo '<a class="' . esc_attr( $cls ) . '" href="' . esc_url( $k_url ) . '"' . $curr . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $curr is static.
			echo self::render_tab_icon( $item['icon'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- sanitized via wp_kses.
			echo '<span class="jiggly-nav-text"><span class="jiggly-nav-name">' . esc_html( $item['label'] ) . '</span>';
			if ( '' !== $item['desc'] ) {
				echo '<span class="jiggly-nav-desc">' . esc_html( $item['desc'] ) . '</span>';
			}
			echo '</span></a>';
		}
		echo '</nav></div>';

		echo '<div class="jiggly-body">';
		/*
		 * Kit-owned tabs have no settings save bar, so their 'above-save' inline notices go at the end of the body.
		 * settings_tab() and easy_tab() render that position themselves.
		 */
		if ( 'plugin-overview' === $tab ) {
			self::plugin_overview_tab( $id );
			Notices::render_inline( $id, $tab, 'above-save' );
		} elseif ( 'setup' === $tab ) {
			self::setup_tab( $id );
			Notices::render_inline( $id, $tab, 'above-save' );
		} elseif ( 'go-pro' === $tab ) {
			self::go_pro_tab( $id );
			Notices::render_inline( $id, $tab, 'above-save' );
		} elseif ( 'license' === $tab ) {
			if ( isset( self::$kit_tabs[ $id ]['license'] ) ) {
				// Add-ons put their license reminder on these two hooks, the same ones an ordinary tab fires.
				$plugin = isset( self::$plugins[ $id ] ) ? self::$plugins[ $id ] : array();
				do_action( "jiggly/{$id}/tab/license/before", $plugin );
				call_user_func( self::$kit_tabs[ $id ]['license']['render'] );
				do_action( "jiggly/{$id}/tab/license", $plugin );
				Notices::render_inline( $id, $tab, 'above-save' );
			} else {
				self::settings_tab( $id, 'license' );
			}
		} elseif ( 'tools' === $tab ) {
			self::tools_tab( $id );
			Notices::render_inline( $id, $tab, 'above-save' );
		} elseif ( 'support' === $tab ) {
			self::support_tab( $id );
			Notices::render_inline( $id, $tab, 'above-save' );
		} elseif ( 'easy' === $tab ) {
			self::easy_tab( $id );
		} else {
			self::settings_tab( $id, $tab );
		}
		echo '</div></div>';

		/* translators: %s: plugin name. */
		echo '<p class="jiggly-footer">' . esc_html( sprintf( __( '%s by Jiggly Software.', 'jiggly-table-of-contents' ), $name ) ) . '</p>';
		echo '</div>';
	}

	/**
	 * Pick the tab and remember Easy or Advanced per user.
	 *
	 * @internal
	 */
	private static function current_tab( $id, array $nav, array $tabs ) {
		$user    = get_current_user_id();
		$modes   = (array) get_user_meta( $user, self::MODE_META, true );
		$raw_tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		// 1.13.2: a bare open never auto-routes to Quick setup. It lands on Easy
		// or the remembered mode; the Start quick setup notice offers the wizard.
		if ( 'setup' === $raw_tab && self::has_setup( $id ) ) {
			return 'setup';
		}
		$tab = $raw_tab;
		if ( ! isset( $nav[ $tab ] ) ) {
			$mode = isset( $modes[ $id ] ) ? $modes[ $id ] : 'easy';
			$tab  = ( 'easy' === $mode && isset( $nav['easy'] ) ) ? 'easy' : (string) key( $tabs );
			if ( '' === $tab ) {
				$tab = (string) key( $nav );
			}
		}
		$mode  = 'easy' === $tab ? 'easy' : ( isset( $tabs[ $tab ] ) ? 'advanced' : null );
		$nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';
		if ( $mode && ( '' === $nonce || false === wp_verify_nonce( $nonce, 'jiggly_mode_' . $id ) ) ) {
			$mode = null;
		}
		// 1.13.4: an Advanced tab opened by a deep link (an Easy action, a notice) shows the tab but keeps the
		// remembered mode. Only links that pick Advanced on purpose (the rail and Open Advanced settings) carry
		// jiggly_mode=advanced and record it.
		if ( 'advanced' === $mode && $tab === $raw_tab ) {
			$picked = isset( $_GET['jiggly_mode'] ) ? sanitize_key( wp_unslash( $_GET['jiggly_mode'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view preference.
			if ( 'advanced' !== $picked ) {
				$mode = null;
			}
		}
		if ( $mode && ( ! isset( $modes[ $id ] ) || $modes[ $id ] !== $mode ) ) {
			$modes[ $id ] = $mode;
			update_user_meta( $user, self::MODE_META, $modes );
		}
		return $tab;
	}

	/** @internal Open the settings form for a tab. */
	private static function form_open( $id, $tab, $form_id = '' ) {
		$id_attr = '' !== $form_id ? ' id="' . esc_attr( $form_id ) . '"' : '';
		echo '<form' . $id_attr . ' method="post" action="' . esc_url( admin_url( 'options.php' ) ) . '">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $id_attr escaped above.
		settings_fields( 'jiggly_' . $id );
		echo '<input type="hidden" name="' . esc_attr( self::$plugins[ $id ]['option'] ) . '[_tab]" value="' . esc_attr( $tab ) . '">';
		if ( self::has_pro_fields( $id ) ) {
			echo '<input type="hidden" name="' . esc_attr( self::pro_option( $id ) ) . '[_tab]" value="' . esc_attr( $tab ) . '">';
		}
	}

	/** @internal Advanced mode tab. */
	private static function settings_tab( $id, $tab ) {
		$schema   = self::schema( $id );
		$free     = self::values( $id, 'free' );
		$pro      = self::values( $id, 'pro' );
		$all      = array_merge( $free, $pro );
		$defaults = self::defaults( $id );
		$go_pro   = self::screen_url( $id, 'go-pro' );
		$plugin   = self::$plugins[ $id ];
		$first_advanced_tab = '';
		foreach ( array_keys( self::tabs( $id ) ) as $plugin_tab ) {
			if ( ! in_array( (string) $plugin_tab, self::RESERVED_TABS, true ) ) {
				$first_advanced_tab = (string) $plugin_tab;
				break;
			}
		}
		$updates_tab = '' !== $first_advanced_tab && $first_advanced_tab === $tab && self::auto_updates_available() && Auto_Updates::visible( $id );

		$groups     = array();
		$has_stored = false;
		foreach ( $schema as $key => $field ) {
			if ( ! is_array( $field ) || ( isset( $field['tab'] ) ? $field['tab'] : '' ) !== $tab ) {
				continue;
			}
			if ( isset( $field['mode'] ) && 'easy' === $field['mode'] ) {
				continue;
			}
			if ( 'teaser' === $field['type'] && self::pro_active( $id ) ) {
				continue; // Pro is entitled but did not replace this teaser: show nothing rather than an upsell.
			}
			$gid = isset( $field['group'] ) ? (string) $field['group'] : 'default';
			if ( ! isset( $groups[ $gid ] ) ) {
				$groups[ $gid ] = array(
					'title'    => '',
					'help'     => '',
					'collapse' => '',
					'info'     => '',
					'illus'    => '',
					'rows'     => array(),
				);
			}
			if ( Fields::is_full( $field ) && '' === $groups[ $gid ]['info'] && ! empty( $field['help'] ) ) {
				// CR-017: the card title's info button explains the full-width control; the card help line stays.
				$groups[ $gid ]['info']  = (string) $field['help'];
				$groups[ $gid ]['illus'] = isset( $field['illus'] ) ? (string) $field['illus'] : '';
			}
			if ( 'heading' === $field['type'] ) {
				$groups[ $gid ]['title']    = isset( $field['label'] ) ? (string) $field['label'] : '';
				$groups[ $gid ]['help']     = isset( $field['help'] ) ? (string) $field['help'] : '';
				$groups[ $gid ]['collapse'] = isset( $field['collapse'] ) ? (string) $field['collapse'] : '';
				continue;
			}
			if ( Fields::stores( $field ) ) {
				$has_stored = true;
			}
			$groups[ $gid ]['rows'][ $key ] = $field;
		}
		if ( $updates_tab ) {
			$has_stored = true;
		}

		do_action( "jiggly/{$id}/tab/{$tab}/before", $plugin );

		$has_aside = has_action( "jiggly/{$id}/tab/{$tab}/aside" );

		if ( $has_stored ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'options.php' ) ) . '" class="jiggly-admin-form">';
			settings_fields( 'jiggly_' . $id );
			echo '<input type="hidden" name="' . esc_attr( $plugin['option'] ) . '[_tab]" value="' . esc_attr( $tab ) . '">';
			if ( self::has_pro_fields( $id ) ) {
				echo '<input type="hidden" name="' . esc_attr( self::pro_option( $id ) ) . '[_tab]" value="' . esc_attr( $tab ) . '">';
			}
		}

		if ( ! empty( $groups ) || $has_aside || $updates_tab ) {
			echo '<div class="jiggly-form-main">';
			foreach ( $groups as $gid => $group ) {
				self::render_group( $id, $gid, $group, $free, $pro, $all, $defaults, $go_pro, $plugin );
			}
			if ( $updates_tab ) {
				Auto_Updates::render( $id, $plugin['option'] );
			}
			echo '</div>';
			if ( $has_aside ) {
				echo '<aside class="jiggly-panel jiggly-aside-card">';
				do_action( "jiggly/{$id}/tab/{$tab}/aside", $plugin );
				echo '</aside>';
			}
		}

		Notices::render_inline( $id, $tab, 'above-save' );

		if ( $has_stored ) {
			echo '<div class="jiggly-savebar">';
			echo '<span class="jiggly-unsaved">' . esc_html__( 'Unsaved changes', 'jiggly-table-of-contents' ) . '</span>';
			submit_button( __( 'Save changes', 'jiggly-table-of-contents' ), 'primary', 'submit', false );
			echo '</div>';
			echo '</form>';
		}

		do_action( "jiggly/{$id}/tab/{$tab}", $plugin );
	}

	/**
	 * Render one group card (CR-014).
	 *
	 * @internal
	 */
	private static function render_group( $id, $gid, array $group, array $free, array $pro, array $all, array $defaults, $go_pro, array $plugin ) {
		$collapse = '' !== $group['collapse'];
		$on       = $collapse ? ! empty( $all[ $group['collapse'] ] ) : false;
		Ui::panel(
			array(
				'id'       => $gid,
				'title'    => $group['title'],
				'help'     => $group['help'],
				'info'     => $group['info'],
				'illus'    => $group['illus'],
				'plugin'   => $plugin,
				'collapse' => $collapse,
				'on'       => $on,
				'body'     => static function () use ( $id, $group, $free, $pro, $all, $defaults, $go_pro, $plugin ) {
					foreach ( $group['rows'] as $key => $field ) {
						$tier = Fields::tier( $field );
						$opt  = self::option_for( $id, Fields::stores( $field ) ? $tier : 'free' );
						$val  = 'pro' === $tier ? ( isset( $pro[ $key ] ) ? $pro[ $key ] : null ) : ( isset( $free[ $key ] ) ? $free[ $key ] : null );
						$def  = isset( $defaults[ $key ] ) ? $defaults[ $key ] : null;
						if ( ! empty( $field['requires'] ) && is_array( $field['requires'] ) ) {
							// Cross-tier requires (free + Pro merged) is the contract (CR-009).
							foreach ( $field['requires'] as $dep => $want ) {
								if ( ! isset( $all[ $dep ] ) || $all[ $dep ] != $want ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseNotEqual -- 1 vs '1'.
									$field['_requires_unmet'] = true;
								}
							}
						}
						Fields::render_row( $key, $field, $val, $opt . '[' . $key . ']', $go_pro, $plugin, $def );
					}
				},
			)
		);
	}

	/** @var array<string, array> Per-request cache of Easy summary data. */
	private static $summary_cache = array();

	/** @var array<string, array> Per-request cache for resolved declarative Easy cards. */
	private static $easy_cards_cache = array();

	/**
	 * Evaluate and cache the declarative Easy summary callable for a plugin.
	 *
	 * @internal
	 * @param string $id Plugin id.
	 * @return array|null
	 */
	private static function easy_summary( $id ) {
		if ( array_key_exists( $id, self::$summary_cache ) ) {
			return self::$summary_cache[ $id ];
		}
		if ( ! self::is_declarative_easy( $id ) ) {
			self::$summary_cache[ $id ] = null;
			return null;
		}
		$p    = self::$plugins[ $id ];
		$easy = $p['easy'];
		if ( empty( $easy['summary'] ) || ! is_callable( $easy['summary'] ) ) {
			self::$summary_cache[ $id ] = null;
			return null;
		}
		$values = self::values( $id, 'free' );
		$ctx    = array(
			'option'     => $p['option'],
			'pro_option' => self::pro_option( $id ),
			'pro_values' => self::values( $id, 'pro' ),
			'plugin'     => $p,
			'pro_active' => self::pro_active( $id ),
		);
		$data = call_user_func( $easy['summary'], $values, $ctx );
		self::$summary_cache[ $id ] = is_array( $data ) ? $data : null;
		return self::$summary_cache[ $id ];
	}

	/**
	 * Easy mode. Supports both the declarative array shape (kit 1.3) and the legacy callable.
	 *
	 * Action-card handlers (both admin_post_* and wp_ajax_* endpoints) are plugin-owned and
	 * must call `Kit::verify_easy_action( $id, $card )` to verify the screen capability and the
	 * `jiggly_easy_{plugin}_{card}` nonce (reads `$_REQUEST['_wpnonce']`).
	 *
	 * @internal
	 */
	private static function easy_tab( $id ) {
		$p       = self::$plugins[ $id ];
		$values  = self::values( $id, 'free' );
		$context = array(
			'option'     => $p['option'],
			'pro_option' => self::pro_option( $id ),
			'pro_values' => self::values( $id, 'pro' ),
			'plugin'     => $p,
			'pro_active' => self::pro_active( $id ),
		);

		if ( ! self::is_declarative_easy( $id ) ) {
			self::form_open( $id, 'easy' );
			echo '<div class="jiggly-easy">';
			call_user_func( $p['easy'], $values, $context );
			$cards = apply_filters( "jiggly/{$id}/easy/cards", array() );
			foreach ( (array) $cards as $card ) {
				if ( empty( $card['render'] ) || ! is_callable( $card['render'] ) ) {
					continue;
				}
				echo '<div class="jiggly-card" data-card="' . esc_attr( isset( $card['id'] ) ? $card['id'] : '' ) . '">';
				if ( ! empty( $card['title'] ) ) {
					echo '<h2>' . esc_html( $card['title'] ) . '</h2>';
				}
				call_user_func( $card['render'], $values, $context );
				echo '</div>';
			}
			echo '</div>';
			submit_button();
			echo '</form>';
			return;
		}

		$easy    = $p['easy'];
		$form_id = 'jiggly-easy-form';
		// Keep the settings form closed before any cards so action cards can render their own POST forms without nesting.
		self::form_open( $id, 'easy', $form_id );
		echo '</form>';

		echo '<div class="jiggly-easy jiggly-easy-declarative">';
		// `intro` may be a callable returning the array, like `cards`, so a plugin that registers before `init`
		// does not have to translate its strings early (WordPress 6.7 _load_textdomain_just_in_time notice).
		if ( ! empty( $easy['intro'] ) && ! is_array( $easy['intro'] ) && is_callable( $easy['intro'] ) ) {
			$easy['intro'] = call_user_func( $easy['intro'] );
		}
		if ( ! empty( $easy['intro'] ) && is_array( $easy['intro'] ) ) {
			echo '<div class="jiggly-easy-intro">';
			if ( ! empty( $easy['intro']['title'] ) ) {
				echo '<h2>' . esc_html( $easy['intro']['title'] ) . '</h2>';
			}
			if ( ! empty( $easy['intro']['text'] ) ) {
				echo '<p>' . esc_html( $easy['intro']['text'] ) . '</p>';
			}
			echo '</div>';
		}

		$cards   = self::easy_cards( $id );
		$in_grid = false;
		foreach ( $cards as $card ) {
			$is_half = isset( $card['width'] ) && 'half' === $card['width'];
			if ( $is_half && ! $in_grid ) {
				echo '<div class="jiggly-easy-grid">';
				$in_grid = true;
			} elseif ( ! $is_half && $in_grid ) {
				echo '</div>';
				$in_grid = false;
			}
			self::render_easy_card( $id, $card, $values, $context, $form_id );
		}
		if ( $in_grid ) {
			echo '</div>';
		}
		echo '</div>';
		Notices::render_inline( $id, 'easy', 'above-save' );
		echo '<div class="jiggly-savebar">';
		echo '<span class="jiggly-unsaved">' . esc_html__( 'Unsaved changes', 'jiggly-table-of-contents' ) . '</span>';
		submit_button( __( 'Save changes', 'jiggly-table-of-contents' ), 'primary', 'submit', false, array( 'form' => $form_id ) );
		echo '</div>';
	}

	/** @internal Clear cached declarative Easy card lists (all plugins, or one plugin). */
	public static function flush_easy_cache( $id = null ) {
		if ( null === $id ) {
			self::$easy_cards_cache = array();
		} else {
			unset( self::$easy_cards_cache[ $id ] );
		}
	}

	/** Build and cache the filtered declarative Easy card list once per request. */
	private static function easy_cards_filtered( $id ) {
		if ( isset( self::$easy_cards_cache[ $id ]['filtered'] ) ) {
			return self::$easy_cards_cache[ $id ]['filtered'];
		}
		if ( ! self::is_declarative_easy( $id ) ) {
			return array();
		}
		$plugin     = self::$plugins[ $id ];
		$easy       = $plugin['easy'];
		$values     = self::values( $id );
		$pro_active = self::pro_active( $id );
		$pro_values = $pro_active ? self::values( $id, 'pro' ) : array();
		$context    = array(
			'plugin'     => $plugin,
			'option'     => $plugin['option'],
			'pro_option' => isset( $plugin['pro']['option'] ) ? $plugin['pro']['option'] : '',
			'pro_active' => $pro_active,
			'pro_values' => $pro_values,
		);
		$cards   = array();
		$summary = self::easy_summary( $id );
		if ( is_array( $summary ) ) {
			if ( empty( $summary['id'] ) ) {
				$summary['id'] = 'status';
			}
			$summary['type'] = 'status';
			$cards[]         = $summary;
		}
		if ( ! empty( $easy['cards'] ) && is_callable( $easy['cards'] ) ) {
			$declared = (array) call_user_func( $easy['cards'], $values, $context );
			foreach ( $declared as $c ) {
				if ( is_array( $c ) ) {
					$cards[] = $c;
				}
			}
		}
		$cards = (array) apply_filters( "jiggly/{$id}/easy/cards", $cards );
		if ( ! isset( self::$easy_cards_cache[ $id ] ) ) {
			self::$easy_cards_cache[ $id ] = array();
		}
		self::$easy_cards_cache[ $id ]['filtered'] = $cards;
		return $cards;
	}

	/** Build and cache the final visible declarative Easy card list once per request. */
	private static function easy_cards( $id ) {
		if ( isset( self::$easy_cards_cache[ $id ]['visible'] ) ) {
			return self::$easy_cards_cache[ $id ]['visible'];
		}
		if ( ! self::is_declarative_easy( $id ) ) {
			return array();
		}
		$plugin     = self::$plugins[ $id ];
		$values     = self::values( $id );
		$pro_active = self::pro_active( $id );
		$pro_values = $pro_active ? self::values( $id, 'pro' ) : array();
		$context    = array(
			'plugin'     => $plugin,
			'option'     => $plugin['option'],
			'pro_option' => isset( $plugin['pro']['option'] ) ? $plugin['pro']['option'] : '',
			'pro_active' => $pro_active,
			'pro_values' => $pro_values,
		);
		$cards   = self::easy_cards_filtered( $id );
		$visible = array();
		foreach ( $cards as $card ) {
			if ( ! is_array( $card ) ) {
				continue;
			}
			if ( ! self::easy_card_visible( $card, $values, $context ) ) {
				continue;
			}
			$type = isset( $card['type'] ) ? (string) $card['type'] : '';
			if ( '' === $type && ! empty( $card['render'] ) && is_callable( $card['render'] ) ) {
				$type         = 'custom';
				$card['type'] = 'custom';
			}
			if ( 'teaser' === $type && ( empty( $plugin['pro'] ) || ! empty( $context['pro_active'] ) ) ) {
				continue;
			}
			$visible[] = $card;
		}
		self::$easy_cards_cache[ $id ]['visible'] = $visible;
		return $visible;
	}

	/** Check whether declarative Easy cards for a plugin include a visible video card. */
	private static function easy_has_video_card( $id ) {
		foreach ( self::easy_cards( $id ) as $card ) {
			if ( isset( $card['type'] ) && 'video' === $card['type'] ) {
				return true;
			}
		}
		return false;
	}

	/** Check whether a declarative Easy card should be shown. */
	private static function easy_card_visible( array $card, array $values, array $context ) {
		if ( empty( $card['show_if'] ) ) {
			return true;
		}
		if ( is_callable( $card['show_if'] ) ) {
			return (bool) call_user_func( $card['show_if'], $values, $context );
		}
		if ( is_array( $card['show_if'] ) ) {
			$all = array_merge( $values, isset( $context['pro_values'] ) && is_array( $context['pro_values'] ) ? $context['pro_values'] : array() );
			foreach ( $card['show_if'] as $dep => $want ) {
				if ( ! isset( $all[ $dep ] ) || $all[ $dep ] != $want ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseNotEqual -- 1 vs '1'.
					return false;
				}
			}
		}
		return true;
	}

	/** Render one declarative Easy card. */
	private static function render_easy_card( $id, array $card, array $values, array $context, $form_id ) {
		$card_id    = isset( $card['id'] ) ? sanitize_key( (string) $card['id'] ) : 'card';
		$type       = isset( $card['type'] ) ? sanitize_key( (string) $card['type'] ) : 'custom';
		$title_id   = 'jiggly-card-' . $card_id . '-title';
		$is_pro_off = ! empty( $card['pro'] ) && empty( $context['pro_active'] );
		$classes    = 'jiggly-card jiggly-card-' . $type . ( $is_pro_off ? ' is-pro-locked' : '' );
		$schema     = self::schema( $id );
		$all_vals   = array_merge( $values, isset( $context['pro_values'] ) && is_array( $context['pro_values'] ) ? $context['pro_values'] : array() );

		echo '<section class="' . esc_attr( $classes ) . '" data-card="' . esc_attr( $card_id ) . '" aria-labelledby="' . esc_attr( $title_id ) . '">';
		echo '<header class="jiggly-card-head">';
		echo '<div class="jiggly-card-title-row">';
		if ( ! empty( $card['number'] ) ) {
			echo '<span class="jiggly-card-num" aria-hidden="true">' . esc_html( (string) $card['number'] ) . '</span>';
		}
		$title_text = isset( $card['title'] ) ? (string) $card['title'] : '';
		echo '<h2 class="jiggly-card-title" id="' . esc_attr( $title_id ) . '">' . esc_html( $title_text ) . '</h2>';
		if ( ! empty( $card['info'] ) ) {
			echo Fields::info_button( 'card-' . $card_id, $title_text, (string) $card['info'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside info_button().
		}
		if ( $is_pro_off ) {
			echo '<span class="jiggly-pro-chip">' . esc_html__( 'Pro', 'jiggly-table-of-contents' ) . '</span>';
		}
		echo '</div>';
		if ( ! empty( $card['help'] ) ) {
			echo '<p class="jiggly-card-help">' . esc_html( (string) $card['help'] ) . '</p>';
		}
		echo '</header>';

		echo '<div class="jiggly-card-body"' . ( $is_pro_off ? ' aria-disabled="true"' : '' ) . '>';
		self::render_easy_card_body( $id, $card, $values, $context, $form_id );
		echo '</div></section>';
	}

	/**
	 * Render the Quick setup wizard tab.
	 *
	 * @internal
	 * @param string $id Plugin id.
	 */
	private static function setup_tab( $id ) {
		$steps = self::setup_cards( $id );
		if ( empty( $steps ) ) {
			return;
		}
		$p       = self::$plugins[ $id ];
		$values  = self::values( $id, 'free' );
		$context = array(
			'option'     => $p['option'],
			'pro_option' => self::pro_option( $id ),
			'pro_values' => self::values( $id, 'pro' ),
			'plugin'     => $p,
			'pro_active' => self::pro_active( $id ),
		);
		$form_id  = 'jiggly-setup-form';
		$skip_url = wp_nonce_url(
			add_query_arg(
				array(
					'action' => 'jiggly_setup_skip',
					'plugin' => $id,
				),
				admin_url( 'admin-post.php' )
			),
			'jiggly_setup_skip_' . $id
		);
		$total    = count( $steps );

		echo '<div class="jiggly-setup" data-plugin="' . esc_attr( $id ) . '">';
		self::form_open( $id, 'easy', $form_id );
		echo '<input type="hidden" name="' . esc_attr( $p['option'] . '[_jiggly_setup]' ) . '" value="1">';

		foreach ( $steps as $idx => $card ) {
			$step_num   = $idx + 1;
			$card_id    = isset( $card['id'] ) ? sanitize_key( (string) $card['id'] ) : 'step-' . $step_num;
			$title_id   = 'jiggly-setup-step-' . $step_num . '-title';
			$title_text = isset( $card['title'] ) ? (string) $card['title'] : '';
			/* translators: 1: current step number, 2: total steps, 3: card title. */
			$heading    = sprintf( __( 'Step %1$d of %2$d: %3$s', 'jiggly-table-of-contents' ), $step_num, $total, $title_text );

			echo '<section class="jiggly-setup-step" data-step="' . esc_attr( (string) $step_num ) . '" data-card="' . esc_attr( $card_id ) . '" aria-labelledby="' . esc_attr( $title_id ) . '">';
			echo '<h2 class="jiggly-setup-step-title" id="' . esc_attr( $title_id ) . '" tabindex="-1">' . esc_html( $heading ) . '</h2>';
			if ( ! empty( $card['help'] ) ) {
				echo '<p class="jiggly-card-help">' . esc_html( (string) $card['help'] ) . '</p>';
			}
			echo '<div class="jiggly-card-body">';
			self::render_easy_card_body( $id, $card, $values, $context, $form_id );
			echo '</div>';
			echo '<div class="jiggly-setup-actions">';
			echo '<div class="jiggly-setup-nav-btns">';
			if ( $idx > 0 ) {
				echo '<button type="button" class="button jiggly-setup-prev" hidden>' . esc_html__( 'Back', 'jiggly-table-of-contents' ) . '</button>';
			}
			if ( $idx < $total - 1 ) {
				echo '<button type="button" class="button button-primary jiggly-setup-next" hidden>' . esc_html__( 'Next', 'jiggly-table-of-contents' ) . '</button>';
			} else {
				echo '<button type="submit" class="button button-primary jiggly-setup-finish">' . esc_html__( 'Finish setup', 'jiggly-table-of-contents' ) . '</button>';
			}
			echo '</div>';
			echo '<a class="jiggly-setup-skip" href="' . esc_url( $skip_url ) . '">' . esc_html__( 'Skip setup', 'jiggly-table-of-contents' ) . '</a>';
			echo '</div>';
			echo '</section>';
		}

		echo '</form></div>';
	}

	/** Render the body of one declarative Easy card (shared with Quick setup). */
	private static function render_easy_card_body( $id, array $card, array $values, array $context, $form_id ) {
		$card_id    = isset( $card['id'] ) ? sanitize_key( (string) $card['id'] ) : 'card';
		$type       = isset( $card['type'] ) ? sanitize_key( (string) $card['type'] ) : 'custom';
		$title_text = isset( $card['title'] ) ? (string) $card['title'] : '';
		$is_pro_off = ! empty( $card['pro'] ) && empty( $context['pro_active'] );
		$schema     = self::schema( $id );
		$all_vals   = array_merge( $values, isset( $context['pro_values'] ) && is_array( $context['pro_values'] ) ? $context['pro_values'] : array() );
		switch ( $type ) {
			case 'status':
				$state   = isset( $card['state'] ) && in_array( $card['state'], array( 'on', 'off', 'warn' ), true ) ? $card['state'] : 'off';
				$labels  = array(
					'on'   => __( 'On', 'jiggly-table-of-contents' ),
					'off'  => __( 'Off', 'jiggly-table-of-contents' ),
					'warn' => __( 'Needs attention', 'jiggly-table-of-contents' ),
				);
				$s_label = ! empty( $card['label'] ) ? (string) $card['label'] : $labels[ $state ];
				echo '<div class="jiggly-status-row">';
				echo '<span class="jiggly-status-badge jiggly-status-' . esc_attr( $state ) . '"><span class="jiggly-status-dot" aria-hidden="true"></span><span>' . esc_html( $s_label ) . '</span></span>';
				if ( ! empty( $card['toggle'] ) && is_string( $card['toggle'] ) ) {
					$t_key  = $card['toggle'];
					$t_opt  = self::option_for( $id, isset( $schema[ $t_key ] ) ? Fields::tier( $schema[ $t_key ] ) : 'free' );
					$t_val  = ! empty( $all_vals[ $t_key ] );
					$t_dom  = 'jiggly-easy-' . sanitize_key( $card_id ) . '-' . sanitize_key( $t_key );
					// `toggle_label` names the switch separately from the card title and appears as a visible label.

					$t_label = ! empty( $card['toggle_label'] ) ? (string) $card['toggle_label'] : '';
					if ( '' !== $t_label ) {
						echo '<label class="jiggly-toggle-label" for="' . esc_attr( $t_dom ) . '">' . esc_html( $t_label ) . '</label>';
						echo '<label class="jiggly-switch">';
					} else {
						echo '<label class="jiggly-switch"><span class="screen-reader-text">' . esc_html( $title_text ) . '</span>';
					}
					if ( ! $is_pro_off ) {
						echo '<input type="hidden" name="' . esc_attr( $t_opt . '[' . $t_key . ']' ) . '" value="0" form="' . esc_attr( $form_id ) . '">';
					}
					echo '<input type="checkbox" role="switch" class="jiggly-switch-input" id="' . esc_attr( $t_dom ) . '" name="' . esc_attr( $t_opt . '[' . $t_key . ']' ) . '" value="1" form="' . esc_attr( $form_id ) . '"' . checked( $t_val, true, false ) . ( $is_pro_off ? ' disabled' : '' ) . '>';
					echo '<span class="jiggly-switch-track" aria-hidden="true"><span class="jiggly-switch-thumb"></span></span></label>';
				}
				echo '</div>';
				if ( ! empty( $card['sentence'] ) ) {
					echo '<p class="jiggly-status-sentence">' . esc_html( (string) $card['sentence'] ) . '</p>';
				}
				if ( ! empty( $card['problems'] ) && is_array( $card['problems'] ) ) {
					echo '<ul class="jiggly-status-problems">';
					foreach ( $card['problems'] as $prob ) {
						echo '<li>' . esc_html( (string) $prob ) . '</li>';
					}
					echo '</ul>';
				}
				if ( ! empty( $card['actions'] ) && is_array( $card['actions'] ) ) {
					echo '<div class="jiggly-card-actions">';
					foreach ( $card['actions'] as $btn ) {
						if ( is_array( $btn ) ) {
							self::render_easy_button( $id, $card_id, $btn, $is_pro_off );
						}
					}
					echo '</div>';
				}
				break;

			case 'toggle':
				$rows = isset( $card['rows'] ) && is_array( $card['rows'] ) ? $card['rows'] : array();
				echo '<div class="jiggly-toggle-list">';
				foreach ( $rows as $row ) {
					if ( ! is_array( $row ) || empty( $row['id'] ) ) {
						continue;
					}
					$r_key   = (string) $row['id'];
					$r_tier  = isset( $schema[ $r_key ] ) ? Fields::tier( $schema[ $r_key ] ) : 'free';
					$r_opt   = self::option_for( $id, $r_tier );
					$r_name  = $r_opt . '[' . $r_key . ']';
					$r_val   = array_key_exists( $r_key, $all_vals ) ? ! empty( $all_vals[ $r_key ] ) : ! empty( $row['default'] );
					$r_dom   = 'jiggly-easy-' . sanitize_key( $card_id ) . '-' . sanitize_key( $r_key );
					$r_label = isset( $row['label'] ) ? (string) $row['label'] : $r_key;
					echo '<div class="jiggly-toggle-row">';
					echo '<div class="jiggly-toggle-text">';
					echo '<label class="jiggly-toggle-label" for="' . esc_attr( $r_dom ) . '">' . esc_html( $r_label ) . '</label>';
					if ( ! empty( $row['help'] ) ) {
						echo '<p class="jiggly-toggle-help">' . esc_html( (string) $row['help'] ) . '</p>';
					}
					echo '</div>';
					echo '<label class="jiggly-switch">';
					if ( ! $is_pro_off ) {
						echo '<input type="hidden" name="' . esc_attr( $r_name ) . '" value="0" form="' . esc_attr( $form_id ) . '">';
					}
					echo '<input type="checkbox" role="switch" class="jiggly-switch-input" id="' . esc_attr( $r_dom ) . '" name="' . esc_attr( $r_name ) . '" value="1" form="' . esc_attr( $form_id ) . '"' . checked( $r_val, true, false ) . ( $is_pro_off ? ' disabled' : '' ) . '>';
					echo '<span class="jiggly-switch-track" aria-hidden="true"><span class="jiggly-switch-thumb"></span></span></label>';
					echo '</div>';
				}
				echo '</div>';
				break;

			case 'choice':
				$c_key   = isset( $card['setting'] ) ? (string) $card['setting'] : '';
				$c_tier  = ( '' !== $c_key && isset( $schema[ $c_key ] ) ) ? Fields::tier( $schema[ $c_key ] ) : 'free';
				$c_opt   = self::option_for( $id, $c_tier );
				$c_name  = $c_opt . '[' . $c_key . ']';
				$c_val   = ( '' !== $c_key && array_key_exists( $c_key, $all_vals ) ) ? (string) $all_vals[ $c_key ] : ( isset( $card['default'] ) ? (string) $card['default'] : '' );
				$cols    = isset( $card['columns'] ) ? max( 2, min( 5, (int) $card['columns'] ) ) : 3;
				$options = isset( $card['options'] ) && is_array( $card['options'] ) ? $card['options'] : array();
				$is_corners = isset( $card['layout'] ) && 'corners' === $card['layout'];
				echo '<fieldset class="jiggly-choice-fieldset' . ( $is_corners ? ' jiggly-corners' : '' ) . '" style="--jiggly-choice-cols:' . esc_attr( (string) $cols ) . '">';
				echo '<legend class="screen-reader-text">' . esc_html( $title_text ) . '</legend>';
				if ( $is_corners ) {
					echo '<span class="jiggly-corners-browser" aria-hidden="true"><span class="jiggly-corners-titlebar"><i></i><i></i><i></i></span><span class="jiggly-corners-lines"><i></i><i></i><i></i></span></span>';
				}
				echo '<div class="jiggly-choice-grid' . ( $is_corners ? ' jiggly-corners-grid' : '' ) . '">';
				foreach ( $options as $opt_item ) {
					if ( ! is_array( $opt_item ) ) {
						continue;
					}
					$ov    = isset( $opt_item['value'] ) ? (string) $opt_item['value'] : '';
					$ol    = isset( $opt_item['label'] ) ? (string) $opt_item['label'] : $ov;
					$is_ch = ( $c_val === $ov );
					$o_dom = 'jiggly-choice-' . $card_id . '-' . sanitize_key( $ov );
					echo '<label class="jiggly-choice-tile' . ( $is_ch ? ' is-selected' : '' ) . '" for="' . esc_attr( $o_dom ) . '">';
					echo '<input type="radio" class="jiggly-choice-input" id="' . esc_attr( $o_dom ) . '" name="' . esc_attr( $c_name ) . '" value="' . esc_attr( $ov ) . '" form="' . esc_attr( $form_id ) . '"' . checked( $is_ch, true, false ) . ( $is_pro_off ? ' disabled' : '' ) . '>';
					if ( ! empty( $opt_item['thumb'] ) ) {
						$thumb = (string) $opt_item['thumb'];
						echo '<span class="jiggly-choice-thumb" aria-hidden="true">';
						if ( 'swatch' === $thumb && ! empty( $opt_item['swatch'] ) && is_array( $opt_item['swatch'] ) ) {
							echo '<span class="jiggly-swatch-group">';
							foreach ( $opt_item['swatch'] as $hex ) {
								echo '<span class="jiggly-swatch-dot" style="background:' . esc_attr( (string) $hex ) . '"></span>';
							}
							echo '</span>';
						} elseif ( 'icon' === $thumb && ! empty( $opt_item['icon'] ) ) {
							echo self::render_tab_icon( (string) $opt_item['icon'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside render_tab_icon().
						} else {
							echo '<span data-jiggly-preview="' . esc_attr( $thumb ) . '"></span>';
						}
						echo '</span>';
					}
					echo '<span class="jiggly-choice-label">' . esc_html( $ol ) . '</span>';
					echo '<span class="jiggly-choice-check" aria-hidden="true"><svg viewBox="0 0 24 24" width="16" height="16" focusable="false"><path d="M9 16.2L4.8 12l-1.4 1.4L9 19 21 7l-1.4-1.4z" fill="currentColor"/></svg></span>';
					echo '</label>';
				}
				echo '</div></fieldset>';
				break;

			case 'action':
				if ( ! empty( $card['button'] ) && is_array( $card['button'] ) ) {
					$endpoint = isset( $card['endpoint'] ) && is_string( $card['endpoint'] ) ? $card['endpoint'] : '';
					$handler  = isset( $card['handler'] ) && is_string( $card['handler'] ) ? $card['handler'] : '';
					self::render_easy_button(
						$id,
						$card_id,
						$card['button'],
						$is_pro_off,
						isset( $card['confirm'] ) ? $card['confirm'] : null,
						$endpoint,
						$handler
					);
				}
				if ( ! empty( $card['progress'] ) ) {
					echo '<div class="jiggly-progress" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" hidden><div class="jiggly-progress-bar"></div></div>';
					echo '<p class="jiggly-progress-text" hidden></p>';
				}
				if ( ! empty( $card['result'] ) ) {
					echo '<div class="jiggly-action-result"></div>';
				}
				break;

			case 'form':
				$fields   = array_slice( (array) ( $card['fields'] ?? array() ), 0, 2 );
				$has_file = false;
				foreach ( $fields as $field ) {
					if ( is_array( $field ) && 'file' === ( $field['type'] ?? 'text' ) ) {
						$has_file = true;
					}
				}
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="jiggly-easy-form-card"' . ( $has_file ? ' enctype="multipart/form-data"' : '' ) . '>';
				echo '<input type="hidden" name="action" value="jiggly_kit_easy_form">';
				echo '<input type="hidden" name="jiggly_plugin" value="' . esc_attr( $id ) . '">';
				echo '<input type="hidden" name="jiggly_card" value="' . esc_attr( $card_id ) . '">';
				wp_nonce_field( 'jiggly_easy_' . $id . '_' . $card_id );
				echo '<div class="jiggly-form-fields">';
				foreach ( $fields as $field ) {
					if ( ! is_array( $field ) ) {
						continue;
					}
					$name = sanitize_key( (string) ( $field['name'] ?? '' ) );
					$type = 'file' === ( $field['type'] ?? 'text' ) ? 'file' : 'text';
					if ( '' === $name ) {
						continue;
					}
					$input_id = 'jiggly-form-' . $card_id . '-' . $name;
					$help_id  = $input_id . '-help';
					echo '<div class="jiggly-form-field">';
					echo '<label for="' . esc_attr( $input_id ) . '">' . esc_html( (string) ( $field['label'] ?? $name ) ) . '</label>';
					if ( 'file' === $type ) {
						echo '<input type="file" id="' . esc_attr( $input_id ) . '" name="jiggly_form[' . esc_attr( $name ) . ']"' . ( ! empty( $field['accept'] ) ? ' accept="' . esc_attr( (string) $field['accept'] ) . '"' : '' ) . ( ! empty( $field['required'] ) ? ' required' : '' ) . ( ! empty( $field['help'] ) ? ' aria-describedby="' . esc_attr( $help_id ) . '"' : '' ) . ( $is_pro_off ? ' disabled' : '' ) . '>';
					} else {
						echo '<input type="text" class="regular-text" id="' . esc_attr( $input_id ) . '" name="jiggly_form[' . esc_attr( $name ) . ']" value="' . esc_attr( (string) ( $field['value'] ?? '' ) ) . '"' . ( ! empty( $field['placeholder'] ) ? ' placeholder="' . esc_attr( (string) $field['placeholder'] ) . '"' : '' ) . ( ! empty( $field['required'] ) ? ' required' : '' ) . ( ! empty( $field['help'] ) ? ' aria-describedby="' . esc_attr( $help_id ) . '"' : '' ) . ( $is_pro_off ? ' disabled' : '' ) . '>';
					}
					if ( ! empty( $field['help'] ) ) {
						echo '<p class="description" id="' . esc_attr( $help_id ) . '">' . esc_html( (string) $field['help'] ) . '</p>';
					}
					echo '</div>';
				}
				echo '</div>';
				$button = isset( $card['button'] ) && is_array( $card['button'] ) ? $card['button'] : array();
				$kind   = isset( $button['kind'] ) ? (string) $button['kind'] : 'primary';
				$class  = 'primary' === $kind ? 'button button-primary' : 'button';
				echo '<p class="jiggly-form-submit"><button type="submit" class="' . esc_attr( $class ) . '"' . ( $is_pro_off ? ' disabled' : '' ) . '>' . esc_html( (string) ( $button['label'] ?? __( 'Submit', 'jiggly-table-of-contents' ) ) ) . '</button></p>';
				echo '</form>';
				break;

			case 'stat':
				$items = isset( $card['items'] ) && is_array( $card['items'] ) ? $card['items'] : array();
				if ( empty( $items ) && ! empty( $card['source'] ) && is_callable( $card['source'] ) ) {
					$items = (array) call_user_func( $card['source'], $values, $context );
				}
				$items = array_slice( $items, 0, 4 );
				if ( empty( $items ) ) {
					$empty_text = ! empty( $card['empty'] ) ? (string) $card['empty'] : __( 'n/a', 'jiggly-table-of-contents' );
					echo '<p class="jiggly-stat-empty">' . esc_html( $empty_text ) . '</p>';
				} else {
					echo '<div class="jiggly-stat-grid">';
					foreach ( $items as $item ) {
						if ( ! is_array( $item ) ) {
							continue;
						}
						$val = isset( $item['value'] ) ? $item['value'] : '';
						if ( '' === $val || null === $val ) {
							$val_str = __( 'n/a', 'jiggly-table-of-contents' );
						} elseif ( is_numeric( $val ) ) {
							$val_str = number_format_i18n( (float) $val );
						} else {
							$val_str = (string) $val;
						}
						echo '<div class="jiggly-stat-item">';
						echo '<span class="jiggly-stat-value">' . esc_html( $val_str );
						if ( ! empty( $item['unit'] ) ) {
							echo ' <span class="jiggly-stat-unit">' . esc_html( (string) $item['unit'] ) . '</span>';
						}
						echo '</span>';
						if ( ! empty( $item['label'] ) ) {
							echo '<span class="jiggly-stat-label">' . esc_html( (string) $item['label'] ) . '</span>';
						}
						if ( ! empty( $item['delta'] ) ) {
							echo '<span class="jiggly-stat-delta">' . esc_html( (string) $item['delta'] ) . '</span>';
						}
						if ( ! empty( $item['link'] ) ) {
							$link_label = ! empty( $item['link_label'] ) ? (string) $item['link_label'] : __( 'Details', 'jiggly-table-of-contents' );
							echo '<a class="jiggly-stat-link" href="' . esc_url( (string) $item['link'] ) . '">' . esc_html( $link_label ) . '</a>';
						}
						echo '</div>';
					}
					echo '</div>';
				}
				break;

			case 'preview':
				$renderer = isset( $card['renderer'] ) ? $card['renderer'] : '';
				$r_key    = is_string( $renderer ) ? $renderer : $card_id;
				$watch    = isset( $card['watch'] ) && is_array( $card['watch'] ) ? wp_json_encode( array_values( $card['watch'] ) ) : '[]';
				$p_html   = is_callable( $renderer ) ? (string) call_user_func( $renderer, $values, $context ) : '';
				$sr_live  = ! isset( $card['sr_live'] ) || ! empty( $card['sr_live'] );
				$p_label  = ! empty( $card['label'] ) ? (string) $card['label'] : $title_text;
				echo '<div class="jiggly-preview" aria-hidden="true" data-jiggly-preview="' . esc_attr( $r_key ) . '" data-watch="' . esc_attr( (string) $watch ) . '" data-sr-live="' . ( $sr_live ? '1' : '0' ) . '" data-jiggly-label="' . esc_attr( $p_label ) . '">';
				echo wp_kses_post( $p_html );
				echo '</div>';
				break;

			case 'teaser':
				if ( ! empty( $card['plan'] ) ) {
					echo '<p class="jiggly-teaser-plan">' . esc_html( (string) $card['plan'] ) . '</p>';
				}
				if ( ! empty( $card['features'] ) && is_array( $card['features'] ) ) {
					echo '<ul class="jiggly-teaser-features">';
					foreach ( $card['features'] as $feat ) {
						echo '<li>' . esc_html( (string) $feat ) . '</li>';
					}
					echo '</ul>';
				}
				$cta_url   = ! empty( $card['cta']['url'] ) ? (string) $card['cta']['url'] : self::screen_url( $id, 'go-pro' );
				$cta_label = ! empty( $card['cta']['label'] ) ? (string) $card['cta']['label'] : __( 'Upgrade to Pro', 'jiggly-table-of-contents' );
				echo '<p><a class="button button-primary" href="' . esc_url( $cta_url ) . '">' . esc_html( $cta_label ) . '</a></p>';
				break;

			case 'video':
				self::video_panel( $id, array( 'video' => $card ), isset( $card['id'] ) ? (string) $card['id'] : '' );
				break;

			case 'custom':
			default:
				if ( ! empty( $card['render'] ) && is_callable( $card['render'] ) ) {
					call_user_func( $card['render'], $values, $context );
				}
				break;
		}

		if ( $is_pro_off && 'teaser' !== $type ) {
			echo '<p class="jiggly-card-pro-link"><a href="' . esc_url( self::screen_url( $id, 'go-pro' ) ) . '">' . esc_html__( 'Upgrade to Pro', 'jiggly-table-of-contents' ) . '</a></p>';
		}
	}

	/** Render a shared button entry (spec 2.1.2). */
	private static function render_easy_button( $id, $card_id, array $btn, $disabled = false, $card_confirm = null, $endpoint = '', $handler = '' ) {
		$label   = isset( $btn['label'] ) ? (string) $btn['label'] : '';
		$kind    = isset( $btn['kind'] ) ? (string) $btn['kind'] : 'secondary';
		$class   = 'button';
		if ( 'primary' === $kind ) {
			$class .= ' button-primary';
		} elseif ( 'link' === $kind ) {
			$class = 'button-link';
		} elseif ( 'danger' === $kind ) {
			$class .= ' jiggly-button-danger';
		}
		$confirm = ! empty( $btn['confirm'] ) ? $btn['confirm'] : $card_confirm;
		$attrs   = '';
		if ( is_array( $confirm ) ) {
			if ( ! empty( $confirm['title'] ) ) {
				$attrs .= ' data-confirm-title="' . esc_attr( (string) $confirm['title'] ) . '"';
			}
			if ( ! empty( $confirm['message'] ) ) {
				$attrs .= ' data-confirm-message="' . esc_attr( (string) $confirm['message'] ) . '"';
			}
			if ( ! empty( $confirm['danger'] ) ) {
				$attrs .= ' data-confirm-danger="1"';
			}
		}

		if ( ! empty( $btn['action'] ) || '' !== $endpoint || '' !== $handler ) {
			$action      = ! empty( $btn['action'] ) ? sanitize_key( (string) $btn['action'] ) : '';
			$form_attrs  = $attrs;
			$form_attrs .= ' data-plugin="' . esc_attr( $id ) . '"';
			$form_attrs .= ' data-card="' . esc_attr( $card_id ) . '"';
			if ( '' !== $endpoint ) {
				$form_attrs .= ' data-endpoint="' . esc_attr( $endpoint ) . '"';
			}
			if ( '' !== $handler ) {
				$form_attrs .= ' data-handler="' . esc_attr( $handler ) . '"';
			}
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="jiggly-action-form"' . $form_attrs . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $form_attrs escaped above.
			if ( '' !== $action ) {
				echo '<input type="hidden" name="action" value="' . esc_attr( $action ) . '">';
			}
			echo '<input type="hidden" name="jiggly_card" value="' . esc_attr( $card_id ) . '">';
			wp_nonce_field( 'jiggly_easy_' . $id . '_' . $card_id );
			// A JS-only action (endpoint or handler, no admin-post `action`) cannot work without JavaScript: the
			// button starts disabled with a noscript note, and kit-admin.js enables it.
			$needs_js = ( '' === $action );
			$btn_attr = ( $disabled || $needs_js ) ? ' disabled' : '';
			if ( $needs_js && ! $disabled ) {
				$btn_attr .= ' data-jiggly-needs-js="1"';
			}
			echo '<button type="submit" class="' . esc_attr( $class ) . '"' . $btn_attr . '>' . esc_html( $label ) . '</button>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed attribute strings.
			if ( ! empty( $btn['cancel'] ) && ! $disabled ) {
				// Cancel for long multi-step JS actions: shown only while busy; the handler reads the context cancellation state.
				echo ' <button type="button" class="button jiggly-action-cancel" hidden>' . esc_html__( 'Cancel', 'jiggly-table-of-contents' ) . '</button>';
			}
			if ( $needs_js ) {
				echo '<noscript><p class="jiggly-needs-js">' . esc_html__( 'This action needs JavaScript.', 'jiggly-table-of-contents' ) . '</p></noscript>';
			}
			echo '</form>';
			return;
		}

		if ( ! empty( $btn['href'] ) ) {
			$target = ! empty( $btn['target'] ) ? (string) $btn['target'] : '';
			$t_attr = '' !== $target ? ' target="' . esc_attr( $target ) . '"' : '';
			$r_attr = '_blank' === $target ? ' rel="noopener"' : '';
			echo '<a class="' . esc_attr( $class ) . '" href="' . esc_url( (string) $btn['href'] ) . '"' . $t_attr . $r_attr . $attrs . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
			echo esc_html( $label );
			if ( '_blank' === $target ) {
				echo ' <span class="jiggly-new-tab">(' . esc_html__( 'opens in a new tab', 'jiggly-table-of-contents' ) . ')</span>';
			}
			echo '</a>';
			return;
		}

		echo '<button type="button" class="' . esc_attr( $class ) . '"' . $attrs . ( $disabled ? ' disabled' : '' ) . '>' . esc_html( $label ) . '</button>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $attrs escaped above.
	}

	/** @internal Go Pro tab: static list and a link. No remote call. */
	private static function go_pro_tab( $id ) {
		$pro      = self::$plugins[ $id ]['pro'];
		$raw      = isset( $pro['features'] ) ? $pro['features'] : array();
		$features = is_callable( $raw ) ? (array) call_user_func( $raw ) : (array) $raw;
		echo '<div class="jiggly-go-pro"><ul>';
		foreach ( $features as $f ) {
			$title = is_array( $f ) && isset( $f['title'] ) ? $f['title'] : (string) ( is_array( $f ) ? '' : $f );
			$text  = is_array( $f ) && isset( $f['text'] ) ? $f['text'] : ( is_array( $f ) && isset( $f['desc'] ) ? $f['desc'] : '' );
			echo '<li><strong>' . esc_html( $title ) . '</strong> ' . esc_html( $text ) . '</li>';
		}
		echo '</ul>';
		if ( ! empty( $pro['url'] ) ) {
			echo '<p><a class="button button-primary" href="' . esc_url( $pro['url'] ) . '" target="_blank" rel="noopener">' . esc_html__( 'See Pro on JigglySoftware.com', 'jiggly-table-of-contents' ) . '</a></p>';
		}
		echo '</div>';
	}

	/** @internal Export, import, reset. */
	private static function tools_tab( $id ) {
		$export = self::export_data( $id );
		echo '<h2>' . esc_html__( 'Export', 'jiggly-table-of-contents' ) . '</h2>';
		echo '<p><label for="jiggly-export-json">' . esc_html__( 'Your settings as JSON', 'jiggly-table-of-contents' ) . '</label></p>';
		echo '<textarea id="jiggly-export-json" class="large-text code" rows="8" readonly>' . esc_textarea( wp_json_encode( $export, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) ) . '</textarea>';

		echo '<h2>' . esc_html__( 'Import', 'jiggly-table-of-contents' ) . '</h2>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'jiggly_kit_import_' . $id );
		echo '<input type="hidden" name="action" value="jiggly_kit_import"><input type="hidden" name="plugin" value="' . esc_attr( $id ) . '">';
		echo '<textarea class="large-text code" rows="6" name="data" aria-label="' . esc_attr__( 'Settings JSON to import', 'jiggly-table-of-contents' ) . '"></textarea>';
		submit_button( __( 'Import settings', 'jiggly-table-of-contents' ), 'secondary', 'jiggly_kit_import_submit' );
		echo '</form>';

		echo '<h2>' . esc_html__( 'Reset', 'jiggly-table-of-contents' ) . '</h2>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="jiggly-reset-form">';
		wp_nonce_field( 'jiggly_kit_reset_' . $id );
		echo '<input type="hidden" name="action" value="jiggly_kit_reset"><input type="hidden" name="plugin" value="' . esc_attr( $id ) . '">';
		echo '<label><input type="checkbox" name="confirm" value="1" required> ' . esc_html__( 'Yes, reset the settings to their defaults. Anything stored outside the settings is kept.', 'jiggly-table-of-contents' ) . '</label>';
		submit_button( __( 'Reset settings', 'jiggly-table-of-contents' ), 'delete', 'jiggly_kit_reset_submit' );
		echo '</form>';
	}

	/** @internal Get Support: a pre-filled report that opens an email. No remote call. */
	private static function support_tab( $id ) {
		$p     = self::$plugins[ $id ];
		$name  = self::name( $id );
		$lines = array(
			'Plugin: ' . $name . ' ' . $p['version'],
			'Kit: ' . self::version(),
			'WordPress: ' . get_bloginfo( 'version' ),
			'PHP: ' . PHP_VERSION,
			'Multisite: ' . ( is_multisite() ? 'yes' : 'no' ),
			'Theme: ' . wp_get_theme()->get( 'Name' ),
		);
		$lines = (array) apply_filters( "jiggly/{$id}/support/report", $lines );
		$body  = implode( chr( 10 ), array_map( 'strval', $lines ) );
		$mail  = 'mailto:' . self::SUPPORT . '?subject=' . rawurlencode( $name . ' support' ) . '&body=' . rawurlencode( $body . chr( 10 ) . chr( 10 ) );
		echo '<p><label for="jiggly-support-report">' . esc_html__( 'Report that will be sent', 'jiggly-table-of-contents' ) . '</label></p>';
		echo '<textarea id="jiggly-support-report" class="large-text code" rows="8" readonly>' . esc_textarea( $body ) . '</textarea>';
		echo '<p><a class="button button-primary" href="' . esc_url( $mail, array( 'mailto' ) ) . '">' . esc_html__( 'Write to support', 'jiggly-table-of-contents' ) . '</a></p>';
	}

	/** @internal Per-plugin "Plugin overview" tab. */
	private static function plugin_overview_tab( $id ) {
		$p            = self::$plugins[ $id ];
		$name         = self::name( $id );

		$is_pro       = self::pro_active( $id );
		$tagline      = self::resolve_plugin_tagline( $p );
		$features     = self::resolve_plugin_features( $p );
		$icon         = isset( $p['icon'] ) ? (string) $p['icon'] : '';
		$default_icon = plugins_url( 'assets/img/jiggly-menu.svg', __FILE__ );

		echo '<div class="jiggly-plugin-overview">';
		echo '<article class="jiggly-overview-plugin-card jiggly-plugin-overview-card" data-plugin="' . esc_attr( $id ) . '">';
		echo '<div class="jiggly-plugin-card-head">';
		if ( '' !== $icon && 0 === strpos( $icon, 'dashicons-' ) ) {
			echo '<span class="jiggly-plugin-icon jiggly-plugin-icon-dash dashicons ' . esc_attr( $icon ) . '" aria-hidden="true"></span>';
		} else {
			$icon_src = '' !== $icon ? $icon : $default_icon;
			echo '<img class="jiggly-plugin-icon" src="' . esc_url( $icon_src ) . '" alt="" width="48" height="48">';
		}
		echo '<div class="jiggly-plugin-card-meta">';
		echo '<div class="jiggly-plugin-card-title-row">';
		echo '<h2>' . esc_html( $name ) . '</h2>';



		if ( $is_pro ) {
			echo '<span class="jiggly-pill jiggly-pill-pro">' . esc_html__( 'Pro active', 'jiggly-table-of-contents' ) . '</span>';
		}
		echo '</div>';
		/* translators: %s: plugin version string. */
		echo '<p class="jiggly-plugin-version">' . esc_html( sprintf( __( 'Version %s', 'jiggly-table-of-contents' ), $p['version'] ) ) . '</p>';
		echo '</div>';
		echo '</div>';

		if ( '' !== $tagline ) {
			echo '<p class="jiggly-plugin-tagline">' . esc_html( $tagline ) . '</p>';
		}
		if ( $features ) {
			echo '<ul class="jiggly-plugin-features">';
			foreach ( $features as $feat ) {
				echo '<li>' . esc_html( $feat ) . '</li>';
			}
			echo '</ul>';
		}
		echo '</article>';

		$ov_video = self::resolve_overview_video( $id );
		self::video_panel(
			$id,
			array(
				'video' => is_array( $ov_video ) ? $ov_video : array(),

			),
			'overview',
			array(
				'overview' => true,
			)
		);

		$first_adv = '';
		foreach ( array_keys( self::tabs( $id ) ) as $tk ) {
			if ( ! in_array( (string) $tk, self::RESERVED_TABS, true ) ) {
				$first_adv = (string) $tk;
				break;
			}
		}

		echo '<section class="jiggly-plugin-overview-start" aria-labelledby="jiggly-plugin-overview-start-h2">';
		echo '<h2 id="jiggly-plugin-overview-start-h2">' . esc_html__( 'Get started', 'jiggly-table-of-contents' ) . '</h2>';
		echo '<div class="jiggly-plugin-overview-links">';
		if ( self::has_easy( $id ) ) {
			echo '<a class="button button-primary" href="' . esc_url( self::easy_url( $id ) ) . '">' . esc_html__( 'Open Easy setup', 'jiggly-table-of-contents' ) . '</a>';
		}
		if ( self::has_setup( $id ) ) {
			echo '<a class="button" href="' . esc_url( self::setup_url( $id ) ) . '">' . ( 'done' === self::setup_state( $id ) ? esc_html__( 'Run quick setup again', 'jiggly-table-of-contents' ) : esc_html__( 'Run quick setup', 'jiggly-table-of-contents' ) ) . '</a>';
		}
		if ( '' !== $first_adv ) {
			echo '<a class="button" href="' . esc_url( self::advanced_url( $id, $first_adv ) ) . '">' . esc_html__( 'Open Advanced settings', 'jiggly-table-of-contents' ) . '</a>';
		}
		echo '<a class="button" href="' . esc_url( self::screen_url( $id, 'support' ) ) . '">' . esc_html__( 'Get Support', 'jiggly-table-of-contents' ) . '</a>';
		echo '</div>';
		echo '</section>';

		/**
		 * Fires at the end of a plugin's "Plugin overview" tab body.
		 *
		 * @param string $id Registered plugin id.
		 */
		do_action( "jiggly/{$id}/overview/after", $id );
		echo '</div>';
	}

	/** @internal Video panel: the video loads only after the click. */
	private static function video_panel( $id, array $p, $card = '', array $opts = array() ) {
		$v           = isset( $p['video'] ) && is_string( $p['video'] ) ? array( 'url' => $p['video'] ) : ( ( isset( $p['video'] ) && is_array( $p['video'] ) ) ? $p['video'] : array() );
		$youtube     = self::is_youtube_candidate( $v );
		$youtube_id  = $youtube ? self::youtube_video_id( $v ) : '';
		$mymedia     = self::mymedia_folder( $v );
		$is_mymedia  = '' !== $mymedia;
		$has_url     = $youtube ? '' !== $youtube_id : ( $is_mymedia || ( ! isset( $v['mymedia'] ) && ! empty( $v['url'] ) ) );

		$placeholder = ! empty( $opts['placeholder'] );
		$is_overview = ! empty( $opts['overview'] );

		if ( ! $has_url && ! $placeholder ) {
			return;
		}

		$play_svg = '<svg viewBox="0 0 24 24" width="28" height="28" aria-hidden="true" focusable="false"><path d="M8 5v14l11-7z" fill="currentColor"/></svg>';

		if ( ! $has_url ) {
			$title   = ! empty( $opts['title'] ) ? (string) $opts['title'] : ( ! empty( $v['title'] ) ? (string) $v['title'] : __( 'Watch the quick tour', 'jiggly-table-of-contents' ) );
			$caption = ! empty( $opts['caption'] ) ? (string) $opts['caption'] : '';
			$card    = sanitize_key( (string) $card );
			echo '<details class="jiggly-video jiggly-video-placeholder" data-plugin="' . esc_attr( $id ) . '"' . ( '' !== $card ? ' data-card="' . esc_attr( $card ) . '"' : '' ) . ' open>';
			echo '<summary>' . esc_html( $title ) . '</summary>';
			if ( '' !== $caption ) {
				echo '<p class="description jiggly-video-caption">' . esc_html( $caption ) . '</p>';
			}
			echo '<div class="jiggly-video-stage is-placeholder">';
			echo '<span class="jiggly-video-glyph" aria-hidden="true">' . $play_svg . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG.
			echo '<p class="jiggly-video-soon">' . esc_html__( 'Video tour coming soon', 'jiggly-table-of-contents' ) . '</p>';
			echo '</div>';
			echo '</details>';
			return;
		}
		if ( $youtube ) {
			$card      = sanitize_key( (string) $card );
			$state_key = '' !== $card ? $id . ':' . $card : $id;
			$collapsed = $is_overview ? array() : get_user_meta( get_current_user_id(), self::VIDEO_META, true );
			$is_closed = ! $is_overview && is_array( $collapsed ) && ! empty( $collapsed[ $state_key ] );
			$nonce     = $is_overview ? '' : wp_create_nonce( 'jiggly_kit_video_state' );
			$title     = ! empty( $opts['title'] ) ? (string) $opts['title'] : ( ! empty( $v['title'] ) ? (string) $v['title'] : __( 'Watch how it works', 'jiggly-table-of-contents' ) );
			echo '<details class="jiggly-video" data-plugin="' . esc_attr( $id ) . '"' . ( '' !== $card ? ' data-card="' . esc_attr( $card ) . '"' : '' ) . ' data-nonce="' . esc_attr( $nonce ) . '"' . ( $is_closed ? '' : ' open' ) . '><summary>' . esc_html( $title ) . '</summary>';
			echo '<p class="description">' . esc_html__( 'The video loads from YouTube (privacy-enhanced mode) only when you press play.', 'jiggly-table-of-contents' );
			if ( ! empty( $v['shows_version'] ) ) {
				/* translators: %s: plugin version shown in the video. */
				echo ' ' . esc_html( sprintf( __( 'Shows version %s.', 'jiggly-table-of-contents' ), $v['shows_version'] ) );
			}
			echo '</p>';
			Youtube::enqueue(); // Only a screen that really shows a YouTube video loads the facade files (kit 1.13.9).
			$facade = Youtube::render(
				array(
					'id'     => $youtube_id,
					'title'  => $title,
					'poster' => isset( $v['poster'] ) ? $v['poster'] : '',
					'start'  => isset( $v['start'] ) ? $v['start'] : 0,
					'class'  => 'jiggly-video-stage',
				)
			);
			echo $facade; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by Youtube::render().
			echo '</details>';
			return;
		}

		$card      = sanitize_key( (string) $card );
		$state_key = '' !== $card ? $id . ':' . $card : $id;
		$src       = $is_mymedia ? self::MEDIA_BASE . $mymedia . '/' . $mymedia . '-1080.mp4' : $v['url'];
		$src_720   = ( $is_mymedia && ! empty( $v['has_720'] ) ) ? self::MEDIA_BASE . $mymedia . '/' . $mymedia . '-720.mp4' : '';
		$host      = $is_mymedia ? '' : wp_parse_url( $src, PHP_URL_HOST );
		$collapsed = $is_overview ? array() : get_user_meta( get_current_user_id(), self::VIDEO_META, true );
		$is_closed = ! $is_overview && is_array( $collapsed ) && ! empty( $collapsed[ $state_key ] );
		$nonce     = $is_overview ? '' : wp_create_nonce( 'jiggly_kit_video_state' );
		$title     = ! empty( $opts['title'] ) ? (string) $opts['title'] : ( ! empty( $v['title'] ) ? (string) $v['title'] : __( 'Watch how it works', 'jiggly-table-of-contents' ) );
		$poster    = ! empty( $v['poster'] ) && Youtube::local_poster( $v['poster'] ) ? (string) $v['poster'] : '';
		$captions  = ! empty( $v['captions'] ) && ( ! $is_mymedia || Youtube::local_poster( $v['captions'] ) ) ? (string) $v['captions'] : '';
		echo '<details class="jiggly-video" data-plugin="' . esc_attr( $id ) . '"' . ( '' !== $card ? ' data-card="' . esc_attr( $card ) . '"' : '' ) . ' data-nonce="' . esc_attr( $nonce ) . '"' . ( $is_closed ? '' : ' open' ) . '><summary>' . esc_html( $title ) . '</summary>';
		echo '<p class="description">';
		if ( ! empty( $opts['caption'] ) ) {
			echo esc_html( (string) $opts['caption'] );
		} elseif ( $is_mymedia ) {
			echo esc_html__( 'Plays from Bunny CDN, the video service for my-media.org, when you press play.', 'jiggly-table-of-contents' );
		} else {
			/* translators: %s: host name the video is loaded from. */
			echo esc_html( sprintf( __( 'The video loads from %s only when you press play.', 'jiggly-table-of-contents' ), $host ? $host : '' ) );
		}
		if ( ! empty( $v['shows_version'] ) ) {
			/* translators: %s: plugin version shown in the video. */
			echo ' ' . esc_html( sprintf( __( 'Shows version %s.', 'jiggly-table-of-contents' ), $v['shows_version'] ) );
		}
		echo '</p>';
		echo '<div class="jiggly-video-stage">';
		echo '<button type="button" class="button jiggly-video-play" data-src="' . esc_url( $src ) . '"' . ( '' !== $src_720 ? ' data-src-720="' . esc_url( $src_720 ) . '"' : '' ) . ' data-captions="' . esc_url( $captions ) . '" aria-label="' . esc_attr__( 'Play video', 'jiggly-table-of-contents' ) . '">';
		if ( '' !== $poster ) {
			echo '<img class="jiggly-video-poster" src="' . esc_url( $poster ) . '" alt="" width="480">';
		}
		echo '<span class="jiggly-video-play-btn" aria-hidden="true">' . $play_svg . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG.
		echo '<span class="screen-reader-text">' . esc_html__( 'Play video', 'jiggly-table-of-contents' ) . '</span>';
		echo '</button>';
		echo '</div>';
		// Shown by kit-admin.js when the video file fails to load; announced through the shared live region.
		$error_text = $is_mymedia
			? __( 'The video could not be loaded. Please try again later.', 'jiggly-table-of-contents' )
			: __( 'The video could not be loaded. It may not be published yet.', 'jiggly-table-of-contents' );
		echo '<p class="jiggly-video-error" hidden>' . esc_html( $error_text ) . '</p>';
		echo '</details>';
	}

	/** @internal Return the current screen's plugin id, or empty string. */
	private static function current_plugin_id() {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only screen check.
		foreach ( array_keys( self::$plugins ) as $id ) {
			if ( self::MENU . '-' . $id === $page ) {
				return $id;
			}
		}
		return '';
	}

	/** @internal Enqueue kit-core admin assets on our screens only. */
	public static function enqueue_assets() {
		if ( ! self::is_own_screen() ) {
			return;
		}
		$ver = self::version();
		wp_enqueue_style( 'wp-color-picker' );
		wp_enqueue_style(
			'jiggly-kit-admin',
			plugins_url( 'assets/kit-admin.css', __FILE__ ),
			array( 'wp-color-picker' ),
			$ver
		);
		wp_enqueue_script(
			'jiggly-kit-info',
			plugins_url( 'assets/kit-info.js', __FILE__ ),
			array(),
			$ver,
			true
		);
		wp_enqueue_script(
			'jiggly-kit-admin',
			plugins_url( 'assets/kit-admin.js', __FILE__ ),
			array( 'wp-color-picker', 'wp-i18n', 'wp-api-fetch' ),
			$ver,
			true
		);
		wp_set_script_translations( 'jiggly-kit-admin', 'jiggly-table-of-contents', __DIR__ . '/languages' );
		wp_localize_script(
			'jiggly-kit-admin',
			'jigglyKitAdmin',
			array(
				'version'             => $ver,
				'pluginId'            => self::current_plugin_id(),
				'ajaxUrl'             => admin_url( 'admin-ajax.php' ),
				'confirmResetTitle'   => __( 'Reset settings?', 'jiggly-table-of-contents' ),
				'confirmResetMessage' => __( 'This resets the settings to their defaults. Anything stored outside the settings is kept.', 'jiggly-table-of-contents' ),
				'confirmResetButton'  => __( 'Reset settings', 'jiggly-table-of-contents' ),
				'confirmCancel'       => __( 'Cancel', 'jiggly-table-of-contents' ),
			)
		);
	}

	/* ------------------------------------------------------------ handlers */

	/**
	 * Build the export payload for a plugin (shared by Tools tab and WP-CLI).
	 *
	 * @internal
	 * @param string $id Plugin id.
	 * @return array|null
	 */
	public static function export_data( $id ) {
		if ( ! isset( self::$plugins[ $id ] ) ) {
			return null;
		}
		$data = self::unfiltered_secrets_export( $id );
		// Kit 1.13.12: keys, tokens and passwords never leave the site in an export file.
		return is_array( $data ) ? self::strip_secrets( self::schema( $id ), $data ) : $data;
	}

	/** The export payload with secrets still in it. Never send this out; import_data() uses it to keep stored secrets. */
	private static function unfiltered_secrets_export( $id ) {
		return apply_filters(
			"jiggly/{$id}/export",
			array(
				'plugin'  => $id,
				'version' => self::$plugins[ $id ]['version'],
				'free'    => self::values( $id, 'free' ),
			)
		);
	}

	/**
	 * Is this setting a secret? Schema fields marked secret or of type password are, and so is any key whose name ends
	 * like a credential. On/off switches (for example password_enabled or require_password) are not secrets.
	 *
	 * @internal
	 * @param array      $schema Plugin schema.
	 * @param int|string $key    Setting key.
	 * @param mixed      $value  Setting value.
	 * @return bool
	 */
	public static function is_secret_setting( array $schema, $key, $value ) {
		if ( ! is_string( $key ) || is_bool( $value ) || is_int( $value ) || is_float( $value ) ) {
			return false;
		}
		$field = isset( $schema[ $key ] ) && is_array( $schema[ $key ] ) ? $schema[ $key ] : array();
		if ( ! empty( $field['secret'] ) || ( isset( $field['type'] ) && 'password' === $field['type'] ) ) {
			return true;
		}
		if ( is_string( $value ) && in_array( strtolower( $value ), array( '0', '1', 'yes', 'no', 'on', 'off', 'true', 'false' ), true ) ) {
			return false;
		}
		$name  = '_' . str_replace( '-', '_', strtolower( $key ) );
		$tails = array( 'api_key', 'apikey', 'token', 'secret', 'secret_key', 'access_key', 'provider_key', 'password','password_hash', 'private_key', 'license_key', 'webhook_url' );
		foreach ( $tails as $tail ) {
			if ( substr( $name, -strlen( $tail ) - 1 ) === '_' . $tail ) {
				return true;
			}
		}
		return false;
	}

	/** Remove every secret from an export payload, at any depth. */
	private static function strip_secrets( array $schema, array $data ) {
		foreach ( $data as $key => $value ) {
			if ( self::is_secret_setting( $schema, $key, $value ) ) {
				unset( $data[ $key ] );
			} elseif ( is_array( $value ) ) {
				$data[ $key ] = self::strip_secrets( $schema, $value );
			}
		}
		return $data;
	}

	/**
	 * Keep the stored secrets through an import. A secret that arrives empty or hidden is ignored. A secret that is
	 * missing is copied from the stored values, except at the top level of the free part ($fill false), where the
	 * stored value is kept by sanitize_option() and must not be sanitized a second time.
	 */
	private static function keep_secrets( array $schema, array $incoming, array $stored, $fill ) {
		foreach ( $incoming as $key => $value ) {
			if ( ( '' === $value || self::SECRET_HIDDEN === $value ) && self::is_secret_setting( $schema, $key, $value ) ) {
				unset( $incoming[ $key ] );
			}
		}
		foreach ( $stored as $key => $value ) {
			if ( self::is_secret_setting( $schema, $key, $value ) ) {
				if ( $fill && ! array_key_exists( $key, $incoming ) ) {
					$incoming[ $key ] = $value;
				}
			} elseif ( is_array( $value ) && isset( $incoming[ $key ] ) && is_array( $incoming[ $key ] ) ) {
				$incoming[ $key ] = self::keep_secrets( $schema, $incoming[ $key ], $value, true );
			}
		}
		return $incoming;
	}

	/**
	 * Is this the switch that lets an uninstall delete data (free, Pro mirror or its confirmation)? Polls has a second
	 * box, confirm_delete; Media Folders uses that name for an ordinary preference, so it counts for Polls only
	 * (kit 1.13.27).
	 */
	private static function is_delete_switch( $key, $id = '' ) {
		if ( ! is_string( $key ) ) {
			return false;
		}
		$key = ltrim( $key, '_' );
		return in_array( $key, array( 'delete_data', 'delete_data_confirmed', 'delete_on_uninstall', 'delete_confirm' ), true )
			|| ( 'confirm_delete' === $key && 'polls' === $id );
	}

	/**
	 * An imported file never turns deleting data on uninstall on or off: the switch keeps the value this site has, at
	 * any depth. A switch this site does not have is left out (kit 1.13.26).
	 */
	private static function keep_delete_switches( array $incoming, array $stored, $id ) {
		foreach ( $incoming as $key => $value ) {
			if ( self::is_delete_switch( $key, $id ) ) {
				unset( $incoming[ $key ] );
			} elseif ( is_array( $value ) ) {
				$incoming[ $key ] = self::keep_delete_switches( $value, isset( $stored[ $key ] ) && is_array( $stored[ $key ] ) ? $stored[ $key ] : array(), $id );
			}
		}
		foreach ( $stored as $key => $value ) {
			if ( self::is_delete_switch( $key, $id ) ) {
				$incoming[ $key ] = $value;
			}
		}
		return $incoming;
	}

	/** Hide secret values in the list of changes an import reports. */
	private static function mask_changes( array $schema, array $changed ) {
		foreach ( $changed as $key => $pair ) {
			foreach ( array( 'old', 'new' ) as $side ) {
				$value = $pair[ $side ];
				if ( self::is_secret_setting( $schema, $key, $value ) ) {
					$changed[ $key ][ $side ] = null === $value || '' === $value ? $value : self::SECRET_HIDDEN;
				} elseif ( is_array( $value ) ) {
					$changed[ $key ][ $side ] = self::strip_secrets( $schema, $value );
				}
			}
		}
		return $changed;
	}

	/**
	 * Import settings from a JSON string or decoded array (shared by Tools handler and WP-CLI).
	 *
	 * @internal
	 * @param string       $id      Plugin id.
	 * @param string|array $raw     JSON string or decoded export array.
	 * @param bool         $dry_run When true, compute changes without saving or running import filter side effects.
	 * @return array{ok:bool,changed:array}
	 */
	public static function import_data( $id, $raw, $dry_run = false ) {
		if ( ! isset( self::$plugins[ $id ] ) ) {
			return array( 'ok' => false, 'changed' => array() );
		}
		$data = is_string( $raw ) ? json_decode( $raw, true ) : $raw;
		$ok   = is_array( $data ) && isset( $data['plugin'] ) && $data['plugin'] === $id;
		if ( ! $ok ) {
			return array( 'ok' => false, 'changed' => array() );
		}
		$before  = self::values( $id, 'free' );
		$changed = array();
		$schema  = self::schema( $id );
		if ( $dry_run ) {
			if ( isset( $data['free'] ) && is_array( $data['free'] ) ) {
				unset( $data['free']['_jiggly_setup'] );
				$part      = self::keep_delete_switches( self::keep_secrets( $schema, $data['free'], $before, false ), $before, $id );
				$sanitized = self::sanitize_option( $id, 'free', $part );
				$after     = wp_parse_args( $sanitized, Fields::defaults( self::schema( $id ), 'free' ) );
				foreach ( $after as $k => $v ) {
					$old = array_key_exists( $k, $before ) ? $before[ $k ] : null;
					if ( $old !== $v ) {
						$changed[ $k ] = array( 'old' => $old, 'new' => $v );
					}
				}
			}
			return array( 'ok' => true, 'changed' => self::mask_changes( $schema, $changed ) );
		}
		$current = self::unfiltered_secrets_export( $id );
		$current = is_array( $current ) ? $current : array();
		// Kit 1.13.5: every field is sanitized BEFORE the import filter runs. The free part goes through the
		// plugin's own field sanitizers; any other part (for example a Pro add-on's) through sanitize_import_part().
		$clean = array(
			'plugin'  => $id,
			'version' => isset( $data['version'] ) && is_scalar( $data['version'] ) ? sanitize_text_field( (string) $data['version'] ) : '',
		);
		foreach ( $data as $key => $part ) {
			$key = sanitize_key( (string) $key );
			if ( '' === $key || 'plugin' === $key || 'version' === $key ) {
				continue;
			}
			if ( 'free' === $key ) {
				if ( is_array( $part ) ) {
					unset( $part['_jiggly_setup'] );
					$part          = self::keep_delete_switches( self::keep_secrets( $schema, $part, $before, false ), $before, $id );
					$raw_free      = $part;
					$clean['free'] = self::sanitize_option( $id, 'free', $part );
				}
				continue;
			}
			$clean[ $key ] = self::sanitize_import_part( $part );
			// Added after sanitizing, so a stored secret comes back byte for byte.
			if ( is_array( $clean[ $key ] ) && isset( $current[ $key ] ) && is_array( $current[ $key ] ) ) {
				$clean[ $key ] = self::keep_secrets( $schema, $clean[ $key ], $current[ $key ], true );
			}
			if ( is_array( $clean[ $key ] ) ) {
				$clean[ $key ] = self::keep_delete_switches( $clean[ $key ], isset( $current[ $key ] ) && is_array( $current[ $key ] ) ? $current[ $key ] : array(), $id );
			}
		}
		$data = apply_filters( "jiggly/{$id}/import", $clean ); // Pro restores its own (already sanitized) part here.
		if ( isset( $data['free'] ) && is_array( $data['free'] ) ) {
			// The free values are sanitized again now, through the same field sanitizers, so choices that only became
			// valid while the filter ran (for example a custom network a Pro add-on just restored) are kept.
			$free_in = $data['free'];
			if ( isset( $clean['free'] ) && $data['free'] === $clean['free'] && isset( $raw_free ) ) {
				$free_in = $raw_free;
			}
			update_option( self::$plugins[ $id ]['option'], self::sanitize_option( $id, 'free', $free_in ) );
			$after = self::values( $id, 'free' );
			foreach ( $after as $k => $v ) {
				$old = array_key_exists( $k, $before ) ? $before[ $k ] : null;
				if ( $old !== $v ) {
					$changed[ $k ] = array( 'old' => $old, 'new' => $v );
				}
			}
		}
		return array( 'ok' => true, 'changed' => self::mask_changes( $schema, $changed ) );
	}

	/**
	 * Reset a plugin's free option back to defaults and fire jiggly/{id}/reset (shared by Tools handler and WP-CLI).
	 *
	 * @internal
	 * @param string $id Plugin id.
	 * @return bool
	 */
	public static function reset_data( $id ) {
		if ( ! isset( self::$plugins[ $id ] ) ) {
			return false;
		}
		delete_option( self::$plugins[ $id ]['option'] );
		do_action( "jiggly/{$id}/reset", self::$plugins[ $id ] );
		self::flush_easy_cache( $id );
		return true;
	}

	/**
	 * Sanitize one non-free part of an imported export (kit 1.13.5), before any filter sees it. Keys go through
	 * sanitize_key; booleans and numbers are kept; markup strings (an SVG icon) keep only a small set of SVG
	 * elements and attributes; other strings go through sanitize_textarea_field. The add-on that reads the part
	 * then validates it against its own rules.
	 *
	 * @internal
	 * @param mixed $part Decoded JSON value.
	 * @param int   $depth Nesting depth (parts deeper than 8 levels are dropped).
	 * @return mixed
	 */
	public static function sanitize_import_part( $part, $depth = 0 ) {
		if ( is_array( $part ) ) {
			if ( $depth >= 8 ) {
				return array();
			}
			$out = array();
			foreach ( $part as $key => $value ) {
				$key         = is_int( $key ) ? $key : sanitize_key( (string) $key );
				$out[ $key ] = self::sanitize_import_part( $value, $depth + 1 );
			}
			return $out;
		}
		if ( is_bool( $part ) || is_int( $part ) || is_float( $part ) || null === $part ) {
			return $part;
		}
		if ( ! is_string( $part ) ) {
			return '';
		}
		if ( false !== strpos( $part, '<' ) ) {
			$shape   = array( 'fill' => true, 'stroke' => true, 'stroke-width' => true, 'stroke-linecap' => true, 'stroke-linejoin' => true, 'class' => true, 'transform' => true );
			$allowed = array(
				'svg'     => array_merge( $shape, array( 'viewbox' => true, 'xmlns' => true, 'width' => true, 'height' => true, 'role' => true, 'aria-hidden' => true, 'focusable' => true, 'preserveaspectratio' => true ) ),
				'path'    => array_merge( $shape, array( 'd' => true ) ),
				'g'       => $shape,
				'circle'  => array_merge( $shape, array( 'cx' => true, 'cy' => true, 'r' => true ) ),
				'rect'    => array_merge( $shape, array( 'x' => true, 'y' => true, 'width' => true, 'height' => true, 'rx' => true, 'ry' => true ) ),
				'polygon' => array_merge( $shape, array( 'points' => true ) ),
				'title'   => array(),
			);
			return wp_kses( $part, $allowed );
		}
		// sanitize_textarea_field() removes percent-encoded characters, which breaks saved URLs (caf%C3%A9 became
		// caf). Hold each percent sign that starts one behind a marker, then put it back.
		$mark = 'jkpct' . md5( $part ) . 'x';
		$held = preg_replace( '/%(?=[a-f0-9]{2})/i', $mark, $part );
		return str_replace( $mark, '%', sanitize_textarea_field( null === $held ? $part : $held ) );
	}

	/**
	 * Sanitize and store values for one tier through the same path as a settings save (shared by WP-CLI set and the
	 * Abilities API update-settings). Keys present are sanitized by their field and merged over what is stored.
	 *
	 * @internal
	 * @param string $id     Plugin id.
	 * @param string $tier   free | pro.
	 * @param array  $values Raw values keyed by setting id.
	 * @return void
	 */
	public static function store_values( $id, $tier, array $values ) {
		$sanitized = self::sanitize_option( $id, $tier, $values );
		update_option( self::option_for( $id, $tier ), $sanitized );
	}

	/**
	 * Did sanitization alter a submitted value? (shared by WP-CLI set and the Abilities API update-settings).
	 *
	 * @internal
	 * @param array $field     Field definition.
	 * @param mixed $input_val Value as submitted.
	 * @param mixed $stored    Value as stored.
	 * @return bool
	 */
	public static function value_changed( array $field, $input_val, $stored ) {
		$type = isset( $field['type'] ) ? (string) $field['type'] : '';
		if ( 'checkbox' === $type ) {
			$valid_tokens = array( '0', '1', 0, 1, true, false );
			if ( ! in_array( $input_val, $valid_tokens, true ) ) {
				return true;
			}
			$expected = ( ! empty( $input_val ) && '0' !== $input_val ) ? 1 : 0;
			return $stored !== $expected;
		}
		if ( 'number' === $type ) {
			if ( ! is_numeric( $input_val ) ) {
				return true;
			}
			return (string) $stored !== (string) ( $input_val + 0 );
		}
		if ( 'multi' === $type ) {
			return array_values( (array) $input_val ) !== array_values( (array) $stored );
		}
		if ( is_array( $input_val ) || is_array( $stored ) ) {
			return $input_val !== $stored;
		}
		return (string) $stored !== (string) $input_val;
	}

	/** @internal Import handler. */
	public static function handle_import() {
		$id = isset( $_POST['plugin'] ) ? sanitize_key( wp_unslash( $_POST['plugin'] ) ) : '';
		if ( ! isset( self::$plugins[ $id ] ) ) {
			wp_die( esc_html__( 'Unknown plugin.', 'jiggly-table-of-contents' ), '', array( 'response' => 400 ) );
		}
		check_admin_referer( 'jiggly_kit_import_' . $id );
		if ( ! current_user_can( self::cap( $id ) ) ) {
			wp_die( esc_html__( 'Not allowed.', 'jiggly-table-of-contents' ), '', array( 'response' => 403 ) );
		}
		$raw = isset( $_POST['data'] ) ? wp_unslash( $_POST['data'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON, each value sanitized by its field below.
		$res = self::import_data( $id, (string) $raw );
		$ok  = ! empty( $res['ok'] );
		add_settings_error( 'jiggly_kit', 'import', $ok ? __( 'Settings imported.', 'jiggly-table-of-contents' ) : __( 'That is not an export from the Export and import tab of this plugin.', 'jiggly-table-of-contents' ), $ok ? 'success' : 'error' );
		set_transient( 'settings_errors', get_settings_errors(), 30 );
		wp_safe_redirect( add_query_arg( 'settings-updated', 'true', self::screen_url( $id, 'tools' ) ) );
		exit;
	}

	/** @internal Reset handler: the free option back to defaults. */
	public static function handle_reset() {
		$id = isset( $_POST['plugin'] ) ? sanitize_key( wp_unslash( $_POST['plugin'] ) ) : '';
		if ( ! isset( self::$plugins[ $id ] ) ) {
			wp_die( esc_html__( 'Unknown plugin.', 'jiggly-table-of-contents' ), '', array( 'response' => 400 ) );
		}
		check_admin_referer( 'jiggly_kit_reset_' . $id );
		if ( ! current_user_can( self::cap( $id ) ) || empty( $_POST['confirm'] ) ) {
			wp_die( esc_html__( 'Not allowed.', 'jiggly-table-of-contents' ), '', array( 'response' => 403 ) );
		}
		self::reset_data( $id );
		add_settings_error( 'jiggly_kit', 'reset', __( 'The settings were reset.', 'jiggly-table-of-contents' ), 'success' );
		set_transient( 'settings_errors', get_settings_errors(), 30 );
		wp_safe_redirect( add_query_arg( 'settings-updated', 'true', self::screen_url( $id, 'tools' ) ) );
		exit;
	}

	/** @internal Quick setup skip handler. */
	public static function handle_setup_skip() {
		$id = isset( $_GET['plugin'] ) ? sanitize_key( wp_unslash( $_GET['plugin'] ) ) : '';
		if ( '' === $id || ! isset( self::$plugins[ $id ] ) ) {
			wp_die( esc_html__( 'Unknown plugin.', 'jiggly-table-of-contents' ), '', array( 'response' => 400 ) );
		}
		check_admin_referer( 'jiggly_setup_skip_' . $id );
		if ( ! current_user_can( self::cap( $id ) ) ) {
			wp_die( esc_html__( 'Not allowed.', 'jiggly-table-of-contents' ), '', array( 'response' => 403 ) );
		}
		self::set_setup_state( $id, 'skipped' );
		$from = isset( $_GET['from'] ) ? sanitize_key( wp_unslash( $_GET['from'] ) ) : '';
		$dest = ( 'notice' === $from && wp_get_referer() ) ? wp_get_referer() : self::screen_url( $id, 'easy' );
		wp_safe_redirect( $dest );
		exit;
	}

	/**
	 * Persist the collapsed state of the settings video per user and plugin id.
	 *
	 * @internal
	 */
	public static function handle_video_state() {
		check_ajax_referer( 'jiggly_kit_video_state' );
		$id = isset( $_POST['plugin'] ) ? sanitize_key( wp_unslash( $_POST['plugin'] ) ) : '';
		if ( '' === $id || ! isset( self::$plugins[ $id ] ) ) {
			wp_send_json_error( null, 400 );
		}
		if ( ! current_user_can( self::cap( $id ) ) ) {
			wp_send_json_error( null, 403 );
		}
		$card  = isset( $_POST['card'] ) ? sanitize_key( wp_unslash( $_POST['card'] ) ) : '';
		$value = isset( $_POST['collapsed'] ) && is_scalar( $_POST['collapsed'] ) ? sanitize_key( wp_unslash( (string) $_POST['collapsed'] ) ) : '';
		if ( '1' === $value || '0' === $value ) {
			$user      = get_current_user_id();
			$state     = get_user_meta( $user, self::VIDEO_META, true );
			$state_key = '' !== $card ? $id . ':' . $card : $id;
			if ( ! is_array( $state ) ) {
				$state = array();
			}
			$state[ $state_key ] = (int) $value;
			update_user_meta( $user, self::VIDEO_META, $state );
		}
		wp_send_json_success();
	}

	/**
	 * Detect installed competitor plugins for a registered plugin.
	 *
	 * @internal
	 * @param string $id Plugin id.
	 * @return array
	 */
	public static function detect_overlap( $id ) {
		if ( ! isset( self::$plugins[ $id ] ) || empty( self::$plugins[ $id ]['competitors'] ) ) {
			return array();
		}
		$slugs = array_map( 'strval', (array) self::$plugins[ $id ]['competitors'] );
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$found = array();
		foreach ( get_plugins() as $file => $data ) {
			$slug = false !== strpos( $file, '/' ) ? substr( $file, 0, strpos( $file, '/' ) ) : $file;
			// Competitors may be given as folder slugs ("add-to-any") or plugin basenames ("add-to-any/add-to-any.php").
			if ( in_array( $slug, $slugs, true ) || in_array( $file, $slugs, true ) ) {
				$found[ $file ] = array(
					'slug'   => $slug,
					'name'   => isset( $data['Name'] ) ? $data['Name'] : $slug,
					'active' => function_exists( 'is_plugin_active' ) && is_plugin_active( $file ),
				);
			}
		}
		return $found;
	}

	/**
	 * Recursive file count and byte size for a local directory, capped.
	 *
	 * @internal
	 * @param string $dir Directory path.
	 * @return array{0:int,1:int} files, bytes.
	 */
	public static function measure_dir( $dir ) {
		if ( ! is_dir( $dir ) ) {
			return array( 0, 0 );
		}
		$files = 0;
		$bytes = 0;
		$cap   = 5000;
		$iter  = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $dir, \FilesystemIterator::SKIP_DOTS ) );
		foreach ( $iter as $file ) {
			if ( $file->isFile() ) {
				$files++;
				$bytes += (int) $file->getSize();
				if ( $files >= $cap ) {
					break;
				}
			}
		}
		return array( $files, $bytes );
	}

	/**
	 * Byte metric for a string or a local file: raw and gzipped sizes.
	 *
	 * @internal
	 * @param string $string Inline content (when no path).
	 * @param string $path   File path (when no string).
	 * @return array{raw:int,gz:int}
	 */
	public static function metric( $string, $path ) {
		if ( $path ) {
			if ( ! is_file( $path ) ) {
				return array( 'raw' => 0, 'gz' => 0 );
			}
			$raw      = (int) filesize( $path );
			$contents = (string) file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file.
		} else {
			$raw      = strlen( (string) $string );
			$contents = (string) $string;
		}
		$gz = 0;
		if ( function_exists( 'gzencode' ) ) {
			$enc = gzencode( $contents, 6 );
			if ( false !== $enc ) {
				$gz = strlen( $enc );
			}
		}
		return array( 'raw' => $raw, 'gz' => $gz );
	}

	/**
	 * Compute (or return cached) footprint notice message for a plugin, or '' when skipped.
	 *
	 * @internal
	 * @param string $id Plugin id.
	 * @return string
	 */
	public static function footprint_message( $id ) {
		if ( ! isset( self::$plugins[ $id ] ) ) {
			return '';
		}
		$p = self::$plugins[ $id ];
		if ( empty( $p['competitors'] ) || empty( $p['file'] ) ) {
			return '';
		}
		// Administrators only (kit 1.13.9): the notice lists other plugins and offers to deactivate them.
		if ( ! current_user_can( self::cap( $id ) ) || ! current_user_can( 'activate_plugins' ) ) {
			return '';
		}
		$dismissed = (array) get_user_meta( get_current_user_id(), Notices::USER_META, true );
		if ( in_array( $id . '_footprint', $dismissed, true ) ) {
			return '';
		}
		$found = self::detect_overlap( $id );
		if ( empty( $found ) ) {
			return '';
		}

		// Only the disk walk is cached (it is the slow part); the HTML is built fresh so nonces and active states
		// are current. The cache key includes the plugin set, so installing or removing a competitor re-measures.
		$key       = md5( wp_json_encode( array_keys( $found ) ) );
		$transient = 'jiggly_kit_footprint_' . $id;
		$cached    = get_transient( $transient );
		if ( is_array( $cached ) && isset( $cached['key'], $cached['sizes'] ) && $cached['key'] === $key ) {
			$sizes = (array) $cached['sizes'];
		} else {
			$sizes = array( '' => self::measure_dir( dirname( $p['file'] ) ) );
			foreach ( $found as $file => $info ) {
				$sizes[ $file ] = self::measure_dir( WP_PLUGIN_DIR . '/' . $info['slug'] );
			}
			set_transient(
				$transient,
				array(
					'key'   => $key,
					'sizes' => $sizes,
				),
				12 * HOUR_IN_SECONDS
			);
		}
		$name = self::name( $id );
		$size = static function ( $file ) use ( $sizes ) {
			return isset( $sizes[ $file ] ) ? $sizes[ $file ] : array( 0, 0 );
		};

		/* translators: %s: plugin name. */
		$html = '<p><strong>' . esc_html( sprintf( __( '%s found other plugins with overlapping features on this site.', 'jiggly-table-of-contents' ), $name ) ) . '</strong></p>';
		/**
		 * Filters the sentence that explains how the overlapping plugins can conflict (plain text).
		 *
		 * @param string $text Default sentence.
		 */
		$conflict = (string) apply_filters( "jiggly/{$id}/footprint/conflict", __( 'Two plugins that do the same job can conflict: duplicate output on your pages and heavier pages. These plugins are installed:', 'jiggly-table-of-contents' ) );
		$html    .= '<p>' . esc_html( $conflict ) . '</p>';
		$html    .= '<table class="widefat striped jiggly-footprint-table"><thead><tr><th>' . esc_html__( 'Plugin', 'jiggly-table-of-contents' ) . '</th><th>' . esc_html__( 'Files', 'jiggly-table-of-contents' ) . '</th><th>' . esc_html__( 'Size on disk', 'jiggly-table-of-contents' ) . '</th></tr></thead><tbody>';
		foreach ( $found as $file => $info ) {
			$m     = $size( $file );
			$html .= '<tr><td>' . esc_html( $info['name'] ) . ( $info['active'] ? ' <strong>(' . esc_html__( 'active', 'jiggly-table-of-contents' ) . ')</strong>' : '' ) . '</td><td>' . esc_html( number_format_i18n( $m[0] ) ) . '</td><td>' . esc_html( size_format( $m[1] ) ) . '</td></tr>';
		}
		$m = $size( '' );
		/* translators: %s: plugin name. */
		$html .= '<tr><td><strong>' . esc_html( sprintf( __( '%s (this plugin)', 'jiggly-table-of-contents' ), $name ) ) . '</strong></td><td>' . esc_html( number_format_i18n( $m[0] ) ) . '</td><td>' . esc_html( size_format( $m[1] ) ) . '</td></tr>';
		$html .= '</tbody></table>';
		/* translators: %s: plugin name. */
		$html .= '<p>' . esc_html( sprintf( __( 'Nothing is changed unless you click a button below. You can deactivate an overlapping plugin to see whether %s covers what you need.', 'jiggly-table-of-contents' ), $name ) ) . '</p>';

		$buttons = '';
		foreach ( $found as $file => $info ) {
			/**
			 * Filters extra action links for one overlapping plugin (for example an "Import its settings" link).
			 *
			 * @param array  $links Each array( 'url' => ..., 'label' => ... ).
			 * @param array  $info  slug, name, active.
			 * @param string $file  Plugin basename of the overlapping plugin.
			 */
			$links = (array) apply_filters( "jiggly/{$id}/footprint/actions", array(), $info, $file );
			foreach ( $links as $link ) {
				if ( is_array( $link ) && ! empty( $link['url'] ) && ! empty( $link['label'] ) ) {
					$buttons .= '<a class="button" href="' . esc_url( $link['url'] ) . '">' . esc_html( $link['label'] ) . '</a> ';
				}
			}
			if ( $info['active'] && current_user_can( 'activate_plugins' ) ) {
				$url = wp_nonce_url( admin_url( 'plugins.php?action=deactivate&plugin=' . rawurlencode( $file ) ), 'deactivate-plugin_' . $file );
				/* translators: %s: plugin name. */
				$buttons .= '<a class="button" href="' . esc_url( $url ) . '">' . esc_html( sprintf( __( 'Deactivate %s', 'jiggly-table-of-contents' ), $info['name'] ) ) . '</a> ';
			}
		}
		if ( '' !== $buttons ) {
			$html .= '<p>' . trim( $buttons ) . '</p>';
		}
		return $html;
	}

	/**
	 * Register one-time footprint notices for plugins with competitors installed.
	 *
	 * @internal
	 */
	private static function register_footprint_notices() {
		foreach ( self::$plugins as $id => $p ) {
			if ( '' === self::footprint_message( $id ) ) {
				continue;
			}
			// The message is rebuilt at render time (after a Deactivate click the row and buttons must be current).
			Notices::add(
				$id . '_footprint',
				array(
					'scope'   => 'own_screens',
					'message' => static function () use ( $id ) {
						return Kit::footprint_message( $id );
					},
					'type'    => 'info',
					'cap'     => self::cap( $id ),
					'block'   => true,
					'class'   => 'jiggly-footprint-notice',
				)
			);
		}
	}

	/**
	 * Whether this kit copy ships the automatic update switch (kit 1.10.1).
	 * WordPress.org builds leave kit-core/class-auto-updates.php out; the kit then shows no switch row,
	 * saves nothing for it, and reports null in the abilities output.
	 */
	public static function auto_updates_available() {
		return class_exists( __NAMESPACE__ . '\Auto_Updates', false );
	}

	/** Return the valid YouTube id from a video config. */
	private static function youtube_video_id( array $video ) {
		$source = array_key_exists( 'youtube', $video ) ? $video['youtube'] : ( isset( $video['url'] ) ? $video['url'] : '' );
		return Youtube::parse_id( $source );
	}

	/** Whether a video config is intended for the YouTube facade, including an invalid YouTube URL. */
	private static function is_youtube_candidate( array $video ) {
		if ( array_key_exists( 'youtube', $video ) || Youtube::is_youtube( $video ) ) {
			return true;
		}
		$host = isset( $video['url'] ) ? strtolower( (string) wp_parse_url( $video['url'], PHP_URL_HOST ) ) : '';
		return in_array( $host, array( 'youtube.com', 'www.youtube.com', 'm.youtube.com', 'youtu.be', 'www.youtu.be', 'youtube-nocookie.com', 'www.youtube-nocookie.com' ), true );
	}

	/**
	 * Kit 1.12.0: does this plugin offer a Pro add-on that is not active yet (Go Pro tab and Overview Pro chip)?
	 * Same rule the Go Pro tab always used: a pro manifest, Pro not active, and the hide_tab filter not set.
	 *
	 * @internal
	 * @param string $id Plugin id.
	 * @return bool
	 */
	public static function offers_pro( $id ) {
		$id = (string) $id;
		if ( empty( self::$plugins[ $id ]['pro'] ) || self::pro_active( $id ) ) {
			return false;
		}
		return ! (bool) apply_filters( "jiggly/{$id}/go_pro/hide_tab", false );
	}

	/**
	 * URL behind every quick setup link. A plugin with its own wizard points it there with
	 * the jiggly/{id}/setup/url filter; anything but a non-empty string keeps the kit screen.
	 *
	 * @internal
	 */
	public static function setup_url( $id ) {
		$default = self::screen_url( $id, 'setup' );
		$url     = apply_filters( "jiggly/{$id}/setup/url", $default, $id );
		return is_string( $url ) && '' !== $url ? $url : $default;
	}
}
