<?php
/**
 * Shortcodes for Jiggly Table of Contents. They only leave a placeholder; the content filter builds the list.
 *
 * @package Jiggly\TableOfContents
 */

defined( 'ABSPATH' ) || exit;

/**
 * [jiggly_toc] and the optional compatibility aliases.
 */
class Jiggly_Toc_Shortcode {

	/** @var string[] Other plugins' tags that are registered here because nobody else owned them. */
	protected static $owned = array();

	/**
	 * Sanitize a comma-separated heading level list.
	 *
	 * @param mixed $levels Heading levels such as 2,3 or h2,h3.
	 * @return string[] Valid levels such as h2 and h3.
	 */
	public static function sanitize_levels( $levels ) {
		if ( ! is_scalar( $levels ) || '' === trim( (string) $levels ) ) {
			return array();
		}
		$parts = array();
		foreach ( explode( ',', str_replace( array( 'h', 'H', ' ' ), '', (string) $levels ) ) as $n ) {
			if ( strlen( $n ) === 1 && $n >= '1' && $n <= '6' ) {
				$parts[] = 'h' . $n;
			}
		}
		return array_values( array_unique( $parts ) );
	}

	/**
	 * Alias tags used by other table of contents plugins.
	 *
	 * @return string[]
	 */
	public static function compat_tags() {
		return array( 'toc', 'ez-toc', 'lwptoc', 'joli-toc' );
	}

	/**
	 * Block names used by other table of contents plugins that print nothing once their plugin is off.
	 *
	 * @return string[]
	 */
	public static function compat_blocks() {
		return array( 'wpjoli/joli-table-of-contents' );
	}

	/**
	 * Whether this block is ours to render: old tags are on and its own plugin no longer registers it.
	 *
	 * @param mixed $name Block name.
	 * @return bool
	 */
	public static function takes_over_block( $name ) {
		if ( ! in_array( $name, self::compat_blocks(), true ) || ! jiggly_toc_get( 'compat_shortcodes' ) ) {
			return false;
		}
		return ! class_exists( 'WP_Block_Type_Registry' ) || ! WP_Block_Type_Registry::get_instance()->is_registered( $name );
	}

	/**
	 * Show this table of contents where an old table of contents block sits (render_block filter).
	 *
	 * @param string $block_content Rendered block.
	 * @param array  $block         Parsed block.
	 * @return string
	 */
	public static function render_compat_block( $block_content, $block ) {
		if ( ! is_array( $block ) || ! isset( $block['blockName'] ) || ! self::takes_over_block( $block['blockName'] ) ) {
			return $block_content;
		}
		$placeholder = Jiggly_Toc_Frontend::placeholder( array() );
		return '' === $placeholder ? $block_content : $placeholder;
	}

	/**
	 * Register [jiggly_toc]. Always registered so the tag is never printed raw, even when the plugin is off.
	 */
	public static function register() {
		add_shortcode( 'jiggly_toc', array( __CLASS__, 'render' ) );
		add_shortcode( 'jiggly_toc_post', array( __CLASS__, 'render_post' ) );
	}

	/**
	 * Register the compatibility aliases (init, priority 99). A tag someone else already owns is left alone.
	 */
	public static function register_compat() {
		if ( ! jiggly_toc_get( 'compat_shortcodes' ) ) {
			return;
		}
		$tags = array_fill_keys( self::compat_tags(), 'render_compat' );
		// Easy Table of Contents tags that do not print a list in the content.
		$tags['no-toc']               = 'render_no_toc';
		$tags['no-ez-toc']            = 'render_no_toc';
		$tags['ez-toc-widget-sticky'] = 'render_sticky';
		foreach ( $tags as $tag => $method ) {
			if ( ! shortcode_exists( $tag ) ) {
				add_shortcode( $tag, array( __CLASS__, $method ) );
				self::$owned[ $tag ] = $tag;
			}
		}
	}

	/**
	 * [no-toc] and [no-ez-toc]: no automatic list on this post. A placed block or shortcode still shows.
	 *
	 * @param array|string $atts    Shortcode attributes (unused).
	 * @param string       $content Enclosed content, which stays.
	 * @return string
	 */
	public static function render_no_toc( $atts = array(), $content = '' ) {
		unset( $atts );
		if ( doing_filter( 'the_content' ) ) {
			Jiggly_Toc_Frontend::skip_automatic( (int) get_the_ID() );
		}
		return (string) $content;
	}

