<?php
/**
 * Plugin bootstrap and kit registration for Jiggly Table of Contents.
 *
 * @package Jiggly\TableOfContents
 */

defined( 'ABSPATH' ) || exit;

/**
 * Boot Jiggly Table of Contents on jiggly_kit_ready (plugins_loaded). Nothing here translates: all settings
 * reads and registrations that need them wait for init.
 */
function jiggly_toc_boot() {
	Jiggly_Toc_Click_Tracking::hooks();
	Jiggly_Toc_Transfer::hooks();
	Jiggly_Toc_Migrate::hooks();
	Jiggly_Toc_Migrate_Posts::hooks();
	Jiggly_Toc_Block_Migration::hooks();
	Jiggly_Toc_Multilingual::hooks();
	Jiggly_Toc_Wizard::hooks();
	Jiggly_TOC_Review_Prompt::hooks();
	Jiggly_Toc_Preview::hooks();
	Jiggly_Toc_Sitemap::hooks();
	\Jiggly\Kit\V1\Kit::register_plugin(
		array(
			'id'           => 'table-of-contents',
			'file'         => JIGGLY_TOC_FILE,
			'version'      => JIGGLY_TOC_VERSION,
			'requires_kit' => '1.13.0',
			'name'         => 'jiggly_toc_menu_label',
			'tagline'      => 'jiggly_toc_tagline',
			'features'     => 'jiggly_toc_overview_features',
			'overview_video' => array(
				'mymedia'  => 'table-of-contents-overview',
				'poster'   => JIGGLY_TOC_URL . 'assets/overview-poster.jpg',
				'captions' => JIGGLY_TOC_URL . 'assets/overview.vtt',
			),
			'text_domain'  => 'jiggly-table-of-contents',
			'option'       => 'jiggly_toc_settings',
			'capability'   => 'jiggly_toc_capability',
			'tabs'         => 'jiggly_toc_tabs',
			'settings'     => 'jiggly_toc_settings_schema',
			'easy'         => array(
				'intro'    => 'jiggly_toc_easy_intro',
				'summary'  => 'jiggly_toc_easy_summary',
				'cards'    => 'jiggly_toc_easy_cards',
				'sanitize' => 'jiggly_toc_sanitize_easy',
			),
			'uninstall'    => 'jiggly_toc_uninstall_manifest',
		)
	);

	// Block, shortcodes and post meta translate or read settings, so they wait for init.
	add_action( 'init', 'jiggly_toc_init', 20 );
	add_action( 'init', array( 'Jiggly_Toc_Shortcode', 'register_compat' ), 99 );
	add_filter( 'render_block', array( 'Jiggly_Toc_Shortcode', 'render_compat_block' ), 10, 2 );
	add_action( 'widgets_init', array( 'Jiggly_Toc_Widget', 'register' ) );
	add_action( 'widgets_init', array( 'Jiggly_Toc_Compact_Widget', 'register' ) );
	// Themes that build excerpts from the stored content would print the tags as text in listings.
	add_action( 'the_post', array( 'Jiggly_Toc_Shortcode', 'clean_listing_post' ) );
	add_filter( 'content_pagination', array( 'Jiggly_Toc_Shortcode', 'clean_listing_pages' ), 10, 2 );
	add_filter( 'rank_math/researches/toc_plugins', 'jiggly_toc_rank_math_plugins' );
}

/**
 * Tell Rank Math that this is a table of contents plugin, so its content analysis counts the list.
 *
 * @param mixed $plugins Plugin names by plugin file.
 * @return array
 */
function jiggly_toc_rank_math_plugins( $plugins ) {
	$plugins = is_array( $plugins ) ? $plugins : array();

	$plugins[ plugin_basename( JIGGLY_TOC_FILE ) ] = 'Jiggly Table of Contents';
	return $plugins;
}

/**
 * Register the public pieces and, only when enabled, the front end hooks.
 */
function jiggly_toc_init() {
	Jiggly_Toc_Shortcode::register();
	Jiggly_Toc_Sitemap::register();
	Jiggly_Toc_Block::register();
	Jiggly_Toc_Metabox::register_meta();

	if ( is_admin() ) {
		Jiggly_Toc_Metabox::hooks();
		Jiggly_Toc_Classic::hooks();
	}
	if ( jiggly_toc_get( 'enabled' ) ) {
		Jiggly_Toc_Frontend::hooks();
	}
}
