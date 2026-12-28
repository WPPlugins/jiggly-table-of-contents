<?php
/**
 * Uninstall Jiggly Table of Contents.
 *
 * @package Jiggly\TableOfContents
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

// Another active Jiggly plugin may already have loaded the kit's Uninstall class (WordPress loads active plugins
// before running an uninstall), so load our bundled copy only when it is missing. Same contract major either way.
if ( ! class_exists( '\Jiggly\Kit\V1\Uninstall', false ) ) {
	require_once __DIR__ . '/vendor-jiggly/kit/kit-core/class-uninstall.php';
}
require_once __DIR__ . '/includes/uninstall-manifest.php';

// A waiting migration batch is not saved data, so it goes even when the settings are kept.
// Each site of a network has its own events.
if ( function_exists( 'is_multisite' ) && is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $jiggly_toc_blog_id ) {
		switch_to_blog( $jiggly_toc_blog_id );
		wp_clear_scheduled_hook( 'jiggly_toc_post_migration_batch' );
		restore_current_blog();
	}
} else {
	wp_clear_scheduled_hook( 'jiggly_toc_post_migration_batch' );
}

\Jiggly\Kit\V1\Uninstall::run( jiggly_toc_uninstall_manifest(), plugin_basename( __DIR__ . '/jiggly-table-of-contents.php' ) );