	/**
	 * [ez-toc-widget-sticky]: the sticky list, in a sidebar text widget or in the content.
	 *
	 * @param array|string $atts Shortcode attributes; only the title is read.
	 * @return string
	 */
	public static function render_sticky( $atts = array() ) {
		$overrides = array( 'sticky' => true );
		if ( is_array( $atts ) && isset( $atts['title'] ) && is_scalar( $atts['title'] ) && '' !== sanitize_text_field( (string) $atts['title'] ) ) {
			$overrides['title'] = sanitize_text_field( (string) $atts['title'] );
		}
		if ( doing_filter( 'the_content' ) ) {
			return Jiggly_Toc_Frontend::placeholder( $overrides );
		}
		$html = Jiggly_Toc_Frontend::widget_html( $overrides );
		return '' === $html ? '' : '<div class="jiggly-toc-widget jiggly-toc-widget--sticky">' . $html . '</div>';
	}

	/**
	 * Whether this is a post shown in a listing, such as a blog page, an archive or search results.
	 *
	 * @param mixed $post Post being set up.
	 * @return bool
	 */
	protected static function in_listing( $post ) {
		if ( ! is_object( $post ) || ! isset( $post->ID ) || is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || is_feed() ) {
			return false;
		}
		if ( is_home() || is_archive() || is_search() ) {
			return true;
		}
		// A blog list built on a page.
		return is_page() && (int) $post->ID !== (int) get_queried_object_id();
	}

	/**
	 * Some themes build excerpts from the stored content and print shortcodes as text. In listings, where no list
	 * shows anyway, this plugin's tags are taken out of the post in memory. Nothing is saved (the_post action).
	 *
	 * @param object $post Post.
	 */
	public static function clean_listing_post( $post ) {
		if ( self::in_listing( $post ) && isset( $post->post_content ) && empty( $post->post_excerpt ) ) {
			$post->post_content = self::strip_own_tags( $post->post_content );
		}
	}

	/**
	 * The same for the pages that get_the_content() reads (content_pagination filter).
	 *
	 * @param mixed  $pages Page strings.
	 * @param object $post  Post.
	 * @return mixed
	 */
	public static function clean_listing_pages( $pages, $post = null ) {
		if ( ! is_array( $pages ) || ! self::in_listing( $post ) ) {
			return $pages;
		}
		return array_map( array( __CLASS__, 'strip_own_tags' ), $pages );
	}

	/**
	 * Remove this plugin's list tags from a text. Enclosed text, escaped tags and lists of another post stay.
	 *
	 * @param mixed $content Text.
	 * @return mixed
	 */
	public static function strip_own_tags( $content ) {
		if ( ! is_string( $content ) || false === strpos( $content, '[' ) ) {
			return $content;
		}
		foreach ( array_merge( array( 'jiggly_toc' ), array_values( self::$owned ) ) as $tag ) {
			$content = self::strip_tag_text( $content, $tag );
		}
		return $content;
	}

	/** Remove the opening tag, and its closing tag if it has one, everywhere one tag is used. */
	protected static function strip_tag_text( $content, $tag ) {
		$open   = '[' . $tag;
		$close  = '[/' . $tag . ']';
		$ends   = array( ']', ' ', '/', chr( 9 ), chr( 10 ), chr( 13 ) );
		$offset = 0;
		$start  = strpos( $content, $open, $offset );
		while ( false !== $start ) {
			$next = substr( $content, $start + strlen( $open ), 1 );
			$end  = strpos( $content, ']', $start );
			if ( false === $end ) {
				break;
			}
			$escaped = $start > 0 && '[' === $content[ $start - 1 ] && ']' === substr( $content, $end + 1, 1 );
			if ( ! in_array( $next, $ends, true ) || $escaped || false !== strpos( substr( $content, $start, $end - $start ), 'post_id' ) ) {
				$offset = $start + 1;
			} else {
				$content = substr( $content, 0, $start ) . substr( $content, $end + 1 );
				$closing = strpos( $content, $close, $start );
				if ( false !== $closing ) {
					$content = substr( $content, 0, $closing ) . substr( $content, $closing + strlen( $close ) );
				}
				$offset = $start;
			}
			$start = $offset <= strlen( $content ) ? strpos( $content, $open, $offset ) : false;
		}
		return $content;
	}

