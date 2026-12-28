<?php
/**
 * Settings schema, tabs, menu label, overview metadata and the settings getter for Jiggly Table of Contents.
 *
 * @package Jiggly\TableOfContents
 */

defined( 'ABSPATH' ) || exit;

/**
 * Menu label under the Jiggly menu.
 *
 * @return string
 */
function jiggly_toc_menu_label() {
	return __( 'Table of Contents', 'jiggly-table-of-contents' );
}

/**
 * One-line description for the Jiggly Overview page.
 *
 * @return string
 */
function jiggly_toc_tagline() {
	return __( 'A table of contents for posts and pages with automatic placement, a block, a shortcode, and multilingual anchor IDs.', 'jiggly-table-of-contents' );
}

/**
 * Short feature highlights for the Jiggly Overview page.
 *
 * @return string[]
 */
function jiggly_toc_overview_features() {
	return array(
		__( 'Block, shortcode or automatic placement', 'jiggly-table-of-contents' ),
		__( 'Native collapsible list, no JavaScript needed', 'jiggly-table-of-contents' ),
		__( 'Readable anchors that work in any language', 'jiggly-table-of-contents' ),
		__( 'Adjustable jump offset to keep headings clear of a sticky header', 'jiggly-table-of-contents' ),
	);
}

/**
 * Capability required to manage settings.
 *
 * @return string
 */
function jiggly_toc_capability() {
	return 'manage_options';
}

/**
 * Admin settings tabs.
 *
 * @return array
 */
function jiggly_toc_tabs() {
	return array(
		'placement'     => array(
			'label' => __( 'Placement and rules', 'jiggly-table-of-contents' ),
			'icon'  => 'dashicons-location-alt',
			'desc'  => __( 'Where the table of contents appears and which content gets one', 'jiggly-table-of-contents' ),
		),
		'headings'      => array(
			'label' => __( 'Headings and anchors', 'jiggly-table-of-contents' ),
			'icon'  => 'dashicons-editor-ol',
			'desc'  => __( 'Which heading levels are listed, anchor ids and jump offset', 'jiggly-table-of-contents' ),
		),
		'appearance'    => array(
			'label' => __( 'Appearance', 'jiggly-table-of-contents' ),
			'icon'  => 'dashicons-art',
		'desc'  => __( 'Title, style, numbering, color and width', 'jiggly-table-of-contents' ),
		),
		'compatibility' => array(
			'label' => __( 'Compatibility', 'jiggly-table-of-contents' ),
			'icon'  => 'dashicons-admin-plugins',
			'desc'  => __( 'Shortcode aliases, filter priority and data options', 'jiggly-table-of-contents' ),
		),
	);
}

/**
 * Post type choices for the post_types setting: public types except attachments.
 *
 * @return array Slug => label.
 */
function jiggly_toc_post_type_choices() {
	$out   = array();
	$types = function_exists( 'get_post_types' ) ? get_post_types( array( 'public' => true ), 'objects' ) : array();
	foreach ( (array) $types as $slug => $obj ) {
		if ( 'attachment' === $slug ) {
			continue;
		}
		$label        = ( is_object( $obj ) && isset( $obj->labels->name ) ) ? $obj->labels->name : $slug;
		$out[ $slug ] = $label;
	}
	if ( empty( $out ) ) {
		$out = array(
			'post' => __( 'Posts', 'jiggly-table-of-contents' ),
			'page' => __( 'Pages', 'jiggly-table-of-contents' ),
		);
	}
	return $out;
}

/**
 * Sanitize heading text skip rules line by line.
 *
 * @param mixed $value Raw setting value.
 * @return string
 */
function jiggly_toc_sanitize_skip_heading_text( $value ) {
	$text  = is_scalar( $value ) ? str_replace( chr( 13 ), '', (string) $value ) : '';
	$lines = array();
	foreach ( explode( chr( 10 ), $text ) as $line ) {
		$line = trim( wp_strip_all_tags( $line ) );
		if ( '' === $line ) {
			continue;
		}
		$line = function_exists( 'mb_substr' ) ? mb_substr( $line, 0, 120, 'UTF-8' ) : substr( $line, 0, 120 );
		$lines[] = $line;
		if ( 50 === count( $lines ) ) {
			break;
		}
	}
	return implode( chr( 10 ), $lines );
}

/**
 * Sanitize the back-to-contents link label.
 *
 * @param mixed $value Raw setting value.
 * @return string
 */
function jiggly_toc_sanitize_back_label( $value ) {
	$label = is_scalar( $value ) ? sanitize_text_field( (string) $value ) : '';
	return function_exists( 'mb_substr' ) ? mb_substr( $label, 0, 80, 'UTF-8' ) : substr( $label, 0, 80 );
}

/**
 * Sanitize the search snippet exclusion mode.
 *
 * @param mixed $value Candidate value.
 * @return string
 */
function jiggly_toc_sanitize_nosnippet( $value ) {
	$value = is_scalar( $value ) ? (string) $value : '';
	return in_array( $value, array( 'off', 'toc', 'toc_and_labels' ), true ) ? $value : 'off';
}

/**
 * Sanitize the ready-made card color theme.
 *
 * @param mixed $value Candidate value.
 * @return string
 */
function jiggly_toc_sanitize_color_theme( $value ) {
	$value = is_scalar( $value ) ? (string) $value : '';
	return in_array( $value, array( 'none', 'ocean', 'sunset', 'forest', 'slate', 'rose', 'sand' ), true ) ? $value : 'none';
}

/**
 * Sanitize the sticky top offset.
 *
 * @param mixed $value Candidate value.
 * @return int
 */
function jiggly_toc_sanitize_sticky_offset( $value ) {
	if ( ! is_scalar( $value ) || ! is_numeric( $value ) ) {
		return 24;
	}
	return max( 0, min( 400, (int) $value ) );
}

/**
 * Sanitize the custom table of contents width.
 *
 * @param mixed $value Candidate value.
 * @return int
 */
function jiggly_toc_sanitize_width_custom( $value ) {
	if ( ! is_scalar( $value ) || ! is_numeric( $value ) ) {
		return 400;
	}
	return max( 200, min( 1200, (int) $value ) );
}

/**
 * Sanitize a title or item text size in pixels. Zero keeps the normal size.
 *
 * @param mixed $value Candidate value.
 * @return int
 */
function jiggly_toc_sanitize_text_size( $value ) {
	$size = is_scalar( $value ) && is_numeric( $value ) ? (int) $value : 0;
	return $size <= 0 ? 0 : max( 10, min( 48, $size ) );
}

/** Sanitize optional pixel controls. Zero leaves the existing stylesheet unchanged. */
function jiggly_toc_sanitize_optional_pixels( $value ) {
	return is_scalar( $value ) && is_numeric( $value ) ? max( 0, min( 100, (int) $value ) ) : 0;
}

/** Sanitize an optional line height percentage. Zero follows the theme. */
function jiggly_toc_sanitize_line_height( $value ) {
	return is_scalar( $value ) && is_numeric( $value ) && (int) $value > 0 ? max( 100, min( 250, (int) $value ) ) : 0;
}

