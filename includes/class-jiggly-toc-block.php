<?php
/**
 * Gutenberg block jiggly-toc/table-of-contents (dynamic, placeholder render, no ServerSideRender).
 *
 * @package Jiggly\TableOfContents
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers the block and its editor script.
 */
class Jiggly_Toc_Block {

	/** Editor script handle. */
	const EDITOR_HANDLE = 'jiggly-toc-block-editor';

	/**
	 * Register the block on init. Registered even when the plugin is off so a saved block renders nothing.
	 */
	public static function register() {
		wp_register_style( 'jiggly-toc-frontend', JIGGLY_TOC_URL . 'assets/css/frontend.css', Jiggly_Toc_Frontend::style_deps(), JIGGLY_TOC_VERSION );
		wp_register_script(
			'jiggly-toc-slug',
			JIGGLY_TOC_URL . 'blocks/table-of-contents/slug.js',
			array(),
			JIGGLY_TOC_VERSION,
			true
		);
		wp_register_script(
			self::EDITOR_HANDLE,
			JIGGLY_TOC_URL . 'blocks/table-of-contents/index.js',
			array( 'jiggly-toc-slug', 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-data', 'wp-i18n' ),
			JIGGLY_TOC_VERSION,
			true
		);
		wp_set_script_translations( self::EDITOR_HANDLE, 'jiggly-table-of-contents', JIGGLY_TOC_DIR . 'languages' );
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'enqueue_editor_assets' ) );

