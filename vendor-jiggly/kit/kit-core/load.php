<?php
/**
 * kit-core loader. Loaded once by jiggly_kit_boot() for the newest V1 copy.
 *
 * @package Jiggly\Kit
 */

defined( 'ABSPATH' ) || exit;

if ( class_exists( '\Jiggly\Kit\V1\Kit', false ) ) {
	return;
}

require_once __DIR__ . '/class-fields.php';
require_once __DIR__ . '/class-ui.php';
require_once __DIR__ . '/class-notices.php';
require_once __DIR__ . '/class-uninstall.php';
require_once __DIR__ . '/class-abilities.php';
if ( is_readable( __DIR__ . '/class-position.php' ) ) {
	require_once __DIR__ . '/class-position.php'; // WordPress.org builds leave this file out (kit 1.13.30).
}
require_once __DIR__ . '/class-youtube.php';
require_once __DIR__ . '/class-kit.php';
if ( is_readable( __DIR__ . '/class-auto-updates.php' ) ) {
	require_once __DIR__ . '/class-auto-updates.php'; // WordPress.org builds leave this file out (kit 1.10.1).
}
require_once __DIR__ . '/class-cache.php';

\Jiggly\Kit\V1\Kit::init();
\Jiggly\Kit\V1\Notices::init();
\Jiggly\Kit\V1\Abilities::init();
\Jiggly\Kit\V1\Cache::init();

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once __DIR__ . '/class-cli.php';
	\WP_CLI::add_command( 'jiggly', '\Jiggly\Kit\V1\Cli' );
}
