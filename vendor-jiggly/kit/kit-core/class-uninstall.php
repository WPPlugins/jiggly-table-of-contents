<?php
/**
 * Uninstall helper (STEP-0-CONTRACTS 2.7).
 *
 * uninstall.php:  \Jiggly\Kit\V1\Uninstall::run( jiggly_dark_mode_uninstall_manifest(), plugin_basename( __FILE__ ) );
 *
 * Manifest keys: options, site_options, user_meta, post_meta, tables (without prefix), cron_hooks,
 * transients (exact names, or a prefix ending in "*", for example "myplugin_*"), and delete_setting => array( 'option' => main option, 'key' => setting id ). When
 * delete_setting is omitted, data is kept by default; when declared, data is removed only if that
 * setting is truthy (its default should be 0 = keep).
 *
 * uninstall.php runs without the plugin booted, so it requires this file directly
 * (vendor-jiggly/kit/kit-core/class-uninstall.php), never load.php, which would start the whole kit.
 *
 * @package Jiggly\Kit
 */

namespace Jiggly\Kit\V1;

defined( 'ABSPATH' ) || exit;

/**
 * Removes exactly what a plugin declared. Multisite-aware.
 */
class Uninstall {

	/**
	 * Kit's own per-user meta keys (mode and dismissed notices).
	 */
	const KIT_USER_META = array( 'jiggly_kit_mode', 'jiggly_kit_dismissed_notices', 'jiggly_kit_video_collapsed', 'jiggly_kit_cache_notice_hidden_until' );

	/**
	 * Kit's own site-level options, removed with the last Jiggly plugin (kit 1.13.1).
	 */
	const KIT_OPTIONS = array( 'jiggly_kit_first_seen' );

	/**
	 * Prefix of every kit transient (footprint, cache result, flash), removed with the last Jiggly plugin (kit 1.13.1).
	 */
	const KIT_TRANSIENT_PREFIX = 'jiggly_kit_';

	/**
	 * Kit's site-level Quick setup state option.
	 */
	const SETUP_STATE = 'jiggly_kit_setup_state';

	/**
	 * Kit's site-level plugin basename => plugin id map (populated when setup state is written).
	 */
	const PLUGIN_MAP = 'jiggly_kit_plugin_map';

	/**
	 * Run a manifest.
	 *
	 * @param array  $manifest        See file header. May include optional 'plugin_id' for setup-state cleanup.
	 * @param string $plugin_basename Optional plugin basename being uninstalled.
	 * @return bool True when data was removed, false when it was kept.
	 */
	public static function run( array $manifest, $plugin_basename = '' ) {
		$m = wp_parse_args(
			$manifest,
			array(
				'plugin_id'      => '',
				'options'        => array(),
				'site_options'   => array(),
				'user_meta'      => array(),
				'post_meta'      => array(),
				'tables'         => array(),
				'cron_hooks'     => array(),
				'transients'     => array(),
				'delete_setting' => null,
			)
		);

		$deleted     = false;
		$all_deleted = true;
		$is_last     = self::is_last_plugin( $plugin_basename );

		if ( is_multisite() ) {
			$sites = get_sites( array( 'fields' => 'ids', 'number' => 0 ) );
			foreach ( $sites as $blog_id ) {
				switch_to_blog( $blog_id );
				if ( self::wants_delete( $m['delete_setting'] ) ) {
					self::per_site( $m );
					self::cleanup_setup_state_current( (string) $m['plugin_id'], $is_last, $plugin_basename );
					$deleted = true;
				} else {
					$all_deleted = false;
				}
				restore_current_blog();
			}
			if ( empty( $sites ) ) {
				$all_deleted = false;
			}
		} elseif ( self::wants_delete( $m['delete_setting'] ) ) {
			self::per_site( $m );
			self::cleanup_setup_state_current( (string) $m['plugin_id'], $is_last, $plugin_basename );
			$deleted = true;
		} else {
			$all_deleted = false;
		}

		if ( $deleted && $all_deleted ) {
			foreach ( (array) $m['site_options'] as $opt ) {
				delete_site_option( $opt );
			}
			foreach ( (array) $m['user_meta'] as $key ) {
				delete_metadata( 'user', 0, $key, '', true );
			}
			if ( $is_last ) {
				self::delete_kit_user_meta();
			}
		}

		return $deleted;
	}

