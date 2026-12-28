<?php
/**
 * Markup builder for Jiggly Table of Contents.
 *
 * @package Jiggly\TableOfContents
 */

defined( 'ABSPATH' ) || exit;

/**
 * Builds the accessible nav / details / list markup.
 */
class Jiggly_Toc_Renderer {

	/**
	 * Turn a flat heading list into a tree. A jump of more than one level nests one level only,
	 * and a heading shallower than the first returns to the root.
	 *
	 * @param array $headings Items with level, text, id.
	 * @return array Nested nodes with children.
	 */
	public static function tree( array $headings ) {
		$items   = array_values( $headings );
		$parents = array();
		$stack   = array();
		foreach ( $items as $i => $h ) {
			while ( ! empty( $stack ) && (int) $items[ $stack[ count( $stack ) - 1 ] ]['level'] >= (int) $h['level'] ) {
				array_pop( $stack );
			}
			$parents[ $i ] = empty( $stack ) ? -1 : $stack[ count( $stack ) - 1 ];
			$stack[]       = $i;
		}
		return self::children_of( -1, $items, $parents );
	}

	/**
	 * Build the child nodes of one parent index.
	 *
	 * @param int   $parent  Parent index, -1 for the root.
	 * @param array $items   Flat items.
	 * @param array $parents Parent index per item.
	 * @return array
	 */
	protected static function children_of( $parent, array $items, array $parents ) {
		$out = array();
		foreach ( $items as $i => $h ) {
			if ( $parents[ $i ] !== $parent ) {
				continue;
			}
			$out[] = array(
				'level'    => (int) $h['level'],
				'text'     => (string) $h['text'],
				'id'       => (string) $h['id'],
				'url'      => isset( $h['url'] ) ? (string) $h['url'] : '#' . (string) $h['id'],
				'title'    => isset( $h['title'] ) ? (string) $h['title'] : '',
				'children' => self::children_of( $i, $items, $parents ),
			);
		}
		return $out;
	}

	/**
	 * Render one nested list.
	 *
	 * @param array  $nodes List tag name source: nodes.
	 * @param string $tag      ol or ul.
	 * @param bool   $nofollow  Whether links use rel="nofollow".
	 * @param bool   $nosnippet Whether link text uses data-nosnippet.
	 * @return string
	 */
	protected static function list_html( array $nodes, $tag, $nofollow = false, $start = 1, $nosnippet = false, $links = true ) {
		$start_attr = ( 'ol' === $tag && (int) $start > 1 ) ? ' start="' . (int) $start . '"' : '';
		$out        = '<' . $tag . ' class="jiggly-toc__list"' . $start_attr . '>';
		foreach ( $nodes as $node ) {
			$link_text = esc_html( $node['text'] );
			if ( $nosnippet ) {
				$link_text = '<span data-nosnippet>' . $link_text . '</span>';
			}
			$title = empty( $node['title'] ) ? '' : ' title="' . esc_attr( $node['title'] ) . '"';
			if ( $links ) {
				$out .= '<li class="jiggly-toc__item"><a class="jiggly-toc__link" href="' . esc_url( $node['url'] ) . '"' . ( $nofollow ? ' rel="nofollow"' : '' ) . $title . '>' . $link_text . '</a>';
			} else {
				$out .= '<li class="jiggly-toc__item"><span class="jiggly-toc__text"' . $title . '>' . $link_text . '</span>';
			}
			if ( ! empty( $node['children'] ) ) {
				$out .= self::list_html( $node['children'], $tag, $nofollow, 1, $nosnippet, $links );
			}
			$out .= '</li>';
		}
		return $out . '</' . $tag . '>';
	}

