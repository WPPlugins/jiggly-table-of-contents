<?php
/**
 * Uninstall manifest for Jiggly Table of Contents.
 *
 * @package Jiggly\TableOfContents
 */

defined( 'ABSPATH' ) || exit;

/**
 * Return the free uninstall manifest. Default is to keep data; the delete_data setting opts in.
 *
 * @return array
 */
function jiggly_toc_uninstall_manifest() {
	return array(
		'options'        => array( 'jiggly_toc_settings', 'widget_jiggly_toc_widget', 'widget_jiggly_toc_compact_widget', 'jiggly_toc_migration_backup', 'jiggly_toc_wizard_state', 'jiggly_toc_review_state', 'jiggly_toc_sitemap_cache_version', 'jiggly_toc_click_counts', 'jiggly_toc_post_migration', 'jiggly_toc_post_migration.lock', 'jiggly_toc_post_migration_state.lock' ),
		'transients'     => array( 'jiggly_toc_click_rate_*', 'jiggly_toc_click_ids_*', 'jiggly_toc_sitemap_*', 'jiggly_toc_import_*', 'jiggly_toc_migration_*', 'jiggly_toc_block_preview_*' ),
		'post_meta'      => array( '_jiggly_toc_disable', '_jiggly_toc_position', '_jiggly_toc_min_headings', '_jiggly_toc_title', '_jiggly_toc_collapsed', '_jiggly_toc_sticky', '_jiggly_toc_levels', '_jiggly_toc_exclude', '_jiggly_toc_linked', '_jiggly_toc_ids', '_jiggly_toc_paragraph', '_jiggly_toc_image', '_jiggly_toc_from_ezt','_jiggly_toc_from_lwp', '_jiggly_toc_block_migration_backup' ),
		'cron_hooks'     => array( 'jiggly_toc_post_migration_batch' ),
		'delete_setting' => array(
			'option' => 'jiggly_toc_settings',
			'key'    => 'delete_data',
		),
	);
}
