<?php
/**
 * Settings migration from other table of contents plugins.
 *
 * @package Jiggly\TableOfContents
 */

defined( 'ABSPATH' ) || exit;

/**
 * Detects settings saved by another plugin and migrates only settings with direct equivalents.
 */
class Jiggly_Toc_Migrate {

	const BACKUP_OPTION = 'jiggly_toc_migration_backup';
	const MAX_POSTS     = 100;

	/** Register the migration actions. */
	public static function hooks() {
		add_action( 'admin_post_jiggly_toc_migration_preview', array( __CLASS__, 'preview' ) );
		add_action( 'admin_post_jiggly_toc_migration_apply', array( __CLASS__, 'apply' ) );
		add_action( 'admin_post_jiggly_toc_migration_undo', array( __CLASS__, 'undo' ) );
	}

	/**
	 * Migration sources and their complete mapping definitions.
	 *
	 * A filtered source must use the same shape and provide an option reader through
	 * the options list. Transform names are methods on this class.
	 *
	 * @return array
	 */
	public static function sources() {
		$sources = array(
			'easy-table-of-contents' => array(
				'label'      => __( 'Easy Table of Contents', 'jiggly-table-of-contents' ),
				// Easy Table of Contents saves ez-toc-settings. The second name is read only when the first is absent.
				'options'          => array( 'ez-toc-settings' ),
				'fallback_options' => array( 'ezTOC_options' ),
				'plugin'     => 'easy-table-of-contents/easy-table-of-contents.php',
				'shortcodes' => array( 'ez-toc' ),
				'mappings'   => array(
					array( 'paths' => array( 'heading_text' ), 'label' => 'heading_text', 'target' => 'toc_title', 'transform' => 'text' ),
					array( 'paths' => array( 'position' ), 'label' => 'position', 'target' => 'insert_position', 'transform' => 'easy_position' ),
					array( 'paths' => array( 'custom_para_number' ), 'label' => 'custom_para_number', 'target' => 'insert_paragraph_count', 'transform' => 'easy_paragraph_count' ),
					array( 'paths' => array( 'custom_img_number', 'position' ), 'label' => 'custom_img_number', 'target' => 'insert_image_count', 'transform' => 'easy_image_count' ),
					array( 'paths' => array( 'start' ), 'label' => 'start', 'target' => 'min_headings', 'transform' => 'integer' ),
					array( 'paths' => array( 'visibility_hide_by_default' ), 'label' => 'visibility_hide_by_default', 'target' => 'default_open', 'transform' => 'easy_open' ),
					array( 'paths' => array( 'smooth_scroll' ), 'label' => 'smooth_scroll', 'target' => 'smooth_scroll', 'transform' => 'boolean' ),
					array( 'paths' => array( 'smooth_scroll_offset' ), 'label' => 'smooth_scroll_offset', 'target' => 'scroll_offset', 'transform' => 'integer' ),
					array( 'paths' => array( 'mobile_smooth_scroll_offset' ), 'label' => 'mobile_smooth_scroll_offset', 'target' => 'mobile_scroll_offset', 'transform' => 'integer' ),
					array( 'paths' => array( 'heading_levels' ), 'label' => 'heading_levels', 'target' => 'heading_levels', 'transform' => 'levels' ),
					array( 'paths' => array( 'exclude' ), 'label' => 'exclude', 'target' => 'skip_heading_text', 'transform' => 'text_rules' ),
					array( 'paths' => array( 'counter' ), 'label' => 'counter', 'target' => 'numbered', 'transform' => 'easy_numbering', 'note' => 'numbering_style' ),
					array( 'paths' => array( 'show_hierarchy' ), 'label' => 'show_hierarchy', 'target' => 'list_flat', 'transform' => 'inverse_boolean' ),
					array( 'paths' => array( 'toc_columns' ), 'label' => 'toc_columns', 'target' => 'columns', 'transform' => 'easy_columns' ),
					array( 'paths' => array( 'wrapping' ), 'label' => 'wrapping', 'target' => 'toc_align', 'transform' => 'easy_align' ),
					array( 'paths' => array( 'nofollow_toc_links' ), 'label' => 'nofollow_toc_links', 'target' => 'nofollow_links', 'transform' => 'boolean' ),
					array( 'paths' => array( 'width' ), 'label' => 'width', 'target' => 'max_width', 'transform' => 'easy_width' ),
					array( 'paths' => array( 'theme' ), 'label' => 'theme', 'target' => 'theme_preset', 'transform' => 'easy_theme' ),
				),
			),
			'joli-table-of-contents' => array(
				'label'      => __( 'Joli Table Of Contents', 'jiggly-table-of-contents' ),
				// Joli Table Of Contents 2 and later saves one flat array.
				'options'    => array( 'joli_table_of_contents_settings' ),
				'shortcodes' => array( 'joli-toc' ),
				'blocks'     => array( 'wpjoli/joli-table-of-contents' ),
				'mappings'   => array(
					array( 'paths' => array( 'position_auto', 'auto_insert_post_types' ), 'label' => 'position_auto', 'target' => 'insert_position', 'transform' => 'joli_position' ),
					array( 'paths' => array( 'toc_title' ), 'label' => 'toc_title', 'target' => 'toc_title', 'transform' => 'text' ),
					array( 'paths' => array( 'headings_depth' ), 'label' => 'headings_depth', 'target' => 'heading_levels', 'transform' => 'levels' ),
					array( 'paths' => array( 'min_headings' ), 'label' => 'min_headings', 'target' => 'min_headings', 'transform' => 'integer' ),
					array( 'paths' => array( 'fold_on_load' ), 'label' => 'fold_on_load', 'target' => 'default_open', 'transform' => 'joli_open' ),
					array( 'paths' => array( 'fold_on_load' ), 'label' => 'fold_on_load', 'target' => 'collapse_mobile', 'transform' => 'joli_mobile_fold' ),
					array( 'paths' => array( 'numeration_type' ), 'label' => 'numeration_type', 'target' => 'numbered', 'transform' => 'joli_numbering', 'note' => 'numbering_style' ),
					array( 'paths' => array( 'numeration_type' ), 'label' => 'numeration_type', 'target' => 'number_format', 'transform' => 'jiggly_digits' ),
					array( 'paths' => array( 'hierarchy_offset' ), 'label' => 'hierarchy_offset', 'target' => 'list_flat', 'transform' => 'joli_flat' ),
					array( 'paths' => array( 'smooth_scroll' ), 'label' => 'smooth_scroll', 'target' => 'smooth_scroll', 'transform' => 'boolean' ),
					array( 'paths' => array( 'jump_to_offset' ), 'label' => 'jump_to_offset', 'target' => 'scroll_offset', 'transform' => 'joli_pixels' ),
					array( 'paths' => array( 'jump_to_offset_mobile' ), 'label' => 'jump_to_offset_mobile', 'target' => 'mobile_scroll_offset', 'transform' => 'joli_pixels' ),
					array( 'paths' => array( 'skip_h_by_text' ), 'label' => 'skip_h_by_text', 'target' => 'skip_heading_text', 'transform' => 'text' ),
					array( 'paths' => array( 'skip_h_by_class' ), 'label' => 'skip_h_by_class', 'target' => 'exclude_classes', 'transform' => 'joli_classes' ),
					array( 'paths' => array( 'toc_width_incontent' ), 'label' => 'toc_width_incontent', 'target' => 'toc_width', 'transform' => 'joli_width' ),
					array( 'paths' => array( 'toc_max_width' ), 'label' => 'toc_max_width', 'target' => 'max_width', 'transform' => 'joli_pixels' ),
					array( 'paths' => array( 'toc_alignment' ), 'label' => 'toc_alignment', 'target' => 'toc_align', 'transform' => 'joli_align' ),
					array( 'paths' => array( 'toc_background_color' ), 'label' => 'toc_background_color', 'target' => 'bg_color', 'transform' => 'hex_color' ),
					array( 'paths' => array( 'toc_border_color' ), 'label' => 'toc_border_color', 'target' => 'border_color', 'transform' => 'hex_color' ),
					array( 'paths' => array( 'headings_link_color' ), 'label' => 'headings_link_color', 'target' => 'link_color', 'transform' => 'hex_color' ),
					array( 'paths' => array( 'numeration_color' ), 'label' => 'numeration_color', 'target' => 'number_color', 'transform' => 'hex_color' ),
					array( 'paths' => array( 'toc_title_color' ), 'label' => 'toc_title_color', 'target' => 'title_color', 'transform' => 'hex_color' ),
					array( 'paths' => array( 'headings_link_color_hover' ), 'label' => 'headings_link_color_hover', 'target' => 'hover_color', 'transform' => 'hex_color' ),
					array( 'paths' => array( 'toc_title_font_size' ), 'label' => 'toc_title_font_size', 'target' => 'title_font_size', 'transform' => 'joli_pixels' ),
					array( 'paths' => array( 'toc_title_font_weight' ), 'label' => 'toc_title_font_weight', 'target' => 'title_font_weight', 'transform' => 'joli_weight' ),
					array( 'paths' => array( 'headings_link_font_size' ), 'label' => 'headings_link_font_size', 'target' => 'item_font_size', 'transform' => 'joli_pixels' ),
					array( 'paths' => array( 'headings_link_font_weight' ), 'label' => 'headings_link_font_weight', 'target' => 'item_font_weight', 'transform' => 'joli_weight' ),
				),
			),
			'luckywp-table-of-contents' => array(
				'label'      => __( 'LuckyWP Table of Contents', 'jiggly-table-of-contents' ),
				'options'    => array( 'lwptoc_general', 'lwptoc_autoInsert', 'lwptoc_misc', 'lwptoc_appearance' ),
				'plugin'     => 'luckywp-table-of-contents/luckywp-table-of-contents.php',
				'shortcodes' => array( 'lwptoc' ),
				'mappings'   => array(
					array( 'paths' => array( 'general.title' ), 'label' => 'general.title', 'target' => 'toc_title', 'transform' => 'text' ),
					array( 'paths' => array( 'general.hideItems' ), 'label' => 'general.hideItems', 'target' => 'default_open', 'transform' => 'lucky_open' ),
					array( 'paths' => array( 'general.min' ), 'label' => 'general.min', 'target' => 'min_headings', 'transform' => 'integer' ),
					array( 'paths' => array( 'general.numeration' ), 'label' => 'general.numeration', 'target' => 'numbered', 'transform' => 'lucky_numbering', 'note' => 'numbering_style' ),
					array( 'paths' => array( 'general.smoothScroll' ), 'label' => 'general.smoothScroll', 'target' => 'smooth_scroll', 'transform' => 'boolean' ),
					array( 'paths' => array( 'general.smoothScrollOffset' ), 'label' => 'general.smoothScrollOffset', 'target' => 'scroll_offset', 'transform' => 'integer' ),
					array( 'paths' => array( 'autoInsert.position' ), 'label' => 'autoInsert.position', 'target' => 'insert_position', 'transform' => 'lucky_position' ),
					array( 'paths' => array( 'misc.skipHeadingText' ), 'label' => 'misc.skipHeadingText', 'target' => 'skip_heading_text', 'transform' => 'text_rules' ),
					array( 'paths' => array( 'general.hierarchical' ), 'label' => 'general.hierarchical', 'target' => 'list_flat', 'transform' => 'inverse_boolean' ),
					array( 'paths' => array( 'misc.useNofollow' ), 'label' => 'misc.useNofollow', 'target' => 'nofollow_links', 'transform' => 'boolean' ),
				),
			),
		);

		/**
		 * Extend or adjust supported settings migration sources.
		 *
		 * @param array $sources Migration source definitions.
		 */
		$sources = apply_filters( 'jiggly_toc_migration_sources', $sources );
		return is_array( $sources ) ? $sources : array();
	}