/** Sanitize a simple element id or class used to measure jump offset. */
function jiggly_toc_sanitize_offset_selector( $value ) {
	$value = is_scalar( $value ) ? trim( (string) $value ) : '';
	if ( '' === $value || strlen( $value ) > 120 || ! in_array( substr( $value, 0, 1 ), array( '#', '.' ), true ) ) {
		return '';
	}
	$token = substr( $value, 1 );
	return '' !== $token && strlen( $token ) === strspn( $token, 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789_-' ) ? $value : '';
}

/** Sanitize title alignment, with an empty value preserving the current look. */
function jiggly_toc_sanitize_title_align( $value ) {
	$value = is_scalar( $value ) ? (string) $value : '';
	return in_array( $value, array( 'left', 'center', 'right' ), true ) ? $value : '';
}

/**
 * Sanitize a title or item font weight.
 *
 * @param mixed $value Candidate value.
 * @return string
 */
function jiggly_toc_sanitize_text_weight( $value ) {
	$value = is_scalar( $value ) ? (string) $value : '';
	return in_array( $value, array( '400', '500', '600', '700', '800' ), true ) ? $value : 'default';
}

/**
 * Sanitize the HTML tag around the title.
 *
 * @param mixed $value Candidate value.
 * @return string
 */
function jiggly_toc_sanitize_title_tag( $value ) {
	$value = is_scalar( $value ) ? strtolower( (string) $value ) : '';
	// The title sits inside summary, which allows a span or a heading but no paragraph or div.
	return in_array( $value, array( 'span', 'h2', 'h3', 'h4', 'h5', 'h6' ), true ) ? $value : 'span';
}

/**
 * Sanitize the list number format.
 *
 * @param mixed $value Candidate value.
 * @return string
 */
function jiggly_toc_sanitize_number_format( $value ) {
	$value = is_scalar( $value ) ? (string) $value : '';
	return in_array( $value, array( 'arabic-indic', 'persian', 'devanagari', 'thai', 'simp-chinese-informal', 'simp-chinese-formal', 'bengali', 'hebrew' ), true ) || array_key_exists( $value, jiggly_toc_extra_counters() ) ? $value : 'default';
}

/**
 * The further numbering styles, whose CSS is written only when one is chosen.
 *
 * @return array Counter style name and label.
 */
function jiggly_toc_extra_counters() {
	return array(
		'decimal-leading-zero'  => __( 'Leading zero (01, 02, 03)', 'jiggly-table-of-contents' ),
		'lower-alpha'           => __( 'Lowercase letters (a, b, c)', 'jiggly-table-of-contents' ),
		'upper-alpha'           => __( 'Uppercase letters (A, B, C)', 'jiggly-table-of-contents' ),
		'lower-roman'           => __( 'Lowercase Roman (i, ii, iii)', 'jiggly-table-of-contents' ),
		'upper-roman'           => __( 'Uppercase Roman (I, II, III)', 'jiggly-table-of-contents' ),
		'lower-greek'           => __( 'Lowercase Greek', 'jiggly-table-of-contents' ),
		'armenian'              => __( 'Armenian', 'jiggly-table-of-contents' ),
		'lower-armenian'        => __( 'Armenian lowercase', 'jiggly-table-of-contents' ),
		'georgian'              => __( 'Georgian', 'jiggly-table-of-contents' ),
		'cambodian'             => __( 'Khmer', 'jiggly-table-of-contents' ),
		'cjk-decimal'           => __( 'CJK decimal', 'jiggly-table-of-contents' ),
		'cjk-ideographic'       => __( 'CJK ideographic', 'jiggly-table-of-contents' ),
		'cjk-heavenly-stem'     => __( 'Heavenly stems', 'jiggly-table-of-contents' ),
		'cjk-earthly-branch'    => __( 'Earthly branches', 'jiggly-table-of-contents' ),
		'trad-chinese-informal' => __( 'Traditional Chinese', 'jiggly-table-of-contents' ),
		'trad-chinese-formal'   => __( 'Traditional Chinese formal', 'jiggly-table-of-contents' ),
		'japanese-informal'     => __( 'Japanese', 'jiggly-table-of-contents' ),
		'japanese-formal'       => __( 'Japanese formal', 'jiggly-table-of-contents' ),
		'hiragana'              => __( 'Hiragana', 'jiggly-table-of-contents' ),
		'hiragana-iroha'        => __( 'Hiragana iroha', 'jiggly-table-of-contents' ),
		'katakana'              => __( 'Katakana', 'jiggly-table-of-contents' ),
		'katakana-iroha'        => __( 'Katakana iroha', 'jiggly-table-of-contents' ),
		'korean-hangul-formal'  => __( 'Korean Hangul formal', 'jiggly-table-of-contents' ),
		'korean-hanja-informal' => __( 'Korean Hanja', 'jiggly-table-of-contents' ),
		'korean-hanja-formal'   => __( 'Korean Hanja formal', 'jiggly-table-of-contents' ),
		'hangul'                => __( 'Hangul syllables', 'jiggly-table-of-contents' ),
		'hangul-consonant'      => __( 'Hangul consonants', 'jiggly-table-of-contents' ),
		'ethiopic-numeric'      => __( 'Ethiopic', 'jiggly-table-of-contents' ),
		'gujarati'              => __( 'Gujarati', 'jiggly-table-of-contents' ),
		'gurmukhi'              => __( 'Gurmukhi', 'jiggly-table-of-contents' ),
		'kannada'               => __( 'Kannada', 'jiggly-table-of-contents' ),
		'lao'                   => __( 'Lao', 'jiggly-table-of-contents' ),
		'malayalam'             => __( 'Malayalam', 'jiggly-table-of-contents' ),
		'mongolian'             => __( 'Mongolian', 'jiggly-table-of-contents' ),
		'myanmar'               => __( 'Myanmar', 'jiggly-table-of-contents' ),
		'oriya'                 => __( 'Odia', 'jiggly-table-of-contents' ),
		'tamil'                 => __( 'Tamil', 'jiggly-table-of-contents' ),
		'telugu'                => __( 'Telugu', 'jiggly-table-of-contents' ),
		'tibetan'               => __( 'Tibetan', 'jiggly-table-of-contents' ),
		'urdu'                  => __( 'Urdu', 'jiggly-table-of-contents' ),
	);
}

/**
 * The CSS of one further numbering style; empty for the others.
 *
 * @param mixed $format Saved number format.
 * @return string
 */
function jiggly_toc_counter_css( $format ) {
	$format = is_scalar( $format ) ? (string) $format : '';
	if ( ! array_key_exists( $format, jiggly_toc_extra_counters() ) ) {
		return '';
	}
	$style = $format;
	$css   = '';
	if ( 'urdu' === $format ) {
		// Urdu uses the same digits as Persian, which browsers know by that name.
		$style = 'persian';
	} elseif ( 'hangul' === $format ) {
		$style = 'jiggly-hangul';
		$css   = '@counter-style jiggly-hangul{system:alphabetic;symbols:"가" "나" "다" "라" "마" "바" "사" "아" "자" "차" "카" "타" "파" "하";}';
	} elseif ( 'hangul-consonant' === $format ) {
		$style = 'jiggly-hangul-consonant';
		$css   = '@counter-style jiggly-hangul-consonant{system:alphabetic;symbols:"ㄱ" "ㄴ" "ㄷ" "ㄹ" "ㅁ" "ㅂ" "ㅅ" "ㅇ" "ㅈ" "ㅊ" "ㅋ" "ㅌ" "ㅍ" "ㅎ";}';
	}
	$box = '.jiggly-toc.jiggly-toc--numbered.jiggly-toc--digits-' . $format;
	return $css . $box . ' .jiggly-toc__list{list-style-type:' . $style . ';}' . $box . '.jiggly-toc--suffix-paren .jiggly-toc__item::marker{content:counter(list-item,' . $style . ') ") ";}';
}

/**
 * Sanitize the image number for placement after an image.
 *
 * @param mixed $value Candidate value.
 * @return int
 */
function jiggly_toc_sanitize_image_count( $value ) {
	return is_scalar( $value ) && is_numeric( $value ) ? max( 1, min( 20, (int) $value ) ) : 1;
}

/**
 * Sanitize the anchor id prefix.
 *
 * @param mixed $value Candidate value.
 * @return string
 */
function jiggly_toc_sanitize_anchor_prefix( $value ) {
	return is_scalar( $value ) ? substr( sanitize_html_class( (string) $value ), 0, 30 ) : '';
}

/**
 * Sanitize the longest list entry length. Zero keeps entries whole.
 *
 * @param mixed $value Candidate value.
 * @return int
 */
function jiggly_toc_sanitize_entry_length( $value ) {
	return is_scalar( $value ) && is_numeric( $value ) && (int) $value > 0 ? max( 10, min( 200, (int) $value ) ) : 0;
}

/**
 * Sanitize the HTML ids of headings to skip, one per line.
 *
 * @param mixed $value Raw setting value.
 * @return string
 */
function jiggly_toc_sanitize_exclude_ids( $value ) {
	$lines = array();
	foreach ( explode( chr( 10 ), is_scalar( $value ) ? str_replace( chr( 13 ), '', (string) $value ) : '' ) as $line ) {
		$line = trim( wp_strip_all_tags( $line ) );
		if ( '#' === substr( $line, 0, 1 ) ) {
			$line = substr( $line, 1 );
		}
		if ( '' === $line || false !== strpos( $line, ' ' ) || false !== strpos( $line, chr( 9 ) ) || strlen( $line ) > 190 || in_array( $line, $lines, true ) ) {
			continue;
		}
		$lines[] = $line;
		if ( 100 === count( $lines ) ) {
			break;
		}
	}
	return implode( chr( 10 ), $lines );
}

/**
 * Title and item text styles that are set. Anything left at its default is absent.
 *
 * @param array $values Settings.
 * @return array Style name => array( CSS custom property, value ).
 */
function jiggly_toc_type_styles( array $values ) {
	$out = array();
	foreach ( array( 'title-size' => 'title_font_size', 'item-size' => 'item_font_size' ) as $name => $key ) {
		$size = jiggly_toc_sanitize_text_size( isset( $values[ $key ] ) ? $values[ $key ] : 0 );
		if ( $size > 0 ) {
			$out[ $name ] = array( '--jiggly-toc-' . $name, $size . 'px' );
		}
	}
	foreach ( array( 'title-weight' => 'title_font_weight', 'item-weight' => 'item_font_weight' ) as $name => $key ) {
		$weight = jiggly_toc_sanitize_text_weight( isset( $values[ $key ] ) ? $values[ $key ] : '' );
		if ( 'default' !== $weight ) {
			$out[ $name ] = array( '--jiggly-toc-' . $name, $weight );
		}
	}
	foreach ( array( 'title-color' => 'title_color', 'hover-color' => 'hover_color', 'visited-color' => 'visited_color' ) as $name => $key ) {
		$color = isset( $values[ $key ] ) ? sanitize_hex_color( (string) $values[ $key ] ) : '';
		if ( $color ) {
			$out[ $name ] = array( '--jiggly-toc-' . $name, $color );
		}
	}
	return $out;
}

/**
 * Choices for the title and item font weight.
 *
 * @return array
 */
function jiggly_toc_weight_choices() {
	return array(
		'default' => __( 'Theme default', 'jiggly-table-of-contents' ),
		'400'     => __( 'Normal (400)', 'jiggly-table-of-contents' ),
		'500'     => __( 'Medium (500)', 'jiggly-table-of-contents' ),
		'600'     => __( 'Semibold (600)', 'jiggly-table-of-contents' ),
		'700'     => __( 'Bold (700)', 'jiggly-table-of-contents' ),
		'800'     => __( 'Extra bold (800)', 'jiggly-table-of-contents' ),
	);
}

/**
 * Sanitize the automatic paragraph placement count.
 *
 * @param mixed $value Candidate value.
 * @return int
 */
function jiggly_toc_sanitize_paragraph_count( $value ) {
	if ( ! is_scalar( $value ) || ! is_numeric( $value ) ) {
		return 2;
	}
	return max( 1, min( 20, (int) $value ) );
}

/**
 * Sanitize a stored on or off setting.
 *
 * @param mixed $value Candidate value.
 * @return int
 */
function jiggly_toc_sanitize_bool( $value ) {
	return empty( $value ) ? 0 : 1;
}

/**
 * Sanitize the reading speed.
 *
 * @param mixed $value Candidate value.
 * @return int
 */
function jiggly_toc_sanitize_reading_time_wpm( $value ) {
	return is_scalar( $value ) && is_numeric( $value ) ? max( 100, min( 400, (int) $value ) ) : 200;
}

/**
 * Sanitize a nonnegative word threshold.
 *
 * @param mixed $value Candidate value.
 * @return int
 */
function jiggly_toc_sanitize_min_words( $value ) {
	return is_scalar( $value ) && is_numeric( $value ) ? max( 0, min( 100000, (int) $value ) ) : 0;
}

/**
 * Sanitize the long-list split threshold.
 *
 * @param mixed $value Candidate value.
 * @return int
 */
function jiggly_toc_sanitize_split_after( $value ) {
	return is_scalar( $value ) && is_numeric( $value ) ? max( 0, min( 100, (int) $value ) ) : 0;
}

/**
 * Sanitize the free list column choice.
 *
 * @param mixed $value Candidate value.
 * @return string
 */
function jiggly_toc_sanitize_columns( $value ) {
	$value = (string) $value;
	if ( '3' === $value ) {
		return '3';
	}
	return in_array( $value, array( '1', '2' ), true ) ? '2' : '0';
}

/**
 * Sanitize device visibility choices.
 *
 * @param mixed $value Candidate values.
 * @return string[]
 */
function jiggly_toc_sanitize_devices( $value ) {
	return array_values( array_intersect( array( 'phone', 'tablet', 'desktop' ), is_array( $value ) ? $value : array() ) );
}

/**
 * Render the page automatic placement warning and its static preview.
 *
 * @param array|null $values Settings to inspect, or null for saved settings.
 * @return string
 */
function jiggly_toc_pages_warning_markup( $values = null ) {
	$values   = is_array( $values ) ? $values : jiggly_toc_get();
	$types    = isset( $values['post_types'] ) && is_array( $values['post_types'] ) ? $values['post_types'] : array();
	$position = isset( $values['insert_position'] ) ? (string) $values['insert_position'] : 'before_first_heading';
	if ( 'manual' === $position || ! in_array( 'page', $types, true ) ) {
		return '';
	}

	$headings = array(
		array( 'level' => 2, 'text' => __( 'First section', 'jiggly-table-of-contents' ), 'id' => 'jiggly-toc-preview-first' ),
		array( 'level' => 3, 'text' => __( 'More details', 'jiggly-table-of-contents' ), 'id' => 'jiggly-toc-preview-details' ),
	);
	$preview  = Jiggly_Toc_Renderer::render(
		$headings,
		array(
			'title'    => isset( $values['toc_title'] ) ? (string) $values['toc_title'] : '',
			'preset'   => isset( $values['theme_preset'] ) ? (string) $values['theme_preset'] : 'minimal',
			'color_theme' => isset( $values['color_theme'] ) ? (string) $values['color_theme'] : 'none',
			'custom_colors' => ! empty( $values['bg_color'] ) || ! empty( $values['border_color'] ),
			'auto_dark' => ! empty( $values['auto_dark'] ),
			'numbered' => ! empty( $values['numbered'] ),
			'numbering_style' => isset( $values['numbering_style'] ) ? (string) $values['numbering_style'] : 'per_level',
			'open'     => true,
			'smooth'   => false,
			'mobile'   => false,
		)
	);
	$sample   = '<p>' . esc_html__( 'Page introduction.', 'jiggly-table-of-contents' ) . '</p>';
	if ( 'bottom' === $position ) {
		$sample .= $preview;
	} elseif ( 'after_first_paragraph' === $position ) {
		$sample .= $preview . '<h2>' . esc_html( $headings[0]['text'] ) . '</h2>';
	} elseif ( 'before_second_heading' === $position || 'after_second_heading' === $position ) {
		$first  = '<h2>' . esc_html( $headings[0]['text'] ) . '</h2>';
		$second = '<h3>' . esc_html( $headings[1]['text'] ) . '</h3>';
		$sample .= 'before_second_heading' === $position ? $first . $preview . $second : $first . $second . $preview;
	} elseif ( 'before_first_heading' === $position || 'after_first_image' === $position ) {
		// The sample has no image, so it shows the fallback.
		$sample .= $preview . '<h2>' . esc_html( $headings[0]['text'] ) . '</h2>';
	} else {
		$sample = $preview . $sample;
	}

	$html  = '<div class="jiggly-toc-pages-warning notice notice-warning inline">';
	$html .= '<p>' . esc_html__( 'While Pages is selected under Show on, automatic placement also adds a table of contents to pages with enough headings. The front page is skipped.', 'jiggly-table-of-contents' ) . '</p>';
	$html .= '<details><summary>' . esc_html__( 'Show a preview', 'jiggly-table-of-contents' ) . '</summary>';
	$html .= '<div class="jiggly-toc-pages-preview">' . wp_kses_post( $sample ) . '</div></details></div>';
	return $html;
}

/**
 * Draw the page warning custom settings row.
 */
function jiggly_toc_render_pages_warning() {
	echo jiggly_toc_pages_warning_markup(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the markup builder.
}

/**
 * The warning row stores no user value.
 *
 * @return string
 */
function jiggly_toc_sanitize_pages_warning() {
	return '';
}

/**
 * Settings schema. Resolved lazily by the kit, after init.
 *
 * @return array
 */
function jiggly_toc_settings_schema() {
	$schema = array(
		'h_general'         => array(
			'tab'   => 'placement',
			'group' => 'general',
			'type'  => 'heading',
			'label' => __( 'Placement', 'jiggly-table-of-contents' ),
			'tier'  => 'free',
			'mode'  => 'both',
		),
		'enabled'           => array(
			'tab'     => 'placement',
			'group'   => 'general',
			'type'    => 'checkbox',
			'label'   => __( 'Enable table of contents', 'jiggly-table-of-contents' ),
			'default' => 1,
			'tier'    => 'free',
			'mode'    => 'both',
			'help'    => __( 'Add a table of contents to your content. Off: no table of contents is added and no files are loaded. The sitemap shortcode still works.', 'jiggly-table-of-contents' ),
		),
		'post_types'        => array(
			'tab'     => 'placement',
			'group'   => 'general',
			'type'    => 'multi',
			'label'   => __( 'Show on', 'jiggly-table-of-contents' ),
			'default' => array( 'post', 'page' ),
			'choices' => 'jiggly_toc_post_type_choices',
			'tier'    => 'free',
			'mode'    => 'advanced',
			'help'    => __( 'Content types that can show a table of contents. Products are off by default so shop pages stay clean.', 'jiggly-table-of-contents' ),
		),
		'pages_warning'     => array(
			'tab'      => 'placement',
			'group'    => 'general',
			'type'     => 'custom',
			'label'    => __( 'Page automatic placement warning', 'jiggly-table-of-contents' ),
			'default'  => '',
			'tier'     => 'free',
			'mode'     => 'advanced',
			'layout'   => 'full',
			'render'   => 'jiggly_toc_render_pages_warning',
			'sanitize' => array( 'Jiggly_Toc_Transfer', 'sanitize_row' ),
			'help'     => __( 'Shows a style example when Pages is selected under Show on and Automatic placement is not Block or shortcode only. On the site, automatic placement runs only when the table of contents is on and all placement rules are met.', 'jiggly-table-of-contents' ),
		),
		'insert_position'   => array(
			'tab'     => 'placement',
			'group'   => 'general',
			'type'    => 'select',
			'label'   => __( 'Automatic placement', 'jiggly-table-of-contents' ),
			'default' => 'before_first_heading',
			'choices' => array(
				'before_first_heading' => __( 'Before the first heading', 'jiggly-table-of-contents' ),
				'top'                  => __( 'Top of the content', 'jiggly-table-of-contents' ),
				'after_first_heading'  => __( 'After the first heading', 'jiggly-table-of-contents' ),
				'before_second_heading' => __( 'Before the second heading', 'jiggly-table-of-contents' ),
				'after_second_heading' => __( 'After the second heading', 'jiggly-table-of-contents' ),
				'after_first_paragraph' => __( 'After the first paragraph', 'jiggly-table-of-contents' ),
				'after_n_paragraphs'   => __( 'After a number of paragraphs', 'jiggly-table-of-contents' ),
				'after_first_image'    => __( 'After the first image', 'jiggly-table-of-contents' ),
				'float_left'           => __( 'Float left before the first heading', 'jiggly-table-of-contents' ),
				'float_right'          => __( 'Float right before the first heading', 'jiggly-table-of-contents' ),
				'bottom'               => __( 'Bottom of the content', 'jiggly-table-of-contents' ),
				'manual'               => __( 'Block or shortcode only', 'jiggly-table-of-contents' ),
			),
			'tier'    => 'free',
			'mode'    => 'both',
			'help'    => __( 'Where the table of contents is added on its own. A block or shortcode in the content always wins and is never doubled. Without an image, "After the first image" uses the first heading. With only one listed heading, the second heading choices use it.', 'jiggly-table-of-contents' ),
		),
		'insert_paragraph_count' => array(
			'tab'      => 'placement',
			'group'    => 'general',
			'type'     => 'number',
			'label'    => __( 'Paragraph count', 'jiggly-table-of-contents' ),
			'default'  => 2,
			'min'      => 1,
			'max'      => 20,
			'step'     => 1,
			'tier'     => 'free',
			'mode'     => 'advanced',
			'sanitize' => 'jiggly_toc_sanitize_paragraph_count',
			'help'     => __( 'Used when placement is after a number of paragraphs.', 'jiggly-table-of-contents' ),
		),
		'min_headings'      => array(
			'tab'     => 'placement',
			'group'   => 'general',
			'type'    => 'number',
			'label'   => __( 'Minimum headings', 'jiggly-table-of-contents' ),
			'default' => 3,
			'min'     => 1,
			'max'     => 20,
			'step'    => 1,
			'tier'    => 'free',
			'mode'    => 'advanced',
			'help'    => __( 'Automatic placement is skipped when the content has fewer headings than this.', 'jiggly-table-of-contents' ),
		),
		'min_words'         => array(
			'tab'      => 'placement',
			'group'    => 'general',
			'type'     => 'number',
			'label'    => __( 'Minimum words', 'jiggly-table-of-contents' ),
			'default'  => 0,
			'min'      => 0,
			'max'      => 100000,
			'step'     => 1,
			'tier'     => 'free',
			'mode'     => 'advanced',
			'sanitize' => 'jiggly_toc_sanitize_min_words',
			'help'     => __( 'Skip the table of contents when the rendered post has fewer words. Zero turns this rule off. Sidebar widgets do not use this rule.', 'jiggly-table-of-contents' ),
		),
		'combine_pages'     => array(
			'tab'     => 'placement',
			'group'   => 'general',
			'type'    => 'checkbox',
			'label'   => __( 'Combine paginated posts', 'jiggly-table-of-contents' ),
			'default' => 0,
			'tier'    => 'free',
			'mode'    => 'advanced',
			'help'    => __( 'For posts split into pages with the Page Break block, list the headings of every page in the table of contents. Links to other pages go to that page.', 'jiggly-table-of-contents' ),
		),
		'hide_content_with_widget' => array(
			'tab'     => 'placement',
			'group'   => 'general',
			'type'    => 'checkbox',
			'label'   => __( 'Hide the in-content table of contents when the sidebar widget is active', 'jiggly-table-of-contents' ),
			'default' => 0,
			'tier'    => 'free',
			'mode'    => 'advanced',
			'help'    => __( 'By default, an automatically placed list and the sidebar widget both show. Turn this on to show only the widget. On a post that contains a table of contents block or shortcode, the widget does not show.', 'jiggly-table-of-contents' ),
		),
		'insert_image_count' => array(
			'tab'      => 'placement',
			'group'    => 'general',
			'type'     => 'number',
			'label'    => __( 'Image number', 'jiggly-table-of-contents' ),
			'default'  => 1,
			'min'      => 1,
			'max'      => 20,
			'step'     => 1,
			'tier'     => 'free',
			'mode'     => 'advanced',
			'sanitize' => 'jiggly_toc_sanitize_image_count',
			'help'     => __( 'Used by "After the first image". 2 places the list after the second image, and so on. With fewer images, the first heading is used.', 'jiggly-table-of-contents' ),
		),
		'front_page'        => array(
			'tab'     => 'placement',
			'group'   => 'general',
			'type'    => 'checkbox',
			'label'   => __( 'Automatic placement on a static front page', 'jiggly-table-of-contents' ),
			'default' => 0,
			'tier'    => 'free',
			'mode'    => 'advanced',
			'help'    => __( 'By default the front page gets no automatic table of contents. The content type must also be ticked under Show on.', 'jiggly-table-of-contents' ),
		),
		'h_exclusions'      => array(
			'tab'   => 'placement',
			'group' => 'exclusions',
			'type'  => 'heading',
			'label' => __( 'Exclusions', 'jiggly-table-of-contents' ),
			'tier'  => 'free',
			'mode'  => 'advanced',
		),
		'exclude_classes'   => array(
			'tab'     => 'placement',
			'group'   => 'exclusions',
			'type'    => 'selectors',
			'label'   => __( 'Skip headings with these classes', 'jiggly-table-of-contents' ),
			'default' => '.no-toc',
			'rows'    => 3,
			'tier'    => 'free',
			'mode'    => 'advanced',
			'help'    => __( 'One CSS class per line, with or without the leading dot. A heading is skipped when it has the class or sits inside an element that has it. Anything that is not a plain class name is ignored.', 'jiggly-table-of-contents' ),
		),
		'exclude_ids'       => array(
			'tab'      => 'placement',
			'group'    => 'exclusions',
			'type'     => 'textarea',
			'label'    => __( 'Skip headings with these HTML ids', 'jiggly-table-of-contents' ),
			'default'  => '',
			'rows'     => 3,
			'tier'     => 'free',
			'mode'     => 'advanced',
			'sanitize' => 'jiggly_toc_sanitize_exclude_ids',
			'help'     => __( 'One id per line, with or without the leading #. A heading is skipped when it has the id or sits inside an element that has it. Ids are case sensitive and must already be in your content, such as an HTML anchor set in the editor.', 'jiggly-table-of-contents' ),
		),
		'skip_heading_text' => array(
			'tab'      => 'placement',
			'group'    => 'exclusions',
			'type'     => 'textarea',
			'label'    => __( 'Skip headings by text', 'jiggly-table-of-contents' ),
			'default'  => '',
			'rows'     => 5,
			'tier'     => 'free',
			'mode'     => 'advanced',
			'sanitize' => 'jiggly_toc_sanitize_skip_heading_text',
			'help'     => __( 'One rule per line. Use exact text such as Share, or a star wildcard such as Related*.', 'jiggly-table-of-contents' ),
		),
		'h_levels'          => array(
			'tab'   => 'headings',
			'group' => 'levels',
			'type'  => 'heading',
			'label' => __( 'Heading levels', 'jiggly-table-of-contents' ),
			'tier'  => 'free',
			'mode'  => 'advanced',
		),
		'heading_levels'    => array(
			'tab'     => 'headings',
			'group'   => 'levels',
			'type'    => 'multi',
			'label'   => __( 'Headings to list', 'jiggly-table-of-contents' ),
			'default' => array( 'h2', 'h3', 'h4' ),
			'choices' => array(
				'h1' => 'H1',
				'h2' => 'H2',
				'h3' => 'H3',
				'h4' => 'H4',
				'h5' => 'H5',
				'h6' => 'H6',
			),
			'tier'    => 'free',
			'mode'    => 'advanced',
			'help'    => __( 'Which heading levels appear in the list. If none are ticked, H2 to H4 are used.', 'jiggly-table-of-contents' ),
		),
		'h_anchors'         => array(
			'tab'   => 'headings',
			'group' => 'anchors',
			'type'  => 'heading',
			'label' => __( 'Anchors and scrolling', 'jiggly-table-of-contents' ),
			'tier'  => 'free',
			'mode'  => 'advanced',
		),
		'anchor_format'     => array(
			'tab'     => 'headings',
			'group'   => 'anchors',
			'type'    => 'select',
			'label'   => __( 'Anchor format', 'jiggly-table-of-contents' ),
			'default' => 'readable',
			'choices' => array(
				'readable'         => __( 'Readable, any language (current)', 'jiggly-table-of-contents' ),
				'lowercase_dashes' => __( 'Lowercase with dashes', 'jiggly-table-of-contents' ),
				'latin_only'       => __( 'Latin letters only', 'jiggly-table-of-contents' ),
				'ezt_underscore'    => __( 'Underscores, Easy Table of Contents style', 'jiggly-table-of-contents' ),
				'ezt_hyphen'        => __( 'Hyphens, Easy Table of Contents style', 'jiggly-table-of-contents' ),
				'lwp_underscore'    => __( 'Underscores, LuckyWP style', 'jiggly-table-of-contents' ),
				'lwp_hyphen'        => __( 'Hyphens, LuckyWP style', 'jiggly-table-of-contents' ),
				'lwp_native'        => __( 'Underscores, LuckyWP style, any language', 'jiggly-table-of-contents' ),
				'lwp_native_hyphen' => __( 'Hyphens, LuckyWP style, any language', 'jiggly-table-of-contents' ),
				'lwp_counter'       => __( 'Numbered, LuckyWP style (lwptoc1, lwptoc2)', 'jiggly-table-of-contents' ),
			),
			'tier'    => 'free',
			'mode'    => 'advanced',
			'help'    => __( 'Changes the end of the link when someone clicks a heading. Existing ids already in your content are kept.', 'jiggly-table-of-contents' ),
		),
		'lowercase_ids'     => array(
			'tab'     => 'headings',
			'group'   => 'anchors',
			'type'    => 'checkbox',
			'label'   => __( 'Lowercase anchor ids', 'jiggly-table-of-contents' ),
			'default' => 1,
			'tier'    => 'free',
			'mode'    => 'advanced',
			'help'    => __( 'Make generated anchor ids lowercase. Headings that already have an id keep it exactly as it is.', 'jiggly-table-of-contents' ),
		),
		'anchor_prefix'     => array(
			'tab'      => 'headings',
			'group'    => 'anchors',
			'type'     => 'text',
			'label'    => __( 'Anchor id prefix', 'jiggly-table-of-contents' ),
			'default'  => '',
			'tier'     => 'free',
			'mode'     => 'advanced',
			'sanitize' => 'jiggly_toc_sanitize_anchor_prefix',
			'help'     => __( 'Put in front of every id this plugin creates, such as toc-. Letters, numbers, dashes and underscores. Changing it changes existing heading links. Not used with the link formats of other plugins.', 'jiggly-table-of-contents' ),
		),
		'anchor_post_types' => array(
			'tab'     => 'headings',
			'group'   => 'anchors',
			'type'    => 'multi',
			'label'   => __( 'Add heading ids without a list on', 'jiggly-table-of-contents' ),
			'default' => array(),
			'choices' => 'jiggly_toc_post_type_choices',
			'tier'    => 'free',
			'mode'    => 'advanced',
			'help'    => __( 'On these content types, headings get ids even when the page shows no table of contents, so links to a heading still work.', 'jiggly-table-of-contents' ),
		),
		'full_url_links'    => array(
			'tab'     => 'headings',
			'group'   => 'anchors',
			'type'    => 'checkbox',
			'label'   => __( 'Use full page addresses in list links', 'jiggly-table-of-contents' ),
			'default' => 0,
			'tier'    => 'free',
			'mode'    => 'advanced',
			'help'    => __( 'Each link carries the address of the page as well as the heading, for feeds or tools that read the page elsewhere.', 'jiggly-table-of-contents' ),
		),
		'disable_links'     => array(
			'tab'     => 'headings',
			'group'   => 'anchors',
			'type'    => 'checkbox',
			'label'   => __( 'Show the list without links', 'jiggly-table-of-contents' ),
			'default' => 0,
			'tier'    => 'free',
			'mode'    => 'advanced',
			'help'    => __( 'Headings are listed as plain text. Jumping, the current heading highlight and layouts that jump between headings stop working.', 'jiggly-table-of-contents' ),
		),
		'no_headings_message' => array(
			'tab'     => 'headings',
			'group'   => 'anchors',
			'type'    => 'text',
			'label'   => __( 'Message when there are no headings', 'jiggly-table-of-contents' ),
			'default' => '',
			'tier'    => 'free',
			'mode'    => 'advanced',
			'help'    => __( 'Shown to visitors only where you placed the block or shortcode. Leave empty to show nothing.', 'jiggly-table-of-contents' ),
		),
		'scroll_offset'     => array(
			'tab'     => 'headings',
			'group'   => 'anchors',
			'type'    => 'number',
			'label'   => __( 'Desktop jump offset (px)', 'jiggly-table-of-contents' ),
			'default' => 80,
			'min'     => 0,
			'max'     => 400,
			'step'    => 1,
			'tier'    => 'free',
			'mode'    => 'advanced',
			'help'    => __( 'Space left above a heading after a jump, so a sticky header does not cover it. At 80, a taller sticky header is measured and cleared for you. Any other value is used as set.', 'jiggly-table-of-contents' ),
		),
		'mobile_scroll_offset' => array(
			'tab'     => 'headings',
			'group'   => 'anchors',
			'type'    => 'number',
			'label'   => __( 'Mobile jump offset (px)', 'jiggly-table-of-contents' ),
			'default' => 80,
			'min'     => 0,
			'max'     => 400,
			'step'    => 1,
			'tier'    => 'free',
			'mode'    => 'advanced',
			'help'    => __( 'Space left above a heading after a jump on screens narrower than 768 px. At 80, a taller sticky header is measured and cleared for you.', 'jiggly-table-of-contents' ),
		),
		'scroll_offset_selector' => array(
			'tab' => 'headings', 'group' => 'anchors', 'type' => 'text', 'label' => __( 'Measure jump offset from element', 'jiggly-table-of-contents' ),
			'default' => '', 'tier' => 'free', 'mode' => 'advanced', 'sanitize' => 'jiggly_toc_sanitize_offset_selector',
			'help' => __( 'Optional element id or class, such as #site-header or .sticky-header. Its visible bottom edge sets the jump offset.', 'jiggly-table-of-contents' ),
		),
		'divider_back_link' => array(
			'tab' => 'headings', 'group' => 'anchors', 'type' => 'checkbox', 'label' => __( 'Add Back to contents after divider blocks', 'jiggly-table-of-contents' ),
			'default' => 0, 'tier' => 'free', 'mode' => 'advanced', 'help' => __( 'Adds a link after each core Separator block.', 'jiggly-table-of-contents' ),
		),
		'smooth_scroll'     => array(
			'tab'     => 'headings',
			'group'   => 'anchors',
			'type'    => 'checkbox',
			'label'   => __( 'Smooth scrolling', 'jiggly-table-of-contents' ),
			'default' => 1,
			'tier'    => 'free',
			'mode'    => 'both',
			'help'    => __( 'Glide to the heading instead of jumping. Done with CSS only, and skipped for visitors who prefer reduced motion.', 'jiggly-table-of-contents' ),
		),
		'h_layout'          => array(
			'tab'   => 'appearance',
			'group' => 'layout',
			'type'  => 'heading',
			'label' => __( 'Layout', 'jiggly-table-of-contents' ),
			'tier'  => 'free',
			'mode'  => 'advanced',
		),
		'toc_width'         => array(
			'tab'     => 'appearance',
			'group'   => 'layout',
			'type'    => 'select',
			'label'   => __( 'Width', 'jiggly-table-of-contents' ),
			'default' => 'auto',
			'choices' => array(
				'auto'   => __( 'Automatic', 'jiggly-table-of-contents' ),
				'full'   => __( 'Full width', 'jiggly-table-of-contents' ),
				'custom' => __( 'Custom', 'jiggly-table-of-contents' ),
			),
			'tier'    => 'free',
			'mode'    => 'advanced',
			'help'    => __( 'Choose how wide the table of contents can be.', 'jiggly-table-of-contents' ),
		),
		'toc_width_custom'  => array(
			'tab'      => 'appearance',
			'group'    => 'layout',
			'type'     => 'number',
			'label'    => __( 'Custom width (px)', 'jiggly-table-of-contents' ),
			'default'  => 400,
			'min'      => 200,
			'max'      => 1200,
			'step'     => 10,
			'tier'     => 'free',
			'mode'     => 'advanced',
			'sanitize' => 'jiggly_toc_sanitize_width_custom',
			'help'     => __( 'Used when Width is set to Custom.', 'jiggly-table-of-contents' ),
		),
		'toc_align'         => array(
			'tab'     => 'appearance',
			'group'   => 'layout',
			'type'    => 'select',
			'label'   => __( 'Alignment', 'jiggly-table-of-contents' ),
			'default' => 'left',
			'choices' => array(
				'left'   => __( 'Left', 'jiggly-table-of-contents' ),
				'center' => __( 'Center', 'jiggly-table-of-contents' ),
				'right'  => __( 'Right', 'jiggly-table-of-contents' ),
			),
			'tier'    => 'free',
			'mode'    => 'advanced',
			'help'    => __( 'Left and right follow the page writing direction.', 'jiggly-table-of-contents' ),
		),
		'font_size'         => array(
			'tab'     => 'appearance',
			'group'   => 'layout',
			'type'    => 'select',
			'label'   => __( 'Font size', 'jiggly-table-of-contents' ),
			'default' => 'normal',
			'choices' => array(
				'small'  => __( 'Small', 'jiggly-table-of-contents' ),
				'normal' => __( 'Normal', 'jiggly-table-of-contents' ),
				'large'  => __( 'Large', 'jiggly-table-of-contents' ),
			),
			'tier'    => 'free',
			'mode'    => 'advanced',
			'help'    => __( 'Choose a smaller or larger text size for the table of contents.', 'jiggly-table-of-contents' ),
		),
		'title_font_size'   => array(
			'tab'      => 'appearance',
			'group'    => 'layout',
			'type'     => 'number',
			'label'    => __( 'Title font size (px)', 'jiggly-table-of-contents' ),
			'default'  => 0,
			'min'      => 0,
			'max'      => 48,
			'step'     => 1,
			'tier'     => 'free',
			'mode'     => 'advanced',
			'sanitize' => 'jiggly_toc_sanitize_text_size',
			'help'     => __( 'Zero keeps the normal size. Other values run from 10 to 48.', 'jiggly-table-of-contents' ),
		),
		'title_font_weight' => array(
			'tab'      => 'appearance',
			'group'    => 'layout',
			'type'     => 'select',
			'label'    => __( 'Title font weight', 'jiggly-table-of-contents' ),
			'default'  => 'default',
			'choices'  => jiggly_toc_weight_choices(),
			'tier'     => 'free',
			'mode'     => 'advanced',
			'sanitize' => 'jiggly_toc_sanitize_text_weight',
			'help'     => __( 'How heavy the title text looks.', 'jiggly-table-of-contents' ),
		),
		'item_font_size'    => array(
			'tab'      => 'appearance',
			'group'    => 'layout',
			'type'     => 'number',
			'label'    => __( 'Item font size (px)', 'jiggly-table-of-contents' ),
			'default'  => 0,
			'min'      => 0,
			'max'      => 48,
			'step'     => 1,
			'tier'     => 'free',
			'mode'     => 'advanced',
			'sanitize' => 'jiggly_toc_sanitize_text_size',
			'help'     => __( 'Size of the list entries. Zero keeps the normal size. Other values run from 10 to 48.', 'jiggly-table-of-contents' ),
		),
		'item_font_weight'  => array(
			'tab'      => 'appearance',
			'group'    => 'layout',
			'type'     => 'select',
			'label'    => __( 'Item font weight', 'jiggly-table-of-contents' ),
			'default'  => 'default',
			'choices'  => jiggly_toc_weight_choices(),
			'tier'     => 'free',
			'mode'     => 'advanced',
			'sanitize' => 'jiggly_toc_sanitize_text_weight',
			'help'     => __( 'How heavy the list links look.', 'jiggly-table-of-contents' ),
		),
		'item_spacing'      => array(
			'tab' => 'appearance', 'group' => 'layout', 'type' => 'number', 'label' => __( 'List item spacing (px)', 'jiggly-table-of-contents' ),
			'default' => 0, 'min' => 0, 'max' => 100, 'step' => 1, 'tier' => 'free', 'mode' => 'advanced', 'sanitize' => 'jiggly_toc_sanitize_optional_pixels',
			'help' => __( 'Zero keeps the current spacing.', 'jiggly-table-of-contents' ),
		),
		'line_height'       => array(
			'tab' => 'appearance', 'group' => 'layout', 'type' => 'number', 'label' => __( 'Line height (percent)', 'jiggly-table-of-contents' ),
			'default' => 0, 'min' => 0, 'max' => 250, 'step' => 5, 'tier' => 'free', 'mode' => 'advanced', 'sanitize' => 'jiggly_toc_sanitize_line_height',
			'help' => __( 'Zero follows the theme. Other values run from 100 to 250.', 'jiggly-table-of-contents' ),
		),
		'list_flat'         => array(
			'tab'     => 'appearance',
			'group'   => 'layout',
			'type'    => 'checkbox',
			'label'   => __( 'Flat list', 'jiggly-table-of-contents' ),
			'default' => 0,
			'tier'    => 'free',
			'mode'    => 'advanced',
			'help'    => __( 'Shows every heading at one level without nesting.', 'jiggly-table-of-contents' ),
		),
		'toc_title'         => array(
			'tab'     => 'appearance',
			'group'   => 'layout',
			'type'    => 'text',
			'label'   => __( 'Title', 'jiggly-table-of-contents' ),
			'default' => __( 'Table of Contents', 'jiggly-table-of-contents' ),
			'tier'    => 'free',
			'mode'    => 'advanced',
			'help'    => __( 'Shown above the list. If you empty it, the word Contents is used.', 'jiggly-table-of-contents' ),
		),
		'title_tag'         => array(
			'tab'      => 'appearance',
			'group'    => 'layout',
			'type'     => 'select',
			'label'    => __( 'Title HTML tag', 'jiggly-table-of-contents' ),
			'default'  => 'span',
			'choices'  => array(
				'span' => __( 'Plain text (span)', 'jiggly-table-of-contents' ),
				'h2'   => __( 'Heading 2 (h2)', 'jiggly-table-of-contents' ),
				'h3'   => __( 'Heading 3 (h3)', 'jiggly-table-of-contents' ),
				'h4'   => __( 'Heading 4 (h4)', 'jiggly-table-of-contents' ),
				'h5'   => __( 'Heading 5 (h5)', 'jiggly-table-of-contents' ),
				'h6'   => __( 'Heading 6 (h6)', 'jiggly-table-of-contents' ),
			),
			'tier'     => 'free',
			'mode'     => 'advanced',
			'sanitize' => 'jiggly_toc_sanitize_title_tag',
			'help'     => __( 'Changes the page markup around the title. The look stays the same. The title is never listed in the table of contents.', 'jiggly-table-of-contents' ),
		),
		'toggle_show_label' => array(
			'tab'      => 'appearance',
			'group'    => 'layout',
			'type'     => 'text',
			'label'    => __( 'Show label', 'jiggly-table-of-contents' ),
			'default'  => __( 'Show', 'jiggly-table-of-contents' ),
			'tier'     => 'free',
			'mode'     => 'advanced',
			'sanitize' => 'jiggly_toc_sanitize_back_label',
			'help'     => __( 'Screen reader text announced when the table of contents is closed.', 'jiggly-table-of-contents' ),
		),
		'toggle_hide_label' => array(
			'tab'      => 'appearance',
			'group'    => 'layout',
			'type'     => 'text',
			'label'    => __( 'Hide label', 'jiggly-table-of-contents' ),
			'default'  => __( 'Hide', 'jiggly-table-of-contents' ),
			'tier'     => 'free',
			'mode'     => 'advanced',
			'sanitize' => 'jiggly_toc_sanitize_back_label',
			'help'     => __( 'Screen reader text announced when the table of contents is open.', 'jiggly-table-of-contents' ),
		),
		'toggle_labels_visible' => array(
			'tab' => 'appearance', 'group' => 'layout', 'type' => 'checkbox', 'label' => __( 'Show the Show and Hide text', 'jiggly-table-of-contents' ),
			'default' => 0, 'tier' => 'free', 'mode' => 'advanced',
			'help' => __( 'Displays the editable toggle label next to the title. It remains available to screen readers when this is off.', 'jiggly-table-of-contents' ),
		),
		'show_more_label'   => array(
			'tab' => 'appearance', 'group' => 'layout', 'type' => 'text', 'label' => __( 'Show more text', 'jiggly-table-of-contents' ),
			'default' => '', 'tier' => 'free', 'mode' => 'advanced', 'sanitize' => 'jiggly_toc_sanitize_back_label', 'help' => __( 'Leave empty to use Show more.', 'jiggly-table-of-contents' ),
		),
		'show_less_label'   => array(
			'tab' => 'appearance', 'group' => 'layout', 'type' => 'text', 'label' => __( 'Show less text', 'jiggly-table-of-contents' ),
			'default' => '', 'tier' => 'free', 'mode' => 'advanced', 'sanitize' => 'jiggly_toc_sanitize_back_label', 'help' => __( 'Leave empty to use "Show less". With plugin CSS off, an empty field keeps one label.', 'jiggly-table-of-contents' ),
		),
		'title_align'       => array(
			'tab' => 'appearance', 'group' => 'layout', 'type' => 'select', 'label' => __( 'Title alignment', 'jiggly-table-of-contents' ), 'default' => '',
			'choices' => array( '' => __( 'Current alignment', 'jiggly-table-of-contents' ), 'left' => __( 'Left', 'jiggly-table-of-contents' ), 'center' => __( 'Center', 'jiggly-table-of-contents' ), 'right' => __( 'Right', 'jiggly-table-of-contents' ) ),
			'tier' => 'free', 'mode' => 'advanced', 'sanitize' => 'jiggly_toc_sanitize_title_align',
			'help' => __( 'Leave unchanged to use the alignment supplied by the selected style.', 'jiggly-table-of-contents' ),
		),
		'theme_preset'      => array(
			'tab'     => 'appearance',
			'group'   => 'layout',
			'type'    => 'select',
			'label'   => __( 'Style', 'jiggly-table-of-contents' ),
			'default' => 'minimal',
			'choices' => array(
				'minimal' => __( 'Minimal', 'jiggly-table-of-contents' ),
				'card'    => __( 'Card', 'jiggly-table-of-contents' ),
				'boxed'   => __( 'Boxed', 'jiggly-table-of-contents' ),
				'dark'        => __( 'Dark', 'jiggly-table-of-contents' ),
				'transparent' => __( 'Transparent', 'jiggly-table-of-contents' ),
			),
			'tier'    => 'free',
			'mode'    => 'both',
			'help'    => __( 'The look of the table of contents. Your theme fonts are used. Card, Boxed and Dark set their own colors.', 'jiggly-table-of-contents' ),
		),
		'color_theme'       => array(
			'tab'      => 'appearance',
			'group'    => 'layout',
			'type'     => 'select',
			'label'    => __( 'Color theme', 'jiggly-table-of-contents' ),
			'default'  => 'none',
			'choices'  => array(
				'none'   => __( 'Look only (no color theme)', 'jiggly-table-of-contents' ),
				'ocean'  => __( 'Ocean', 'jiggly-table-of-contents' ),
				'sunset' => __( 'Sunset', 'jiggly-table-of-contents' ),
				'forest' => __( 'Forest', 'jiggly-table-of-contents' ),
				'slate'  => __( 'Slate', 'jiggly-table-of-contents' ),
				'rose'   => __( 'Rose', 'jiggly-table-of-contents' ),
				'sand'   => __( 'Sand', 'jiggly-table-of-contents' ),
			),
			'tier'     => 'free',
			'mode'     => 'both',
			'sanitize' => 'jiggly_toc_sanitize_color_theme',
			'help'     => __( 'A ready-made set of colors for the card. It works with every look.', 'jiggly-table-of-contents' ),
		),
		'auto_dark'         => array(
			'tab'     => 'appearance',
			'group'   => 'layout',
			'type'    => 'checkbox',
			'label'   => __( 'Follow dark mode', 'jiggly-table-of-contents' ),
			'default' => 0,
			'tier'    => 'free',
			'mode'    => 'both',
			'help'    => __( "Switches the light styles to dark colors when the visitor's device uses dark mode, or your theme marks dark mode in a common way. Color themes keep their own colors.", 'jiggly-table-of-contents' ),
		),
		'numbered'          => array(
			'tab'     => 'appearance',
			'group'   => 'layout',
			'type'    => 'checkbox',
			'label'   => __( 'Numbered list', 'jiggly-table-of-contents' ),
			'default' => 1,
			'tier'    => 'free',
			'mode'    => 'both',
			'help'    => __( 'Number the entries. Off: bullets are used.', 'jiggly-table-of-contents' ),
		),
		'reading_time'      => array(
			'tab'      => 'appearance',
			'group'    => 'layout',
			'type'     => 'checkbox',
			'label'    => __( 'Reading time', 'jiggly-table-of-contents' ),
			'default'  => 0,
			'tier'     => 'free',
			'mode'     => 'both',
			'sanitize' => 'jiggly_toc_sanitize_bool',
			'help'     => __( 'Show the reading time in the table of contents header. Paginated posts count the current page only. Sidebar widgets do not show it.', 'jiggly-table-of-contents' ),
		),
		'reading_time_wpm'  => array(
			'tab'      => 'appearance',
			'group'    => 'layout',
			'type'     => 'number',
			'label'    => __( 'Reading speed in words per minute', 'jiggly-table-of-contents' ),
			'default'  => 200,
			'min'      => 100,
			'max'      => 400,
			'step'     => 1,
			'tier'     => 'free',
			'mode'     => 'advanced',
			'sanitize' => 'jiggly_toc_sanitize_reading_time_wpm',
			'help'     => __( 'Used to calculate the total reading time.', 'jiggly-table-of-contents' ),
		),
		'columns'           => array(
			'tab'      => 'appearance',
			'group'    => 'layout',
			'type'     => 'select',
			'label'    => __( 'List columns', 'jiggly-table-of-contents' ),
			'default'  => '0',
			'choices'  => array(
				0 => __( 'One column', 'jiggly-table-of-contents' ),
				2 => __( 'Two columns', 'jiggly-table-of-contents' ),
				3 => __( 'Three columns', 'jiggly-table-of-contents' ),
			),
			'tier'     => 'free',
			'mode'     => 'both',
			'sanitize' => 'jiggly_toc_sanitize_columns',
			'help'     => __( 'Two columns start at 768 pixels. Three columns start with two at 768 pixels, then use three at 1024 pixels.', 'jiggly-table-of-contents' ),
		),
		'show_devices'      => array(
			'tab'      => 'appearance',
			'group'    => 'layout',
			'type'     => 'multi',
			'label'    => __( 'Show on', 'jiggly-table-of-contents' ),
			'default'  => array( 'phone', 'tablet', 'desktop' ),
			'choices'  => array(
				'phone'   => __( 'Phone', 'jiggly-table-of-contents' ),
				'tablet'  => __( 'Tablet', 'jiggly-table-of-contents' ),
				'desktop' => __( 'Desktop', 'jiggly-table-of-contents' ),
			),
			'tier'     => 'free',
			'mode'     => 'advanced',
			'sanitize' => 'jiggly_toc_sanitize_devices',
			'help'     => __( 'Choose the screen sizes where the table of contents is visible.', 'jiggly-table-of-contents' ),
		),
		'nofollow_links'    => array(
			'tab'      => 'appearance',
			'group'    => 'layout',
			'type'     => 'checkbox',
			'label'    => __( 'Add nofollow to links', 'jiggly-table-of-contents' ),
			'default'  => 0,
			'tier'     => 'free',
			'mode'     => 'advanced',
			'sanitize' => 'jiggly_toc_sanitize_bool',
			'help'     => __( 'Add rel="nofollow" to every table of contents link.', 'jiggly-table-of-contents' ),
		),
		'split_after'       => array(
			'tab'      => 'appearance',
			'group'    => 'layout',
			'type'     => 'number',
			'label'    => __( 'Collapse long lists after', 'jiggly-table-of-contents' ),
			'default'  => 0,
			'min'      => 0,
			'max'      => 100,
			'step'     => 1,
			'tier'     => 'free',
			'mode'     => 'advanced',
			'sanitize' => 'jiggly_toc_sanitize_split_after',
			'help'     => __( 'Put extra top-level items under Show more. Zero leaves the full list open.', 'jiggly-table-of-contents' ),
		),
		'numbering_style'   => array(
			'tab'     => 'appearance',
			'group'   => 'layout',
			'type'    => 'select',
			'label'   => __( 'Numbering style', 'jiggly-table-of-contents' ),
			'default' => 'per_level',
			'choices' => array(
				'every_level' => __( 'Numbers on every level (1, 2, 3)', 'jiggly-table-of-contents' ),
				'per_level'   => __( '1, A, i by level (default)', 'jiggly-table-of-contents' ),
				'top_only'    => __( 'Numbers on the top level only', 'jiggly-table-of-contents' ),
			),
			'tier'    => 'free',
			'mode'    => 'advanced',
			'help'    => __( 'How numbers look on nested levels. Used only when Numbered list is on.', 'jiggly-table-of-contents' ),
		),
		'number_format'     => array(
			'tab'      => 'appearance',
			'group'    => 'layout',
			'type'     => 'select',
			'label'    => __( 'Number format', 'jiggly-table-of-contents' ),
			'default'  => 'default',
			'choices'  => array(
				'default'      => __( 'Standard (1, 2, 3)', 'jiggly-table-of-contents' ),
				'arabic-indic' => __( 'Arabic (١, ٢, ٣)', 'jiggly-table-of-contents' ),
				'persian'      => __( 'Persian (۱, ۲, ۳)', 'jiggly-table-of-contents' ),
				'devanagari'   => __( 'Devanagari (१, २, ३)', 'jiggly-table-of-contents' ),
				'thai'         => __( 'Thai (๑, ๒, ๓)', 'jiggly-table-of-contents' ),
				'simp-chinese-informal' => __( 'Simplified Chinese (一, 二, 三)', 'jiggly-table-of-contents' ),
				'simp-chinese-formal'   => __( 'Simplified Chinese formal (壹, 贰, 叁)', 'jiggly-table-of-contents' ),
				'bengali'               => __( 'Bengali (১, ২, ৩)', 'jiggly-table-of-contents' ),
				'hebrew'                => __( 'Hebrew (א, ב, ג)', 'jiggly-table-of-contents' ),
			) + jiggly_toc_extra_counters(),
			'tier'     => 'free',
			'mode'     => 'advanced',
			'sanitize' => 'jiggly_toc_sanitize_number_format',
			'help'     => __( 'Digits used when Numbered list is on. A format other than Standard uses the same digits on every level.', 'jiggly-table-of-contents' ),
		),
		'number_suffix'     => array(
			'tab'     => 'appearance',
			'group'   => 'layout',
			'type'    => 'select',
			'label'   => __( 'After each number', 'jiggly-table-of-contents' ),
			'default' => 'period',
			'choices' => array(
				'period' => __( 'Period (1.)', 'jiggly-table-of-contents' ),
				'paren'  => __( 'Parenthesis (1))', 'jiggly-table-of-contents' ),
			),
			'tier'    => 'free',
			'mode'    => 'advanced',
			'help'    => __( 'Used when Numbered list is on. Browsers without marker styling keep the period.', 'jiggly-table-of-contents' ),
		),
		'bullet_style'      => array(
			'tab'     => 'appearance',
			'group'   => 'layout',
			'type'    => 'select',
			'label'   => __( 'Bullet style', 'jiggly-table-of-contents' ),
			'default' => 'default',
			'choices' => array(
				'default' => __( 'Standard', 'jiggly-table-of-contents' ),
				'disc'    => __( 'Disc on every level', 'jiggly-table-of-contents' ),
				'circle'  => __( 'Circle', 'jiggly-table-of-contents' ),
				'square'  => __( 'Square', 'jiggly-table-of-contents' ),
				'hyphen'  => __( 'Hyphen', 'jiggly-table-of-contents' ),
				'disclosure-open'   => __( 'Open triangle', 'jiggly-table-of-contents' ),
				'disclosure-closed' => __( 'Closed triangle', 'jiggly-table-of-contents' ),
				'none'              => __( 'No bullet', 'jiggly-table-of-contents' ),
			),
			'tier'    => 'free',
			'mode'    => 'advanced',
			'help'    => __( 'Used when Numbered list is off.', 'jiggly-table-of-contents' ),
		),
		'title_row'         => array(
			'tab'     => 'appearance',
			'group'   => 'layout',
			'type'    => 'select',
			'label'   => __( 'Title row', 'jiggly-table-of-contents' ),
			'default' => 'toggle',
			'choices' => array(
				'toggle' => __( 'Title with a show and hide button', 'jiggly-table-of-contents' ),
				'static' => __( 'Title only, list always open', 'jiggly-table-of-contents' ),
				'hidden' => __( 'No title row, list always open', 'jiggly-table-of-contents' ),
			),
			'tier'    => 'free',
			'mode'    => 'advanced',
			'help'    => __( 'With the list always open, the open and close settings have no effect.', 'jiggly-table-of-contents' ),
		),
		'max_entry_length'  => array(
			'tab'      => 'appearance',
			'group'    => 'layout',
			'type'     => 'number',
			'label'    => __( 'Shorten entries longer than (characters)', 'jiggly-table-of-contents' ),
			'default'  => 0,
			'min'      => 0,
			'max'      => 200,
			'step'     => 1,
			'tier'     => 'free',
			'mode'     => 'advanced',
			'sanitize' => 'jiggly_toc_sanitize_entry_length',
			'help'     => __( 'Zero keeps every entry whole. A shortened entry shows the full heading on hover.', 'jiggly-table-of-contents' ),
		),
		'disable_css'       => array(
			'tab'     => 'appearance',
			'group'   => 'layout',
			'type'    => 'checkbox',
			'label'   => __( 'Do not load the plugin CSS', 'jiggly-table-of-contents' ),
			'default' => 0,
			'tier'    => 'free',
			'mode'    => 'advanced',
			'help'    => __( 'For sites that style the list in the theme. Styles, colors, columns, sticky, device hiding and number formats set here stop working.', 'jiggly-table-of-contents' ),
		),
		'default_open'      => array(
			'tab'     => 'appearance',
			'group'   => 'layout',
			'type'    => 'checkbox',
			'label'   => __( 'Open by default', 'jiggly-table-of-contents' ),
			'default' => 1,
			'tier'    => 'free',
			'mode'    => 'both',
			'help'    => __( 'Show the list expanded. Visitors can always open and close it.', 'jiggly-table-of-contents' ),
		),
		'collapse_mobile'   => array(
			'tab'     => 'appearance',
			'group'   => 'layout',
			'type'    => 'checkbox',
			'label'   => __( 'Close on small screens', 'jiggly-table-of-contents' ),
			'default' => 0,
			'tier'    => 'free',
			'mode'    => 'both',
			'help'    => __( 'Start closed on phones. This needs a tiny script that runs after the page paints, so the layout can shift slightly.', 'jiggly-table-of-contents' ),
		),
		'sticky'            => array(
			'tab'     => 'appearance',
			'group'   => 'layout',
			'type'    => 'checkbox',
			'label'   => __( 'Sticky table of contents', 'jiggly-table-of-contents' ),
			'default' => 0,
			'tier'    => 'free',
			'mode'    => 'advanced',
			'help'    => __( 'Keep the table of contents at the top while the page scrolls. This applies to a list in a sidebar or column on screens 768 px wide and larger, including a column block inside the article. A list placed directly in the article text does not stick, and the compact widget does not stick.','jiggly-table-of-contents' ),
		),
		'sticky_offset'     => array(
			'tab'      => 'appearance',
			'group'    => 'layout',
			'type'     => 'number',
			'label'    => __( 'Sticky top offset (px)', 'jiggly-table-of-contents' ),
			'default'  => 24,
			'min'      => 0,
			'max'      => 400,
			'step'     => 1,
			'tier'     => 'free',
			'mode'     => 'advanced',
			'sanitize' => 'jiggly_toc_sanitize_sticky_offset',
			'help'     => __( 'Space above the sticky table of contents. Increase it when your theme has a fixed header.', 'jiggly-table-of-contents' ),
		),
		'scroll_spy'        => array(
			'tab'     => 'appearance',
			'group'   => 'layout',
			'type'    => 'checkbox',
			'label'   => __( 'Highlight the current heading', 'jiggly-table-of-contents' ),
			'default' => 0,
			'tier'    => 'free',
			'mode'    => 'advanced',
			'help'    => __( 'Highlight the link for the heading that is currently in view.', 'jiggly-table-of-contents' ),
		),
		'collapse_icon'     => array(
			'tab'     => 'appearance',
			'group'   => 'layout',
			'type'    => 'select',
			'label'   => __( 'Collapse toggle icon', 'jiggly-table-of-contents' ),
			'default' => 'chevron',
			'choices' => array(
				'chevron'   => __( 'Chevron', 'jiggly-table-of-contents' ),
				'plus-minus' => __( 'Plus and minus', 'jiggly-table-of-contents' ),
				'caret'      => __( 'Caret', 'jiggly-table-of-contents' ),
			),
			'tier'    => 'free',
			'mode'    => 'advanced',
			'help'    => __( 'Choose the icon shown beside the collapsible title.', 'jiggly-table-of-contents' ),
		),
		'back_to_toc'       => array(
			'tab'     => 'appearance',
			'group'   => 'layout',
			'type'    => 'checkbox',
			'label'   => __( 'Back-to-contents link', 'jiggly-table-of-contents' ),
			'default' => 0,
			'tier'    => 'free',
			'mode'    => 'advanced',
			'help'    => __( 'Show a small link after the table of contents has scrolled out of view.', 'jiggly-table-of-contents' ),
		),
		'back_to_toc_position' => array(
			'tab'     => 'appearance',
			'group'   => 'layout',
			'type'    => 'select',
			'label'   => __( 'Back-to-contents position', 'jiggly-table-of-contents' ),
			'default' => 'bottom-right',
			'choices' => array(
				'bottom-right' => __( 'Bottom right', 'jiggly-table-of-contents' ),
				'bottom-left'  => __( 'Bottom left', 'jiggly-table-of-contents' ),
			),
			'tier'    => 'free',
			'mode'    => 'advanced',
			'help'    => __( 'The side follows the page direction on right-to-left sites.', 'jiggly-table-of-contents' ),
		),
		'back_to_toc_label' => array(
			'tab'      => 'appearance',
			'group'    => 'layout',
			'type'     => 'text',
			'label'    => __( 'Back-to-contents label', 'jiggly-table-of-contents' ),
			'default'  => __( 'Back to contents', 'jiggly-table-of-contents' ),
			'tier'     => 'free',
			'mode'     => 'advanced',
			'sanitize' => 'jiggly_toc_sanitize_back_label',
			'help'     => __( 'Text shown in the return link.', 'jiggly-table-of-contents' ),
		),
		'h_colors'          => array(
			'tab'   => 'appearance',
			'group' => 'colors',
			'type'  => 'heading',
			'label' => __( 'Color and width', 'jiggly-table-of-contents' ),
			'tier'  => 'free',
			'mode'  => 'advanced',
		),
		'bg_color'          => array(
			'tab'     => 'appearance',
			'group'   => 'colors',
			'type'    => 'color',
			'label'   => __( 'Background color', 'jiggly-table-of-contents' ),
			'default' => '',
			'tier'    => 'free',
			'mode'    => 'advanced',
			'help'    => __( 'Leave empty to use the look or color theme.', 'jiggly-table-of-contents' ),
		),
		'text_color'        => array(
			'tab'     => 'appearance',
			'group'   => 'colors',
			'type'    => 'color',
			'label'   => __( 'Text color', 'jiggly-table-of-contents' ),
			'default' => '',
			'tier'    => 'free',
			'mode'    => 'advanced',
			'help'    => __( 'Leave empty to use the look or color theme.', 'jiggly-table-of-contents' ),
		),
		'border_color'      => array(
			'tab'     => 'appearance',
			'group'   => 'colors',
			'type'    => 'color',
			'label'   => __( 'Border color', 'jiggly-table-of-contents' ),
			'default' => '',
			'tier'    => 'free',
			'mode'    => 'advanced',
			'help'    => __( 'Leave empty to use the look or color theme.', 'jiggly-table-of-contents' ),
		),
		'border_width'      => array(
			'tab' => 'appearance', 'group' => 'colors', 'type' => 'number', 'label' => __( 'Border width (px)', 'jiggly-table-of-contents' ),
			'default' => 0, 'min' => 0, 'max' => 20, 'step' => 1, 'tier' => 'free', 'mode' => 'advanced', 'sanitize' => 'jiggly_toc_sanitize_optional_pixels',
			'help' => __( 'Zero keeps the border width set by the selected style.', 'jiggly-table-of-contents' ),
		),
		'border_radius'     => array(
			'tab' => 'appearance', 'group' => 'colors', 'type' => 'number', 'label' => __( 'Border radius (px)', 'jiggly-table-of-contents' ),
			'default' => 0, 'min' => 0, 'max' => 100, 'step' => 1, 'tier' => 'free', 'mode' => 'advanced', 'sanitize' => 'jiggly_toc_sanitize_optional_pixels',
			'help' => __( 'Zero keeps the radius set by the selected style.', 'jiggly-table-of-contents' ),
		),
		'title_bg_color'   => array(
			'tab' => 'appearance', 'group' => 'colors', 'type' => 'color', 'label' => __( 'Title background color', 'jiggly-table-of-contents' ),
			'default' => '', 'tier' => 'free', 'mode' => 'advanced', 'sanitize' => 'sanitize_hex_color',
			'help' => __( 'Leave empty to keep the title background transparent.', 'jiggly-table-of-contents' ),
		),
		'bullet_color'     => array(
			'tab' => 'appearance', 'group' => 'colors', 'type' => 'color', 'label' => __( 'Bullet color', 'jiggly-table-of-contents' ),
			'default' => '', 'tier' => 'free', 'mode' => 'advanced', 'sanitize' => 'sanitize_hex_color',
			'help' => __( 'Leave empty to keep the current bullet color.', 'jiggly-table-of-contents' ),
		),
		'gradient_start'   => array(
			'tab' => 'appearance', 'group' => 'colors', 'type' => 'color', 'label' => __( 'Gradient start color', 'jiggly-table-of-contents' ),
			'default' => '', 'tier' => 'free', 'mode' => 'advanced', 'sanitize' => 'sanitize_hex_color',
			'help' => __( 'Set both gradient colors to replace the current background.', 'jiggly-table-of-contents' ),
		),
		'gradient_end'     => array(
			'tab' => 'appearance', 'group' => 'colors', 'type' => 'color', 'label' => __( 'Gradient end color', 'jiggly-table-of-contents' ),
			'default' => '', 'tier' => 'free', 'mode' => 'advanced', 'sanitize' => 'sanitize_hex_color',
			'help' => __( 'Set both gradient colors to replace the current background.', 'jiggly-table-of-contents' ),
		),
		'link_color'        => array(
			'tab'     => 'appearance',
			'group'   => 'colors',
			'type'    => 'color',
			'label'   => __( 'Link color', 'jiggly-table-of-contents' ),
			'default' => '',
			'tier'    => 'free',
			'mode'    => 'advanced',
			'help'    => __( 'Leave empty to use the look or color theme.', 'jiggly-table-of-contents' ),
		),
		'title_color'       => array(
			'tab'     => 'appearance',
			'group'   => 'colors',
			'type'    => 'color',
			'label'   => __( 'Title color', 'jiggly-table-of-contents' ),
			'default' => '',
			'tier'    => 'free',
			'mode'    => 'advanced',
			'help'    => __( 'Used in light and dark mode. Leave empty to use the text color.', 'jiggly-table-of-contents' ),
		),
		'hover_color'       => array(
			'tab'     => 'appearance',
			'group'   => 'colors',
			'type'    => 'color',
			'label'   => __( 'Link hover color', 'jiggly-table-of-contents' ),
			'default' => '',
			'tier'    => 'free',
			'mode'    => 'advanced',
			'help'    => __( 'Color of a link under the pointer or with keyboard focus. Used in light and dark mode.', 'jiggly-table-of-contents' ),
		),
		'visited_color'     => array(
			'tab'     => 'appearance',
			'group'   => 'colors',
			'type'    => 'color',
			'label'   => __( 'Visited link color', 'jiggly-table-of-contents' ),
			'default' => '',
			'tier'    => 'free',
			'mode'    => 'advanced',
			'help'    => __( 'Color of links the visitor already followed. Used in light and dark mode.', 'jiggly-table-of-contents' ),
		),
		'accent_color'      => array(
			'tab'     => 'appearance',
			'group'   => 'colors',
			'type'    => 'color',
			'label'   => __( 'Accent color', 'jiggly-table-of-contents' ),
			'default' => '',
			'tier'    => 'free',
			'mode'    => 'advanced',
			'help'    => __( 'Used for links and the Transparent side line. Card, Boxed, Dark and color themes use their own colors instead. Leave empty to inherit your theme colors.', 'jiggly-table-of-contents' ),
		),
		'number_color'      => array(
			'tab'     => 'appearance',
			'group'   => 'colors',
			'type'    => 'color',
			'label'   => __( 'Number color', 'jiggly-table-of-contents' ),
			'default' => '',
			'tier'    => 'free',
			'mode'    => 'advanced',
			'help'    => __( 'Used for list numbers. A color theme uses its own number color instead. Without a color theme, leave empty to inherit the text color.', 'jiggly-table-of-contents' ),
		),
		'max_width'         => array(
			'tab'     => 'appearance',
			'group'   => 'colors',
			'type'    => 'number',
			'label'   => __( 'Maximum width (px)', 'jiggly-table-of-contents' ),
			'default' => 0,
			'min'     => 0,
			'max'     => 1200,
			'step'    => 10,
			'tier'    => 'free',
			'mode'    => 'advanced',
			'help'    => __( 'Limit Automatic width. Floated boxes use the smaller of 40% and this limit on tablets and desktops. On phones, this limit remains after the float is removed. 0 sets no limit. Full width and Custom use their Width settings instead.', 'jiggly-table-of-contents' ),
		),
		'h_compat'          => array(
			'tab'   => 'compatibility',
			'group' => 'compat',
			'type'  => 'heading',
			'label' => __( 'Switching from another plugin', 'jiggly-table-of-contents' ),
			'tier'  => 'free',
			'mode'  => 'advanced',
		),
		'compat_shortcodes' => array(
			'tab'     => 'compatibility',
			'group'   => 'compat',
			'type'    => 'checkbox',
			'label'   => __( 'Support old shortcodes', 'jiggly-table-of-contents' ),
			'default' => 0,
			'tier'    => 'free',
			'mode'    => 'advanced',
			'help'    => __( 'Make the shortcodes toc, ez-toc, lwptoc and joli-toc, and the Joli block, show this table of contents. A shortcode or block another active plugin already owns is left alone.', 'jiggly-table-of-contents' ),
		),
		'hook_priority'     => array(
			'tab'     => 'compatibility',
			'group'   => 'compat',
			'type'    => 'number',
			'label'   => __( 'Content filter priority', 'jiggly-table-of-contents' ),
			'default' => 12,
			'min'     => 12,
			'max'     => 999,
			'step'    => 1,
			'tier'    => 'free',
			'mode'    => 'advanced',
			'help'    => __( 'When the list is built. It must run after blocks and shortcodes (12 or later). Raise it only if a plugin adds headings after this one.', 'jiggly-table-of-contents' ),
		),
		'builder_headings'  => array(
			'tab'      => 'compatibility',
			'group'    => 'compat',
			'type'     => 'checkbox',
			'label'    => __( 'Read headings from page builder output', 'jiggly-table-of-contents' ),
			'default'  => 1,
			'tier'     => 'free',
			'mode'     => 'advanced',
			'sanitize' => 'jiggly_toc_sanitize_bool',
			'help'     => __( 'Turn off if a builder page shows a duplicate or wrong list.', 'jiggly-table-of-contents' ),
		),
		'schema_enabled'    => array(
			'tab'     => 'compatibility',
			'group'   => 'compat',
			'type'    => 'checkbox',
			'label'   => __( 'Structured data', 'jiggly-table-of-contents' ),
			'default' => 0,
			'tier'    => 'free',
			'mode'    => 'advanced',
			'help'    => __( 'Adds structured data (JSON-LD) that describes the table of contents links to search engines.', 'jiggly-table-of-contents' ),
		),
		'nosnippet'         => array(
			'tab'      => 'compatibility',
			'group'    => 'compat',
			'type'     => 'select',
			'label'    => __( 'Search result snippet text', 'jiggly-table-of-contents' ),
			'default'  => 'off',
			'choices'  => array(
				'off'            => __( 'Allow all text', 'jiggly-table-of-contents' ),
				'toc'            => __( 'Exclude the table of contents', 'jiggly-table-of-contents' ),
				'toc_and_labels' => __( 'Exclude the table of contents and labels', 'jiggly-table-of-contents' ),
			),
			'tier'     => 'free',
			'mode'     => 'advanced',
			'sanitize' => 'jiggly_toc_sanitize_nosnippet',
			'help'     => __( 'Adds data-nosnippet so search engines do not use the selected table of contents text in a result snippet.', 'jiggly-table-of-contents' ),
		),
		'noindex_comment'   => array(
			'tab'     => 'compatibility',
			'group'   => 'compat',
			'type'    => 'checkbox',
			'label'   => __( 'Wrap the list in noindex comments', 'jiggly-table-of-contents' ),
			'default' => 0,
			'tier'    => 'free',
			'mode'    => 'advanced',
			'help'    => __( 'Adds <!--noindex--> comments, which Yandex reads, around the table of contents.', 'jiggly-table-of-contents' ),
		),
		'h_data'            => array(
			'tab'   => 'compatibility',
			'group' => 'data',
			'type'  => 'heading',
			'label' => __( 'Your data', 'jiggly-table-of-contents' ),
			'tier'  => 'free',
			'mode'  => 'advanced',
		),
		'count_link_clicks' => array(
			'tab'      => 'compatibility',
			'group'    => 'data',
			'type'     => 'checkbox',
			'label'    => __( 'Count link clicks', 'jiggly-table-of-contents' ),
			'default'  => 0,
			'tier'     => 'free',
			'mode'     => 'advanced',
			'sanitize' => 'jiggly_toc_sanitize_bool',
			'help'     => __( 'When on, this plugin counts link clicks on pages that show a table of contents in the content. It stores only the page, the heading, a click count and the day of the last click on your own site. Sitemap links and pages with only a sidebar widget are not counted. Nothing is sent to any other site. Turning it off stops counting; Clear counts removes the numbers. On a page cached longer than about 12 hours, visitor clicks may not be counted until the cache refreshes.', 'jiggly-table-of-contents' ),
		),
		'click_counts'      => array(
			'tab'      => 'compatibility',
			'group'    => 'data',
			'type'     => 'custom',
			'label'    => __( 'Click counts', 'jiggly-table-of-contents' ),
			'default'  => '',
			'tier'     => 'free',
			'mode'     => 'advanced',
			'layout'   => 'full',
			'render'   => array( 'Jiggly_Toc_Click_Tracking', 'render' ),
			'sanitize' => array( 'Jiggly_Toc_Click_Tracking', 'sanitize_row' ),
			'help'     => __( 'Shows the 50 most clicked headings stored on this site.', 'jiggly-table-of-contents' ),
		),
		'delete_data'       => array(
			'tab'     => 'compatibility',
			'group'   => 'data',
			'type'    => 'checkbox',
			'label'   => __( 'Delete my data when the plugin is deleted', 'jiggly-table-of-contents' ),
			'default' => 0,
			'tier'    => 'free',
			'mode'    => 'advanced',
			'help'    => __( 'Off: deleting the plugin keeps your settings, per-post choices, and click counts, so a reinstall picks up where you left off. On: deleting the plugin removes them.', 'jiggly-table-of-contents' ),
		),
		'settings_transfer' => array(
			'tab'      => 'compatibility',
			'group'    => 'data',
			'type'     => 'custom',
			'label'    => __( 'Import and export', 'jiggly-table-of-contents' ),
			'default'  => '',
			'tier'     => 'free',
			'mode'     => 'advanced',
			'layout'   => 'full',
			'render'   => array( 'Jiggly_Toc_Transfer', 'render' ),
			'sanitize' => 'jiggly_toc_sanitize_pages_warning',
			'help'     => __( 'Download this plugin settings as JSON, or preview and import a previous export.', 'jiggly-table-of-contents' ),
		),
		'settings_migration' => array(
			'tab'      => 'compatibility',
			'group'    => 'data',
			'type'     => 'custom',
			'label'    => __( 'Migrate settings', 'jiggly-table-of-contents' ),
			'default'  => '',
			'tier'     => 'free',
			'mode'     => 'advanced',
			'layout'   => 'full',
			'render'   => array( 'Jiggly_Toc_Migrate', 'render' ),
			'sanitize' => array( 'Jiggly_Toc_Migrate', 'sanitize_row' ),
			'help'     => __( 'Preview and migrate compatible saved settings from Easy Table of Contents, LuckyWP Table of Contents or Joli Table Of Contents.', 'jiggly-table-of-contents' ),
		),
		'block_migration' => array(
			'tab' => 'compatibility', 'group' => 'data', 'type' => 'custom', 'label' => __( 'Convert table of contents blocks', 'jiggly-table-of-contents' ),
			'default' => '', 'tier' => 'free', 'mode' => 'advanced', 'layout' => 'full',
			'render' => array( 'Jiggly_Toc_Block_Migration', 'render' ), 'sanitize' => array( 'Jiggly_Toc_Block_Migration', 'sanitize_row' ),
			'help' => __( 'Choose posts, preview the exact block changes, and convert only after confirmation.', 'jiggly-table-of-contents' ),
		),
		'ultimate_blocks_toggle_titles' => array(
			'tab' => 'compatibility', 'group' => 'data', 'type' => 'checkbox', 'label' => __( 'Include Ultimate Blocks Content Toggle titles', 'jiggly-table-of-contents' ),
			'default' => 0, 'tier' => 'free', 'mode' => 'advanced',
			'help' => __( 'Adds panel titles as level 3 entries. Leave this off to preserve the current output.', 'jiggly-table-of-contents' ),
		),
	);

	// Some builds add fields from a file that other builds do not ship.
	return class_exists( 'Jiggly_Toc_Extras' ) ? Jiggly_Toc_Extras::add_fields( $schema ) : $schema;
}

/**
 * Default values taken from the schema.
 *
 * @return array
 */
function jiggly_toc_defaults() {
	$out = array();
	foreach ( jiggly_toc_settings_schema() as $key => $field ) {
		if ( isset( $field['type'] ) && 'heading' !== $field['type'] && array_key_exists( 'default', $field ) ) {
			$out[ $key ] = $field['default'];
		}
	}
	return $out;
}

/**
 * Effective settings, merged over defaults and filtered. Call after init only.
 *
 * @param string|null $key Optional single key.
 * @return mixed
 */
function jiggly_toc_get( $key = null ) {
	$settings = array();
	if ( class_exists( '\Jiggly\Kit\V1\Kit', false ) ) {
		$settings = \Jiggly\Kit\V1\Kit::get( 'table-of-contents' );
	}
	if ( ! is_array( $settings ) || empty( $settings ) ) {
		$settings = jiggly_toc_defaults();
	}
	/**
	 * Filter the effective Jiggly Table of Contents settings at runtime.
	 *
	 * @param array $settings Settings.
	 */
	$settings = apply_filters( 'jiggly_toc_settings', $settings );
	if ( ! is_array( $settings ) ) {
		$settings = jiggly_toc_defaults();
	}
	$stored = function_exists( 'get_option' ) ? get_option( 'jiggly_toc_settings', array() ) : array();
	$stored = is_array( $stored ) ? $stored : array();
	if ( ! array_key_exists( 'toc_width', $stored ) && ! empty( $settings['max_width'] ) ) {
		$settings['toc_width']        = 'custom';
		$settings['toc_width_custom'] = jiggly_toc_sanitize_width_custom( $settings['max_width'] );
	}

	if ( null === $key ) {
		return $settings;
	}
	return array_key_exists( $key, $settings ) ? $settings[ $key ] : null;
}
