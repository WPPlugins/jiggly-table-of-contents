<?php
/**
 * Easy mode intro, status summary, cards and sanitizer for Jiggly Table of Contents.
 *
 * @package Jiggly\TableOfContents
 */

defined( 'ABSPATH' ) || exit;

/**
 * Easy mode intro block.
 *
 * @return array
 */
function jiggly_toc_easy_intro() {
	return array(
		'title' => __( 'Table of contents', 'jiggly-table-of-contents' ),
		'text'  => __( 'Pick where the table of contents goes and how it looks. Switch to Advanced mode for heading levels, anchors, the jump offset, colors and more.', 'jiggly-table-of-contents' ),
	);
}

/**
 * Human label for a placement value.
 *
 * @param string $position Placement slug.
 * @return string
 */
function jiggly_toc_position_label( $position ) {
	$labels = array(
		'before_first_heading' => __( 'before the first heading', 'jiggly-table-of-contents' ),
		'top'                  => __( 'at the top of the content', 'jiggly-table-of-contents' ),
		'after_first_paragraph' => __( 'after the first paragraph', 'jiggly-table-of-contents' ),
		'bottom'               => __( 'at the bottom of the content', 'jiggly-table-of-contents' ),
		'manual'               => __( 'only where you add the block or shortcode', 'jiggly-table-of-contents' ),
		'after_first_heading'  => __( 'after the first heading', 'jiggly-table-of-contents' ),
		'before_second_heading' => __( 'before the second heading', 'jiggly-table-of-contents' ),
		'after_second_heading' => __( 'after the second heading', 'jiggly-table-of-contents' ),
		'after_n_paragraphs'   => __( 'after the number of paragraphs you chose', 'jiggly-table-of-contents' ),
		'after_first_image'    => __( 'after the first image', 'jiggly-table-of-contents' ),
		'float_left'           => __( 'before the first heading, floated left on wider screens', 'jiggly-table-of-contents' ),
		'float_right'          => __( 'before the first heading, floated right on wider screens', 'jiggly-table-of-contents' ),
	);
	return isset( $labels[ $position ] ) ? $labels[ $position ] : $labels['before_first_heading'];
}

/**
 * Easy mode status card (returned by the easy.summary callable, not by cards).
 *
 * @param array $values  Current settings.
 * @param array $context Kit context.
 * @return array
 */
function jiggly_toc_easy_summary( $values, $context ) {
	unset( $context );
	$values   = is_array( $values ) ? $values : array();
	$enabled  = ! empty( $values['enabled'] );
	$position = isset( $values['insert_position'] ) ? (string) $values['insert_position'] : 'before_first_heading';
	$min      = isset( $values['min_headings'] ) ? max( 1, (int) $values['min_headings'] ) : 3;
	$types    = isset( $values['post_types'] ) && is_array( $values['post_types'] ) ? $values['post_types'] : array( 'post', 'page' );
	$choices  = jiggly_toc_post_type_choices();
	$names    = array();
	foreach ( $types as $slug ) {
		$names[] = isset( $choices[ $slug ] ) ? $choices[ $slug ] : (string) $slug;
	}
	$names = empty( $names ) ? __( 'no content types', 'jiggly-table-of-contents' ) : implode( ', ', $names );

	$problems = array();
	if ( ! $enabled ) {
		$problems[] = __( 'Turn on Enable table of contents above and save to add it to your content.', 'jiggly-table-of-contents' );
	}

	if ( $enabled ) {
		$sentence = sprintf(
			/* translators: 1: placement phrase, 2: minimum heading count, 3: list of content types. */
			__( 'The table of contents is added %1$s when there are at least %2$d headings. It is available on: %3$s.', 'jiggly-table-of-contents' ),
			jiggly_toc_position_label( $position ),
			$min,
			$names
		);
	} else {
		$sentence = __( 'The table of contents is off, so none is added to your pages. The sitemap shortcode still works.', 'jiggly-table-of-contents' );
	}

	return array(
		'id'           => 'status',
		'title'        => __( 'Status', 'jiggly-table-of-contents' ),
		'help'         => __( 'Shows whether visitors see a table of contents.', 'jiggly-table-of-contents' ),
		'state'        => $enabled ? 'on' : 'off',
		'toggle'       => 'enabled',
		'toggle_label' => __( 'Enable table of contents', 'jiggly-table-of-contents' ),
		'sentence'     => $sentence,
		'problems'     => $problems,
	);
}

/**
 * Easy mode typed cards: placement, style and behavior.
 *
 * @param array $values  Current settings.
 * @param array $context Kit context.
 * @return array
 */