	/**
	 * Read source options without loading or calling the other plugin's code.
	 *
	 * @param array $source Source definition.
	 * @return array{exists:bool,values:array,display:array}
	 */
	public static function read_source( array $source ) {
		$exists = false;
		$values  = array();
		$display = array();
		foreach ( array( 'options', 'fallback_options' ) as $list ) {
			foreach ( isset( $source[ $list ] ) && is_array( $source[ $list ] ) ? $source[ $list ] : array() as $option_name ) {
				$sentinel = '__jiggly_toc_missing_' . $option_name;
				$value    = get_option( $option_name, $sentinel );
				if ( $sentinel === $value ) {
					continue;
				}
				$exists = true;
				if ( is_array( $value ) ) {
					$prefix = 0 === strpos( (string) $option_name, 'lwptoc_' ) ? substr( (string) $option_name, 7 ) : '';
					self::flatten( $value, '', $prefix, $values, $display );
				} else {
					$values[ $option_name ]  = $value;
					$display[ $option_name ] = $value;
				}
			}
			if ( $exists ) {
				break;
			}
		}
		return array( 'exists' => $exists, 'values' => $values, 'display' => $display );
	}

	/** Return detected sources keyed by source id. */
	public static function detected_sources() {
		$detected = array();
		foreach ( self::sources() as $id => $source ) {
			if ( is_array( $source ) && ( self::read_source( $source )['exists'] || self::used_without_settings( $id, $source ) ) ) {
				$detected[ $id ] = $source;
			}
		}
		return $detected;
	}

	/**
	 * A plugin whose settings were never saved still counts when it is active or left choices on posts.
	 *
	 * @param string $source_id Source id.
	 * @param array  $source    Source definition.
	 * @return bool
	 */
	protected static function used_without_settings( $source_id, array $source ) {
		if ( ! Jiggly_Toc_Migrate_Posts::supports( $source_id ) ) {
			return false;
		}
		if ( isset( $source['plugin'] ) && in_array( $source['plugin'], (array) get_option( 'active_plugins', array() ), true ) ) {
			return true;
		}
		return Jiggly_Toc_Migrate_Posts::pending_count( $source_id ) > 0;
	}

	/**
	 * Propose the anchor format that keeps links to headings working. Nothing is proposed once the anchor
	 * settings here differ from their defaults.
	 *
	 * @param string $source_id Source id.
	 * @param array  $values    Stored source values.
	 * @param array  $current   Current settings.
	 * @param array  $raw       Mapped settings (by reference).
	 * @param array  $used      Used source keys (by reference).
	 * @param array  $row_meta  Preview row details (by reference).
	 */
	protected static function add_anchor_format( $source_id, array $values, array $current, array &$raw, array &$used, array &$row_meta ) {
		if ( ! Jiggly_Toc_Migrate_Posts::supports( $source_id ) ) {
			return;
		}
		$format = isset( $current['anchor_format'] ) ? (string) $current['anchor_format'] : 'readable';
		if ( 'readable' !== $format || ( isset( $current['lowercase_ids'] ) && ! $current['lowercase_ids'] ) ) {
			return;
		}
		$value = static function ( $key ) use ( $values ) {
			return isset( $values[ $key ] ) ? $values[ $key ] : '';
		};
		if ( 'easy-table-of-contents' === $source_id ) {
			$keys      = array( 'hyphenate', 'lowercase' );
			$format    = 1 === self::transform_boolean( $value( 'hyphenate' ) ) ? 'ezt_hyphen' : 'ezt_underscore';
			$format_id = 'hyphenate';
			$lower_id  = 'lowercase';
		} else {
			$keys   = array( 'misc.hashFormat', 'misc.hashReplaceUnderlinesToDashes', 'misc.hashConvertToLowercase' );
			$suffix = 1 === self::transform_boolean( $value( 'misc.hashReplaceUnderlinesToDashes' ) ) ? 'hyphen' : '';
			if ( 'counter' === $value( 'misc.hashFormat' ) ) {
				$format = 'lwp_counter';
			} elseif ( 'asheadingwotransliterate' === $value( 'misc.hashFormat' ) ) {
				$format = '' === $suffix ? 'lwp_native' : 'lwp_native_hyphen';
			} else {
				$format = '' === $suffix ? 'lwp_underscore' : 'lwp_hyphen';
			}
			$format_id = 'misc.hashFormat';
			$lower_id  = 'misc.hashConvertToLowercase';
		}
		// A saved value that cannot be read is not guessed at.
		foreach ( $keys as $key ) {
			if ( ! is_scalar( $value( $key ) ) ) {
				return;
			}
		}
		$used                      = array_merge( $used, $keys );
		$raw['anchor_format']      = $format;
		$raw['lowercase_ids']      = 1 === self::transform_boolean( $value( $lower_id ) ) ? 1 : 0;
		$row_meta['anchor_format'] = array(
			'rival_key'   => $format_id,
			'rival_value' => $value( $format_id ),
			'note'        => 'old_links',
		);
		$row_meta['lowercase_ids'] = array(
			'rival_key'   => $lower_id,
			'rival_value' => $value( $lower_id ),
			'note'        => '',
		);
	}