	/**
	 * Render [jiggly_toc title="" levels="2,3" preset="card" auto_dark="1" open="1" numbered="0" sticky="1" scroll_spy="1" min_headings="2" mobile_collapse="1" skip="Related*|Share" width="420" align="center" font_size="small" flat="1" columns="2" show_more="8" class="my-toc"].
	 *
	 * @param array|string $atts Shortcode attributes.
	 * @return string Placeholder, or empty when nothing will be built.
	 */
	public static function render( $atts ) {
		return Jiggly_Toc_Frontend::placeholder( self::overrides_of( $atts, 'jiggly_toc' ) );
	}

	/**
	 * Render [jiggly_toc_post post_id="12"], the list of another post's headings. It takes the look attributes of
	 * [jiggly_toc]. It has its own tag so that code which looks for a post's own [jiggly_toc], including Pro
	 * 1.4.x, never takes another post's list for it.
	 *
	 * @param array|string $atts Shortcode attributes.
	 * @return string Markup, or empty when there is nothing to list.
	 */
	public static function render_post( $atts ) {
		$post_id = self::post_id_of( $atts );
		if ( $post_id < 1 || (int) get_the_ID() === $post_id ) {
			return '';
		}
		return Jiggly_Toc_Frontend::other_post_html( $post_id, self::overrides_of( $atts, 'jiggly_toc_post' ) );
	}

	/**
	 * The sanitized overrides a shortcode asks for.
	 *
	 * @param array|string $atts Shortcode attributes.
	 * @param string       $tag  Shortcode tag.
	 * @return array
	 */
	protected static function overrides_of( $atts, $tag ) {
		$atts = shortcode_atts(
			array(
				'title'    => '',
				'levels'   => '',
				'preset'   => '',
				'auto_dark' => '',
				'open'     => '',
				'numbered' => '',
				'numbering' => '',
				'sticky'   => '',
				'scroll_spy' => '',
				'min_headings' => '',
				'mobile_collapse' => '',
				'skip'     => '',
				'width'    => '',
				'align'    => '',
				'font_size' => '',
				'flat'     => '',
				'columns'  => '',
				'show_more' => '',
				'class'    => '',
			),
			is_array( $atts ) ? $atts : array(),
			$tag
		);
		$overrides = Jiggly_Toc_Frontend::sanitize_overrides( $atts );
		// A plain number as the width is a maximum width in pixels.
		$width = trim( (string) $atts['width'] );
		if ( '' !== $width && strlen( $width ) === strspn( $width, '0123456789' ) ) {
			$overrides['width']     = 'custom';
			$overrides['box_style'] = '--jiggly-toc-max-width:' . max( 100, min( 2000, (int) $width ) ) . 'px;';
		}
		$names = array_filter( array_map( 'sanitize_html_class', explode( ' ', (string) $atts['class'] ) ) );
		if ( ! empty( $names ) ) {
			$overrides['box_class'] = array_values( $names );
		}
		return $overrides;
	}

	/**
	 * The post id a shortcode names; 0 when it is not a plain positive number.
	 *
	 * @param mixed $atts Shortcode attributes.
	 * @return int
	 */
	public static function post_id_of( $atts ) {
		$value = is_array( $atts ) && isset( $atts['post_id'] ) && is_scalar( $atts['post_id'] ) ? trim( (string) $atts['post_id'] ) : '';
		return '' !== $value && strlen( $value ) === strspn( $value, '0123456789' ) ? (int) $value : 0;
	}

