<?php
/**
 * Page-cache detection, purging, notices, and settings-based asset versions.
 *
 * @package Jiggly\Kit
 */

namespace Jiggly\Kit\V1;

defined( 'ABSPATH' ) || exit;

/**
 * Cache integration for registered Jiggly plugins.
 */
class Cache {

	const RESULT_TRANSIENT_PREFIX = 'jiggly_kit_cache_result_';
	const DISMISS_META            = 'jiggly_kit_cache_notice_hidden_until';
	const DISMISS_ACTION          = 'jiggly_kit_hide_cache_notice';

	/** @var string[]|null Cache ids successfully purged in this request. */
	private static $purge_result = null;

	/** @var bool Whether the current request's purge result was stored for the next Jiggly screen. */
	private static $result_stored = false;

	/**
	 * Hooks. Called once by the loader.
	 *
	 * @internal
	 */
	public static function init() {
		add_action( 'updated_option', array( __CLASS__, 'purge_updated_plugin_option' ), 10, 3 );
		// The first save of a new option goes through add_option(), which fires added_option, not updated_option.
		add_action( 'added_option', array( __CLASS__, 'purge_added_plugin_option' ), 10, 2 );
		add_action( 'activated_plugin', array( __CLASS__, 'purge_plugin_change' ) );
		add_action( 'deactivated_plugin', array( __CLASS__, 'purge_plugin_change' ) );
		// Reset deletes the plugin option, which fires neither of the two hooks above.
		add_action( 'deleted_option', array( __CLASS__, 'purge_deleted_plugin_option' ) );
		add_action( 'jiggly/cache/purge', array( __CLASS__, 'purge_all' ) );
		add_action( 'admin_notices', array( __CLASS__, 'render_notice' ) );
		add_action( 'admin_notices', array( __CLASS__, 'render_save_popup' ) );
		add_action( 'admin_post_' . self::DISMISS_ACTION, array( __CLASS__, 'dismiss_notice' ) );
	}

	/**
	 * Find active page caches and whether kit-core can purge each one.
	 *
	 * @return array<int,array{id:string,label:string,can_purge:bool}>
	 */
	public static function detect() {
		$caches = array();

		$litespeed_action = has_action( 'litespeed_purge_all' );
		if ( defined( 'LSCWP_V' ) || $litespeed_action ) {
			$caches[] = self::item( 'litespeed', 'LiteSpeed Cache', (bool) $litespeed_action );
		}
		if ( function_exists( 'rocket_clean_domain' ) ) {
			$caches[] = self::item( 'wp-rocket', 'WP Rocket', true );
		}
		if ( class_exists( 'Cache_Enabler' ) ) {
			$caches[] = self::item( 'cache-enabler', 'Cache Enabler', (bool) has_action( 'cache_enabler_clear_complete_cache' ) );
		}
		if ( defined( 'WPHB_VERSION' ) ) {
			$caches[] = self::item( 'hummingbird', 'Hummingbird', (bool) has_action( 'wphb_clear_page_cache' ) );
		}
		if ( function_exists( 'w3tc_flush_all' ) ) {
			$caches[] = self::item( 'w3-total-cache', 'W3 Total Cache', true );
		}
		if ( function_exists( 'wp_cache_clear_cache' ) ) {
			$caches[] = self::item( 'wp-super-cache', 'WP Super Cache', true );
		}
		if ( class_exists( 'autoptimizeCache' ) ) {
			$caches[] = self::item( 'autoptimize', 'Autoptimize', true );
		}
		if ( class_exists( 'Swift_Performance_Cache' ) ) {
			$caches[] = self::item( 'swift-performance', 'Swift Performance', true );
		}

		if ( class_exists( 'WpFastestCache' ) ) {
			$caches[] = self::item( 'wp-fastest-cache', 'WP Fastest Cache', (bool) has_action( 'wpfc_clear_all_cache' ) );
		}
		if ( class_exists( 'Breeze_Admin' ) ) {
			$caches[] = self::item( 'breeze', 'Breeze', (bool) has_action( 'breeze_clear_all_cache' ) );
		}
		if ( function_exists( 'sg_cachepress_purge_everything' ) || function_exists( 'sg_cachepress_purge_cache' ) ) {
			$caches[] = self::item( 'sg-optimizer', 'SiteGround Optimizer', true );
		}
		if ( function_exists( 'wpo_cache_flush' ) ) {
			$caches[] = self::item( 'wp-optimize', 'WP-Optimize', true );
		}
		if ( defined( 'CLOUDFLARE_PLUGIN_DIR' ) ) {
			$caches[] = self::item( 'cloudflare', 'Cloudflare', false );
		}
		if ( defined( 'SWIS_PLUGIN_FILE' ) ) {
			$caches[] = self::item( 'swis-performance', 'SWIS Performance', false );
		}

		$server = isset( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) : '';
		if ( false !== stripos( $server, 'litespeed' ) && ! self::contains( $caches, 'litespeed' ) ) {
			$caches[] = self::item( 'litespeed-server', 'LiteSpeed server cache', false );
		}

		/**
		 * Filters detected caches. Intended for tests and integrations with caches that kit-core cannot identify.
		 *
		 * @param array $caches Detected cache records.
		 */
		$caches = apply_filters( 'jiggly/cache/detected', $caches );
		return is_array( $caches ) ? array_values( $caches ) : array();
	}