	/**
	 * Build a sanitized migration preview without writing anything.
	 *
	 * @param string     $source_id Source id.
	 * @param array|null $current   Current settings for tests or null to read them.
	 * @return array|WP_Error
	 */
	public static function build_preview( $source_id, $current = null ) {
		$sources = self::sources();
		if ( ! isset( $sources[ $source_id ] ) || ! is_array( $sources[ $source_id ] ) ) {
			return new WP_Error( 'jiggly_toc_migration_source', __( 'The migration source is not available.', 'jiggly-table-of-contents' ) );
		}
		$stored = self::read_source( $sources[ $source_id ] );
		if ( ! $stored['exists'] && ! self::used_without_settings( $source_id, $sources[ $source_id ] ) ) {
			return new WP_Error( 'jiggly_toc_migration_missing', __( 'No saved settings were found for this migration source.', 'jiggly-table-of-contents' ) );
		}

		$current  = is_array( $current ) ? $current : jiggly_toc_get();
		$raw      = array();
		$used     = array();
		$row_meta = array();
		foreach ( isset( $sources[ $source_id ]['mappings'] ) && is_array( $sources[ $source_id ]['mappings'] ) ? $sources[ $source_id ]['mappings'] : array() as $mapping ) {
			$found = self::first_value( $stored['values'], isset( $mapping['paths'] ) ? (array) $mapping['paths'] : array() );
			if ( ! $found['found'] ) {
				continue;
			}
			$transform = isset( $mapping['transform'] ) ? (string) $mapping['transform'] : 'text';
			$after_raw = is_callable( array( __CLASS__, 'transform_' . $transform ) ) ? call_user_func( array( __CLASS__, 'transform_' . $transform ), $found['value'], $stored['values'] ) : null;
			if ( null === $after_raw || ! isset( $mapping['target'] ) ) {
				continue;
			}
			$used[]              = $found['path'];
			$target             = (string) $mapping['target'];
			$raw[ $target ]     = $after_raw;
			$row_meta[ $target ] = array(
				'rival_key'   => isset( $mapping['label'] ) ? (string) $mapping['label'] : $found['path'],
				// With no image number saved, the position row stands in and the other plugin uses the first image.
				'rival_value' => 'easy_image_count' === $transform && 'position' === $found['path'] ? 1 : $found['value'],
				'note'        => isset( $mapping['note'] ) ? (string) $mapping['note'] : '',
			);
			if ( 'easy_width' === $transform && 'custom' === strtolower( trim( (string) $found['value'] ) ) ) {
				$used[] = 'width_custom';
				$used[] = 'width_custom_units';
			}
			if ( 'easy_position' === $transform && 0 === strpos( (string) $after_raw, 'float_' ) ) {
				$used[] = 'wrapping';
			}
		}

		if ( 'luckywp-table-of-contents' === $source_id ) {
			self::add_lucky_levels( $stored['values'], $raw, $used, $row_meta );
			self::add_lucky_look( $stored['values'], $raw, $used, $row_meta );
		} elseif ( 'easy-table-of-contents' === $source_id ) {
			self::add_easy_look( $stored['values'], $raw, $used, $row_meta );
		}

		// Saved anchor settings say what was used. An active plugin, or choices on posts, means its defaults were in use.
		$anchor_keys = array( 'hyphenate', 'lowercase', 'misc.hashFormat', 'misc.hashReplaceUnderlinesToDashes', 'misc.hashConvertToLowercase' );
		if ( array_intersect( $anchor_keys, array_keys( $stored['values'] ) ) || self::used_without_settings( $source_id, $sources[ $source_id ] ) ) {
			self::add_anchor_format( $source_id, $stored['values'], $current, $raw, $used, $row_meta );
		}

		$settings = Jiggly_Toc_Transfer::sanitize_settings( $raw );
		$schema   = jiggly_toc_settings_schema();
		$rows     = array();
		foreach ( $settings as $target => $value ) {
			$rows[] = array(
				'rival_key'   => $row_meta[ $target ]['rival_key'],
				'rival_value' => $row_meta[ $target ]['rival_value'],
				'target'      => $target,
				'target_label' => isset( $schema[ $target ]['label'] ) ? $schema[ $target ]['label'] : $target,
				'current'     => array_key_exists( $target, $current ) ? $current[ $target ] : null,
				'after'       => $value,
				'note'        => self::row_note( $row_meta[ $target ]['note'], $value ),
			);
		}

		$skipped = array();
		foreach ( $stored['display'] as $key => $value ) {
			// Joli saves every field it has, so its empty ones would bury the settings that matter.
			if ( 'joli-table-of-contents' === $source_id && ( '' === $value || array() === $value ) ) {
				continue;
			}
			if ( ! in_array( $key, $used, true ) ) {
				$skipped[] = array( 'key' => $key, 'reason' => self::skip_reason( $source_id, $key, $value ) );
			}
		}
		if ( 'joli-table-of-contents' === $source_id ) {
			$skipped = array_merge( $skipped, self::joli_type_rows() );
		}
		usort( $skipped, array( __CLASS__, 'sort_skipped' ) );

		return array(
			'source'          => $source_id,
			'label'           => isset( $sources[ $source_id ]['label'] ) ? $sources[ $source_id ]['label'] : $source_id,
			'settings'        => $settings,
			'rows'            => $rows,
			'skipped'         => $skipped,
			'shortcode_count' => self::shortcode_count(
				isset( $sources[ $source_id ]['shortcodes'] ) ? (array) $sources[ $source_id ]['shortcodes'] : array(),
				isset( $sources[ $source_id ]['blocks'] ) ? (array) $sources[ $source_id ]['blocks'] : array()
			),
			'has_blocks'      => ! empty( $sources[ $source_id ]['blocks'] ),
			'post_count'      => Jiggly_Toc_Migrate_Posts::pending_count( $source_id ),
		);
	}

	/**
	 * Skipped rows for the settings Joli can save separately for one content type.
	 *
	 * @return array
	 */
	protected static function joli_type_rows() {
		$rows = array();
		foreach ( array_keys( (array) get_post_types() ) as $type ) {
			$option = 'joli_table_of_contents_settings_' . $type;
			$saved  = get_option( $option, false );
			if ( ! empty( $saved ) ) {
				$rows[] = array(
					'key'    => $option,
					'reason' => __( 'Settings for one content type are not migrated. Only the main Joli settings are read.', 'jiggly-table-of-contents' ),
				);
			}
		}
		return $rows;
	}