	/**
	 * Remove kit's Quick setup state when deleting data on uninstall.
	 * Deletes the entire option when the last Jiggly plugin is uninstalled;
	 * otherwise removes only this plugin's key (resolved from plugin_id, the
	 * stored plugin map, or the in-memory Kit registry).
	 *
	 * @param string $plugin_id       Plugin id.
	 * @param bool   $is_last         Whether this is the last Jiggly plugin.
	 * @param string $plugin_basename Optional plugin basename.
	 */
	public static function cleanup_setup_state( $plugin_id, $is_last, $plugin_basename = '' ) {
		if ( is_multisite() ) {
			foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $blog_id ) {
				switch_to_blog( $blog_id );
				self::cleanup_setup_state_current( $plugin_id, $is_last, $plugin_basename );
				restore_current_blog();
			}
		} else {
			self::cleanup_setup_state_current( $plugin_id, $is_last, $plugin_basename );
		}
	}

	/** Remove Quick setup state on the current site only. */
	private static function cleanup_setup_state_current( $plugin_id, $is_last, $plugin_basename ) {
		if ( $is_last ) {
			delete_option( self::SETUP_STATE );
			delete_option( self::PLUGIN_MAP );
			self::delete_kit_site_data();
			return;
		}
		$resolved_id = (string) $plugin_id;
		$map         = get_option( self::PLUGIN_MAP, array() );
		if ( '' === $resolved_id && '' !== $plugin_basename ) {
			if ( is_array( $map ) && ! empty( $map[ $plugin_basename ] ) ) {
				$resolved_id = (string) $map[ $plugin_basename ];
			} elseif ( class_exists( '\Jiggly\Kit\V1\Kit', false ) ) {
				foreach ( Kit::plugins() as $pid => $p ) {
					if ( ! empty( $p['file'] ) && plugin_basename( $p['file'] ) === $plugin_basename ) {
						$resolved_id = (string) $pid;
						break;
					}
				}
			}
		}
		if ( '' !== $resolved_id ) {
			$state = get_option( self::SETUP_STATE, array() );
			if ( is_array( $state ) && array_key_exists( $resolved_id, $state ) ) {
				unset( $state[ $resolved_id ] );
				if ( empty( $state ) ) {
					delete_option( self::SETUP_STATE );
				} else {
					update_option( self::SETUP_STATE, $state, false );
				}
			}
		}
		if ( '' !== $plugin_basename && is_array( $map ) && array_key_exists( $plugin_basename, $map ) ) {
			unset( $map[ $plugin_basename ] );
			if ( empty( $map ) ) {
				delete_option( self::PLUGIN_MAP );
			} else {
				update_option( self::PLUGIN_MAP, $map, false );
			}
		}
	}

	/**
	 * Remove kit's own per-user data if no other Jiggly plugin remains installed (CR-010).
	 *
	 * @param string $plugin_basename Plugin basename being uninstalled.
	 * @return bool True if kit user meta was deleted, false if another Jiggly plugin remains.
	 */
	public static function kit_cleanup_if_last( $plugin_basename = '' ) {
		if ( ! self::is_last_plugin( $plugin_basename ) ) {
			return false;
		}
		self::delete_kit_user_meta();
		return true;
	}

	/** Return whether no other installed plugin bundles kit-core. */
	private static function is_last_plugin( $plugin_basename = '' ) {
		if ( ! function_exists( 'get_plugins' ) && defined( 'ABSPATH' ) && is_readable( ABSPATH . 'wp-admin/includes/plugin.php' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		if ( function_exists( 'get_plugins' ) && defined( 'WP_PLUGIN_DIR' ) ) {
			foreach ( array_keys( get_plugins() ) as $basename ) {
				if ( '' !== $plugin_basename && $basename === $plugin_basename ) {
					continue;
				}
				$dir = dirname( WP_PLUGIN_DIR . '/' . $basename );
				if ( file_exists( $dir . '/vendor-jiggly/kit/register.php' ) ) {
					return false;
				}
			}
		}
		return true;
	}

	/** Delete the kit's own options and transients on the current site (last Jiggly plugin, delete path only). */
	private static function delete_kit_site_data() {
		global $wpdb;
		foreach ( self::KIT_OPTIONS as $opt ) {
			delete_option( $opt );
		}
		foreach ( array( '_transient_', '_transient_timeout_' ) as $row ) {
			$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE option_name LIKE %s', $wpdb->options, $wpdb->esc_like( $row . self::KIT_TRANSIENT_PREFIX ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- uninstall, no cache to keep.
		}
		if ( function_exists( 'wp_cache_supports' ) && wp_cache_supports( 'flush_group' ) ) {
			wp_cache_flush_group( 'transient' );
		}
	}

	/** Delete kit-owned user metadata once. */
	private static function delete_kit_user_meta() {
		foreach ( self::KIT_USER_META as $key ) {
			delete_metadata( 'user', 0, $key, '', true );
		}
	}

	/**
	 * Is deletion wanted on the current site?
	 *
	 * @param array|null $setting Current-site option and key.
	 * @return bool
	 */
	private static function wants_delete( $setting ) {
		if ( empty( $setting ) || empty( $setting['option'] ) || empty( $setting['key'] ) ) {
			return false;
		}
		$opt = get_option( $setting['option'], array() );
		return is_array( $opt ) && ! empty( $opt[ $setting['key'] ] );
	}

	/**
	 * Remove one site's data.
	 *
	 * @param array $m Manifest.
	 */
	private static function per_site( array $m ) {
		global $wpdb;
		foreach ( (array) $m['options'] as $opt ) {
			delete_option( $opt );
		}
		foreach ( (array) $m['transients'] as $t ) {
			$t = (string) $t;
			if ( '*' === substr( $t, -1 ) ) {
				// Prefix form ("myplugin_*"): every transient whose name starts with the prefix, plus its timeout row.
				$prefix = substr( $t, 0, -1 );
				if ( strlen( $prefix ) < 4 ) {
					continue; // Never a near-empty prefix that could match other plugins' transients.
				}
				foreach ( array( '_transient_', '_transient_timeout_' ) as $row ) {
					$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( $row . $prefix ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- uninstall, no cache to keep.
				}
				if ( function_exists( 'wp_cache_supports' ) && wp_cache_supports( 'flush_group' ) ) {
					wp_cache_flush_group( 'transient' );
				}
				continue;
			}
			delete_transient( $t );
		}
		foreach ( (array) $m['cron_hooks'] as $hook ) {
			wp_clear_scheduled_hook( $hook );
		}
		foreach ( (array) $m['post_meta'] as $key ) {
			delete_post_meta_by_key( $key );
		}
		foreach ( (array) $m['tables'] as $table ) {
			$table = preg_replace( '/[^A-Za-z0-9_]/', '', (string) $table );
			if ( '' !== $table ) {
				$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- uninstall cleanup.
			}
		}
	}
}
