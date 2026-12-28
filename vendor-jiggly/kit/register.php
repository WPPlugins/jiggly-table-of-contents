<?php
/**
 * Jiggly kit version registry (STEP-0-CONTRACTS 2.1).
 *
 * Every bundled copy of the kit offers itself here; on plugins_loaded priority -100 the newest copy of
 * each major is loaded once and jiggly_kit_ready fires.
 *
 * @package Jiggly\Kit
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'jiggly_kit_register' ) ) {

	/**
	 * Offer a bundled kit copy.
	 *
	 * @param string $version Version of the bundled copy (read it from that copy's KIT_VERSION).
	 * @param string $path    Absolute path to the copy's kit folder (the one holding register.php).
	 */
	function jiggly_kit_register( $version, $path ) {
		if ( ! isset( $GLOBALS['jiggly_kit_offers'] ) || ! is_array( $GLOBALS['jiggly_kit_offers'] ) ) {
			$GLOBALS['jiggly_kit_offers'] = array();
		}
		$GLOBALS['jiggly_kit_offers'][] = array(
			'version' => (string) $version,
			'path'    => rtrim( (string) $path, '/' . chr( 92 ) ),
		);
	}

	/**
	 * Load the newest offered copy of each major once, then announce the kit.
	 */
	function jiggly_kit_boot() {
		if ( did_action( 'jiggly_kit_ready' ) ) {
			return;
		}
		$offers = isset( $GLOBALS['jiggly_kit_offers'] ) ? (array) $GLOBALS['jiggly_kit_offers'] : array();
		// WordPress.org builds leave kit-core/class-auto-updates.php out. When any offered copy is such a build,
		// only those copies compete, so a wordpress.org plugin never runs code from a copy that carries the
		// non-wordpress.org automatic update class (kit 1.13.9). Without a wordpress.org copy nothing changes.
		$wporg_offers = array();
		foreach ( $offers as $offer ) {
			if ( ! is_readable( $offer['path'] . '/kit-core/class-auto-updates.php' ) ) {
				$wporg_offers[] = $offer;
			}
		}
		if ( ! empty( $wporg_offers ) ) {
			$offers = $wporg_offers;
		}
		$newest = array(); // major => offer.
		foreach ( $offers as $offer ) {
			$major = (int) $offer['version'];
			if ( ! isset( $newest[ $major ] ) || version_compare( $offer['version'], $newest[ $major ]['version'], '>' ) ) {
				$newest[ $major ] = $offer;
			}
		}
		if ( empty( $newest ) ) {
			return;
		}
		ksort( $newest );
		foreach ( $newest as $offer ) {
			$loader = $offer['path'] . '/kit-core/load.php';
			if ( is_readable( $loader ) ) {
				require_once $loader;
			}
		}
		$GLOBALS['jiggly_kit_loaded'] = $newest;
		// Plugins bootstrap on this action and never earlier. The argument is the version of the newest V1 copy.
		$v1 = isset( $newest[1] ) ? $newest[1]['version'] : '';
		do_action( 'jiggly_kit_ready', $v1 );
	}

	add_action( 'plugins_loaded', 'jiggly_kit_boot', -100 );
}
