<?php
/**
 * Classic editor toolbar button for Jiggly Table of Contents.
 *
 * @package Jiggly\TableOfContents
 */

defined( 'ABSPATH' ) || exit;

/**
 * Adds a TinyMCE button on post edit screens.
 */
class Jiggly_Toc_Classic {

	/**
	 * Add TinyMCE filters for users who can edit posts.
	 */
	public static function hooks() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return;
		}
		add_filter( 'mce_buttons', array( __CLASS__, 'buttons' ) );
		add_filter( 'mce_external_plugins', array( __CLASS__, 'plugins' ) );
	}

	/**
	 * Add the toolbar button on post edit screens.
	 *
	 * @param array $buttons Existing buttons.
	 * @return array
	 */
	public static function buttons( $buttons ) {
		if ( ! self::is_post_editor() ) {
			return $buttons;
		}
		$buttons[] = 'jiggly_toc';
		return $buttons;
	}

	/**
	 * Load the TinyMCE plugin and its translated label.
	 *
	 * @param array $plugins Existing TinyMCE plugins.
	 * @return array
	 */
	public static function plugins( $plugins ) {
		if ( ! self::is_post_editor() ) {
			return $plugins;
		}
		wp_register_script( 'jiggly-toc-classic-i18n', false, array(), JIGGLY_TOC_VERSION, true );
		wp_localize_script(
			'jiggly-toc-classic-i18n',
			'jigglyTocClassic',
			array( 'label' => __( 'Table of Contents', 'jiggly-table-of-contents' ) )
		);
		wp_enqueue_script( 'jiggly-toc-classic-i18n' );
		$plugins['jiggly_toc'] = JIGGLY_TOC_URL . 'assets/js/classic-button.js';
		return $plugins;
	}

	/**
	 * Whether the current screen edits a post type.
	 *
	 * @return bool
	 */
	protected static function is_post_editor() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		return is_object( $screen ) && isset( $screen->base ) && 'post' === $screen->base;
	}
}