	/**
	 * Purge every detected cache with an approved programmatic call.
	 *
	 * @param bool $store_result Whether to store the result for the next Jiggly admin screen.
	 * @return string[] Cache ids whose purge call ran without throwing.
	 */
	public static function purge_all( $store_result = true ) {
		if ( null !== self::$purge_result ) {
			if ( $store_result && ! self::$result_stored ) {
				self::store_save_result( self::detect(), self::$purge_result );
			}
			return self::$purge_result;
		}

		$caches = self::detect();
		$purged = array();
		foreach ( $caches as $cache ) {
			if ( empty( $cache['can_purge'] ) || empty( $cache['id'] ) ) {
				continue;
			}
			try {
				switch ( $cache['id'] ) {
					case 'litespeed':
						if ( has_action( 'litespeed_purge_all' ) ) {
							do_action( 'litespeed_purge_all' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- third-party cache plugin hook
							$purged[] = $cache['id'];
						}
						break;
					case 'wp-rocket':
						if ( function_exists( 'rocket_clean_domain' ) ) {
							rocket_clean_domain();
							$purged[] = $cache['id'];
							if ( function_exists( 'rocket_clean_minify' ) ) {
								rocket_clean_minify();
							}
						}
						break;
					case 'cache-enabler':
						if ( has_action( 'cache_enabler_clear_complete_cache' ) ) {
							do_action( 'cache_enabler_clear_complete_cache' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- third-party cache plugin hook
							$purged[] = $cache['id'];
						}
						break;
					case 'hummingbird':
						if ( has_action( 'wphb_clear_page_cache' ) ) {
							do_action( 'wphb_clear_page_cache' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- third-party cache plugin hook
							$purged[] = $cache['id'];
						}
						break;
					case 'w3-total-cache':
						if ( function_exists( 'w3tc_flush_all' ) ) {
							w3tc_flush_all();
							$purged[] = $cache['id'];
						}
						break;
					case 'wp-super-cache':
						if ( function_exists( 'wp_cache_clear_cache' ) ) {
							wp_cache_clear_cache();
							$purged[] = $cache['id'];
						}
						break;
					case 'autoptimize':
						if ( class_exists( 'autoptimizeCache' ) ) {
							\autoptimizeCache::clearall();
							$purged[] = $cache['id'];
						}
						break;
					case 'swift-performance':
						if ( class_exists( 'Swift_Performance_Cache' ) ) {
							\Swift_Performance_Cache::clear_all_cache();
							$purged[] = $cache['id'];
						}
						break;
					case 'wp-fastest-cache':
						if ( has_action( 'wpfc_clear_all_cache' ) ) {
							do_action( 'wpfc_clear_all_cache', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- third-party cache plugin hook
							$purged[] = $cache['id'];
						}
						break;
					case 'breeze':
						if ( has_action( 'breeze_clear_all_cache' ) ) {
							do_action( 'breeze_clear_all_cache' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- third-party cache plugin hook
							$purged[] = $cache['id'];
						}
						break;
					case 'sg-optimizer':
						if ( function_exists( 'sg_cachepress_purge_everything' ) ) {
							sg_cachepress_purge_everything();
							$purged[] = $cache['id'];
						} elseif ( function_exists( 'sg_cachepress_purge_cache' ) ) {
							sg_cachepress_purge_cache();
							$purged[] = $cache['id'];
						}
						break;
					case 'wp-optimize':
						if ( function_exists( 'wpo_cache_flush' ) ) {
							wpo_cache_flush();
							$purged[] = $cache['id'];
						}
						break;
				}
			} catch ( \Throwable $error ) {
				continue;
			}
		}
		self::$purge_result = array_values( array_unique( $purged ) );
		if ( $store_result ) {
			self::store_save_result( $caches, self::$purge_result );
		}
		return self::$purge_result;
	}

	/**
	 * Whether at least one detected cache has no approved purge call.
	 *
	 * @return bool
	 */
	public static function has_uncleared_cache() {
		foreach ( self::detect() as $cache ) {
			if ( empty( $cache['can_purge'] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Append a stable settings hash to an asset version.
	 *
	 * @param string $plugin_id   Registered plugin id.
	 * @param string $base_version Plugin version.
	 * @return string
	 */
	public static function asset_version( $plugin_id, $base_version ) {
		$plugins = Kit::plugins();
		$values  = isset( $plugins[ $plugin_id ] ) ? Kit::values( $plugin_id ) : array();
		$values  = self::sort_keys( $values );
		$encoded = wp_json_encode( $values );
		if ( ! is_string( $encoded ) ) {
			$encoded = '';
		}
		return (string) $base_version . '-' . substr( hash( 'sha256', $encoded ), 0, 8 );
	}

	/** @internal Purge after a registered plugin option changes. */
	public static function purge_updated_plugin_option( $option, $old_value, $value ) {
		unset( $old_value, $value );
		foreach ( Kit::plugins() as $id => $plugin ) {
			$options = array( $plugin['option'] );
			$pro     = Kit::pro_option( $id );
			if ( '' !== $pro ) {
				$options[] = $pro;
			}
			if ( in_array( $option, $options, true ) ) {
				if ( self::visitor_facing( $id ) && apply_filters( 'jiggly/cache/purge_on_save', true, $id, $option ) ) {
					self::purge_all( true );
				}
				return;
			}
		}
	}

	/** @internal Purge after a registered plugin option is saved for the first time. */
	public static function purge_added_plugin_option( $option, $value ) {
		self::purge_updated_plugin_option( $option, null, $value );
	}

	/** @internal Purge after a registered plugin option is deleted, such as by Reset. */
	public static function purge_deleted_plugin_option( $option ) {
		self::purge_updated_plugin_option( $option, null, null );
	}

	/** @internal Purge when a Jiggly plugin is activated or deactivated. */
	public static function purge_plugin_change( $plugin ) {
		$directory = basename( dirname( str_replace( '\\', '/', (string) $plugin ) ) );
		if ( 0 === strpos( $directory, 'jiggly-' ) ) {
			self::purge_all( false );
		}
	}

	/**
	 * Can this plugin's settings change what visitors see? A plugin that works only in wp-admin registers with
	 * 'front_end' => false (filter jiggly/cache/visitor_facing): no purge on save and no cache warning on its screen.
	 */
	private static function visitor_facing( $id ) {
		$plugins = Kit::plugins();
		$flag    = ! isset( $plugins[ $id ]['front_end'] ) || (bool) $plugins[ $id ]['front_end'];
		return (bool) apply_filters( 'jiggly/cache/visitor_facing', $flag, $id );
	}

	/** Is the current Jiggly screen about anything visitors see? The Overview is, unless every plugin is admin only. */
	private static function screen_is_visitor_facing() {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only screen check.
		$ids  = array_keys( Kit::plugins() );
		foreach ( $ids as $id ) {
			if ( Kit::MENU . '-' . $id === $page ) {
				return self::visitor_facing( $id );
			}
		}
		foreach ( $ids as $id ) {
			if ( self::visitor_facing( $id ) ) {
				return true;
			}
		}
		return false;
	}

	/** @internal Render the persistent cache warning on Jiggly screens only (kit 1.13.5: no longer on the Plugins screen). */
	public static function render_notice() {
		if ( ! current_user_can( 'manage_options' ) || ! Kit::is_own_screen() || ! self::screen_is_visitor_facing() ) {
			return;
		}
		$user         = get_current_user_id();
		$hidden_until = (int) get_user_meta( $user, self::DISMISS_META, true );
		if ( $hidden_until > time() ) {
			return;
		}
		if ( $hidden_until ) {
			delete_user_meta( $user, self::DISMISS_META );
		}
		$labels = array();
		// A cache guessed from the web server name, or from a plugin that is only installed, may not be switched on.
		$guesses = array( 'litespeed-server', 'cloudflare', 'swis-performance' );
		$certain = true;
		foreach ( self::detect() as $cache ) {
			if ( empty( $cache['can_purge'] ) && ! empty( $cache['label'] ) ) {
				$labels[] = (string) $cache['label'];
				$certain  = $certain && ! ( isset( $cache['id'] ) && in_array( $cache['id'], $guesses, true ) );
			}
		}
		if ( empty( $labels ) ) {
			return;
		}
		$message = sprintf(
			$certain
				/* translators: %s: comma-separated page cache names. */
				? __( 'A page cache is active on this site (%s). Clear it so visitors see your latest settings.', 'jiggly-table-of-contents' )
				/* translators: %s: comma-separated page cache names. */
				: __( 'This site may be using a page cache (%s). If it is, clear it so visitors see your latest settings.', 'jiggly-table-of-contents' ),
			implode( ', ', $labels )
		);
		$url = wp_nonce_url(
			add_query_arg( 'action', self::DISMISS_ACTION, admin_url( 'admin-post.php' ) ),
			self::DISMISS_ACTION
		);
		echo '<div class="notice notice-warning jiggly-notice"><p>' . esc_html( $message ) . ' <a href="' . esc_url( $url ) . '">' . esc_html__( 'Hide for 30 days', 'jiggly-table-of-contents' ) . '</a></p></div>';
	}

	/** @internal Hide the persistent cache warning for the current user for 30 days. */
	public static function dismiss_notice() {
		check_admin_referer( self::DISMISS_ACTION );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to hide this notice.', 'jiggly-table-of-contents' ), '', array( 'response' => 403 ) );
		}
		update_user_meta( get_current_user_id(), self::DISMISS_META, time() + ( 30 * DAY_IN_SECONDS ) );
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
		exit;
	}

	/** @internal Render and consume the cache result on the next Jiggly admin screen. */
	public static function render_save_popup() {
		if ( ! current_user_can( 'manage_options' ) || ! Kit::is_own_screen() ) {
			return;
		}
		$key    = self::RESULT_TRANSIENT_PREFIX . get_current_user_id();
		$result = get_transient( $key );
		if ( ! is_array( $result ) ) {
			return;
		}
		delete_transient( $key );
		$uncleared = isset( $result['uncleared'] ) && is_array( $result['uncleared'] ) ? array_values( array_filter( $result['uncleared'], 'is_string' ) ) : array();
		if ( empty( $uncleared ) ) {
			return;
		}
		$purged = isset( $result['purged'] ) && is_array( $result['purged'] ) ? array_values( array_filter( $result['purged'], 'is_string' ) ) : array();
		$title  = __( 'Not seeing your changes?', 'jiggly-table-of-contents' );
		echo '<dialog class="jiggly-cache-dialog" aria-labelledby="jiggly-cache-dialog-title" aria-modal="true" role="dialog">';
		echo '<div class="jiggly-cache-dialog-card jiggly-card">';
		echo '<h2 id="jiggly-cache-dialog-title">' . esc_html( $title ) . '</h2>';
		if ( ! empty( $purged ) ) {
			echo '<p class="jiggly-cache-dialog-cleared">' . esc_html( sprintf(
				/* translators: %s: comma-separated cache names. */
				__( 'We cleared %s for you.', 'jiggly-table-of-contents' ),
				implode( ', ', $purged )
			) ) . '</p>';
		}
		echo '<ol class="jiggly-cache-dialog-steps">';
		echo '<li>' . esc_html__( 'Reload your site with a full refresh (Ctrl+F5, or Cmd+Shift+R on a Mac).', 'jiggly-table-of-contents' ) . '</li>';
		echo '<li>' . esc_html( sprintf(
			/* translators: %s: comma-separated cache names. */
			__( 'Still not showing? Clear the cache in %s.', 'jiggly-table-of-contents' ),
			implode( ', ', $uncleared )
		) ) . '</li>';
		echo '<li>' . esc_html__( 'If clearing the cache does not help, a CDN or similar service (for example Cloudflare, or your host\'s own cache) may be serving an older copy. Clear the cache there too.', 'jiggly-table-of-contents' ) . '</li>';
		echo '</ol>';
		echo '<div class="jiggly-cache-dialog-actions"><button type="button" class="button button-primary jiggly-btn" data-jiggly-cache-close>' . esc_html__( 'Got it', 'jiggly-table-of-contents' ) . '</button></div>';
		echo '</div></dialog>';
	}

	/** Store one save result for no more than five minutes. */
	private static function store_save_result( array $caches, array $purged ) {
		self::$result_stored = true;
		$user                = get_current_user_id();
		if ( $user < 1 || empty( $caches ) ) {
			return;
		}
		$purged_labels   = array();
		$uncleared_labels = array();
		foreach ( $caches as $cache ) {
			if ( empty( $cache['id'] ) || empty( $cache['label'] ) ) {
				continue;
			}
			if ( in_array( $cache['id'], $purged, true ) ) {
				$purged_labels[] = (string) $cache['label'];
			} else {
				$uncleared_labels[] = (string) $cache['label'];
			}
		}
		set_transient(
			self::RESULT_TRANSIENT_PREFIX . $user,
			array(
				'purged'   => array_values( array_unique( $purged_labels ) ),
				'uncleared' => array_values( array_unique( $uncleared_labels ) ),
			),
			5 * MINUTE_IN_SECONDS
		);
	}

	/** @internal Build one normalized detection record. */
	private static function item( $id, $label, $can_purge ) {
		return array(
			'id'        => (string) $id,
			'label'     => (string) $label,
			'can_purge' => (bool) $can_purge,
		);
	}

	/** @internal Whether a detection list already contains an id. */
	private static function contains( array $caches, $id ) {
		foreach ( $caches as $cache ) {
			if ( isset( $cache['id'] ) && $id === $cache['id'] ) {
				return true;
			}
		}
		return false;
	}

	/** @internal Recursively sort associative keys while preserving list order. */
	private static function sort_keys( $value ) {
		if ( ! is_array( $value ) ) {
			return $value;
		}
		$keys = array_keys( $value );
		if ( $keys !== range( 0, count( $value ) - 1 ) ) {
			ksort( $value );
		}
		foreach ( $value as $key => $item ) {
			$value[ $key ] = self::sort_keys( $item );
		}
		return $value;
	}
}