	/**
	 * Render the full table of contents.
	 *
	 * @param array $headings Items with level, text, id.
	 * @param array $opts     Title, display flags, translated labels, nosnippet mode and language.
	 * @return string
	 */
	public static function render( array $headings, array $opts ) {
		$title = isset( $opts['title'] ) ? trim( (string) $opts['title'] ) : '';
		if ( '' === $title ) {
			$title = __( 'Contents', 'jiggly-table-of-contents' );
		}
		$preset = isset( $opts['preset'] ) && in_array( $opts['preset'], array( 'minimal', 'card', 'boxed', 'dark', 'transparent' ), true ) ? $opts['preset'] : 'minimal';
		$num    = ! empty( $opts['numbered'] );
		$class  = 'jiggly-toc jiggly-toc--' . $preset . ' ' . ( $num ? 'jiggly-toc--numbered' : 'jiggly-toc--bullets' );
		if ( isset( $opts['width'] ) ) {
			$width  = in_array( $opts['width'], array( 'auto', 'full', 'custom' ), true ) ? $opts['width'] : 'auto';
			$class .= ' jiggly-toc--width-' . $width;
		}
		if ( isset( $opts['align'] ) ) {
			$align  = in_array( $opts['align'], array( 'left', 'center', 'right' ), true ) ? $opts['align'] : 'left';
			$class .= ' jiggly-toc--align-' . $align;
		}
		if ( isset( $opts['font_size'] ) ) {
			$font   = in_array( $opts['font_size'], array( 'small', 'normal', 'large' ), true ) ? $opts['font_size'] : 'normal';
			$class .= ' jiggly-toc--font-' . $font;
		}
		if ( ! empty( $opts['flat'] ) ) {
			$class .= ' jiggly-toc--flat';
		}
		if ( ! empty( $opts['toggle_labels_visible'] ) ) {
			$class .= ' jiggly-toc--visible-toggle-labels';
		}
		$title_align = isset( $opts['title_align'] ) ? jiggly_toc_sanitize_title_align( $opts['title_align'] ) : '';
		if ( '' !== $title_align ) {
			$class .= ' jiggly-toc--title-' . $title_align;
		}
		if ( isset( $opts['layout'] ) && in_array( $opts['layout'], array( 'float-left', 'float-right' ), true ) ) {
			$class .= ' jiggly-toc--' . $opts['layout'];
		}
		$color_theme = isset( $opts['color_theme'] ) ? jiggly_toc_sanitize_color_theme( $opts['color_theme'] ) : 'none';
		if ( 'none' !== $color_theme ) {
			$class .= ' jiggly-toc--color-' . $color_theme;
		}
		if ( ! empty( $opts['custom_colors'] ) ) {
			$class .= ' jiggly-toc--custom-colors';
		}
		$type_styles = isset( $opts['type_styles'] ) && is_array( $opts['type_styles'] ) ? $opts['type_styles'] : array();
		foreach ( array_intersect( array( 'title-size', 'item-size', 'title-weight', 'item-weight', 'title-color', 'hover-color', 'visited-color' ), $type_styles ) as $name ) {
			$class .= ' jiggly-toc--has-' . $name;
		}
		$numbering_style = isset( $opts['numbering_style'] ) ? (string) $opts['numbering_style'] : 'per_level';
		$digits = $num ? jiggly_toc_sanitize_number_format( isset( $opts['number_format'] ) ? $opts['number_format'] : '' ) : 'default';
		if ( 'default' !== $digits ) {
			$class .= ' jiggly-toc--digits-' . $digits;
		}
		if ( $num && 'per_level' === $numbering_style && 'default' === $digits ) {
			$class .= ' jiggly-toc--numbering-per-level';
		} elseif ( $num && 'top_only' === $numbering_style ) {
			$class .= ' jiggly-toc--numbering-top-only';
		}
		if ( ! empty( $opts['auto_dark'] ) && 'none' === $color_theme ) {
			$class .= ' jiggly-toc--auto-dark';
		}
		if ( ! empty( $opts['smooth'] ) ) {
			$class .= ' jiggly-toc--smooth';
		}
		if ( ! empty( $opts['mobile'] ) ) {
			$class .= ' jiggly-toc--mobile-collapse';
		}
		$bullet = isset( $opts['bullet_style'] ) ? (string) $opts['bullet_style'] : '';
		if ( ! $num && in_array( $bullet, array( 'disc', 'circle', 'square', 'hyphen', 'disclosure-open', 'disclosure-closed', 'none' ), true ) ) {
			$class .= ' jiggly-toc--bullet-' . $bullet;
		}
		if ( $num && isset( $opts['number_suffix'] ) && 'paren' === $opts['number_suffix'] ) {
			$class .= ' jiggly-toc--suffix-paren';
		}
		$columns = isset( $opts['columns'] ) ? (string) $opts['columns'] : 'none';
		if ( in_array( $columns, array( '2', '3' ), true ) ) {
			$class .= ' jiggly-toc--columns-' . $columns;
		}
		$devices = isset( $opts['devices'] ) && is_array( $opts['devices'] ) ? $opts['devices'] : array( 'phone', 'tablet', 'desktop' );
		foreach ( array( 'phone', 'tablet', 'desktop' ) as $device ) {
			if ( ! in_array( $device, $devices, true ) ) {
				$class .= ' jiggly-toc--hide-' . $device;
			}
		}
		$style = '';
		if ( ! empty( $opts['sticky'] ) && empty( $opts['amp'] ) ) {
			$class         .= ' jiggly-toc--sticky';
			$sticky_offset = jiggly_toc_sanitize_sticky_offset( isset( $opts['sticky_offset'] ) ? $opts['sticky_offset'] : 24 );
			$style         = '--jiggly-toc-sticky-top:' . $sticky_offset . 'px;';
		}
		// Color and spacing chosen on a single block.
		foreach ( isset( $opts['box_class'] ) && is_array( $opts['box_class'] ) ? $opts['box_class'] : array() as $name ) {
			$class .= ' ' . sanitize_html_class( $name );
		}
		$style       .= isset( $opts['box_style'] ) ? (string) $opts['box_style'] : '';
		$sticky_style = '' !== $style ? ' style="' . esc_attr( $style ) . '"' : '';
		$icon   = isset( $opts['icon'] ) && in_array( $opts['icon'], array( 'chevron', 'plus-minus', 'caret' ), true ) ? $opts['icon'] : 'chevron';
		$class .= ' jiggly-toc--icon-' . $icon;
		$nosnippet = jiggly_toc_sanitize_nosnippet( isset( $opts['nosnippet'] ) ? $opts['nosnippet'] : 'off' );
		$nav_attrs = '';
		// A caller that does not say, such as Pro 1.4.x, follows the site setting.
		$links = array_key_exists( 'no_links', $opts ) ? empty( $opts['no_links'] ) : ! jiggly_toc_get( 'disable_links' );
		if ( $links && ! empty( $opts['scroll_spy'] ) && empty( $opts['amp'] ) ) {
			$nav_attrs .= ' data-jiggly-toc-spy="1"';
		}
		$lang      = isset( $opts['lang'] ) ? (string) $opts['lang'] : '';
		$nav_attrs .= '' !== $lang ? ' lang="' . esc_attr( $lang ) . '"' : '';
		$label_attr     = 'toc_and_labels' === $nosnippet ? ' data-nosnippet' : '';
		$link_nosnippet = 'off' !== $nosnippet;
		$show_label     = isset( $opts['show_label'] ) ? jiggly_toc_sanitize_back_label( $opts['show_label'] ) : '';
		$hide_label     = isset( $opts['hide_label'] ) ? jiggly_toc_sanitize_back_label( $opts['hide_label'] ) : '';
		$show_label     = '' !== $show_label ? $show_label : __( 'Show', 'jiggly-table-of-contents' );
		$hide_label     = '' !== $hide_label ? $hide_label : __( 'Hide', 'jiggly-table-of-contents' );

		$nav_id = isset( $opts['nav_id'] ) && ( 'jiggly-toc-widget' === $opts['nav_id'] || 0 === strpos( (string) $opts['nav_id'], 'jiggly-toc-post-' ) ) ? (string) $opts['nav_id'] : 'jiggly-toc';
		$html  = '<nav class="' . esc_attr( $class ) . '" id="' . esc_attr( $nav_id ) . '" aria-label="' . esc_attr( $title ) . '"' . $sticky_style . $nav_attrs . '>';
		$html .= '<details class="jiggly-toc__details"' . ( ! empty( $opts['open'] ) ? ' open' : '' ) . '>';
		$title_tag = jiggly_toc_sanitize_title_tag( isset( $opts['title_tag'] ) ? $opts['title_tag'] : 'span' );
		$html .= '<summary class="jiggly-toc__summary"><' . $title_tag . ' class="jiggly-toc__title"' . $label_attr . '>' . esc_html( $title ) . '</' . $title_tag . '>';
		if ( isset( $opts['reading_minutes'] ) && (int) $opts['reading_minutes'] > 0 ) {
			$html .= '<span class="jiggly-toc__reading-time"' . $label_attr . '>' . esc_html(
				sprintf(
					/* translators: %d: Estimated reading time in minutes. */
					__( '%d min read', 'jiggly-table-of-contents' ),
					(int) $opts['reading_minutes']
				)
			) . '</span>';
		}
		$html .= '<span class="jiggly-toc__state jiggly-toc__state--show"' . $label_attr . '>' . esc_html( $show_label ) . '</span><span class="jiggly-toc__state jiggly-toc__state--hide"' . $label_attr . '>' . esc_html( $hide_label ) . '</span><span class="jiggly-toc__toggle-icon" aria-hidden="true"></span></summary>';
		$max_length = isset( $opts['max_length'] ) ? (int) $opts['max_length'] : 0;
		if ( $max_length > 0 ) {
			foreach ( $headings as $key => $heading ) {
				$text = (string) $heading['text'];
				if ( mb_strlen( $text, 'UTF-8' ) > $max_length ) {
					$headings[ $key ]['text']  = rtrim( mb_substr( $text, 0, $max_length, 'UTF-8' ) ) . '...';
					$headings[ $key ]['title'] = $text;
				}
			}
		}
		$tree       = ! empty( $opts['flat'] ) ? self::tree( array_map( function ( $heading ) { $heading['level'] = 1; return $heading; }, $headings ) ) : self::tree( $headings );
		$tag        = $num ? 'ol' : 'ul';
		$nofollow   = ! empty( $opts['nofollow'] );
		$split      = isset( $opts['split_after'] ) ? max( 0, (int) $opts['split_after'] ) : 0;
		$first      = $tree;
		$remaining  = array();
		if ( $split > 0 && count( $tree ) > $split ) {
			$first     = array_slice( $tree, 0, $split );
			$remaining = array_slice( $tree, $split );
		}
		$html .= self::list_html( $first, $tag, $nofollow, 1, $link_nosnippet, $links );
		if ( ! empty( $remaining ) ) {
			$more_text  = isset( $opts['more_label'] ) ? jiggly_toc_sanitize_back_label( $opts['more_label'] ) : '';
			$less_text  = isset( $opts['less_label'] ) ? jiggly_toc_sanitize_back_label( $opts['less_label'] ) : '';
			$more_label = esc_html( '' !== $more_text ? $more_text : __( 'Show more', 'jiggly-table-of-contents' ) );
			$less_label = esc_html( '' !== $less_text ? $less_text : __( 'Show less', 'jiggly-table-of-contents' ) );
			$more_label = '' !== $label_attr ? '<span data-nosnippet>' . $more_label . '</span>' : $more_label;
			$less_label = '' !== $label_attr ? '<span data-nosnippet>' . $less_label . '</span>' : $less_label;
			// With plugin CSS off nothing hides the second label, so print it only when CSS is on.
			if ( empty( $opts['no_css'] ) ) {
				$more_label = '<span class="jiggly-toc__more-open">' . $more_label . '</span><span class="jiggly-toc__more-close">' . $less_label . '</span>';
			}
			$html .= '<details class="jiggly-toc__more"><summary class="jiggly-toc__more-summary">' . $more_label . '</summary>';
			$html .= self::list_html( $remaining, $tag, $nofollow, count( $first ) + 1, $link_nosnippet, $links ) . '</details>';
		}
		$html .= '</details></nav>';
		if ( ! empty( $opts['back'] ) ) {
			$label = isset( $opts['back_label'] ) ? jiggly_toc_sanitize_back_label( $opts['back_label'] ) : '';
			$label = '' !== $label ? $label : __( 'Back to contents', 'jiggly-table-of-contents' );
			if ( ! empty( $opts['amp'] ) ) {
				$back_label = '' !== $label_attr ? '<span data-nosnippet>' . esc_html( $label ) . '</span>' : esc_html( $label );
				$html .= '<a class="jiggly-toc__back-link" href="#' . esc_attr( $nav_id ) . '">' . $back_label . '</a>';
			} else {
				$position   = isset( $opts['back_position'] ) && in_array( $opts['back_position'], array( 'bottom-right', 'bottom-left' ), true ) ? $opts['back_position'] : 'bottom-right';
				$back_class = 'jiggly-toc-back jiggly-toc-back--' . $position;
				if ( ! empty( $opts['rtl'] ) ) {
					$back_class .= ' jiggly-toc-back--rtl';
				}
				$back_label = '' !== $label_attr ? '<span data-nosnippet>' . esc_html( $label ) . '</span>' : esc_html( $label );
				$html .= '<a class="' . esc_attr( $back_class ) . '" href="#' . esc_attr( $nav_id ) . '" data-jiggly-toc-back="1">' . $back_label . '</a>';
			}
		}
		if ( class_exists( 'Jiggly_TOC_Review_Prompt', false ) ) {
			Jiggly_TOC_Review_Prompt::record_render();
		}
		return $html;
	}
}