function jiggly_toc_easy_cards( $values, $context ) {
	unset( $values, $context );

	return array(
		array(
			'id'      => 'toc-placement',
			'type'    => 'choice',
			'title'   => __( 'Placement', 'jiggly-table-of-contents' ),
			'help'    => __( 'Choose where the table of contents is added on its own. A block or shortcode in a post always wins.', 'jiggly-table-of-contents' ),
			'setting' => 'insert_position',
			'default' => 'before_first_heading',
			'columns' => 5,
			'options' => array(
				array(
					'value' => 'before_first_heading',
					'label' => __( 'Before 1st heading', 'jiggly-table-of-contents' ),
				),
				array(
					'value' => 'top',
					'label' => __( 'Top of post', 'jiggly-table-of-contents' ),
				),
				array(
					'value' => 'after_first_paragraph',
					'label' => __( 'After 1st paragraph', 'jiggly-table-of-contents' ),
				),
				array(
					'value' => 'bottom',
					'label' => __( 'Bottom of post', 'jiggly-table-of-contents' ),
				),
				array(
					'value' => 'manual',
					'label' => __( 'Block or shortcode only', 'jiggly-table-of-contents' ),
				),
			),
		),
		array(
			'id'      => 'toc-style',
			'type'    => 'choice',
			'title'   => __( 'Style', 'jiggly-table-of-contents' ),
			'help'    => __( 'Choose how the table of contents looks. It uses your theme fonts. Card, Boxed and Dark set their own colors.', 'jiggly-table-of-contents' ),
			'setting' => 'theme_preset',
			'default' => 'minimal',
			'columns' => 5,
			'options' => array(
				array(
					'value' => 'minimal',
					'label' => __( 'Minimal', 'jiggly-table-of-contents' ),
				),
				array(
					'value' => 'card',
					'label' => __( 'Card', 'jiggly-table-of-contents' ),
				),
				array(
					'value' => 'boxed',
					'label' => __( 'Boxed', 'jiggly-table-of-contents' ),
				),
				array(
					'value' => 'dark',
					'label' => __( 'Dark', 'jiggly-table-of-contents' ),
				),
				array(
					'value' => 'transparent',
					'label' => __( 'Transparent', 'jiggly-table-of-contents' ),
				),
			),
		),
		array(
			'id'      => 'toc-color-theme',
			'type'    => 'choice',
			'title'   => __( 'Color theme', 'jiggly-table-of-contents' ),
			'help'    => __( 'Pick a ready-made set of colors so the table stands out from the page.', 'jiggly-table-of-contents' ),
			'setting' => 'color_theme',
			'default' => 'none',
			'columns' => 4,
			'options' => array(
				array( 'value' => 'none', 'label' => __( 'None', 'jiggly-table-of-contents' ) ),
				array( 'value' => 'ocean', 'label' => __( 'Ocean', 'jiggly-table-of-contents' ) ),
				array( 'value' => 'sunset', 'label' => __( 'Sunset', 'jiggly-table-of-contents' ) ),
				array( 'value' => 'forest', 'label' => __( 'Forest', 'jiggly-table-of-contents' ) ),
				array( 'value' => 'slate', 'label' => __( 'Slate', 'jiggly-table-of-contents' ) ),
				array( 'value' => 'rose', 'label' => __( 'Rose', 'jiggly-table-of-contents' ) ),
				array( 'value' => 'sand', 'label' => __( 'Sand', 'jiggly-table-of-contents' ) ),
			),
		),
		array(
			'id'    => 'toc-behavior',
			'type'  => 'toggle',
		'title' => __( 'Behavior', 'jiggly-table-of-contents' ),
			'help'  => __( 'How the list opens, numbers and scrolls.', 'jiggly-table-of-contents' ),
			'rows'  => array(
				array(
					'id'      => 'auto_dark',
					'label'   => __( 'Follow dark mode', 'jiggly-table-of-contents' ),
					'default' => 0,
					'help'    => __( "Switches the light styles to dark colors when the visitor's device uses dark mode, or your theme marks dark mode in a common way. Color themes keep their own colors.", 'jiggly-table-of-contents' ),
				),
				array(
					'id'      => 'default_open',
					'label'   => __( 'Open by default', 'jiggly-table-of-contents' ),
					'default' => 1,
					'help'    => __( 'Show the list expanded when the page loads.', 'jiggly-table-of-contents' ),
				),
				array(
					'id'      => 'numbered',
					'label'   => __( 'Numbered list', 'jiggly-table-of-contents' ),
					'default' => 1,
					'help'    => __( 'Number the entries instead of using bullets.', 'jiggly-table-of-contents' ),
				),
				array(
					'id'      => 'reading_time',
					'label'   => __( 'Reading time', 'jiggly-table-of-contents' ),
					'default' => 0,
					'help'    => __( 'Show the reading time in the header. Paginated posts count the current page only. Sidebar widgets do not show it.', 'jiggly-table-of-contents' ),
				),
				array(
					'id'      => 'columns',
					'label'   => __( 'Two columns on wide screens', 'jiggly-table-of-contents' ),
					'default' => '0',
					'help'    => __( 'Use two columns at 768 pixels and wider. A saved three column setting stays at three.', 'jiggly-table-of-contents' ),
				),
				array(
					'id'      => 'smooth_scroll',
					'label'   => __( 'Smooth scroll', 'jiggly-table-of-contents' ),
					'default' => 1,
					'help'    => __( 'Glide to the heading. Skipped for visitors who prefer reduced motion.', 'jiggly-table-of-contents' ),
				),
				array(
					'id'      => 'collapse_mobile',
					'label'   => __( 'Close on small screens', 'jiggly-table-of-contents' ),
					'default' => 0,
					'help'    => __( 'Start closed on phones. Uses a tiny script, so the layout can shift slightly.', 'jiggly-table-of-contents' ),
				),
			),
		),
	);
}

/**
 * Keep only Easy mode keys when saving from the Easy tab.
 *
 * @param array $input  Submitted Easy values.
 * @param array $values Existing saved values.
 * @return array
 */
function jiggly_toc_sanitize_easy( $input, $values ) {
	$input = is_array( $input ) ? $input : array();
	// The on/off row posts 1 for any column layout, so keep a saved three column choice.
	if ( ! empty( $input['columns'] ) && isset( $values['columns'] ) && '3' === (string) $values['columns'] ) {
		$input['columns'] = '3';
	}
	$keep  = array( 'enabled', 'insert_position', 'theme_preset', 'color_theme', 'auto_dark', 'default_open', 'numbered', 'reading_time', 'columns', 'smooth_scroll', 'collapse_mobile' );
	$out   = array();
	foreach ( $keep as $key ) {
		if ( array_key_exists( $key, $input ) ) {
			$out[ $key ] = $input[ $key ];
		}
	}
	return $out;
}