	/**
	 * Other plugins' tags. Their attributes are read where this plugin has the same choice.
	 *
	 * @param array|string $atts    Shortcode attributes.
	 * @param string       $content Enclosed content (unused).
	 * @param string       $tag     Shortcode tag.
	 * @return string
	 */
	public static function render_compat( $atts = array(), $content = '', $tag = '' ) {
		unset( $content );
		$overrides = self::compat_overrides( (string) $tag, $atts );
		$post_id   = 'ez-toc' === $tag || 'toc' === $tag ? self::post_id_of( $atts ) : 0;
		if ( $post_id > 0 && (int) get_the_ID() !== $post_id ) {
			return Jiggly_Toc_Frontend::other_post_html( $post_id, $overrides );
		}
		return Jiggly_Toc_Frontend::placeholder( $overrides );
	}

	/**
	 * The overrides another plugin's shortcode asks for. joli-toc has none.
	 *
	 * @param string       $tag  Shortcode tag.
	 * @param array|string $atts Shortcode attributes, with lower case names as WordPress passes them.
	 * @return array
	 */
	public static function compat_overrides( $tag, $atts ) {
		$read = array();
		foreach ( is_array( $atts ) ? $atts : array() as $name => $value ) {
			if ( is_scalar( $value ) && '' !== trim( (string) $value ) ) {
				$read[ $name ] = trim( (string) $value );
			}
		}
		if ( 'ez-toc' === $tag || 'toc' === $tag ) {
			return self::easy_overrides( $read );
		}
		return 'lwptoc' === $tag ? self::lucky_overrides( $read ) : array();
	}

	/** Attributes of [ez-toc] and [toc]. */
	protected static function easy_overrides( array $atts ) {
		$get = static function ( $name ) use ( $atts ) {
			return isset( $atts[ $name ] ) ? $atts[ $name ] : '';
		};
		$raw = array(
			'title'     => '' !== $get( 'header_label' ) ? $get( 'header_label' ) : $get( 'label' ),
			'levels'    => $get( 'heading_levels' ),
			'skip'      => $get( 'exclude' ),
			'columns'   => $get( 'columns' ),
			'show_more' => (int) $get( 'view_more' ) > 0 ? $get( 'view_more' ) : '',
		);
		$view = strtolower( $get( 'initial_view' ) );
		if ( 'hide' === $view || 'show' === $view ) {
			$raw['open'] = 'show' === $view ? '1' : '0';
		}
		if ( 'no' === strtolower( $get( 'display_counter' ) ) ) {
			$raw['numbered'] = '0';
		}
		$wrap = strtolower( $get( 'wrapping' ) );
		if ( in_array( $wrap, array( 'left', 'center', 'right' ), true ) ) {
			$raw['align'] = $wrap;
		}
		$out = Jiggly_Toc_Frontend::sanitize_overrides( $raw );
		if ( 'left' === $wrap || 'right' === $wrap ) {
			$out['layout'] = 'float-' . $wrap;
		}
		if ( 'true' === strtolower( $get( 'no_label' ) ) || 'no' === strtolower( $get( 'display_header_label' ) ) ) {
			$out['title_row'] = 'hidden';
		} elseif ( 'no' === strtolower( $get( 'toggle_view' ) ) ) {
			$out['title_row'] = 'static';
		}
		return self::with_classes( $out, $get( 'class' ) );
	}