	/** Render the migration section in the settings page. */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$detected = self::detected_sources();
		$backup   = get_option( self::BACKUP_OPTION, false );
		$can_undo = is_array( $backup ) || Jiggly_Toc_Migrate_Posts::has_copied();
		if ( empty( $detected ) && ! $can_undo ) {
			return;
		}
		$action = admin_url( 'admin-post.php' );
		echo '<div class="jiggly-toc-migration">';
		$migrated = isset( $_GET['jiggly_toc_migrated'] ) ? sanitize_key( wp_unslash( $_GET['jiggly_toc_migrated'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only result flag from a nonce-protected action.
		$undone = isset( $_GET['jiggly_toc_migration_undone'] ) ? sanitize_key( wp_unslash( $_GET['jiggly_toc_migration_undone'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only result flag from a nonce-protected action.
		if ( '1' === $migrated ) {
			echo '<div class="notice notice-success inline"><p>' . esc_html__( 'Settings migrated.', 'jiggly-table-of-contents' ) . '</p></div>';
		}
		if ( '1' === $undone ) {
			echo '<div class="notice notice-success inline"><p>' . esc_html__( 'The last migration was undone.', 'jiggly-table-of-contents' ) . '</p></div>';
		}
		echo '<p>' . esc_html__( 'Preview saved settings from another table of contents plugin before applying any changes.', 'jiggly-table-of-contents' ) . '</p>';
		if ( ! empty( $detected ) ) {
			wp_nonce_field( 'jiggly_toc_migration_preview', 'jiggly_toc_migration_nonce' );
			echo '<p><label for="jiggly-toc-migration-source"><strong>' . esc_html__( 'Saved settings source', 'jiggly-table-of-contents' ) . '</strong></label><br>';
			echo '<select id="jiggly-toc-migration-source" name="jiggly_toc_migration_source">';
			foreach ( $detected as $id => $source ) {
				echo '<option value="' . esc_attr( $id ) . '">' . esc_html( isset( $source['label'] ) ? $source['label'] : $id ) . '</option>';
			}
			echo '</select></p>';
			echo '<p><button type="submit" class="button" name="action" value="jiggly_toc_migration_preview" formaction="' . esc_url( $action ) . '" formmethod="post">' . esc_html__( 'Preview migration', 'jiggly-table-of-contents' ) . '</button></p>';
		}
		self::render_preview();
		Jiggly_Toc_Migrate_Posts::render_progress();
		if ( $can_undo ) {
			wp_nonce_field( 'jiggly_toc_migration_undo', 'jiggly_toc_migration_undo_nonce' );
			echo '<p><button type="submit" class="button" name="action" value="jiggly_toc_migration_undo" formaction="' . esc_url( $action ) . '" formmethod="post">' . esc_html__( 'Undo last migration', 'jiggly-table-of-contents' ) . '</button></p>';
		}
		echo '</div>';
	}

	/** Custom settings rows store no value. */
	public static function sanitize_row() {
		return '';
	}

	/** Create the migration preview and redirect back to settings. */
	public static function preview() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to migrate these settings.', 'jiggly-table-of-contents' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'jiggly_toc_migration_preview', 'jiggly_toc_migration_nonce' );
		self::authorize_or_die( 'jiggly_toc_migration_preview', 'jiggly_toc_migration_nonce' );
		$source  = isset( $_POST['jiggly_toc_migration_source'] ) ? sanitize_key( wp_unslash( $_POST['jiggly_toc_migration_source'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce checked by authorize_or_die() above.
		$preview = self::build_preview( $source );
		if ( is_wp_error( $preview ) ) {
			wp_die( esc_html( $preview->get_error_message() ), '', array( 'response' => 400 ) );
		}
		$token  = strtolower( wp_generate_password( 20, false, false ) );
		$return = wp_get_referer();
		$return = $return ? $return : admin_url( 'admin.php' );
		$preview['return'] = $return;
		set_transient( self::transient_key( $token ), $preview, 10 * MINUTE_IN_SECONDS );
		wp_safe_redirect( add_query_arg( 'jiggly_toc_migration_preview', $token, $return ) );
		exit;
	}

	/** Apply the sanitized values from a confirmed preview. */
	public static function apply() {
		$token = isset( $_POST['jiggly_toc_migration_token'] ) ? sanitize_key( wp_unslash( $_POST['jiggly_toc_migration_token'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- The token names the nonce action, which authorize_or_die() verifies on the next line.
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to migrate these settings.', 'jiggly-table-of-contents' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'jiggly_toc_migration_apply_' . $token, 'jiggly_toc_migration_apply_nonce' );
		self::authorize_or_die( 'jiggly_toc_migration_apply_' . $token, 'jiggly_toc_migration_apply_nonce' );
		$pending = get_transient( self::transient_key( $token ) );
		if ( ! is_array( $pending ) || ! isset( $pending['settings'] ) || ! is_array( $pending['settings'] ) ) {
			wp_die( esc_html__( 'This migration preview has expired. Preview the settings again.', 'jiggly-table-of-contents' ), '', array( 'response' => 400 ) );
		}
		self::apply_settings( $pending['settings'], isset( $pending['source'] ) ? (string) $pending['source'] : '', ! empty( $pending['post_count'] ) );
		// Settings first: the per-post copy compares each choice with the settings now in force.
		if ( ! empty( $pending['post_count'] ) && isset( $pending['source'] ) ) {
			Jiggly_Toc_Migrate_Posts::start( 'copy', (string) $pending['source'] );
		}
		delete_transient( self::transient_key( $token ) );
		$return = isset( $pending['return'] ) && is_string( $pending['return'] ) ? $pending['return'] : admin_url( 'admin.php' );
		wp_safe_redirect( add_query_arg( 'jiggly_toc_migrated', '1', remove_query_arg( 'jiggly_toc_migration_preview', $return ) ) );
		exit;
	}

	/** Restore the one-step migration backup. */
	public static function undo() {
		self::authorize_or_die( 'jiggly_toc_migration_undo', 'jiggly_toc_migration_undo_nonce' );
		self::undo_last();
		$return = wp_get_referer();
		$return = $return ? $return : admin_url( 'admin.php' );
		wp_safe_redirect( add_query_arg( 'jiggly_toc_migration_undone', '1', remove_query_arg( 'jiggly_toc_migration_preview', $return ) ) );
		exit;
	}

	/** Restore the settings and remove the post choices of the last migration. */
	public static function undo_last() {
		$backup = get_option( self::BACKUP_OPTION, false );
		$source = is_array( $backup ) && isset( $backup['source'] ) ? (string) $backup['source'] : '';
		self::undo_settings();
		// Only the choices of the migration being undone are removed. A further undo removes older ones.
		// A known source that stores no post choices copied none, so the choices of other sources stay.
		if ( '' === $source || Jiggly_Toc_Migrate_Posts::supports( $source ) ) {
			Jiggly_Toc_Migrate_Posts::start( 'undo', $source );
		}
	}

	/**
	 * Write only sanitized mapped keys and save the previous complete option.
	 *
	 * @param array  $settings  Sanitized mapped settings.
	 * @param string $source_id Source the values come from.
	 * @param bool   $has_posts Whether choices on single posts are copied too.
	 * @return bool
	 */
	public static function apply_settings( array $settings, $source_id = '', $has_posts = false ) {
		$settings = Jiggly_Toc_Transfer::sanitize_settings( $settings );
		if ( empty( $settings ) ) {
			return false;
		}
		$sentinel = '__jiggly_toc_settings_missing__';
		$previous = get_option( 'jiggly_toc_settings', $sentinel );
		$exists   = $sentinel !== $previous;
		$previous = is_array( $previous ) ? $previous : array();
		// Applying the same values again must not replace the backup with the already migrated settings.
		$backup = get_option( self::BACKUP_OPTION, false );
		if ( $exists && array_merge( $previous, $settings ) == $previous && is_array( $backup ) ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- Stored numbers may be strings.
			// Post choices are about to be copied, so undo has to know which source they come from.
			if ( $has_posts && ( ! isset( $backup['source'] ) || $backup['source'] !== $source_id ) ) {
				$backup['source'] = $source_id;
				update_option( self::BACKUP_OPTION, $backup, false );
			}
			return true;
		}
		update_option( self::BACKUP_OPTION, array( 'exists' => $exists, 'settings' => $previous, 'source' => $source_id ), false );
		update_option( 'jiggly_toc_settings', array_merge( $previous, $settings ), false );
		return true;
	}

	/** Restore and consume the one-step backup. */
	public static function undo_settings() {
		$backup = get_option( self::BACKUP_OPTION, false );
		if ( ! is_array( $backup ) || ! isset( $backup['settings'] ) || ! is_array( $backup['settings'] ) ) {
			return false;
		}
		if ( ! empty( $backup['exists'] ) ) {
			// The settings sanitizer keeps the stored value of any key that is not sent, so every key that was not
			// stored before the migration is sent with its default.
			update_option( 'jiggly_toc_settings', array_merge( jiggly_toc_defaults(), $backup['settings'] ), false );
		} else {
			delete_option( 'jiggly_toc_settings' );
		}
		delete_option( self::BACKUP_OPTION );
		return true;
	}

	/** Testable capability and nonce check used by every migration action. */
	public static function request_is_authorized( $action, $field ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return false;
		}
		$nonce = isset( $_POST[ $field ] ) && is_scalar( $_POST[ $field ] ) ? sanitize_text_field( wp_unslash( $_POST[ $field ] ) ) : '';
		return '' !== $nonce && false !== wp_verify_nonce( $nonce, $action );
	}

	/** Render the table for a short-lived preview. */
	protected static function render_preview() {
		$token = isset( $_GET['jiggly_toc_migration_preview'] ) ? sanitize_key( wp_unslash( $_GET['jiggly_toc_migration_preview'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only token for a short-lived preview owned by this user.
		if ( '' === $token ) {
			return;
		}
		$pending = get_transient( self::transient_key( $token ) );
		if ( ! is_array( $pending ) || ! isset( $pending['rows'], $pending['settings'] ) ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html__( 'This migration preview has expired. Preview the settings again.', 'jiggly-table-of-contents' ) . '</p></div>';
			return;
		}
		echo '<h3>' . esc_html__( 'Migration preview', 'jiggly-table-of-contents' ) . ': ' . esc_html( $pending['label'] ) . '</h3>';
		if ( empty( $pending['rows'] ) ) {
			echo '<p>' . esc_html__( 'No compatible settings were found.', 'jiggly-table-of-contents' ) . '</p>';
		} else {
			echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Other plugin setting','jiggly-table-of-contents' ) . '</th><th>' . esc_html__( 'Your value now', 'jiggly-table-of-contents' ) . '</th><th>' . esc_html__( 'Value after migration', 'jiggly-table-of-contents' ) . '</th></tr></thead><tbody>';
			foreach ( $pending['rows'] as $row ) {
				$note = ! empty( $row['note'] ) ? '<br><small>' . esc_html( $row['note'] ) . '</small>' : '';
				echo '<tr><td><code>' . esc_html( $row['rival_key'] ) . '</code><br>' . esc_html( self::display_value( $row['rival_value'] ) ) . '</td><td>' . esc_html( self::display_value( $row['current'] ) ) . '</td><td><strong>' . esc_html( self::display_value( $row['after'] ) ) . '</strong><br><small>' . esc_html( $row['target_label'] ) . '</small>' . $note . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $note is escaped above.
			}
			echo '</tbody></table>';
		}
		if ( ! empty( $pending['skipped'] ) ) {
			echo '<p><strong>' . esc_html__( 'Skipped settings:', 'jiggly-table-of-contents' ) . '</strong></p><ul class="ul-disc">';
			foreach ( $pending['skipped'] as $skipped ) {
				if ( ! is_array( $skipped ) || ! isset( $skipped['key'], $skipped['reason'] ) ) {
					continue;
				}
				echo '<li><code>' . esc_html( $skipped['key'] ) . '</code>: ' . esc_html( $skipped['reason'] ) . '</li>';
			}
			echo '</ul>';
		}
		$count = isset( $pending['shortcode_count']['count'] ) ? (int) $pending['shortcode_count']['count'] : 0;
		/* translators: %d: number of posts containing a shortcode from the other plugin. */
		$message = sprintf( _n( '%d post contains a shortcode from the other plugin.', '%d posts contain shortcodes from the other plugin.',$count, 'jiggly-table-of-contents' ), $count );
		if ( ! empty( $pending['has_blocks'] ) ) {
			/* translators: %d: number of posts containing a shortcode or block from the other plugin. */
			$message = sprintf( _n( '%d post contains a shortcode or block from the other plugin.', '%d posts contain a shortcode or block from the other plugin.', $count, 'jiggly-table-of-contents' ), $count );
		}
		if ( ! empty( $pending['shortcode_count']['capped'] ) ) {
			$message .= ' ' . __( 'The count is capped at 100 posts.', 'jiggly-table-of-contents' );
		}
		echo '<p>' . esc_html( $message ) . ' ' . esc_html__( 'With Support old shortcodes on, these show this table of contents with your settings. Their attributes are followed where the same choice exists here, and a tag another active plugin owns is left to that plugin.', 'jiggly-table-of-contents' ) . '</p>';
		$posts = isset( $pending['post_count'] ) ? (int) $pending['post_count'] : 0;
		if ( $posts > 0 ) {
			/* translators: %d: number of posts carrying choices from the other plugin. */
			$choices = sprintf( _n( '%d post has choices saved by the other plugin. They are copied when you apply, without replacing choices already made here.', '%d posts have choices saved by the other plugin. They are copied when you apply, without replacing choices already made here.', $posts, 'jiggly-table-of-contents' ), $posts );
			echo '<p>' . esc_html( $choices ) . ' ' . esc_html__( 'Alignment, device, word limit, numbering, color and alternative heading text choices on single posts are not copied.', 'jiggly-table-of-contents' ) . '</p>';
		}
		if ( ! empty( $pending['settings'] ) || $posts > 0 ) {
			wp_nonce_field( 'jiggly_toc_migration_apply_' . $token, 'jiggly_toc_migration_apply_nonce' );
			echo '<input type="hidden" name="jiggly_toc_migration_token" value="' . esc_attr( $token ) . '">';
			echo '<p><button type="submit" class="button button-primary" name="action" value="jiggly_toc_migration_apply" formaction="' . esc_url( admin_url( 'admin-post.php' ) ) . '" formmethod="post">' . esc_html__( 'Apply migration', 'jiggly-table-of-contents' ) . '</button> <a class="button" href="' . esc_url( remove_query_arg( 'jiggly_toc_migration_preview' ) ) . '">' . esc_html__( 'Cancel', 'jiggly-table-of-contents' ) . '</a></p>';
		}
	}

	/** Count posts that contain only the other plugin's aliases, capped for a cheap query. */
	protected static function shortcode_count( array $tags, array $blocks = array() ) {
		$ids = array();
		foreach ( $blocks as $name ) {
			$comment = '<!-- wp:' . $name . ' ';
			$query   = new WP_Query(
				array(
					's'                   => 'wp:' . $name,
					'post_type'           => 'any',
					'post_status'         => 'any',
					'posts_per_page'      => self::MAX_POSTS + 1,
					'fields'              => 'ids',
					'no_found_rows'       => true,
					'ignore_sticky_posts' => true,
				)
			);
			foreach ( is_array( $query->posts ) ? $query->posts : array() as $id ) {
				$post = get_post( $id );
				if ( $post && isset( $post->post_content ) && false !== strpos( $post->post_content, $comment ) ) {
					$ids[ (int) $id ] = true;
				}
			}
		}
		foreach ( $tags as $tag ) {
			// Not has_shortcode(): it answers false for a tag nobody registers, which is the case once the old plugin is off.
			$pattern = '/' . get_shortcode_regex( array( $tag ) ) . '/';
			$query   = new WP_Query(
				array(
					's'                   => '[' . sanitize_key( $tag ),
					'post_type'           => 'any',
					'post_status'         => 'any',
					'posts_per_page'      => self::MAX_POSTS + 1,
					'fields'              => 'ids',
					'no_found_rows'       => true,
					'ignore_sticky_posts' => true,
				)
			);
			foreach ( is_array( $query->posts ) ? $query->posts : array() as $id ) {
				$post = get_post( $id );
				if ( $post && isset( $post->post_content ) && 1 === preg_match( $pattern, $post->post_content ) ) {
					$ids[ (int) $id ] = true;
				}
			}
		}
		$count = count( $ids );
		return array( 'count' => min( self::MAX_POSTS, $count ), 'capped' => $count > self::MAX_POSTS );
	}

	/** Flatten a stored array while retaining readable keys for the skipped list. */
	protected static function flatten( array $input, $path, $prefix, array &$values, array &$display ) {
		foreach ( $input as $key => $value ) {
			$key       = (string) $key;
			$next      = '' === $path ? $key : $path . '.' . $key;
			$qualified = '' === $prefix ? $next : $prefix . '.' . $next;
			if ( is_array( $value ) && self::is_nested_array( $value ) ) {
				self::flatten( $value, $next, $prefix, $values, $display );
				continue;
			}
			$values[ $qualified ] = $value;
			if ( ! array_key_exists( $next, $values ) ) {
				$values[ $next ] = $value;
			}
			if ( false === strpos( $next, '.' ) && ! array_key_exists( $key, $values ) ) {
				$values[ $key ] = $value;
			}
			$display[ $qualified ] = $value;
		}
	}

	/** Whether an array contains nested arrays and should be flattened further. */
	protected static function is_nested_array( array $value ) {
		foreach ( $value as $item ) {
			if ( is_array( $item ) ) {
				return true;
			}
		}
		return false;
	}

	/** Find the first present source path. */
	protected static function first_value( array $values, array $paths ) {
		foreach ( $paths as $path ) {
			if ( array_key_exists( $path, $values ) ) {
				return array( 'found' => true, 'path' => $path, 'value' => $values[ $path ] );
			}
		}
		return array( 'found' => false, 'path' => '', 'value' => null );
	}

	/** Stop an unauthorized admin action. */
	protected static function authorize_or_die( $action, $field ) {
		if ( ! self::request_is_authorized( $action, $field ) ) {
			wp_die( esc_html__( 'You are not allowed to migrate these settings.', 'jiggly-table-of-contents' ), '', array( 'response' => 403 ) );
		}
	}

	/** Per-user transient key. */
	protected static function transient_key( $token ) {
		return 'jiggly_toc_migration_' . get_current_user_id() . '_' . $token;
	}

	/** Safe value for a preview cell. */
	protected static function display_value( $value ) {
		if ( is_bool( $value ) ) {
			return $value ? __( 'On', 'jiggly-table-of-contents' ) : __( 'Off', 'jiggly-table-of-contents' );
		}
		if ( is_array( $value ) ) {
			$items = array();
			foreach ( $value as $item ) {
				$items[] = is_scalar( $item ) ? (string) $item : __( 'Unsupported value', 'jiggly-table-of-contents' );
			}
			return implode( ', ', $items );
		}
		if ( null === $value || ( is_scalar( $value ) && '' === (string) $value ) ) {
			return __( 'Empty', 'jiggly-table-of-contents' );
		}
		return is_scalar( $value ) ? (string) $value : __( 'Unsupported value', 'jiggly-table-of-contents' );
	}

	/** Scalar text transform. */
	protected static function transform_text( $value ) {
		return is_scalar( $value ) ? (string) $value : null;
	}

	/** Integer transform. */
	protected static function transform_integer( $value ) {
		return is_numeric( $value ) ? (int) $value : null;
	}

	/** Boolean transform. */
	protected static function transform_boolean( $value ) {
		if ( is_bool( $value ) || 0 === $value || 1 === $value || '0' === $value || '1' === $value ) {
			return (int) (bool) $value;
		}
		$value = is_scalar( $value ) ? strtolower( trim( (string) $value ) ) : '';
		if ( in_array( $value, array( 'yes', 'true', 'on', 'show', 'enabled' ), true ) ) {
			return 1;
		}
		if ( in_array( $value, array( 'no', 'false', 'off', 'hide', 'disabled' ), true ) ) {
			return 0;
		}
		return null;
	}

	/** Inverted boolean transform. */
	protected static function transform_inverse_boolean( $value ) {
		$value = self::transform_boolean( $value );
		return null === $value ? null : (int) ! $value;
	}

	/** Easy Table of Contents position transform. */
	protected static function transform_easy_position( $value, array $values = array() ) {
		$map = array( '1' => 'after_first_heading', '2' => 'top', '3' => 'bottom', '4' => 'before_first_heading', 'aftercustomimg' => 'after_first_image','before' => 'before_first_heading', 'after' => 'after_first_heading', 'afterpara' => 'after_first_paragraph', 'aftercustompara' => 'after_n_paragraphs', 'top' => 'top', 'bottom' => 'bottom' );
		$key = is_scalar( $value ) ? strtolower( trim( (string) $value ) ) : '';
		if ( ! isset( $map[ $key ] ) ) {
			return null;
		}
		$wrapping = isset( $values['wrapping'] ) && is_scalar( $values['wrapping'] ) ? strtolower( trim( (string) $values['wrapping'] ) ) : '';
		if ( 'before_first_heading' === $map[ $key ] && ( 'left' === $wrapping || 'right' === $wrapping ) ) {
			return 'float_' . $wrapping;
		}
		return $map[ $key ];
	}

	/** The paragraph number counts only when Easy Table of Contents places the list after a chosen paragraph. */
	protected static function transform_easy_paragraph_count( $value, array $values = array() ) {
		$position = isset( $values['position'] ) && is_scalar( $values['position'] ) ? (string) $values['position'] : '';
		return 'aftercustompara' === $position ? self::transform_integer( $value ) : null;
	}

	/** The image number counts only when Easy Table of Contents places the list after a chosen image. */
	protected static function transform_easy_image_count( $value, array $values = array() ) {
		$position = isset( $values['position'] ) && is_scalar( $values['position'] ) ? strtolower( trim( (string) $values['position'] ) ) : '';
		if ( 'aftercustomimg' !== $position ) {
			return null;
		}
		// A missing number means the first image, and the setting stops at 20, the same as for one post.
		return max( 1, min( 20, (int) self::transform_integer( $value ) ) );
	}

	/** Initially hidden counts only when the Easy Table of Contents show or hide toggle is on. */
	protected static function transform_easy_open( $value, array $values = array() ) {
		if ( array_key_exists( 'visibility', $values ) && 0 === self::transform_boolean( $values['visibility'] ) ) {
			return null;
		}
		return self::transform_inverse_boolean( $value );
	}

	/** LuckyWP reads "hide items" only while its show or hide toggle is on. The toggle is on when never saved. */
	protected static function transform_lucky_open( $value, array $values = array() ) {
		if ( array_key_exists( 'general.toggle', $values ) && ! $values['general.toggle'] ) {
			return null;
		}
		return self::transform_inverse_boolean( $value );
	}

	/** Easy Table of Contents column count. Four columns have no equivalent. */
	protected static function transform_easy_columns( $value ) {
		$map = array( '1' => '0', '2' => '2', '3' => '3' );
		$key = is_scalar( $value ) ? trim( (string) $value ) : '';
		return isset( $map[ $key ] ) ? $map[ $key ] : null;
	}

	/** Only centering is an alignment. Left and right float the box and are handled with the position. */
	protected static function transform_easy_align( $value ) {
		$key = is_scalar( $value ) ? strtolower( trim( (string) $value ) ) : '';
		return 'center' === $key ? 'center' : null;
	}

	/** LuckyWP position transform. */
	protected static function transform_lucky_position( $value, array $values = array() ) {
		if ( array_key_exists( 'autoInsert.enable', $values ) && 0 === self::transform_boolean( $values['autoInsert.enable'] ) ) {
			return null;
		}
		$map = array( 'beforefirstheading' => 'before_first_heading', 'afterfirstheading' => 'after_first_heading','afterfirstblock' => 'after_first_paragraph', 'top' => 'top', 'bottom' => 'bottom' );
		$key = is_scalar( $value ) ? strtolower( trim( (string) $value ) ) : '';
		return isset( $map[ $key ] ) ? $map[ $key ] : null;
	}

	/**
	 * Joli position. Its content types are checkboxes, so with none checked nothing is saved at all,
	 * and Joli reads a missing list the same as an empty one: it only places the list by hand.
	 */
	protected static function transform_joli_position( $value, array $values = array() ) {
		if ( empty( $values['auto_insert_post_types'] ) ) {
			return 'manual';
		}
		$position = isset( $values['position_auto'] ) && is_scalar( $values['position_auto'] ) ? (string) $values['position_auto'] : 'before-content';
		$map      = array( 'before-content' => 'top', 'after-content' => 'bottom', 'before-h1' => 'before_first_heading', 'before-h2-1' => 'before_first_heading', 'after-h1' => 'after_first_heading', 'after-h2-1' => 'after_first_heading', 'after-p-1' => 'after_first_paragraph', 'after-img-1' => 'after_first_image' );
		return isset( $map[ $position ] ) ? $map[ $position ] : null;
	}

	/** Joli folds on load only while its toggle is shown. */
	protected static function transform_joli_open( $value, array $values = array() ) {
		if ( 'no' === $value ) {
			return 1;
		}
		$toggle = ! array_key_exists( 'show_toggle', $values ) || 0 !== self::transform_boolean( $values['show_toggle'] );
		return 'yes' === $value && $toggle ? 0 : null;
	}

	/** Joli "responsive" folding closes the list on phones only. */
	protected static function transform_joli_mobile_fold( $value, array $values = array() ) {
		if ( array_key_exists( 'show_toggle', $values ) && 0 === self::transform_boolean( $values['show_toggle'] ) ) {
			return null;
		}
		return 'responsive' === $value ? 1 : null;
	}

	/** Joli numbering type, a CSS list style name. */
	protected static function transform_joli_numbering( $value ) {
		$value = is_scalar( $value ) ? strtolower( trim( (string) $value ) ) : '';
		if ( '' === $value ) {
			return null;
		}
		return in_array( $value, array( 'none', 'disc', 'circle', 'square', 'disclosure-open', 'disclosure-closed' ), true ) ? 0 : 1;
	}

	/** Joli saves sizes as "50|px". Only pixel values carry over. */
	protected static function transform_joli_pixels( $value ) {
		$parts = is_scalar( $value ) ? explode( '|', (string) $value ) : array();
		if ( 2 === count( $parts ) && 'px' !== $parts[1] ) {
			return null;
		}
		return isset( $parts[0] ) && is_numeric( $parts[0] ) ? (int) $parts[0] : null;
	}

	/** A Joli nesting offset of zero shows one flat list. */
	protected static function transform_joli_flat( $value ) {
		$parts = is_scalar( $value ) ? explode( '|', (string) $value ) : array();
		return isset( $parts[0] ) && is_numeric( $parts[0] ) && 0.0 === (float) $parts[0] ? 1 : null;
	}

	/** Joli separates skipped class names with spaces. The .no-toc class stays on the list. */
	protected static function transform_joli_classes( $value ) {
		if ( ! is_scalar( $value ) || '' === trim( (string) $value ) ) {
			return null;
		}
		$names = array( '.no-toc' );
		$space = str_replace( array( ',', chr( 9 ), chr( 10 ), chr( 13 ) ), ' ', (string) $value );
		foreach ( explode( ' ', $space ) as $name ) {
			$name = ltrim( $name, '.' );
			if ( '' !== $name ) {
				$names[] = '.' . $name;
			}
		}
		return implode( chr( 10 ), array_values( array_unique( $names ) ) );
	}

	/** Number format from a CSS list style name. Names without their own digits mean the standard ones. */
	protected static function transform_jiggly_digits( $value ) {
		return jiggly_toc_sanitize_number_format( is_scalar( $value ) ? strtolower( trim( (string) $value ) ) : '' );
	}

	/** Joli font weight. Only the weights offered here carry over. */
	protected static function transform_joli_weight( $value ) {
		$weight = jiggly_toc_sanitize_text_weight( $value );
		return 'default' === $weight ? null : $weight;
	}

	/** Joli width choice. */
	protected static function transform_joli_width( $value ) {
		$map = array( 'width-auto' => 'auto', 'width-100' => 'full' );
		return is_scalar( $value ) && isset( $map[ (string) $value ] ) ? $map[ (string) $value ] : null;
	}

	/** Joli alignment choice. */
	protected static function transform_joli_align( $value ) {
		return in_array( $value, array( 'left', 'center', 'right' ), true ) ? $value : null;
	}

	/** Hex colors only. A fully opaque eight digit value loses its alpha pair. */
	protected static function transform_hex_color( $value ) {
		$value = is_scalar( $value ) ? trim( (string) $value ) : '';
		if ( 9 === strlen( $value ) && 'ff' === strtolower( substr( $value, 7 ) ) ) {
			$value = substr( $value, 0, 7 );
		}
		$color = '' === $value ? '' : (string) sanitize_hex_color( $value );
		return '' === $color ? null : $color;
	}

	/** Heading level list transform. */
	protected static function transform_levels( $value ) {
		if ( ! is_array( $value ) && ! is_scalar( $value ) ) {
			return null;
		}
		$levels = array();
		$items  = is_array( $value ) ? $value : explode( ',', str_replace( array( '|', ' ', "\t", "\r", "\n" ), ',', (string) $value ) );
		foreach ( $items as $key => $item ) {
			if ( ! is_scalar( $item ) ) {
				continue;
			}
			$candidate = is_numeric( $key ) && in_array( (string) $key, array( '1', '2', '3', '4', '5', '6' ), true ) && self::transform_boolean( $item ) ? $key : $item;
			$candidate = strtolower( str_replace( 'h', '', trim( (string) $candidate ) ) );
			if ( in_array( $candidate, array( '1', '2', '3', '4', '5', '6' ), true ) ) {
				$levels[] = 'h' . $candidate;
			}
		}
		return empty( $levels ) ? null : array_values( array_unique( $levels ) );
	}

	/**
	 * LuckyWP lists every heading level except the ones on its skip list (saved as "h1,h6"), so the same levels are
	 * imported whenever its general or skip settings are saved. Its depth setting limits how deep the list nests, not
	 * which levels are read, so depth never narrows the levels.
	 *
	 * @param array $values   Stored LuckyWP values.
	 * @param array $raw      Mapped settings (by reference).
	 * @param array $used     Used source keys (by reference).
	 * @param array $row_meta Preview row details (by reference).
	 */
	protected static function add_lucky_levels( array $values, array &$raw, array &$used, array &$row_meta ) {
		$saved = false;
		foreach ( array_keys( $values ) as $key ) {
			$key = (string) $key;
			if ( 0 === strpos( $key, 'general.' ) || 'misc.skipHeadingLevel' === $key || 'misc.skipHeadingText' === $key ) {
				$saved = true;
				break;
			}
		}
		if ( ! $saved ) {
			return;
		}
		$skip_saved = isset( $values['misc.skipHeadingLevel'] ) && is_string( $values['misc.skipHeadingLevel'] ) ? $values['misc.skipHeadingLevel'] : '';
		$skip       = array_map( 'trim', explode( ',', strtolower( $skip_saved ) ) );
		$levels     = array();
		for ( $level = 1; $level <= 6; ++$level ) {
			if ( ! in_array( 'h' . $level, $skip, true ) ) {
				$levels[] = 'h' . $level;
			}
		}
		if ( empty( $levels ) ) {
			return;
		}
		$depth = isset( $values['general.depth'] ) && is_numeric( $values['general.depth'] ) ? max( 1, (int) $values['general.depth'] ) : 6;
		$key   = '' !== $skip_saved || ! isset( $values['general.depth'] ) ? 'misc.skipHeadingLevel' : 'general.depth';

		$raw['heading_levels']      = $levels;
		$row_meta['heading_levels'] = array(
			'rival_key'   => $key,
			'rival_value' => 'general.depth' === $key ? $values['general.depth'] : $skip_saved,
			'note'        => $depth < 6 ? 'lucky_depth:' . $depth : '',
		);
		$used[]                     = 'general.depth';
		$used[]                     = 'misc.skipHeadingLevel';
	}

	/** Record one setting worked out from a source value. */
	protected static function add_row( $target, $value, $key, $source_value, array &$raw, array &$used, array &$row_meta, $note = '' ) {
		if ( null === $value ) {
			return;
		}
		$raw[ $target ]      = $value;
		$used[]              = $key;
		$row_meta[ $target ] = array(
			'rival_key'   => $key,
			'rival_value' => $source_value,
			'note'        => $note,
		);
	}

	/** Content types saved either as a list of slugs or as slugs with an on or off value. */
	protected static function type_slugs( $value ) {
		$slugs = array();
		foreach ( is_array( $value ) ? $value : array() as $key => $item ) {
			if ( is_string( $item ) && ! is_numeric( $item ) && null === self::transform_boolean( $item ) ) {
				$slugs[] = $item;
			} elseif ( is_string( $key ) && ! empty( $item ) && 0 !== self::transform_boolean( $item ) ) {
				$slugs[] = $key;
			}
		}
		return $slugs;
	}

	/**
	 * Whether any of these content types can be chosen here now. The settings drop the others, and an empty
	 * list would show no table of contents anywhere.
	 */
	protected static function has_public_type( array $types ) {
		return (bool) array_intersect( $types, array_keys( jiggly_toc_post_type_choices() ) );
	}

	/**
	 * A saved text size. Pixels and points become a pixel size. A percentage of the list text picks small or large
	 * only when it is far enough from normal; a title percentage has no matching choice.
	 */
	protected static function add_size( $part, $size, $unit, $key, $source_value, array &$raw, array &$used, array &$row_meta ) {
		if ( ! is_numeric( $size ) || (float) $size <= 0 ) {
			return;
		}
		if ( 'px' === $unit || 'pt' === $unit ) {
			$pixels = jiggly_toc_sanitize_text_size( (int) round( 'pt' === $unit ? (float) $size * 4 / 3 : (float) $size ) );
			if ( $pixels > 0 ) {
				self::add_row( $part . '_font_size', $pixels, $key, $source_value, $raw, $used, $row_meta );
			}
		} elseif ( '%' === $unit && 'item' === $part && ( (float) $size <= 85 || (float) $size >= 115 ) ) {
			self::add_row( 'font_size', (float) $size <= 85 ? 'small' : 'large', $key, $source_value, $raw, $used, $row_meta );
		}
	}

	/** Easy Table of Contents content types, colors and text sizes. */
	protected static function add_easy_look( array $values, array &$raw, array &$used, array &$row_meta ) {
		if ( array_key_exists( 'auto_insert_post_types', $values ) ) {
			$types = self::type_slugs( $values['auto_insert_post_types'] );
			if ( ! empty( $types ) ) {
				if ( self::has_public_type( $types ) ) {
					self::add_row( 'post_types', $types, 'auto_insert_post_types', $values['auto_insert_post_types'], $raw, $used, $row_meta );
				}
			} elseif ( isset( $values['enabled_post_types'] ) ) {
				// No type gets the list on its own there, so these show it only where it is placed by hand.
				$types = self::type_slugs( $values['enabled_post_types'] );
				if ( self::has_public_type( $types ) ) {
					self::add_row( 'post_types', $types, 'enabled_post_types', $values['enabled_post_types'], $raw, $used, $row_meta );
					self::add_row( 'insert_position', 'manual', 'auto_insert_post_types', $values['auto_insert_post_types'], $raw, $used, $row_meta, 'manual_types' );
				}
			}
		}

		// The other plugin's color keys use its own spelling.
		$color = 'col' . 'our';
		$theme = isset( $values['theme'] ) && is_scalar( $values['theme'] ) ? (string) $values['theme'] : '';
		$keys  = array( 'list_prefix_' . $color => 'number_color' );
		if ( 'custom' === $theme ) {
			$keys += array(
				'custom_background_' . $color   => 'bg_color',
				'custom_border_' . $color       => 'border_color',
				'custom_title_' . $color        => 'title_color',
				'custom_link_' . $color         => 'link_color',
				'custom_link_hover_' . $color   => 'hover_color',
				'custom_link_visited_' . $color => 'visited_color',
			);
		}
		foreach ( $keys as $key => $target ) {
			if ( isset( $values[ $key ] ) ) {
				self::add_row( $target, self::transform_hex_color( $values[ $key ] ), $key, $values[ $key ], $raw, $used, $row_meta );
			}
		}

		foreach ( array( 'title' => 'title_font_size', 'item' => 'font_size' ) as $part => $key ) {
			if ( isset( $values[ $key ] ) ) {
				$unit = isset( $values[ $key . '_units' ] ) && is_scalar( $values[ $key . '_units' ] ) ? strtolower( (string) $values[ $key . '_units' ] ) : '%';
				self::add_size( $part, $values[ $key ], $unit, $key, $values[ $key ], $raw, $used, $row_meta );
			}
		}
	}

	/** LuckyWP content types, width, position beside the text, text sizes, colors and color scheme. */
	protected static function add_lucky_look( array $values, array &$raw, array &$used, array &$row_meta ) {
		$text = static function ( $key ) use ( $values ) {
			return isset( $values[ $key ] ) && is_scalar( $values[ $key ] ) ? strtolower( trim( (string) $values[ $key ] ) ) : '';
		};
		// Content types count only while its auto insert is on, like the position.
		if ( isset( $values['autoInsert.enable'], $values['autoInsert.postTypes'] ) && 1 === self::transform_boolean( $values['autoInsert.enable'] ) ) {
			$types = self::type_slugs( $values['autoInsert.postTypes'] );
			if ( self::has_public_type( $types ) ) {
				self::add_row( 'post_types', $types, 'autoInsert.postTypes', $values['autoInsert.postTypes'], $raw, $used, $row_meta );
			}
		}

		$width = $text( 'appearance.width' );
		if ( 'auto' === $width || 'full' === $width ) {
			self::add_row( 'toc_width', $width, 'appearance.width', $width, $raw, $used, $row_meta );
		} elseif ( 'px' === substr( $width, -2 ) ) {
			$pixels = self::transform_pixel_width( $width );
			if ( null !== $pixels ) {
				self::add_row( 'toc_width', 'custom', 'appearance.width', $width, $raw, $used, $row_meta );
				self::add_row( 'toc_width_custom', max( 200, min( 1200, $pixels ) ), 'appearance.width', $width, $raw, $used, $row_meta );
			}
		}

		$float = $text( 'appearance.float' );
		if ( 'left' === $float || 'right' === $float ) {
			if ( isset( $raw['insert_position'] ) && 'before_first_heading' === $raw['insert_position'] ) {
				self::add_row( 'insert_position', 'float_' . $float, 'appearance.float', $float, $raw, $used, $row_meta );
			} else {
				self::add_row( 'toc_align', $float, 'appearance.float', $float, $raw, $used, $row_meta );
			}
		} elseif ( 'center' === $float || 'rightwithoutflow' === $float ) {
			self::add_row( 'toc_align', 'center' === $float ? 'center' : 'right', 'appearance.float', $float, $raw, $used, $row_meta );
		}

		foreach ( array( 'title' => 'appearance.titleFontSize', 'item' => 'appearance.itemsFontSize' ) as $part => $key ) {
			$size = $text( $key );
			$unit = '%' === substr( $size, -1 ) ? '%' : substr( $size, -2 );
			if ( '' !== $size ) {
				self::add_size( $part, substr( $size, 0, -strlen( $unit ) ), $unit, $key, $values[ $key ], $raw, $used, $row_meta );
			}
		}

		$colors = array(
			'backgroundColor'  => 'bg_color',
			'borderColor'      => 'border_color',
			'titleColor'       => 'title_color',
			'linkColor'        => 'link_color',
			'hoverLinkColor'   => 'hover_color',
			'visitedLinkColor' => 'visited_color',
		);
		foreach ( $colors as $name => $target ) {
			$key = 'appearance.' . $name;
			if ( isset( $values[ $key ] ) ) {
				self::add_row( $target, self::transform_hex_color( $values[ $key ] ), $key, $values[ $key ], $raw, $used, $row_meta );
			}
		}

		$scheme = $text( 'appearance.colorScheme' );
		if ( 'dark' === $scheme || 'transparent' === $scheme ) {
			self::add_row( 'theme_preset', $scheme, 'appearance.colorScheme', $scheme, $raw, $used, $row_meta );
		}
	}

	/** Pipe separated heading text rules. A comma is part of the heading text; an escaped pipe stays a pipe. */
	protected static function transform_text_rules( $value ) {
		if ( ! is_scalar( $value ) ) {
			return null;
		}
		$rules = array();
		foreach ( explode( '|', str_replace( '\\|', chr( 1 ), (string) $value ) ) as $rule ) {
			$rules[] = str_replace( chr( 1 ), '|', $rule );
		}
		return implode( "\n", $rules );
	}

	/** Class rules from strings or arrays. */
	protected static function transform_class_rules( $value ) {
		if ( is_array( $value ) ) {
			$items = array();
			foreach ( $value as $item ) {
				if ( is_scalar( $item ) ) {
					$items[] = (string) $item;
				}
			}
			$value = implode( "\n", $items );
		}
		return is_scalar( $value ) ? str_replace( array( '|', ',' ), "\n", (string) $value ) : null;
	}

	/** Reduce the other plugin's numbering styles to this plugin's numbered or bulleted choice. */
	protected static function transform_numbering( $value ) {
		$boolean = self::transform_boolean( $value );
		if ( null !== $boolean ) {
			return $boolean;
		}
		$value = is_scalar( $value ) ? strtolower( trim( (string) $value ) ) : '';
		if ( in_array( $value, array( 'none', 'bullet', 'bullets' ), true ) ) {
			return 0;
		}
		return in_array( $value, array( 'decimal', 'numeric', 'number', 'numbers', 'roman', 'alpha' ), true ) ? 1 : null;
	}

	/** Easy Table of Contents numbering transform. */
	protected static function transform_easy_numbering( $value ) {
		$value = is_scalar( $value ) ? strtolower( trim( (string) $value ) ) : '';
		if ( in_array( $value, array( 'none', 'disc', 'circle', 'square', '-', 'disclosure-open', 'disclosure-closed' ), true ) ) {
			return 0;
		}
		return '' === $value ? null : 1;
	}

	/** LuckyWP numbering transform. */
	protected static function transform_lucky_numbering( $value ) {
		$value = is_scalar( $value ) ? strtolower( trim( (string) $value ) ) : '';
		if ( 'none' === $value ) {
			return 0;
		}
		return in_array( $value, array( 'decimalnested', 'decimal', 'romannested', 'roman' ), true ) ? 1 : null;
	}

	/** Map a boolean only when it is enabled. */
	protected static function transform_true_boolean( $value ) {
		$value = self::transform_boolean( $value );
		return 1 === $value ? 1 : null;
	}

	/** Easy Table of Contents width transform. */
	protected static function transform_easy_width( $value, array $values = array() ) {
		$key = is_scalar( $value ) ? strtolower( trim( (string) $value ) ) : '';
		if ( 'custom' === $key ) {
			$units = isset( $values['width_custom_units'] ) && is_scalar( $values['width_custom_units'] ) ? strtolower( trim( (string) $values['width_custom_units'] ) ) : '';
			return 'px' === $units && isset( $values['width_custom'] ) ? self::transform_pixel_width( $values['width_custom'] ) : null;
		}
		return self::transform_pixel_width( $value );
	}

	/** Accept only widths represented in pixels. */
	protected static function transform_pixel_width( $value ) {
		if ( is_int( $value ) || is_float( $value ) ) {
			return (int) $value;
		}
		$value = is_scalar( $value ) ? strtolower( trim( (string) $value ) ) : '';
		if ( 'px' === substr( $value, -2 ) ) {
			$value = substr( $value, 0, -2 );
		}
		if ( '' !== $value && strlen( $value ) <= 4 && ctype_digit( $value ) ) {
			return (int) $value;
		}
		return null;
	}

	/** Easy Table of Contents theme transform. */
	protected static function transform_easy_theme( $value ) {
		$map = array( 'gr' . 'ey' => 'minimal', 'light-blue' => 'card', 'white' => 'minimal', 'black' => 'dark', 'transparent' => 'transparent' );
		$key = is_scalar( $value ) ? strtolower( trim( (string) $value ) ) : '';
		return isset( $map[ $key ] ) ? $map[ $key ] : null;
	}

	/** Preview note for a lossy mapping. */
	protected static function row_note( $note, $value ) {
		if ( 0 === strpos( $note, 'lucky_depth:' ) ) {
			/* translators: %d: nesting depth saved in LuckyWP. */
			return sprintf( __( 'LuckyWP limited the nesting depth to %d. There is no depth limit here, so deeper headings are listed too.', 'jiggly-table-of-contents' ), (int) substr( $note, 12 ) );
		}
		if ( 'manual_types' === $note ) {
			return __( 'The other plugin did not add the list on its own. Place it with a block or shortcode where you want it.', 'jiggly-table-of-contents' );
		}
		if ( 'old_links' === $note ) {
			return __( 'This keeps links to headings made with the other plugin working. It also changes the heading links this site uses now, so links already copied from this site may stop jumping to their heading.', 'jiggly-table-of-contents' );
		}
		return 'numbering_style' === $note && 1 === $value ? __( 'The list stays numbered, but its numbering style may differ.', 'jiggly-table-of-contents' ) : '';
	}

	/** Sort skipped rows by source path. */
	protected static function sort_skipped( $left, $right ) {
		return strcmp( isset( $left['key'] ) ? $left['key'] : '', isset( $right['key'] ) ? $right['key'] : '' );
	}

	/** Explain why a present source value is not migrated. */
	protected static function skip_reason( $source_id, $key, $value ) {
		if ( 'luckywp-table-of-contents' === $source_id ) {
			if ( 'autoInsert.enable' === $key && 0 === self::transform_boolean( $value ) ) {
				return __( 'Auto insert is off in LuckyWP. Your automatic placement is not changed.', 'jiggly-table-of-contents' );
			}
			if ( 0 === strpos( $key, 'appearance.' ) ) {
				return __( 'This appearance setting is not migrated. Check the Appearance tab.', 'jiggly-table-of-contents' );
			}
			if ( 'general.hideItems' === $key && null !== self::transform_boolean( $value ) ) {
				return __( 'The other plugin\'s show or hide toggle is off, so whether your list starts open is not changed.', 'jiggly-table-of-contents' );
			}
			if ( 'misc.skipHeadingLevel' === $key ) {
				return __( 'There is no separate skipped heading level setting.', 'jiggly-table-of-contents' );
			}
		}
		if ( in_array( $key, array( 'hyphenate', 'lowercase', 'misc.hashFormat', 'misc.hashReplaceUnderlinesToDashes', 'misc.hashConvertToLowercase' ), true ) ) {
			return __( 'Your anchor settings are kept: they were already changed here, or the saved value cannot be read.', 'jiggly-table-of-contents' );
		}
		if ( 'easy-table-of-contents' === $source_id ) {
			if ( 'visibility' === $key && 0 === self::transform_boolean( $value ) ) {
				return __( 'The other plugin\'s show or hide toggle is off, so whether your list starts open is not changed.', 'jiggly-table-of-contents' );
			}
			if ( 'wrapping' === $key ) {
				return __( 'This alignment setting is not migrated.', 'jiggly-table-of-contents' );
			}
			if ( 'theme' === $key && 'custom' === strtolower( trim( (string) $value ) ) ) {
				return __( 'Custom theme colors from the other plugin cannot be converted to a preset.', 'jiggly-table-of-contents' );
			}
			if ( 'width' === $key ) {
				return __( 'Only pixel widths can be migrated.', 'jiggly-table-of-contents' );
			}
		}
		if ( 'joli-table-of-contents' === $source_id ) {
			if ( 'auto_insert_post_types' === $key ) {
				return __( 'Content types are not changed. Check Show on under Placement.', 'jiggly-table-of-contents' );
			}
			if ( '_color' === substr( $key, -6 ) && null === self::transform_hex_color( $value ) ) {
				return __( 'Only hex colors can be migrated.', 'jiggly-table-of-contents' );
			}
		}
		return __( 'This setting is not migrated.', 'jiggly-table-of-contents' );
	}
}