		register_block_type(
			JIGGLY_TOC_DIR . 'blocks/table-of-contents',
			array(
				'render_callback' => array( __CLASS__, 'render' ),
			)
		);
	}

	/**
	 * Sanitized site settings and translated messages used by the live editor preview.
	 *
	 * @return array
	 */
	public static function editor_settings() {
		$levels  = Jiggly_Toc_Frontend::level_ints( jiggly_toc_get( 'heading_levels' ) );
		$preset  = jiggly_toc_get( 'theme_preset' );
		$presets = array( 'minimal', 'card', 'boxed', 'dark', 'transparent' );
		$title   = trim( sanitize_text_field( (string) jiggly_toc_get( 'toc_title' ) ) );
		$minimum = max( 1, min( 20, (int) jiggly_toc_get( 'min_headings' ) ) );
		$color_theme = jiggly_toc_sanitize_color_theme( jiggly_toc_get( 'color_theme' ) );
		$custom_colors = (bool) ( sanitize_hex_color( (string) jiggly_toc_get( 'bg_color' ) ) || sanitize_hex_color( (string) jiggly_toc_get( 'border_color' ) ) );
		if ( ! in_array( $preset, $presets, true ) ) {
			$preset = 'minimal';
		}
		if ( '' === $title ) {
			$title = __( 'Contents', 'jiggly-table-of-contents' );
		}

		return array(
			'levels'         => $levels,
			'preset'         => $preset,
			'presets'        => $presets,
			'colorTheme'     => $color_theme,
			'customColors'   => $custom_colors,
			'title'          => $title,
			'titleTag'       => jiggly_toc_sanitize_title_tag( jiggly_toc_get( 'title_tag' ) ),
			'numbered'       => (bool) jiggly_toc_get( 'numbered' ),
			'numberFormat'   => jiggly_toc_sanitize_number_format( jiggly_toc_get( 'number_format' ) ),
			'numberingStyle' => (string) jiggly_toc_get( 'numbering_style' ),
			'sticky'         => (bool) jiggly_toc_get( 'sticky' ),
			'scrollSpy'      => (bool) jiggly_toc_get( 'scroll_spy' ),
			'open'           => (bool) jiggly_toc_get( 'default_open' ),
			'lowercase'      => (bool) jiggly_toc_get( 'lowercase_ids' ),
			'anchorFormat'   => (string) jiggly_toc_get( 'anchor_format' ),
			'anchorPrefix'   => (string) jiggly_toc_get( 'anchor_prefix' ),
			'width'          => (string) jiggly_toc_get( 'toc_width' ),
			'widthCustom'    => jiggly_toc_sanitize_width_custom( jiggly_toc_get( 'toc_width_custom' ) ),
			'align'          => (string) jiggly_toc_get( 'toc_align' ),
			'fontSize'       => (string) jiggly_toc_get( 'font_size' ),
			'flat'           => (bool) jiggly_toc_get( 'list_flat' ),
			'typeStyles'     => array_keys( jiggly_toc_type_styles( (array) jiggly_toc_get() ) ),
			'locale'         => (string) get_locale(),
			'minHeadings'    => $minimum,
			'skipClasses'    => Jiggly_Toc_Parser::class_list( jiggly_toc_get( 'exclude_classes' ) ),
			'skipIds'        => Jiggly_Toc_Parser::id_list( jiggly_toc_get( 'exclude_ids' ) ),
			'emptyMessage'   => __( 'Add a heading to see your table of contents here.', 'jiggly-table-of-contents' ),
			'minimumMessage' => sprintf(
				/* translators: %d: minimum number of headings required on the published post. */
				__( 'Visitors will not see this until the post has %d headings.', 'jiggly-table-of-contents' ),
				$minimum
			),
		);
	}

	/**
	 * Add editor settings before the registered block script and load the shared stylesheet.
	 */
	public static function enqueue_editor_assets() {
		wp_enqueue_style( 'jiggly-toc-frontend' );
		wp_add_inline_style( 'jiggly-toc-frontend', Jiggly_Toc_Frontend::inline_css() );
		// In the editor the block controls style the wrapper, so let them show through the preview list.
		$wrapper = '.wp-block-jiggly-toc-table-of-contents';
		wp_add_inline_style( 'jiggly-toc-frontend', $wrapper . '.has-background:not(.jiggly-toc) .jiggly-toc{background:transparent}' . $wrapper . '.has-text-color:not(.jiggly-toc) .jiggly-toc{color:inherit}' );
		wp_add_inline_script(
			self::EDITOR_HANDLE,
			'window.jigglyTocEditor = ' . wp_json_encode( self::editor_settings() ) . ';',
			'before'
		);
	}

	/**
	 * Server render: a placeholder for the single content processor.
	 *
	 * @param array $attributes Block attributes.
	 * @return string
	 */
	public static function render( $attributes ) {
		$attributes = is_array( $attributes ) ? $attributes : array();
		$raw        = array();
		foreach ( array( 'title', 'levels', 'preset', 'open' ) as $key ) {
			if ( array_key_exists( $key, $attributes ) ) {
				$raw[ $key ] = $attributes[ $key ];
			}
		}
		if ( array_key_exists( 'autoDark', $attributes ) ) {
			$raw['auto_dark'] = $attributes['autoDark'] ? '1' : '0';
		}
		if ( array_key_exists( 'sticky', $attributes ) ) {
			$raw['sticky'] = $attributes['sticky'] ? '1' : '0';
		}
		if ( array_key_exists( 'scrollSpy', $attributes ) ) {
			$raw['scroll_spy'] = $attributes['scrollSpy'] ? '1' : '0';
		}
		if ( array_key_exists( 'numbering', $attributes ) ) {
			$raw['numbering'] = $attributes['numbering'] ? '1' : '0';
		}
		if ( array_key_exists( 'tocWidth', $attributes ) ) {
			$raw['width'] = $attributes['tocWidth'];
		}
		if ( array_key_exists( 'tocAlign', $attributes ) ) {
			$raw['align'] = $attributes['tocAlign'];
		}
		if ( array_key_exists( 'fontSize', $attributes ) ) {
			$raw['font_size'] = $attributes['fontSize'];
		}
		if ( array_key_exists( 'listFlat', $attributes ) ) {
			$raw['flat'] = $attributes['listFlat'] ? '1' : '0';
		}
		if ( array_key_exists( 'hiddenHeadings', $attributes ) ) {
			$raw['hidden_headings'] = $attributes['hiddenHeadings'];
		}
		if ( array_key_exists( 'renamedHeadings', $attributes ) ) {
			$raw['renamed_headings'] = $attributes['renamedHeadings'];
		}
		if ( array_key_exists( 'customAnchors', $attributes ) ) {
			$raw['custom_anchors'] = $attributes['customAnchors'];
		}
		$overrides = Jiggly_Toc_Frontend::sanitize_overrides( $raw );
		return Jiggly_Toc_Frontend::placeholder( array_merge( $overrides, self::box_overrides( $attributes ) ) );
	}

	/**
	 * Classes and inline style for the color and spacing controls of this block. Nothing when none is set.
	 * Only the block render passes these on, so a shortcode cannot set them.
	 *
	 * @param array $attributes Block attributes.
	 * @return array box_class (string[]) and box_style (string).
	 */
	protected static function box_overrides( array $attributes ) {
		if ( empty( $attributes['style'] ) && empty( $attributes['textColor'] ) && empty( $attributes['backgroundColor'] ) && empty( $attributes['align'] ) ) {
			return array();
		}
		$wrapper = class_exists( 'WP_Block_Supports' ) ? WP_Block_Supports::get_instance()->apply_block_supports() : array();
		$classes = array();
		foreach ( explode( ' ', isset( $wrapper['class'] ) ? (string) $wrapper['class'] : '' ) as $name ) {
			$name = sanitize_html_class( $name );
			if ( '' !== $name ) {
				$classes[] = $name;
			}
		}
		$style = isset( $wrapper['style'] ) ? trim( (string) $wrapper['style'] ) : '';
		if ( '' !== $style && function_exists( 'safecss_filter_attr' ) ) {
			$style = safecss_filter_attr( $style );
		}
		if ( '' !== $style && ';' !== substr( $style, -1 ) ) {
			$style .= ';';
		}
		// The list links read this property, so the chosen link color wins over the color of the look.
		$link = isset( $attributes['style']['elements']['link']['color']['text'] ) ? self::link_color_value( $attributes['style']['elements']['link']['color']['text'] ) : '';
		if ( '' !== $link ) {
			$style .= '--jiggly-toc-link:' . $link . ';';
		}
		return array(
			'box_class' => $classes,
			'box_style' => $style,
		);
	}

	/**
	 * A saved link color as a safe CSS value: a theme preset or a hex color.
	 *
	 * @param mixed $value Saved value.
	 * @return string
	 */
	protected static function link_color_value( $value ) {
		$value  = is_scalar( $value ) ? (string) $value : '';
		$preset = 'var:preset|color|';
		if ( 0 === strpos( $value, $preset ) ) {
			$slug = sanitize_key( substr( $value, strlen( $preset ) ) );
			return '' === $slug ? '' : 'var(--wp--preset--color--' . $slug . ')';
		}
		// An eight digit hex color carries its opacity in the last pair.
		if ( 9 === strlen( $value ) && '#' === $value[0] && ctype_xdigit( substr( $value, 1 ) ) ) {
			return $value;
		}
		return $value ? (string) sanitize_hex_color( $value ) : '';
	}
}