	/** Attributes of [lwptoc]. */
	protected static function lucky_overrides( array $atts ) {
		$get = static function ( $name ) use ( $atts ) {
			return isset( $atts[ $name ] ) ? $atts[ $name ] : '';
		};
		$on = static function ( $value ) {
			return in_array( strtolower( $value ), array( '1', 'true', 'yes', 'on' ), true );
		};
		$raw = array(
			'title'       => $get( 'title' ),
			'min_headings' => $get( 'min' ),
			'skip'        => $get( 'skipheadingtext' ),
			'depth'       => $get( 'depth' ),
		);
		if ( '' !== $get( 'hierarchical' ) ) {
			$raw['flat'] = $on( $get( 'hierarchical' ) ) ? '0' : '1';
		}
		$numeration = str_replace( array( '_', ' ', '-' ), '', strtolower( $get( 'numeration' ) ) );
		if ( '' !== $numeration ) {
			$raw['numbered'] = in_array( $numeration, array( 'decimal', 'decimalnested', 'roman', 'romannested' ), true ) ? '1' : '0';
		}
		$toggle = '' === $get( 'toggle' ) || $on( $get( 'toggle' ) );
		if ( $toggle && '' !== $get( 'hideitems' ) ) {
			$raw['open'] = $on( $get( 'hideitems' ) ) ? '0' : '1';
		}
		if ( '' !== $get( 'skipheadinglevel' ) ) {
			$skipped = array_map( 'trim', explode( ',', strtolower( $get( 'skipheadinglevel' ) ) ) );
			$kept    = array();
			for ( $level = 1; $level <= 6; ++$level ) {
				if ( ! in_array( 'h' . $level, $skipped, true ) ) {
					$kept[] = $level;
				}
			}
			$raw['levels'] = implode( ',', $kept );
		}
		$float = strtolower( $get( 'float' ) );
		if ( in_array( $float, array( 'left', 'center', 'right', 'rightwithoutflow' ), true ) ) {
			$raw['align'] = 'rightwithoutflow' === $float ? 'right' : $float;
		}
		$width = strtolower( $get( 'width' ) );
		if ( 'auto' === $width || 'full' === $width ) {
			$raw['width'] = $width;
		}
		$scheme = strtolower( $get( 'colorscheme' ) );
		if ( 'dark' === $scheme || 'transparent' === $scheme ) {
			$raw['preset'] = $scheme;
		}
		$out = Jiggly_Toc_Frontend::sanitize_overrides( $raw );
		if ( ! $toggle ) {
			$out['title_row'] = 'static';
		}
		if ( 'left' === $float || 'right' === $float ) {
			$out['layout'] = 'float-' . $float;
		}

		$style   = '';
		$classes = array();
		$pixels  = self::pixels( $width );
		if ( $pixels > 0 ) {
			$out['width'] = 'custom';
			$style       .= '--jiggly-toc-max-width:' . max( 100, min( 2000, $pixels ) ) . 'px;';
		}
		foreach ( array( 'titlefontsize' => 'title-size', 'itemsfontsize' => 'item-size' ) as $name => $style_name ) {
			$size = jiggly_toc_sanitize_text_size( self::pixels( $get( $name ) ) );
			if ( $size > 0 ) {
				$style    .= '--jiggly-toc-' . $style_name . ':' . $size . 'px;';
				$classes[] = 'jiggly-toc--has-' . $style_name;
			}
		}
		$colors = array(
			'backgroundcolor'  => array( 'bg', 'jiggly-toc--custom-colors' ),
			'bordercolor'      => array( 'border', 'jiggly-toc--custom-colors' ),
			'linkcolor'        => array( 'link', '' ),
			'titlecolor'       => array( 'title-color', 'jiggly-toc--has-title-color' ),
			'hoverlinkcolor'   => array( 'hover-color', 'jiggly-toc--has-hover-color' ),
			'visitedlinkcolor' => array( 'visited-color', 'jiggly-toc--has-visited-color' ),
		);
		foreach ( $colors as $name => $target ) {
			$color = (string) sanitize_hex_color( $get( $name ) );
			if ( '' !== $color ) {
				$style .= '--jiggly-toc-' . $target[0] . ':' . $color . ';';
				if ( '' !== $target[1] ) {
					$classes[] = $target[1];
				}
			}
		}
		if ( '' !== $style ) {
			$out['box_style'] = $style;
		}
		return self::with_classes( $out, trim( $get( 'containerclass' ) . ' ' . implode( ' ', array_unique( $classes ) ) ) );
	}

	/** A plain or px length as whole pixels; 0 for anything else, such as a percentage. */
	protected static function pixels( $value ) {
		$value = strtolower( trim( (string) $value ) );
		if ( 'px' === substr( $value, -2 ) ) {
			$value = substr( $value, 0, -2 );
		}
		return is_numeric( $value ) ? (int) round( (float) $value ) : 0;
	}

	/** Add a space separated class list to the overrides. */
	protected static function with_classes( array $overrides, $names ) {
		$names = array_filter( array_map( 'sanitize_html_class', explode( ' ', (string) $names ) ) );
		if ( ! empty( $names ) ) {
			$overrides['box_class'] = array_values( $names );
		}
		return $overrides;
	}
}
