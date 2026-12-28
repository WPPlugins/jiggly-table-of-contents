<?php
/**
 * Front end: the single content processor, placeholders, context gate and assets.
 *
 * Design: blocks and shortcodes only leave a placeholder comment. ONE filter on the_content (after blocks and
 * shortcodes) builds the table of contents, so a post can never show two. Nothing here writes to the database.
 *
 * @package Jiggly\TableOfContents
 */

defined( 'ABSPATH' ) || exit;

/**
 * Context gate and the_content processor.
 */
class Jiggly_Toc_Frontend {

	/** @var string Per-request random token for placeholders and the temporary anchor attribute. */
	protected static $token = '';

	/** @var array Sanitized overrides of each placeholder instance, by index. */
	protected static $instances = array();

	/** @var array Cached prediction counts by post id. */
	protected static $counts = array();

	/** @var array Combined page results cached for this request. */
	protected static $combined = array();

	/** @var array Post ids that already got a table of contents this request. */
	protected static $rendered = array();

	/** @var array Levels that got ids, by post id and a hash of the content that carries them. */
	protected static $id_levels = array();

	/** @var bool Whether the list of another post is being built. */
	protected static $listing_other = false;

	/**
	 * Whether the headings being filtered belong to the list of another post.
	 *
	 * @return bool
	 */
	public static function listing_other_post() {
		return self::$listing_other;
	}

	/**
	 * Note that this content carries ids for these levels.
	 *
	 * @param int    $post_id Post id.
	 * @param string $html    Content being returned.
	 * @param array  $opts    Parser options used.
	 * @param array  $rules   Explicit skip rules of the shortcode or block.
	 * @return string The content.
	 */
	protected static function with_ids( $post_id, $html, array $opts, array $rules ) {
		if ( ! isset( $rules['rules'] ) ) {
			self::$id_levels[ $post_id ][ md5( $html ) ] = $opts['levels'];
		}
		return $html;
	}

	/** @var array Full heading lists prepared for a sidebar widget, by post id. */
	protected static $widget_headings = array();

	/** @var array Post ids whose first sidebar widget already rendered. */
	protected static $widget_output = array();

	/** @var array Post ids that asked for no automatic list. */
	protected static $no_auto = array();

	/** @var bool Whether the CSS was enqueued this request. */
	protected static $css_done = false;

	/** @var bool Whether assets were registered this request. */
	protected static $registered = false;

	/** @var bool Whether schema was printed this request. */
	protected static $schema_done = false;

	/** @var bool|null Cached AMP request result. */
	protected static $is_amp = null;

	/**
	 * Add the front end hooks. Called only when the plugin is enabled, so a disabled plugin adds none.
	 */
	public static function hooks() {
		$priority = max( 12, (int) jiggly_toc_get( 'hook_priority' ) );
		add_filter( 'the_content', array( __CLASS__, 'filter_content' ), $priority );
		if ( jiggly_toc_get( 'builder_headings' ) ) {
			add_filter( 'the_content', array( __CLASS__, 'filter_builder_content' ), 9999 );
			add_filter( 'elementor/frontend/the_content', array( __CLASS__, 'filter_elementor_content' ), 9999 );
			add_filter( 'bricks/frontend/render_data', array( __CLASS__, 'filter_bricks_content' ), 9999, 3 );
		}
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'maybe_enqueue_assets' ) );
		if ( jiggly_toc_get( 'divider_back_link' ) ) {
			add_filter( 'render_block_core/separator', array( __CLASS__, 'divider_back_link' ), 10, 2 );
		}
	}

	/** Add an opt-in return link after a core Separator block. */
	public static function divider_back_link( $content, $block = array() ) {
		if ( ! is_string( $content ) || '' === $content || is_admin() || ! is_singular() ) {
			return $content;
		}
		return $content . '<!--jiggly-toc-divider-back-->';
	}

	/** Print divider return links only after this content is known to contain its table of contents. */
	public static function finish_divider_back_links( $content ) {
		$marker = '<!--jiggly-toc-divider-back-->';
		if ( false === strpos( (string) $content, $marker ) ) { return $content; }
		$link = '';
		if ( false !== strpos( (string) $content, 'id="jiggly-toc"' ) ) {
			$label = jiggly_toc_sanitize_back_label( Jiggly_Toc_Multilingual::translate( 'back_to_toc_label', (string) jiggly_toc_get( 'back_to_toc_label' ) ) );
			$label = '' !== $label ? $label : __( 'Back to contents', 'jiggly-table-of-contents' );
			$link = '<p class="jiggly-toc__divider-back"><a href="#jiggly-toc">' . esc_html( $label ) . '</a></p>';
		}
		return str_replace( $marker, $link, (string) $content );
	}

	/**
	 * Identify a supported builder from its stored post data.
	 *
	 * @param int    $post_id Post id.
	 * @param string $content Current content when stored content is unavailable.
	 * @return string Builder key, or an empty string.
	 */
	public static function builder_for_post( $post_id, $content = '' ) {
		$post = get_post( (int) $post_id );
		$raw  = is_object( $post ) && isset( $post->post_content ) ? (string) $post->post_content : '';
		$raw  = strtolower( $raw . "\n" . (string) $content );
		if ( false !== strpos( $raw, '[et_pb_' ) ) {
			return 'divi-4';
		}
		if ( false !== strpos( $raw, '<!-- wp:divi/' ) || false !== strpos( $raw, '<!-- wp:divi5/' ) ) {
			return 'divi-5';
		}
		if ( false !== strpos( $raw, '[vc_' ) ) {
			return 'wpbakery';
		}
		if ( false !== strpos( $raw, '[fl_builder_insert_layout' ) || get_post_meta( $post_id, '_fl_builder_enabled', true ) || get_post_meta( $post_id, '_fl_builder_data', true ) ) {
			return 'beaver-builder';
		}
		if ( false !== strpos( $raw, '<!-- wp:bricks/' ) || get_post_meta( $post_id, '_bricks_page_content_2', true ) || get_post_meta( $post_id, '_bricks_page_content', true ) ) {
			return 'bricks';
		}
		if ( false !== strpos( $raw, '<!-- wp:elementor/' ) || get_post_meta( $post_id, '_elementor_edit_mode', true ) || get_post_meta( $post_id, '_elementor_data', true ) ) {
			return 'elementor';
		}
		if ( false !== strpos( $raw, '[fusion_' ) || false !== strpos( $raw, '<!-- wp:avada/' ) ) {
			return 'avada';
		}
		if ( false !== strpos( $raw, '[ct_' ) || false !== strpos( $raw, 'oxygen_vsb_' ) || false !== strpos( $raw, 'class="ct-' ) || false !== strpos( $raw, "class='ct-" ) ) {
			return 'oxygen';
		}
		if ( false !== strpos( $raw, 'class="vcv-' ) || false !== strpos( $raw, "class='vcv-" ) || false !== strpos( $raw, '<!--vcv' ) ) {
			return 'visual-composer';
		}
		if ( false !== strpos( $raw, 'class="uk-' ) && ( false !== strpos( $raw, 'tm-page' ) || false !== strpos( $raw, 'uk-section' ) ) ) {
			return 'yootheme-pro';
		}
		if ( false !== strpos( $raw, 'id="sp-page"' ) || false !== strpos( $raw, "id='sp-page'" ) || false !== strpos( $raw, 'class="sp-el-' ) || false !== strpos( $raw, "class='sp-el-" ) ) {
			return 'seedprod';
		}
		return '';
	}

	/**
	 * Count words in rendered text. Words are separated by white space; scripts written without spaces are
	 * estimated by character: 2 per word for Han, Hiragana and Katakana, 4 for Thai, Lao, Khmer and Myanmar.
	 *
	 * @param string $html Rendered post HTML.
	 * @return int
	 */
	public static function word_count( $html ) {
		$breaks = array( '</p>', '</h1>', '</h2>', '</h3>', '</h4>', '</h5>', '</h6>', '</li>', '</div>', '</section>', '</article>', '</blockquote>', '</td>', '</th>', '</tr>', '<br>', '<br/>', '<br />' );
		$html   = str_ireplace( $breaks, ' ', (string) $html );
		$text   = trim( html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
		if ( '' === $text ) {
			return 0;
		}
		$text  = str_replace( array( "\t", "\r", "\n", "\f", "\v", "\u{00a0}" ), ' ', $text );
		$count    = 0;
		$quarters = 0;
		foreach ( explode( ' ', $text ) as $word ) {
			if ( '' === $word ) {
				continue;
			}
			// Other words written against these characters, as in a brand name inside Chinese text, count too.
			$dense  = 0;
			$others = 0;
			$open   = false;
			$length = strlen( $word );
			for ( $i = 0; $i < $length; $i += $size ) {
				$lead = ord( $word[ $i ] );
				$size = $lead >= 0xF0 ? 4 : ( $lead >= 0xE0 ? 3 : ( $lead >= 0xC0 ? 2 : 1 ) );
				$code = 1 === $size ? $lead : $lead & ( 0x7F >> $size );
				for ( $j = 1; $j < $size && $i + $j < $length; $j++ ) {
					$code = ( $code << 6 ) | ( ord( $word[ $i + $j ] ) & 0x3F );
				}
				$weight = self::quarter_words( $code );
				if ( $weight ) {
					$dense  += $weight;
					$others += $open ? 1 : 0;
					$open    = false;
				} elseif ( self::is_word_character( $code ) ) {
					$open = true;
				}
			}
			$quarters += $dense;
			$count    += 0 === $dense ? 1 : $others + ( $open ? 1 : 0 );
		}
		return $count + (int) ceil( $quarters / 4 );
	}

	/** Quarters of a word for one character of a script written without spaces; 0 for everything else. */
	private static function quarter_words( $code ) {
		if ( $code < 0x0E01 ) {
			return 0;
		}
		// Thai, Lao, Myanmar and Khmer letters, marks and digits.
		$four = array( array( 0x0E01, 0x0E3A ), array( 0x0E40, 0x0E4E ), array( 0x0E50, 0x0E59 ), array( 0x0E81, 0x0EDF ), array( 0x1000, 0x1049 ), array( 0x1050, 0x109D ), array( 0x1780, 0x17D3 ), array( 0x17D7, 0x17D7 ), array( 0x17DC, 0x17E9 ), array( 0xA9E0, 0xA9FE ), array( 0xAA60, 0xAA7F ) );
		// Hiragana, Katakana and Han.
		$two = array( array( 0x3005, 0x3007 ), array( 0x3041, 0x309F ), array( 0x30A1, 0x30FA ), array( 0x30FC, 0x30FF ), array( 0x31F0, 0x31FF ), array( 0x3400, 0x4DBF ), array( 0x4E00, 0x9FFF ), array( 0xF900, 0xFAFF ), array( 0xFF66, 0xFF9F ), array( 0x20000, 0x3FFFD ) );
		foreach ( array( 1 => $four, 2 => $two ) as $weight => $ranges ) {
			foreach ( $ranges as $range ) {
				if ( $code >= $range[0] && $code <= $range[1] ) {
					return $weight;
				}
			}
		}
		return 0;
	}

	/** Whether a character can be part of a word, so that punctuation alone is not one. */
	private static function is_word_character( $code ) {
		if ( $code < 0x80 ) {
			return ctype_alnum( chr( $code ) );
		}
		return $code >= 0xC0 && ( $code < 0x2000 || $code > 0x303F ) && ( $code < 0xFF00 || $code > 0xFF0F ) && ( $code < 0xFF1A || $code > 0xFF20 )
			&& ! in_array( $code, array( 0x0E3F, 0x0E4F, 0x0E5A, 0x0E5B, 0x104A, 0x104B, 0x17D4, 0x17D5, 0x17D6 ), true );
	}

	/**
	 * Reset per-request state (used by tests).
	 */
	public static function reset() {
		self::$token      = '';
		self::$instances  = array();
		self::$counts     = array();
		self::$combined   = array();
		self::$rendered   = array();
		self::$id_levels  = array();
		self::$widget_headings = array();
		self::$widget_output   = array();
		self::$css_done   = false;
		self::$registered = false;
		self::$schema_done = false;
		self::$is_amp      = null;
		self::$no_auto     = array();
		if ( class_exists( 'Jiggly_Toc_Click_Tracking', false ) ) {
			Jiggly_Toc_Click_Tracking::reset();
		}
	}

	/**
	 * Leave the automatic list off this post for the rest of the request.
	 *
	 * @param int $post_id Post id.
	 */
	public static function skip_automatic( $post_id ) {
		self::$no_auto[ (int) $post_id ] = true;
	}

	/**
	 * Whether a text widget in a sidebar places the list with the old sticky widget tag, so the post needs the same
	 * heading ids as for a sidebar widget.
	 *
	 * @return bool
	 */
	protected static function sticky_tag_in_sidebar() {
		if ( ! jiggly_toc_get( 'compat_shortcodes' ) ) {
			return false;
		}
		// The saved option, because the function that reads it is private to WordPress. The core filter still
		// applies, so a widget that another plugin hides on this page does not count.
		$saved = (array) get_option( 'sidebars_widgets', array() );
		// WordPress takes its own version number out before the filter runs, so the same is done here.
		unset( $saved['array_version'] );
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core filter.
		$sidebars = (array) apply_filters( 'sidebars_widgets', $saved );
		foreach ( $sidebars as $sidebar => $ids ) {
			if ( 'wp_inactive_widgets' === $sidebar || ! is_array( $ids ) ) {
				continue;
			}
			foreach ( $ids as $id ) {
				$dash = strrpos( (string) $id, '-' );
				$base = false === $dash ? '' : substr( (string) $id, 0, $dash );
				if ( ! in_array( $base, array( 'text', 'custom_html', 'block' ), true ) ) {
					continue;
				}
				$all  = get_option( 'widget_' . $base, array() );
				$one  = isset( $all[ (int) substr( (string) $id, $dash + 1 ) ] ) ? $all[ (int) substr( (string) $id, $dash + 1 ) ] : array();
				$text = isset( $one['text'] ) ? $one['text'] : ( isset( $one['content'] ) ? $one['content'] : '' );
				if ( is_string( $text ) && false !== strpos( $text, '[ez-toc-widget-sticky' ) ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * Whether the current request should use AMP-safe output.
	 *
	 * @return bool
	 */
	public static function is_amp() {
		if ( null !== self::$is_amp ) {
			return self::$is_amp;
		}
		$is_amp = false;
		if ( function_exists( 'amp_is_request' ) ) {
			$is_amp = (bool) amp_is_request();
		} elseif ( function_exists( 'is_amp_endpoint' ) ) {
			$is_amp = (bool) is_amp_endpoint();
		} elseif ( function_exists( 'get_query_var' ) ) {
			$query_var = defined( 'AMP_QUERY_VAR' ) ? AMP_QUERY_VAR : 'amp';
			$query_value = get_query_var( $query_var, false );
			$is_amp     = false !== $query_value && '' !== $query_value && '0' !== (string) $query_value;
		}

		/**
		 * Filter whether the current request needs AMP-safe table of contents output.
		 *
		 * @param bool $is_amp Detected AMP request state.
		 */
		self::$is_amp = (bool) apply_filters( 'jiggly_toc_is_amp', $is_amp );
		return self::$is_amp;
	}

	/**
	 * Per-request random token. A comment typed by an author can never match it.
	 *
	 * @return string
	 */
	public static function token() {
		if ( '' === self::$token ) {
			self::$token = wp_generate_password( 12, false );
		}
		return self::$token;
	}

	/**
	 * The placeholder prefix for this request.
	 *
	 * @return string
	 */
	protected static function marker() {
		return '<!--jiggly-toc:' . self::token() . ':';
	}

	/**
	 * Valid heading level whitelist as ints.
	 *
	 * @param mixed $levels Array of h1..h6 strings.
	 * @return int[]
	 */
	public static function level_ints( $levels ) {
		$out = array();
		foreach ( (array) $levels as $l ) {
			$l = is_scalar( $l ) ? strtolower( trim( (string) $l ) ) : '';
			if ( strlen( $l ) === 2 && 'h' === $l[0] && $l[1] >= '1' && $l[1] <= '6' ) {
				$out[] = (int) $l[1];
			}
		}
		$out = array_values( array_unique( $out ) );
		return empty( $out ) ? array( 2, 3, 4 ) : $out;
	}

	/**
	 * Sanitize the overrides a block or shortcode passes. Unknown or empty values mean "use the site setting".
	 *
	 * @param array $raw Title, levels, preset, display flags, minimum headings and skip rules.
	 * @return array
	 */
	public static function sanitize_overrides( array $raw ) {
		$out = array();
		if ( ( ! isset( $raw['numbered'] ) || ( is_scalar( $raw['numbered'] ) && '' === trim( (string) $raw['numbered'] ) ) ) && isset( $raw['numbering'] ) ) {
			$raw['numbered'] = $raw['numbering'];
		}
		if ( ( ! isset( $raw['mobile'] ) || ( is_scalar( $raw['mobile'] ) && '' === trim( (string) $raw['mobile'] ) ) ) && isset( $raw['mobile_collapse'] ) ) {
			$raw['mobile'] = $raw['mobile_collapse'];
		}
		if ( isset( $raw['title'] ) && is_scalar( $raw['title'] ) ) {
			$title = sanitize_text_field( (string) $raw['title'] );
			if ( '' !== $title ) {
				$out['title'] = $title;
			}
		}
		if ( isset( $raw['levels'] ) ) {
			$parts = Jiggly_Toc_Shortcode::sanitize_levels( $raw['levels'] );
			if ( ! empty( $parts ) ) {
				$out['levels'] = $parts;
			}
		}
		if ( isset( $raw['preset'] ) && in_array( $raw['preset'], array( 'minimal', 'card', 'boxed', 'dark', 'transparent' ), true ) ) {
			$out['preset'] = $raw['preset'];
		}
		if ( isset( $raw['width'] ) && in_array( $raw['width'], array( 'auto', 'full', 'custom' ), true ) ) {
			$out['width'] = $raw['width'];
		}
		if ( isset( $raw['align'] ) && in_array( $raw['align'], array( 'left', 'center', 'right' ), true ) ) {
			$out['align'] = $raw['align'];
		}
		if ( isset( $raw['font_size'] ) && in_array( $raw['font_size'], array( 'small', 'normal', 'large' ), true ) ) {
			$out['font_size'] = $raw['font_size'];
		}
		if ( isset( $raw['columns'] ) && in_array( $raw['columns'], array( '1', '2', '3' ), true ) ) {
			$out['columns'] = $raw['columns'];
		}
		if ( isset( $raw['show_more'] ) && is_scalar( $raw['show_more'] ) && is_numeric( $raw['show_more'] ) ) {
			$out['split_after'] = max( 0, min( 100, (int) $raw['show_more'] ) );
		}
		if ( isset( $raw['skip'] ) && is_scalar( $raw['skip'] ) ) {
			$rules = Jiggly_Toc_Parser::text_rules( $raw['skip'], '|' );
			if ( ! empty( $rules ) ) {
				$out['rules'] = $rules;
			}
		}
		$minimum = isset( $raw['min_headings'] ) ? $raw['min_headings'] : ( isset( $raw['min'] ) ? $raw['min'] : '' );
		if ( is_scalar( $minimum ) && '' !== trim( (string) $minimum ) && is_numeric( $minimum ) ) {
			$out['min'] = max( 1, min( 20, (int) $minimum ) );
		}
		foreach ( array( 'auto_dark', 'open', 'numbered', 'sticky', 'scroll_spy', 'mobile', 'flat' ) as $flag ) {
			if ( isset( $raw[ $flag ] ) && is_scalar( $raw[ $flag ] ) ) {
				$v = strtolower( trim( (string) $raw[ $flag ] ) );
				if ( in_array( $v, array( '1', 'true', 'yes', 'on' ), true ) ) {
					$out[ $flag ] = true;
				} elseif ( in_array( $v, array( '0', 'false', 'no', 'off' ), true ) ) {
					$out[ $flag ] = false;
				}
			}
		}
		// How many nesting levels to list, as [lwptoc depth="N"] asks. Six or an unreadable value lists all.
		$depth = isset( $raw['depth'] ) && is_scalar( $raw['depth'] ) ? (int) $raw['depth'] : 0;
		if ( $depth >= 1 && $depth <= 5 ) {
			$out['depth'] = $depth;
		}
		if ( isset( $raw['hidden_headings'] ) ) {
			$out['hidden_headings'] = self::sanitize_hidden_headings( $raw['hidden_headings'] );
		}
		if ( isset( $raw['renamed_headings'] ) ) {
			$out['renamed_headings'] = self::sanitize_renamed_headings( $raw['renamed_headings'] );
		}
		if ( isset( $raw['custom_anchors'] ) ) {
			$out['custom_anchors'] = self::sanitize_custom_anchors( $raw['custom_anchors'] );
		}
		return $out;
	}

	/** Sanitize block anchor replacements keyed by the heading's current id. */
	public static function sanitize_custom_anchors( $raw ) {
		$out = array();
		foreach ( is_array( $raw ) ? $raw : array() as $id => $anchor ) {
			$id     = self::sanitize_heading_id( $id );
			$anchor = is_scalar( $anchor ) ? Jiggly_Toc_Parser::anchor_slug( (string) $anchor, 'lowercase_dashes', true ) : '';
			$anchor = function_exists( 'mb_substr' ) ? mb_substr( $anchor, 0, 190, 'UTF-8' ) : substr( $anchor, 0, 190 );
			if ( '' !== $id && '' !== $anchor ) {
				$out[ $id ] = $anchor;
			}
			if ( 200 === count( $out ) ) {
				break;
			}
		}
		return $out;
	}

	/** Apply explicit block anchor edits to both heading records and their rendered heading elements. */
	public static function apply_block_anchor_edits( array $result, array $overrides ) {
		$edits = isset( $overrides['custom_anchors'] ) ? self::sanitize_custom_anchors( $overrides['custom_anchors'] ) : array();
		if ( empty( $edits ) || empty( $result['headings'] ) || ! is_string( $result['html'] ) ) {
			return $result;
		}
		$used = array();
		foreach ( $result['headings'] as $heading ) {
			$used[ (string) $heading['id'] ] = true;
		}
		$replace = array();
		foreach ( $result['headings'] as $key => $heading ) {
			$old = (string) $heading['id'];
			if ( ! isset( $edits[ $old ] ) || $edits[ $old ] === $old ) {
				continue;
			}
			unset( $used[ $old ] );
			$base = $edits[ $old ];
			$new  = $base;
			$n    = 2;
			while ( isset( $used[ $new ] ) ) {
				$new = $base . '-' . $n++;
			}
			$used[ $new ] = true;
			$replace[ $old ] = $new;
			$result['headings'][ $key ]['_jiggly_toc_original_id'] = $old;
			$result['headings'][ $key ]['id'] = $new;
			if ( isset( $result['headings'][ $key ]['url'] ) && '#' . $old === substr( (string) $result['headings'][ $key ]['url'], -strlen( $old ) - 1 ) ) {
				$result['headings'][ $key ]['url'] = substr( $result['headings'][ $key ]['url'], 0, -strlen( $old ) ) . $new;
			}
		}
		if ( empty( $replace ) ) {
			return $result;
		}
		$tags = new WP_HTML_Tag_Processor( $result['html'] );
		while ( $tags->next_tag() ) {
			$tag = (string) $tags->get_tag();
			if ( 2 !== strlen( $tag ) || 'H' !== $tag[0] || $tag[1] < '1' || $tag[1] > '6' ) {
				continue;
			}
			$id = $tags->get_attribute( 'id' );
			if ( is_string( $id ) && isset( $replace[ $id ] ) ) {
				$tags->set_attribute( 'id', $replace[ $id ] );
			}
		}
		$result['html'] = $tags->get_updated_html();
		return $result;
	}

	/**
	 * Custom anchors from the first placed block on a post, or an empty array for a shortcode placement.
	 *
	 * @param object $post        Post whose saved content is being linked.
	 * @param bool   $public_only Stop at content that can vary by visitor.
	 * @param int|null $page_number Page to inspect, or the displayed page by default.
	 * @return array|null Sanitized anchor overrides, or null when no certain placement was found.
	 */
	public static function post_anchor_overrides( $post, $public_only = false, $page_number = null ) {
		if ( ! is_object( $post ) || ! isset( $post->post_content ) ) {
			return null;
		}
		$content = self::post_page_content( $post, $page_number );
		if ( function_exists( 'parse_blocks' ) && false !== strpos( $content, '<!-- wp:' ) ) {
			$found = self::anchor_overrides_in_blocks( parse_blocks( $content ), 0, (bool) $public_only, (int) ( isset( $post->ID ) ? $post->ID : 0 ) );
			return false === $found ? null : $found;
		}
		return self::anchor_overrides_in_text( $content, (int) ( isset( $post->ID ) ? $post->ID : 0 ) );
	}

	/** Saved content for one page of a post, using its displayed page or page one by default. */
	public static function post_page_content( $post, $page_number = null ) {
		if ( ! is_object( $post ) || ! isset( $post->post_content ) ) {
			return '';
		}
		$pages       = self::split_pages( (string) $post->post_content );
		$is_queried  = isset( $post->ID ) && (int) $post->ID === (int) get_queried_object_id();
		$page_number = null === $page_number && $is_queried && isset( $GLOBALS['page'] ) ? (int) $GLOBALS['page'] : (int) ( null === $page_number ? 1 : $page_number );
		$page_number = max( 1, min( count( $pages ), $page_number ) );
		return isset( $pages[ $page_number - 1 ] ) ? $pages[ $page_number - 1 ] : '';
	}

	/** Find the first placed list in parsed blocks, following published synced patterns. False when visitors may not all get the same one. */
	protected static function anchor_overrides_in_blocks( array $blocks, $depth, $public_only, $post_id ) {
		foreach ( $blocks as $block ) {
			$name  = isset( $block['blockName'] ) ? (string) $block['blockName'] : '';
			$attrs = isset( $block['attrs'] ) && is_array( $block['attrs'] ) ? $block['attrs'] : array();
			if ( 'jiggly-toc/table-of-contents' === $name ) {
				if ( $public_only && ( isset( $attrs['blockVisibility'] ) || isset( $attrs['metadata']['blockVisibility'] ) ) ) {
					return false;
				}
				$raw = isset( $attrs['customAnchors'] ) ? array( 'custom_anchors' => $attrs['customAnchors'] ) : array();
				return self::sanitize_overrides( $raw );
			}
			if ( jiggly_toc_get( 'compat_shortcodes' ) && in_array( $name, Jiggly_Toc_Shortcode::compat_blocks(), true ) && Jiggly_Toc_Shortcode::takes_over_block( $name ) ) {
				return array();
			}
			if ( $public_only ) {
				// Everything after a paywall is for subscribers.
				if ( 'core/jetpack-paywall' === $name || 'jetpack/paywall' === $name ) {
					return false;
				}
				// A block that may show to some visitors only matters when it holds a list of its own.
				if ( ( '' !== $name && 0 !== strpos( $name, 'core/' ) ) || in_array( $name, self::UNREAD_BLOCKS, true ) || isset( $attrs['blockVisibility'] ) || isset( $attrs['metadata']['blockVisibility'] ) ) {
					if ( null !== self::anchor_overrides_in_blocks( array( $block ), $depth, false, $post_id ) ) {
						return false;
					}
					continue;
				}
			}
			if ( 'core/block' === $name ) {
				$ref     = ! empty( $attrs['ref'] ) ? (int) $attrs['ref'] : 0;
				$pattern = $ref > 0 && $depth < 3 ? get_post( $ref ) : null;
				// WordPress prints a synced pattern only when it is published and has no password.
				if ( is_object( $pattern ) && isset( $pattern->post_content, $pattern->post_type, $pattern->post_status ) && 'wp_block' === $pattern->post_type && 'publish' === $pattern->post_status && empty( $pattern->post_password ) ) {
					$found = self::anchor_overrides_in_blocks( parse_blocks( (string) $pattern->post_content ), $depth + 1, $public_only, $post_id );
					if ( null !== $found ) {
						return $found;
					}
				}
			}
			$chunks = isset( $block['innerContent'] ) && is_array( $block['innerContent'] ) ? $block['innerContent'] : array( isset( $block['innerHTML'] ) ? $block['innerHTML'] : '' );
			$inner  = 0;
			foreach ( $chunks as $chunk ) {
				if ( is_string( $chunk ) ) {
					$found = self::anchor_overrides_in_text( $chunk, $post_id );
				} else {
					$found = isset( $block['innerBlocks'][ $inner ] ) ? self::anchor_overrides_in_blocks( array( $block['innerBlocks'][ $inner ] ), $depth, $public_only, $post_id ) : null;
					++$inner;
				}
				if ( null !== $found ) {
					return $found;
				}
			}
		}
		return null;
	}

	/** Find the first shortcode placement in a piece of classic content. */
	protected static function anchor_overrides_in_text( $text, $post_id ) {
		if ( false === strpos( (string) $text, '[' ) || ! function_exists( 'shortcode_parse_atts' ) ) {
			return null;
		}
		$tags = array( 'jiggly_toc' );
		if ( jiggly_toc_get( 'compat_shortcodes' ) ) {
			$tags = array_merge( $tags, Jiggly_Toc_Shortcode::compat_tags() );
		}
		$text  = (string) $text;
		$found = array();
		foreach ( array_values( array_unique( $tags ) ) as $tag ) {
			$from = 0;
			while ( false !== ( $start = strpos( $text, '[' . $tag, $from ) ) ) {
				$end  = strpos( $text, ']', $start );
				$next = substr( $text, $start + strlen( $tag ) + 1, 1 );
				if ( false === $end || ! in_array( $next, array( ']', ' ', '/', "\t", "\r", "\n" ), true ) || ( $start > 0 && '[' === $text[ $start - 1 ] && ']' === substr( $text, $end + 1, 1 ) ) ) {
					$from = $start + strlen( $tag ) + 1;
					continue;
				}
				$found[ $start ] = array( $tag, substr( $text, $start + strlen( $tag ) + 1, $end - $start - strlen( $tag ) - 1 ) );
				break;
			}
		}
		ksort( $found, SORT_NUMERIC );
		foreach ( $found as $match ) {
			$atts = shortcode_parse_atts( $match[1] );
			if ( 'jiggly_toc' !== $match[0] && in_array( $match[0], array( 'toc', 'ez-toc' ), true ) && is_array( $atts ) && ! empty( $atts['post_id'] ) && (int) $atts['post_id'] !== $post_id ) {
				continue;
			}
			return array();
		}
		return null;
	}

	/**
	 * Length of an anchor id in characters, so ids in other alphabets get the same room as Latin ones.
	 *
	 * @param string $id Anchor id.
	 * @return int
	 */
	protected static function id_length( $id ) {
		// A percent encoded id is measured by the letters it spells, so it gets the same room as any other.
		$id = rawurldecode( $id );
		return function_exists( 'mb_strlen' ) ? mb_strlen( $id, 'UTF-8' ) : strlen( $id );
	}

	/**
	 * Clean a heading id as text while keeping percent encoded bytes, which some anchor formats use.
	 *
	 * @param mixed $id Candidate id.
	 * @return string
	 */
	protected static function sanitize_heading_id( $id ) {
		if ( ! is_scalar( $id ) ) {
			return '';
		}
		$parts = explode( '%', (string) $id );
		$held  = implode( 'jigglytocpercent', $parts );
		return str_replace( 'jigglytocpercent', '%', sanitize_text_field( $held ) );
	}

	/**
	 * Sanitize block heading ids selected for hiding.
	 *
	 * @param mixed $raw Candidate id list.
	 * @return string[]
	 */
	public static function sanitize_hidden_headings( $raw ) {
		$out = array();
		foreach ( is_array( $raw ) ? $raw : array() as $id ) {
			$id = self::sanitize_heading_id( $id );
			if ( '' !== $id && strlen( $id ) <= 2000 && self::id_length( $id ) <= 190 && ! in_array( $id, $out, true ) ) {
				$out[] = $id;
			}
			if ( 200 === count( $out ) ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * Sanitize block heading replacement labels.
	 *
	 * @param mixed $raw Candidate labels keyed by anchor id.
	 * @return array
	 */
	public static function sanitize_renamed_headings( $raw ) {
		$out = array();
		foreach ( is_array( $raw ) ? $raw : array() as $id => $label ) {
			$id    = self::sanitize_heading_id( $id );
			$label = is_scalar( $label ) ? sanitize_text_field( (string) $label ) : '';
			$label = function_exists( 'mb_substr' ) ? mb_substr( $label, 0, 120, 'UTF-8' ) : substr( $label, 0, 120 );
			if ( '' !== $id && strlen( $id ) <= 2000 && self::id_length( $id ) <= 190 && '' !== $label ) {
				$out[ $id ] = $label;
			}
			if ( 200 === count( $out ) ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * Move saved block choices onto the ids of this list. A choice can carry the id from before an anchor prefix was
	 * set, or the id the editor made from the text as typed, before the page typography changed it.
	 *
	 * @param array $headings Heading records.
	 * @param array $overrides Sanitized block overrides.
	 * @return array Overrides.
	 */
	public static function match_block_headings( array $headings, array $overrides ) {
		$hidden  = isset( $overrides['hidden_headings'] ) ? (array) $overrides['hidden_headings'] : array();
		$renamed = isset( $overrides['renamed_headings'] ) ? (array) $overrides['renamed_headings'] : array();
		if ( empty( $hidden ) && empty( $renamed ) ) {
			return $overrides;
		}
		$format    = (string) jiggly_toc_get( 'anchor_format' );
		$lowercase = (bool) jiggly_toc_get( 'lowercase_ids' );
		$prefix    = Jiggly_Toc_Legacy_Anchors::is_format( $format ) ? '' : (string) jiggly_toc_get( 'anchor_prefix' );
		$real      = array();
		foreach ( $headings as $heading ) {
			if ( isset( $heading['id'] ) ) {
				$real[ (string) $heading['id'] ] = true;
			}
		}
		$seen        = array();
		$seen_dashes = array();
		foreach ( $headings as $heading ) {
			$id    = isset( $heading['id'] ) ? (string) $heading['id'] : '';
			$older = array();
			$original = isset( $heading['_jiggly_toc_original_id'] ) ? (string) $heading['_jiggly_toc_original_id'] : '';
			if ( '' !== $original && $original !== $id ) {
				$older[] = $original;
				if ( '' !== $prefix && 0 === strpos( $original, $prefix ) ) {
					$older[] = substr( $original, strlen( $prefix ) );
				}
			}
			if ( '' !== $prefix && 0 === strpos( $id, $prefix ) ) {
				$older[] = substr( $id, strlen( $prefix ) );
			}
			// The counter format does not read the text.
			if ( 'lwp_counter' !== $format && isset( $heading['text'] ) ) {
				$typed = Jiggly_Toc_Parser::plain_punctuation( $heading['text'] );
				$slug  = Jiggly_Toc_Parser::anchor_slug( $typed, $format, $lowercase );
				if ( '' !== $slug ) {
					// Every heading counts toward the numbering of repeats, changed by typography or not.
					$slug = Jiggly_Toc_Legacy_Anchors::unique( $slug, $format, $seen );
					if ( $typed !== (string) $heading['text'] ) {
						$older[] = $slug;
						if ( '' !== $prefix ) {
							$older[] = $prefix . $slug;
						}
					}
				}
				// Some formats keep double and triple hyphens, which the page typography turns into dashes.
				$dashes = Jiggly_Toc_Parser::plain_punctuation( Jiggly_Toc_Parser::typed_hyphens( $heading['text'] ) );
				$slug   = Jiggly_Toc_Parser::anchor_slug( $dashes, $format, $lowercase );
				if ( '' !== $slug ) {
					$slug = Jiggly_Toc_Legacy_Anchors::unique( $slug, $format, $seen_dashes );
					if ( $dashes !== $typed ) {
						$older[] = $slug;
						if ( '' !== $prefix ) {
							$older[] = $prefix . $slug;
						}
					}
				}
			}
			foreach ( $older as $key ) {
				// An id that belongs to a heading of this list keeps its own meaning.
				if ( '' === $key || isset( $real[ $key ] ) ) {
					continue;
				}
				if ( in_array( $key, $hidden, true ) ) {
					$hidden[] = $id;
				}
				if ( isset( $renamed[ $key ] ) && ! isset( $renamed[ $id ] ) ) {
					$renamed[ $id ] = $renamed[ $key ];
				}
			}
		}
		$overrides['hidden_headings']  = $hidden;
		$overrides['renamed_headings'] = $renamed;
		return $overrides;
	}

	/**
	 * Apply free block heading edits while preserving Pro edits for the same id.
	 *
	 * @param array $headings Heading records.
	 * @param array $overrides Sanitized block overrides.
	 * @param array $pro_edits Active Pro edits keyed by anchor id.
	 * @return array
	 */
	public static function apply_block_heading_edits( array $headings, array $overrides, array $pro_edits = array() ) {
		$hidden = isset( $overrides['hidden_headings'] ) ? self::sanitize_hidden_headings( $overrides['hidden_headings'] ) : array();
		$renamed = isset( $overrides['renamed_headings'] ) ? self::sanitize_renamed_headings( $overrides['renamed_headings'] ) : array();
		$matched = self::match_block_headings( $headings, array( 'hidden_headings' => $hidden, 'renamed_headings' => $renamed ) );
		$hidden  = $matched['hidden_headings'];
		$renamed = $matched['renamed_headings'];
		$out     = array();
		foreach ( $headings as $heading ) {
			$id = isset( $heading['id'] ) ? (string) $heading['id'] : '';
			$pro_ids = array( $id );
			$prefix = (string) jiggly_toc_get( 'anchor_prefix' );
			if ( '' !== $prefix && 0 === strpos( $id, $prefix ) ) {
				$pro_ids[] = substr( $id, strlen( $prefix ) );
			}
			if ( isset( $heading['_jiggly_toc_original_id'] ) ) {
				$original = (string) $heading['_jiggly_toc_original_id'];
				if ( '' !== $original && $original !== $id ) {
					$pro_ids[] = $original;
					if ( '' !== $prefix && 0 === strpos( $original, $prefix ) ) {
						$pro_ids[] = substr( $original, strlen( $prefix ) );
					}
				}
			}
			$has_pro_edit = false;
			foreach ( $pro_ids as $pro_id ) {
				if ( isset( $pro_edits[ $pro_id ] ) && is_array( $pro_edits[ $pro_id ] ) ) {
					$has_pro_edit = true;
					break;
				}
			}
			if ( $has_pro_edit ) {
				$out[] = $heading;
				continue;
			}
			if ( in_array( $id, $hidden, true ) ) {
				continue;
			}
			if ( isset( $renamed[ $id ] ) ) {
				$heading['text'] = $renamed[ $id ];
			}
			$out[] = $heading;
		}
		return $out;
	}

	/**
	 * Placeholder for a block or shortcode. Empty when the processor will not run in this context.
	 *
	 * @param array $overrides Sanitized overrides.
	 * @return string
	 */
	public static function placeholder( array $overrides ) {
		if ( ! jiggly_toc_get( 'enabled' ) || ! doing_filter( 'the_content' ) || ! self::should_process( '' ) ) {
			return '';
		}
		self::$instances[] = $overrides;
		return self::marker() . ( count( self::$instances ) - 1 ) . '-->';
	}

	/**
	 * Checks that do not need the loop: shared by the content gate and the asset prediction.
	 *
	 * @param int    $post_id   Post id.
	 * @param string $post_type Post type.
	 * @return bool
	 */
	protected static function base_gate( $post_id, $post_type ) {
		if ( ! jiggly_toc_get( 'enabled' ) ) {
			return false;
		}
		if ( is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || is_feed() || is_embed() ) {
			return false;
		}
		if ( ! is_singular() ) {
			return false;
		}
		$types = jiggly_toc_get( 'post_types' );
		if ( ! is_array( $types ) || ! in_array( $post_type, $types, true ) ) {
			return false;
		}
		if ( '1' === (string) get_post_meta( $post_id, '_jiggly_toc_disable', true ) ) {
			return false;
		}
		if ( post_password_required( $post_id ) ) {
			return false;
		}
		if ( ( function_exists( 'is_cart' ) && is_cart() ) || ( function_exists( 'is_checkout' ) && is_checkout() ) || ( function_exists( 'is_account_page' ) && is_account_page() ) ) {
			return false;
		}
		return true;
	}

	/**
	 * The one context gate. False means: leave the content alone.
	 *
	 * @param string $content Content being filtered.
	 * @return bool
	 */
	public static function should_process( $content ) {
		$ok = true;
		if ( ! in_the_loop() || ! is_main_query() ) {
			$ok = false;
		} elseif ( doing_filter( 'get_the_excerpt' ) || doing_filter( 'wp_trim_excerpt' ) ) {
			$ok = false;
		} elseif ( (int) get_the_ID() !== (int) get_queried_object_id() ) {
			$ok = false;
		} elseif ( ! self::base_gate( (int) get_the_ID(), (string) get_post_type() ) ) {
			$ok = false;
		}

		/**
		 * Filter whether the table of contents may be built for this content.
		 *
		 * @param bool   $ok      Result of the built-in checks.
		 * @param string $content Content being filtered (an empty string when a block or shortcode asks, and the raw post content in the head asset prediction).
		 */
		return (bool) apply_filters( 'jiggly_toc_should_display', $ok, $content );
	}

	/**
	 * Valid automatic placement values.
	 *
	 * @return string[]
	 */
	public static function position_values() {
		return array( 'before_first_heading', 'top', 'after_first_heading', 'before_second_heading', 'after_second_heading', 'after_first_paragraph', 'after_n_paragraphs', 'after_first_image', 'float_left', 'float_right', 'bottom', 'manual' );
	}

	/**
	 * Placements that sit at the second listed heading.
	 *
	 * @param string $position Placement.
	 * @return bool
	 */
	protected static function is_second_heading_position( $position ) {
		return 'before_second_heading' === $position || 'after_second_heading' === $position;
	}

	/**
	 * Mark the second listed heading of the shown page as the insertion anchor, or the first when there is only one.
	 *
	 * @param string $html     Content HTML.
	 * @param array  $headings Listed headings.
	 * @return string
	 */
	protected static function mark_second_heading( $html, array $headings ) {
		$here = array();
		foreach ( $headings as $heading ) {
			// Headings of other pages of a paginated post carry a full URL and are not on this page.
			if ( isset( $heading['id'] ) && ( ! isset( $heading['url'] ) || '#' === substr( (string) $heading['url'], 0, 1 ) ) ) {
				$here[] = (string) $heading['id'];
			}
		}
		if ( empty( $here ) ) {
			return $html;
		}
		return self::mark_heading_anchor( $html, isset( $here[1] ) ? $here[1] : $here[0] );
	}

	/**
	 * Sanitized per-post choices. Explicit block and shortcode values can be merged over this array.
	 *
	 * @param int $post_id Post id.
	 * @return array
	 */
	public static function post_overrides( $post_id ) {
		$out      = array();
		$position = get_post_meta( $post_id, '_jiggly_toc_position', true );
		if ( is_string( $position ) && in_array( $position, self::position_values(), true ) ) {
			$out['position'] = $position;
		}

		$minimum = get_post_meta( $post_id, '_jiggly_toc_min_headings', true );
		if ( is_scalar( $minimum ) && '' !== (string) $minimum && is_numeric( $minimum ) ) {
			$out['min'] = max( 1, min( 20, (int) $minimum ) );
		}

		$title = get_post_meta( $post_id, '_jiggly_toc_title', true );
		if ( is_scalar( $title ) ) {
			$title = sanitize_text_field( (string) $title );
			if ( '' !== $title ) {
				$out['title'] = $title;
			}
		}

		$collapsed = get_post_meta( $post_id, '_jiggly_toc_collapsed', true );
		if ( 'open' === $collapsed || 'closed' === $collapsed ) {
			$out['open'] = 'open' === $collapsed;
		}

		$sticky = get_post_meta( $post_id, '_jiggly_toc_sticky', true );
		if ( 'on' === $sticky || 'off' === $sticky ) {
			$out['sticky'] = 'on' === $sticky;
		}

		$levels = Jiggly_Toc_Metabox::sanitize_meta( get_post_meta( $post_id, '_jiggly_toc_levels', true ), '_jiggly_toc_levels' );
		if ( '' !== $levels ) {
			$out['levels'] = explode( ',', $levels );
		}

		$rules = Jiggly_Toc_Parser::text_rules( get_post_meta( $post_id, '_jiggly_toc_exclude', true ) );
		if ( ! empty( $rules ) ) {
			$out['rules'] = $rules;
		}
		return $out;
	}

	/** A paragraph or image number saved on the post, else the site setting. */
	protected static function post_number( $post_id, $meta_key, $setting ) {
		$own = get_post_meta( $post_id, $meta_key, true );
		return is_scalar( $own ) && is_numeric( $own ) && 0 < (int) $own ? (int) $own : jiggly_toc_get( $setting );
	}

	/**
	 * Placement for this post: its own choice, else the site setting.
	 *
	 * @param int $post_id Post id.
	 * @return string
	 */
	public static function position_for( $post_id ) {
		$overrides = self::post_overrides( $post_id );
		if ( isset( $overrides['position'] ) ) {
			return $overrides['position'];
		}
		$site = jiggly_toc_get( 'insert_position' );
		return in_array( $site, self::position_values(), true ) ? $site : 'before_first_heading';
	}

	/**
	 * Parser options from the settings and optional overrides.
	 *
	 * @param array $overrides Sanitized overrides.
	 * @return array
	 */
	protected static function parser_opts( array $overrides ) {
		$levels = isset( $overrides['levels'] ) ? $overrides['levels'] : jiggly_toc_get( 'heading_levels' );
		$rules  = Jiggly_Toc_Parser::text_rules( jiggly_toc_get( 'skip_heading_text' ) );
		if ( isset( $overrides['rules'] ) && is_array( $overrides['rules'] ) ) {
			$rules = array_values( array_unique( array_merge( $rules, $overrides['rules'] ) ) );
		}
		return array(
			'levels'    => self::level_ints( $levels ),
			'classes'   => Jiggly_Toc_Parser::class_list( jiggly_toc_get( 'exclude_classes' ) ),
			'rules'     => $rules,
			'ultimate_blocks_toggle_titles' => (bool) jiggly_toc_get( 'ultimate_blocks_toggle_titles' ),
			'lowercase' => (bool) jiggly_toc_get( 'lowercase_ids' ),
			'anchor_format' => (string) jiggly_toc_get( 'anchor_format' ),
			'min'       => 1,
			'anchor'    => '',
		);
	}

	/**
	 * Locate the placeholders in a string.
	 *
	 * @param string $content Content.
	 * @return array Each: start, end (exclusive), n.
	 */
	protected static function find_placeholders( $content ) {
		$marker = self::marker();
		$list   = array();
		$off    = 0;
		while ( false !== ( $pos = strpos( $content, $marker, $off ) ) ) {
			$end = strpos( $content, '-->', $pos );
			if ( false === $end ) {
				break;
			}
			$n_start = $pos + strlen( $marker );
			$list[]  = array(
				'start' => $pos,
				'end'   => $end + 3,
				'n'     => (int) substr( $content, $n_start, $end - $n_start ),
			);
			$off     = $end + 3;
		}
		return $list;
	}

	/**
	 * Replace the first placeholder with $first and every other with an empty string.
	 *
	 * @param string $content Content.
	 * @param string $first   Replacement for the first placeholder.
	 * @return string
	 */
	protected static function replace_placeholders( $content, $first ) {
		$list = self::find_placeholders( $content );
		$out  = '';
		$off  = 0;
		foreach ( $list as $i => $ph ) {
			$out .= substr( $content, $off, $ph['start'] - $off ) . ( 0 === $i ? $first : '' );
			$off  = $ph['end'];
		}
		return $out . substr( $content, $off );
	}

	/**
	 * Insert markup before or after the first parsed heading.
	 *
	 * @param string $html  Content HTML.
	 * @param string $nav   Table of contents markup.
	 * @param bool   $after Insert after the heading element.
	 * @return string
	 */
	public static function insert_at_first_heading( $html, $nav, $after = false ) {
		$attr  = ' data-jiggly-toc-anchor="' . self::token() . '"';
		$pos   = strpos( $html, $attr );
		$start = false === $pos ? false : strrpos( substr( $html, 0, $pos ), '<' );
		$clean = str_replace( $attr, '', $html );
		if ( false === $pos ) {
			return $nav . $clean;
		}

		if ( false === $start || ! $after ) {
			$start = false === $start ? 0 : $start;
			return substr( $clean, 0, $start ) . $nav . substr( $clean, $start );
		}

		$tag = strtoupper( substr( $clean, $start + 1, 2 ) );
		if ( ! in_array( $tag, array( 'H1', 'H2', 'H3', 'H4', 'H5', 'H6' ), true ) ) {
			return substr( $clean, 0, $start ) . $nav . substr( $clean, $start );
		}
		$close = stripos( $clean, '</' . $tag, $start );
		$end   = false === $close ? false : strpos( $clean, '>', $close );
		if ( false === $end ) {
			return substr( $clean, 0, $start ) . $nav . substr( $clean, $start );
		}
		++$end;
		return substr( $clean, 0, $end ) . $nav . substr( $clean, $end );
	}

	/**
	 * Mark the heading that carries an id as the insertion anchor, used when the parse covered every level.
	 *
	 * @param string $html Content HTML.
	 * @param string $id   Heading id.
	 * @return string
	 */
	protected static function mark_heading_anchor( $html, $id ) {
		$p = new WP_HTML_Tag_Processor( (string) $html );
		while ( $p->next_tag() ) {
			$tag = (string) $p->get_tag();
			if ( strlen( $tag ) === 2 && 'H' === $tag[0] && $tag[1] >= '1' && $tag[1] <= '6' && (string) $p->get_attribute( 'id' ) === $id ) {
				$p->set_attribute( 'data-jiggly-toc-anchor', self::token() );
				break;
			}
		}
		return $p->get_updated_html();
	}

	/**
	 * Insert markup after a top-level paragraph, with the first heading as the fallback.
	 *
	 * @param string $html Content HTML.
	 * @param string $nav  Table of contents markup.
	 * @param int    $count Paragraph number.
	 * @return string
	 */
	public static function insert_after_paragraphs( $html, $nav, $count = 1 ) {
		$marker = self::token();
		$p      = new WP_HTML_Tag_Processor( (string) $html );
		$found  = false;
		$seen   = 0;
		$count  = max( 1, min( 20, (int) $count ) );
		$stack  = array();
		$voids  = ' AREA BASE BR COL EMBED HR IMG INPUT LINK META SOURCE TRACK WBR ';
		while ( $p->next_token() ) {
			if ( '#tag' !== $p->get_token_type() ) {
				continue;
			}
			$tag = (string) $p->get_tag();
			if ( $p->is_tag_closer() ) {
				for ( $i = count( $stack ) - 1; $i >= 0; --$i ) {
					if ( $tag === $stack[ $i ] ) {
						$stack = array_slice( $stack, 0, $i );
						break;
					}
				}
				continue;
			}
			if ( 'P' === $tag && empty( $stack ) ) {
				++$seen;
				if ( $seen === $count ) {
					$p->set_attribute( 'data-jiggly-toc-paragraph', $marker );
					$found = true;
					break;
				}
			}
			if ( false === strpos( $voids, ' ' . $tag . ' ' ) ) {
				$stack[] = $tag;
			}
		}
		if ( ! $found ) {
			return self::insert_at_first_heading( $html, $nav );
		}

		$marked = str_replace( ' data-jiggly-toc-anchor="' . self::token() . '"', '', $p->get_updated_html() );
		$attr   = ' data-jiggly-toc-paragraph="' . $marker . '"';
		$start  = strpos( $marked, $attr );
		$close  = false === $start ? false : stripos( $marked, '</p', $start );
		$end    = false === $close ? false : strpos( $marked, '>', $close );
		$marked = str_replace( $attr, '', $marked );
		if ( false === $end ) {
			return self::insert_at_first_heading( $marked, $nav );
		}
		$end -= strlen( $attr );
		++$end;
		return substr( $marked, 0, $end ) . $nav . substr( $marked, $end );
	}

	/**
	 * Insert markup after the first image and its caption, with the first heading as the fallback.
	 *
	 * @param string $html Content HTML.
	 * @param string $nav  Table of contents markup.
	 * @return string
	 */
	public static function insert_after_first_image( $html, $nav, $count = 0 ) {
		require_once __DIR__ . '/class-jiggly-toc-image-position.php';
		$clean = str_replace( ' data-jiggly-toc-anchor="' . self::token() . '"', '', (string) $html );
		$at    = Jiggly_Toc_Image_Position::after_first_image( $clean, max( 1, (int) ( $count ? $count : jiggly_toc_get( 'insert_image_count' ) ) ) );
		if ( null === $at ) {
			return self::insert_at_first_heading( $html, $nav );
		}
		return substr( $clean, 0, $at ) . $nav . substr( $clean, $at );
	}

	/**
	 * Insert markup after the first top-level paragraph.
	 *
	 * @param string $html Content HTML.
	 * @param string $nav  Table of contents markup.
	 * @return string
	 */
	public static function insert_after_first_paragraph( $html, $nav ) {
		return self::insert_after_paragraphs( $html, $nav, 1 );
	}

	/**
	 * URL for one page of a paginated post, following the core _wp_link_page rules.
	 *
	 * @param int $post_id Post id.
	 * @param int $number  Page number.
	 * @return string
	 */
	protected static function page_url( $post_id, $number ) {
		$number    = max( 1, (int) $number );
		$permalink = get_permalink( $post_id );
		if ( 1 === $number ) {
			return $permalink;
		}

		$post = get_post( $post_id );
		if ( '' === (string) get_option( 'permalink_structure' ) || ( is_object( $post ) && in_array( $post->post_status, array( 'draft', 'pending' ), true ) ) ) {
			return add_query_arg( 'page', $number, $permalink );
		}
		if ( 'page' === get_option( 'show_on_front' ) && (int) get_option( 'page_on_front' ) === (int) $post_id ) {
			global $wp_rewrite;
			$base = is_object( $wp_rewrite ) && isset( $wp_rewrite->pagination_base ) ? $wp_rewrite->pagination_base : 'page';
			return trailingslashit( $permalink ) . user_trailingslashit( $base . '/' . $number, 'single_paged' );
		}
		return trailingslashit( $permalink ) . user_trailingslashit( (string) $number, 'single_paged' );
	}

	/**
	 * Split post content on the core nextpage marker and ignore a leading marker.
	 *
	 * @param string $content Raw post content.
	 * @return string[] Up to 20 pages.
	 */
	protected static function split_pages( $content ) {
		$content = (string) $content;
		$marker  = '<!--nextpage-->';
		$content = str_replace( array( "\n{$marker}\n", "\n{$marker}", "{$marker}\n" ), $marker, $content );
		$content = str_replace( array( '<!-- wp:nextpage -->', '<!-- /wp:nextpage -->' ), '', $content );
		if ( 0 === strpos( $content, $marker ) ) {
			$content = substr( $content, strlen( $marker ) );
		}
		return array_slice( explode( $marker, $content ), 0, 20 );
	}

	/**
	 * Parse all pages of a paginated post and keep the current page HTML.
	 *
	 * @param string $content Current page content.
	 * @param array  $opts    Parser options.
	 * @param int    $post_id Post id.
	 * @return array|null Processed result, or null when the post is not combined.
	 */
	protected static function combined_result( $content, array $opts, $post_id, array $current_overrides = array() ) {
		if ( ! jiggly_toc_get( 'combine_pages' ) ) {
			return null;
		}
		$post = get_post( $post_id );
		$raw  = is_object( $post ) && isset( $post->post_content ) ? (string) $post->post_content : '';
		if ( false === strpos( $raw, '<!--nextpage-->' ) ) {
			return null;
		}

		$pages = self::split_pages( $raw );
		if ( count( $pages ) < 2 ) {
			return null;
		}
		$current = isset( $GLOBALS['page'] ) ? max( 1, (int) $GLOBALS['page'] ) : 1;
		$current = min( $current, count( $pages ) );
		$key     = $post_id . ':' . $current . ':' . md5( $content . wp_json_encode( $opts ) . wp_json_encode( $current_overrides ) );
		if ( isset( self::$combined[ $key ] ) ) {
			return self::$combined[ $key ];
		}

		$minimum         = max( 1, (int) $opts['min'] );
		$page_opts       = $opts;
		$page_opts['min'] = 1;
		$headings        = array();
		$current_html     = $content;
		foreach ( $pages as $index => $page_content ) {
			$number = $index + 1;
			$source = $number === $current ? $content : Jiggly_Toc_Parser::saved_html( $page_content );
			$one    = Jiggly_Toc_Parser::process( $source, $page_opts );
			$page_overrides = $number === $current ? $current_overrides : self::post_anchor_overrides( $post, false, $number );
			$one           = self::apply_block_anchor_edits( $one, is_array( $page_overrides ) ? $page_overrides : array() );
			if ( $number === $current ) {
				$current_html = $one['html'];
			}
			$url = self::page_url( $post_id, $number );
			foreach ( $one['headings'] as $heading ) {
				$heading['page_url'] = $url;
				$heading['url']      = $number === $current ? '#' . $heading['id'] : $url . '#' . $heading['id'];
				$headings[]          = $heading;
			}
		}

		self::$combined[ $key ] = array(
			'html'     => $current_html,
			'headings' => $headings,
			'applied'  => count( $headings ) >= $minimum,
		);
		return self::$combined[ $key ];
	}

	/**
	 * Build and print the optional JSON-LD immediately after the table of contents.
	 *
	 * @param array $headings Visible heading list.
	 * @param array $ropts    Renderer options.
	 * @param int   $post_id  Post id.
	 * @return string Script markup, or an empty string.
	 */
	protected static function schema_markup( array $headings, array $ropts, $post_id ) {
		// The structured data describes links, so a list without links has none.
		if ( self::$schema_done || self::is_amp() || jiggly_toc_get( 'disable_links' ) || ! jiggly_toc_get( 'schema_enabled' ) || ! is_singular() ) {
			return '';
		}
		$items = array();
		foreach ( $headings as $heading ) {
			if ( ! isset( $heading['text'], $heading['id'] ) ) {
				continue;
			}
			$name = Jiggly_Toc_Parser::clean_text( (string) $heading['text'] );
			if ( '' === $name ) {
				continue;
			}
			$base    = isset( $heading['page_url'] ) ? (string) $heading['page_url'] : self::page_url( $post_id, isset( $GLOBALS['page'] ) ? $GLOBALS['page'] : 1 );
			$items[] = array(
				'@type'    => 'SiteNavigationElement',
				'position' => count( $items ) + 1,
				'name'     => $name,
				'url'      => $base . '#' . (string) $heading['id'],
			);
		}
		if ( empty( $items ) ) {
			return '';
		}

		$title  = isset( $ropts['title'] ) ? Jiggly_Toc_Parser::clean_text( wp_strip_all_tags( (string) $ropts['title'] ) ) : '';
		$title  = '' !== $title ? $title : Jiggly_Toc_Parser::clean_text( wp_strip_all_tags( (string) get_the_title( $post_id ) ) );
		$schema = array(
			'@context' => 'https://schema.org',
			'@graph'   => array(
				array(
					'@type'           => 'ItemList',
					'name'            => $title,
					'itemListElement' => $items,
				),
			),
		);

		/**
		 * Filter the table of contents structured data.
		 *
		 * @param array $schema   Schema data.
		 * @param array $headings Visible heading list.
		 * @param int   $post_id  Post id.
		 */
		$schema = apply_filters( 'jiggly_toc_schema', $schema, $headings, $post_id );
		if ( ! is_array( $schema ) || empty( $schema ) ) {
			return '';
		}
		$json = wp_json_encode( $schema, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT );
		if ( ! is_string( $json ) || '' === $json ) {
			return '';
		}
		self::$schema_done = true;
		ob_start();
		wp_print_inline_script_tag( $json, array( 'type' => 'application/ld+json' ) );
		return (string) ob_get_clean();
	}

	/**
	 * The_content filter: build the table of contents, or leave the content byte-identical.
	 *
	 * @param string $content Post content.
	 * @return string
	 */
	public static function filter_content( $content ) {
		if ( jiggly_toc_get( 'builder_headings' ) && '' !== self::builder_for_post( (int) get_the_ID(), $content ) ) {
			return $content;
		}
		return self::process_content( $content );
	}

	/**
	 * Process recognized builder output after its normal content filters finish.
	 *
	 * @param string $content Post content.
	 * @return string
	 */
	public static function filter_builder_content( $content ) {
		if ( ! jiggly_toc_get( 'builder_headings' ) || '' === self::builder_for_post( (int) get_the_ID(), $content ) ) {
			return $content;
		}
		return self::process_content( $content );
	}

	/**
	 * Process Elementor's final front end HTML when available.
	 *
	 * @param string $content Elementor HTML.
	 * @return string
	 */
	public static function filter_elementor_content( $content ) {
		if ( ! jiggly_toc_get( 'builder_headings' ) || 'elementor' !== self::builder_for_post( (int) get_the_ID(), $content ) ) {
			return $content;
		}
		return self::process_content( $content );
	}

	/**
	 * Process the documented Bricks content render area.
	 *
	 * @param string $content Bricks HTML.
	 * @param object $post    Rendered post.
	 * @param string $area    Bricks render area.
	 * @return string
	 */
	public static function filter_bricks_content( $content, $post = null, $area = 'content' ) {
		$post_id = is_object( $post ) && isset( $post->ID ) ? (int) $post->ID : (int) get_the_ID();
		if ( ! jiggly_toc_get( 'builder_headings' ) || 'content' !== (string) $area || 'bricks' !== self::builder_for_post( $post_id, $content ) ) {
			return $content;
		}
		return self::process_content( $content );
	}

	/**
	 * Build the table of contents from a complete rendered content string.
	 *
	 * @param string $content Post content.
	 * @return string
	 */
	protected static function process_content( $content ) {
		return self::finish_divider_back_links( self::anchors_without_list( self::process_list( $content ) ) );
	}

	/**
	 * Put the page address in front of the heading links of a list. A small script turns them back into plain anchors
	 * in the browser on that same page, so jumping and the current heading highlight work as before.
	 *
	 * @param string $nav Markup.
	 * @return string
	 */
	protected static function full_urls( $nav ) {
		$post_id = is_singular() ? (int) get_queried_object_id() : 0;
		if ( $post_id < 1 ) {
			return $nav;
		}
		$url     = self::page_url( $post_id, max( 1, (int) get_query_var( 'page' ) ) );
		$tags    = new WP_HTML_Tag_Processor( $nav );
		$changed = false;
		while ( $tags->next_tag( 'A' ) ) {
			$href = $tags->get_attribute( 'href' );
			// An add-on marks the heading links it prints without the list link class.
			$listed = $tags->has_class( 'jiggly-toc__link' ) || null !== $tags->get_attribute( 'data-jiggly-local' );
			if ( ! $listed || ! is_string( $href ) || 0 !== strpos( $href, '#' ) ) {
				continue;
			}
			$tags->set_attribute( 'data-jiggly-hash', $href );
			$tags->set_attribute( 'href', $url . $href );
			$changed = true;
		}
		if ( ! $changed ) {
			return $nav;
		}
		if ( ! self::is_amp() ) {
			self::register_assets();
			wp_enqueue_script( 'jiggly-toc-local-links' );
		}
		return $tags->get_updated_html();
	}

	/**
	 * The message shown where a list was placed by hand and the post has no headings. Empty shows nothing.
	 *
	 * @return string
	 */
	protected static function no_headings_html() {
		$text = trim( Jiggly_Toc_Multilingual::translate( 'no_headings_message', (string) jiggly_toc_get( 'no_headings_message' ) ) );
		if ( '' === $text ) {
			return '';
		}
		self::enqueue_css();
		return '<p class="jiggly-toc-empty">' . esc_html( $text ) . '</p>';
	}

	/**
	 * Last changes to a finished list, after every filter has worked on it: the title row choice and the noindex comments.
	 *
	 * @param string $nav  Markup.
	 * @param string $own_row Title row choice for this list only, static or hidden; empty uses the setting.
	 * @return string
	 */
	public static function finish_nav( $nav, $own_row = '' ) {
		if ( '' === $nav ) {
			return $nav;
		}
		if ( jiggly_toc_get( 'full_url_links' ) ) {
			$nav = self::full_urls( $nav );
		}
		$row = '' !== $own_row ? $own_row : (string) jiggly_toc_get( 'title_row' );
		if ( 'static' === $row || 'hidden' === $row ) {
			$nav = self::always_open( $nav, 'hidden' === $row );
		}
		return jiggly_toc_get( 'noindex_comment' ) ? '<!--noindex-->' . $nav . '<!--/noindex-->' : $nav;
	}

	/**
	 * Swap the disclosure around the list for plain boxes, so there is no button and nothing can close.
	 * The "Show more" disclosure inside a long list is left as it is.
	 *
	 * @param string $nav        Markup.
	 * @param bool   $hide_title Whether to drop the title row too.
	 * @return string
	 */
	protected static function always_open( $nav, $hide_title ) {
		$out    = '';
		$offset = 0;
		$stack  = array();
		while ( true ) {
			$open  = strpos( $nav, '<details', $offset );
			$close = strpos( $nav, '</details>', $offset );
			if ( false !== $open && ( false === $close || $open < $close ) ) {
				$end = strpos( $nav, '>', $open );
				if ( false === $end ) {
					break;
				}
				$tag  = substr( $nav, $open, $end + 1 - $open );
				$main = false !== strpos( $tag, 'jiggly-toc__details' );
				$out .= substr( $nav, $offset, $open - $offset );
				$out .= $main ? '<div' . str_replace( ' open', '', substr( $tag, 8 ) ) : $tag;
				$stack[] = $main;
				$offset  = $end + 1;
			} elseif ( false !== $close ) {
				$out   .= substr( $nav, $offset, $close - $offset ) . ( array_pop( $stack ) ? '</div>' : '</details>' );
				$offset = $close + 10;
			} else {
				break;
			}
		}
		$nav = $out . substr( $nav, $offset );

		$at = 0;
		while ( false !== ( $start = strpos( $nav, '<summary class="jiggly-toc__summary', $at ) ) ) {
			$end = strpos( $nav, '</summary>', $start );
			if ( false === $end ) {
				break;
			}
			$row = '';
			if ( ! $hide_title ) {
				$row = '<div' . substr( $nav, $start + 8, $end - $start - 8 ) . '</div>';
				// The Show and Hide words and the arrow have nothing to do without a button.
				$state = strpos( $row, '<span class="jiggly-toc__state' );
				if ( false !== $state ) {
					$row = substr( $row, 0, $state ) . '</div>';
				}
			}
			$nav = substr( $nav, 0, $start ) . $row . substr( $nav, $end + 10 );
			$at  = $start + strlen( $row );
		}
		return $nav;
	}

	/** Whether automatic placement leaves this page alone because it is the static front page. */
	protected static function skips_front_page() {
		return is_front_page() && ! jiggly_toc_get( 'front_page' );
	}

	/**
	 * Give headings their ids on posts that show no list, for the post types chosen for that.
	 *
	 * @param mixed $content Content after the list was handled.
	 * @return mixed
	 */
	protected static function anchors_without_list( $content ) {
		$types   = (array) jiggly_toc_get( 'anchor_post_types' );
		$post_id = (int) get_the_ID();
		// Marked because another page links here, or chosen on the post itself.
		$linked  = '1' === (string) get_post_meta( $post_id, '_jiggly_toc_linked', true ) || '1' === (string) get_post_meta( $post_id, '_jiggly_toc_ids', true );
		if ( ( empty( $types ) && ! $linked )|| ! is_string( $content ) || '' === $content || self::content_depth() > 1 ) {
			return $content;
		}
		if ( ! jiggly_toc_get( 'enabled' ) || is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || is_feed() || is_embed() || ! is_singular() ) {
			return $content;
		}
		// Only the post this page is about: not an excerpt, a related post or a loop in a sidebar.
		if ( ! in_the_loop() || ! is_main_query() || $post_id !== (int) get_queried_object_id() || doing_filter( 'get_the_excerpt' ) || doing_filter( 'wp_trim_excerpt' ) ) {
			return $content;
		}
		$post = get_post( $post_id );
		if ( ! is_object( $post ) || ! isset( $post->post_type ) || post_password_required( $post_id ) ) {
			return $content;
		}
		// A page with a list already has its ids, except that a linked post may need ids for more levels.
		if ( ! $linked && ( isset( self::$rendered[ $post_id ] ) || ! in_array( $post->post_type, $types, true ) ) ) {
			return $content;
		}
		$opts = self::parser_opts( self::post_overrides( $post_id ) );
		// The list in this very content already gave every wanted level its ids, so there is nothing to add.
		$hash = md5( $content );
		if ( isset( self::$id_levels[ $post_id ][ $hash ] ) && ! array_diff( $opts['levels'], self::$id_levels[ $post_id ][ $hash ] ) ) {
			return $content;
		}
		$result = Jiggly_Toc_Parser::process( $content, $opts );
		return ! empty( $result['applied'] ) ? $result['html'] : $content;
	}

	/**
	 * Add the table of contents to the content.
	 *
	 * @param mixed $content Content.
	 * @return mixed
	 */
	protected static function process_list( $content ) {
		if ( ! is_string( $content ) || '' === $content ) {
			return $content;
		}
		// A nested the_content call (a shortcode or appender filtering another string) is left alone: placeholders
		// survive and the outer pass, which sees the composed HTML, handles them.
		if ( self::content_depth() > 1 ) {
			return $content;
		}
		$list = false !== strpos( $content, self::marker() ) ? self::find_placeholders( $content ) : array();
		$has  = ! empty( $list );

		if ( ! self::should_process( $content ) ) {
			return $has ? self::replace_placeholders( $content, '' ) : $content;
		}

		$post_id = (int) get_the_ID();
		// Once per post per request: a second top-level call (a theme or builder filtering the content twice) adds nothing.
		if ( isset( self::$rendered[ $post_id ] ) ) {
			return $has ? self::replace_placeholders( $content, '' ) : $content;
		}
		$post_overrides = self::post_overrides( $post_id );
		$explicit       = $has && isset( self::$instances[ $list[0]['n'] ] ) ? self::$instances[ $list[0]['n'] ] : array();
		$overrides      = array_merge( $post_overrides, $explicit );
		$position       = isset( $post_overrides['position'] ) ? $post_overrides['position'] : self::position_for( $post_id );
		// By default the in-content list and an active sidebar widget both show, because a sidebar can sit below the content or be hidden.
		// The Advanced setting hides the in-content list while a widget is active.
		$auto      = ! $has && 'manual' !== $position && empty( self::$no_auto[ $post_id ] ) &&! self::skips_front_page() &&! ( jiggly_toc_get( 'hide_content_with_widget' ) && self::widget_is_candidate() );
		$widget    = ! $has && ! $auto && self::widget_is_candidate();
		if ( ! $has && ! $auto && ! $widget ) {
			return $content;
		}
		$minimum_words = jiggly_toc_sanitize_min_words( jiggly_toc_get( 'min_words' ) );
		if ( $minimum_words > 0 && self::word_count( $content ) < $minimum_words ) {
			return $has ? self::replace_placeholders( $content, '' ) : $content;
		}

		// With the in-content list and a widget both showing, one all-level parse assigns every id once, so a heading
		// has the same id in both lists even when heading text repeats across levels. Each list then filters by its levels.
		$both        = $auto && self::widget_is_candidate();
		$all_levels  = array( 'h1', 'h2', 'h3', 'h4', 'h5', 'h6' );
		// Text skipped on the block or shortcode adds to the text skipped on the post.
		if ( isset( $post_overrides['rules'], $explicit['rules'] ) ) {
			$overrides['rules'] = array_merge( $post_overrides['rules'], $explicit['rules'] );
		}
		$opts        = self::parser_opts( ( $widget || $both ) ? array_merge( $overrides, array( 'levels' => $all_levels ) ) : $overrides );
		$opts['min'] = isset( $overrides['min'] ) ? $overrides['min'] : max( 1, (int) jiggly_toc_get( 'min_headings' ) ); // Also for a placed block or shortcode.
		$min_wanted  = $opts['min'];
		if ( $both ) {
			$opts['min'] = 1;
		}
		$second = self::is_second_heading_position( $position );
		if ( $auto && ! $both && ! $second && ! in_array( $position, array( 'top', 'bottom' ), true ) ) {
			$opts['anchor'] = self::token();
		}
		$res = self::combined_result( $content, $opts, $post_id, $overrides );
		if ( null === $res ) {
			$res = Jiggly_Toc_Parser::process( $content, $opts );
			$res = self::apply_block_anchor_edits( $res, $overrides );
		}

		/**
		 * Filter the complete parser result before the heading list is filtered.
		 *
		 * @param array  $res     Parser result with html, headings and applied keys.
		 * @param string $content Original content passed to the content filter.
		 * @param int    $post_id Post id.
		 */
		$res = apply_filters( 'jiggly_toc_processed', $res, $content, $post_id );
		if ( ! is_array( $res ) || empty( $res['applied'] ) || ! isset( $res['html'], $res['headings'] ) || ! is_array( $res['headings'] ) ) {
			// Only a list placed by hand says that the post has no headings at all.
			return $has ? self::replace_placeholders( $content, is_array( $res ) && array() === ( isset( $res['headings'] ) ? $res['headings'] : null ) ? self::no_headings_html() : '' ) : $content;
		}

		/**
		 * Filter the headings listed in the table of contents.
		 *
		 * @param array $headings Items with level, text, id.
		 * @param int   $post_id  Post id.
		 */
		$headings = apply_filters( 'jiggly_toc_headings', $res['headings'], $post_id );
		$pro_edits = class_exists( 'Jiggly_Toc_Pro_Content', false ) ? get_post_meta( $post_id, '_jiggly_toc_pro_headings', true ) : array();
		$pro_edits = is_array( $pro_edits ) ? $pro_edits : array();
		$headings = is_array( $headings ) ? self::apply_block_heading_edits( $headings, $overrides, $pro_edits ) : $headings;
		if ( ! is_array( $headings ) || empty( $headings ) ) {
			return $has ? self::replace_placeholders( $content, '' ) : $content;
		}

		if ( $widget ) {
			self::$widget_headings[ $post_id ] = $headings;
			self::$rendered[ $post_id ]        = true;
			return self::with_ids( $post_id, $res['html'], $opts, $explicit );
		}

		if ( $both ) {
			$list_levels = self::level_ints( isset( $overrides['levels'] ) ? $overrides['levels'] : jiggly_toc_get( 'heading_levels' ) );
			self::$widget_headings[ $post_id ] = $headings;
			$headings = array_values(
				array_filter(
					$headings,
					function ( $heading ) use ( $list_levels ) {
						return isset( $heading['level'] ) && in_array( (int) $heading['level'], $list_levels, true );
					}
				)
			);
			if ( count( $headings ) < $min_wanted ) {
				self::$rendered[ $post_id ] = true;
				return self::with_ids( $post_id, $res['html'], $opts, $explicit );
			}
			if ( ! $second && ! in_array( $position, array( 'top', 'bottom' ), true ) ) {
				$res['html'] = self::mark_heading_anchor( $res['html'], (string) $headings[0]['id'] );
			}
		}

		if ( $auto && $second ) {
			$res['html'] = self::mark_second_heading( $res['html'], $headings );
		}

		if ( isset( $overrides['depth'] ) ) {
			$headings = self::limit_depth( $headings, $overrides['depth'] );
		}

		$ropts = self::render_opts( $overrides );
		if ( jiggly_toc_get( 'reading_time' ) && ! self::pro_reading_time_active() ) {
			$wpm = jiggly_toc_sanitize_reading_time_wpm( jiggly_toc_get( 'reading_time_wpm' ) );
			$ropts['reading_minutes'] = max( 1, (int) ceil( self::word_count( $content ) / $wpm ) );
		}
		if ( $auto && in_array( $position, array( 'float_left', 'float_right' ), true ) ) {
			$ropts['layout'] = str_replace( '_', '-', $position );
		}
		if ( isset( $overrides['layout'] ) ) {
			$ropts['layout'] = $overrides['layout'];
		}
		$nav   =Jiggly_Toc_Renderer::render( $headings, $ropts );

		/**
		 * Filter the table of contents HTML.
		 *
		 * @param string $nav      Markup.
		 * @param array  $headings Items.
		 * @param int    $post_id  Post id.
		 */
		$nav  = (string) apply_filters( 'jiggly_toc_html', $nav, $headings, $post_id );
		if ( '' !== $nav && ! Jiggly_Toc_Parser::has_seo_toc( $content ) ) {
			$nav = self::finish_nav( $nav, isset( $overrides['title_row'] ) ? $overrides['title_row'] : '' ) . self::schema_markup( $headings, $ropts, $post_id );
		} else {
			$nav = self::finish_nav( $nav, isset( $overrides['title_row'] ) ? $overrides['title_row'] : '' );
		}
		$html = $res['html'];

		if ( $has ) {
			$html = self::replace_placeholders( $html, $nav );
		} elseif ( 'top' === $position ) {
			$html = $nav . $html;
		} elseif ( 'bottom' === $position ) {
			$html = $html . $nav;
		} elseif ( 'after_first_paragraph' === $position ) {
			$html = self::insert_after_first_paragraph( $html, $nav );
		} elseif ( 'after_n_paragraphs' === $position ) {
			$html = self::insert_after_paragraphs( $html, $nav, jiggly_toc_sanitize_paragraph_count( self::post_number( $post_id, '_jiggly_toc_paragraph', 'insert_paragraph_count' ) ) );
		} elseif ( 'after_first_image' === $position ) {
			$html = self::insert_after_first_image( $html, $nav, (int) self::post_number( $post_id, '_jiggly_toc_image', 'insert_image_count' ) );
		} elseif ( 'after_first_heading' === $position || 'after_second_heading' === $position ) {
			$html = self::insert_at_first_heading( $html, $nav, true );
		} else {
			$html = self::insert_at_first_heading( $html, $nav );
		}

		self::$rendered[ $post_id ] = true;
		self::enqueue_css();
		if ( ! self::is_amp() && ( ( $ropts['mobile'] && $ropts['open'] ) || $ropts['back'] || $ropts['scroll_spy'] || $ropts['sticky'] || self::measures_header() || '' !== jiggly_toc_sanitize_offset_selector( jiggly_toc_get( 'scroll_offset_selector' ) ) ) ) {
			self::enqueue_js();
		}
		if ( ! self::is_amp() && jiggly_toc_get( 'count_link_clicks' ) ) {
			Jiggly_Toc_Click_Tracking::enqueue( $post_id );
		}
		return self::with_ids( $post_id, $html, $opts, $explicit );
	}

	/**
	 * The headings no deeper than a number of nesting levels. A heading sits one level below the nearest earlier
	 * heading of a higher rank, so a skipped rank does not count as a level.
	 *
	 * @param array $headings Heading records in page order.
	 * @param int   $depth    Levels to keep.
	 * @return array
	 */
	protected static function limit_depth( array $headings, $depth ) {
		$open = array();
		$out  = array();
		foreach ( $headings as $heading ) {
			$level = isset( $heading['level'] ) ? (int) $heading['level'] : 0;
			while ( ! empty( $open ) && $open[ count( $open ) - 1 ] >= $level ) {
				array_pop( $open );
			}
			$open[] = $level;
			if ( count( $open ) <= $depth ) {
				$out[] = $heading;
			}
		}
		return $out;
	}

	/**
	 * Whether the headings of a post may be listed on another page. Only what every visitor can read qualifies:
	 * the other page may be cached and shown to anyone, so no reader's login or post password counts.
	 *
	 * @param object|null $post Post.
	 * @return bool
	 */
	public static function can_list_post( $post ) {
		if ( ! is_object( $post ) || ! isset( $post->ID, $post->post_status, $post->post_content ) ) {
			return false;
		}
		if ( 'publish' !== $post->post_status || ! empty( $post->post_password ) ) {
			return false;
		}
		if ( ! function_exists( 'is_post_publicly_viewable' ) || ! is_post_publicly_viewable( $post ) || post_password_required( $post ) ) {
			return false;
		}
		if ( '1' === (string) get_post_meta( $post->ID, '_jiggly_toc_disable', true ) ) {
			return false;
		}
		// A page builder keeps its content and its display conditions outside what can be checked here.
		if ( '' !== self::builder_for_post( (int) $post->ID ) ) {
			return false;
		}
		if ( self::restricted_by_other_plugin( (int) $post->ID ) ) {
			return false;
		}

		/**
		 * Filter whether [jiggly_toc_post] may list this post. Return false for posts a membership plugin restricts.
		 *
		 * @param bool   $ok   Always true here: the built-in checks already passed.
		 * @param object $post Post.
		 */
		return (bool) apply_filters( 'jiggly_toc_can_list_post', true, $post );
	}

	/**
	 * Whether a membership or subscription plugin limits who reads a post. The question is whether anyone at all is
	 * kept out, not the current reader, because the page holding the list may be cached. When an active plugin cannot
	 * answer that, the post counts as restricted.
	 *
	 * @param int $post_id Post id.
	 * @return bool
	 */
	protected static function restricted_by_other_plugin( $post_id ) {
		// Jetpack newsletter access.
		$access = get_post_meta( $post_id, '_jetpack_newsletter_access', true );
		if ( ! empty( $access ) && 'everybody' !== $access ) {
			return true;
		}
		try {
			// Paid Memberships Pro: the second item lists the levels the post asks for.
			if ( function_exists( 'pmpro_has_membership_access' ) ) {
				$result = pmpro_has_membership_access( $post_id, null, true );
				if ( ! is_array( $result ) || empty( $result[0] ) || ! empty( $result[1] ) ) {
					return true;
				}
			}
			// Members. A parent page's roles count too.
			if ( function_exists( 'members_post_or_ancestor_has_role_meta' ) ) {
				if ( members_post_or_ancestor_has_role_meta( $post_id ) ) {
					return true;
				}
			} elseif ( function_exists( 'members_has_post_roles' ) && self::members_roles_up_the_tree( $post_id ) ) {
				return true;
			}
			// Restrict Content and Restrict Content Pro: rules on the post, its type or its terms.
			if ( function_exists( 'rcp_is_restricted_content' ) ) {
				if ( rcp_is_restricted_content( $post_id ) || ( function_exists( 'rcp_has_term_restrictions' ) && rcp_has_term_restrictions( $post_id ) ) ) {
					return true;
				}
			} elseif ( function_exists( 'rcp_user_can_access' ) || function_exists( 'rcp_has_term_restrictions' ) ) {
				// An older version that cannot say whether a post is restricted at all.
				return true;
			}
			// WooCommerce Memberships.
			if ( function_exists( 'wc_memberships_is_post_content_restricted' ) && wc_memberships_is_post_content_restricted( $post_id ) ) {
				return true;
			}
			// MemberPress can protect a post by its address, which cannot be checked from another page, so no post is
			// listed unless the site owner says the rules protect posts only. Even then it answers for the current
			// reader, so a logged in reader gets no list.
			if ( class_exists( 'MeprRule' ) ) {
				/**
				 * Filter whether MemberPress rules on this site protect posts directly, never by address alone.
				 *
				 * @param bool $trust   Default false.
				 * @param int  $post_id Post to be listed.
				 */
				if ( ! apply_filters( 'jiggly_toc_trust_memberpress_post_rules', false, $post_id ) || is_user_logged_in() || ! method_exists( 'MeprRule', 'is_locked' ) || MeprRule::is_locked( get_post( $post_id ) ) ) {
					return true;
				}
			}
			// Ultimate Member hides its settings from administrators, so an administrator gets no list either.
			if ( function_exists( 'UM' ) ) {
				if ( current_user_can( 'administrator' ) ) {
					return true;
				}
				$object = get_post( $post_id );
				if ( ! is_object( $object ) || ! method_exists( UM()->access(), 'get_post_privacy_settings' ) ) {
					return true;
				}
				// The post object, which older versions require.
				$privacy = UM()->access()->get_post_privacy_settings( $object );
				if ( ! empty( $privacy ) && ( ! isset( $privacy['_um_accessible'] ) || '0' !== (string) $privacy['_um_accessible'] ) ) {
					return true;
				}
			}
		} catch ( \Throwable $e ) {
			return true;
		}
		return false;
	}

	/**
	 * Members roles on the post or any page above it, for versions without its own helper for that.
	 *
	 * @param int $post_id Post id.
	 * @return bool True too when the pages above cannot be read.
	 */
	protected static function members_roles_up_the_tree( $post_id ) {
		$seen = array();
		while ( $post_id > 0 && ! isset( $seen[ $post_id ] ) ) {
			$seen[ $post_id ] = true;
			$post             = get_post( $post_id );
			if ( ! is_object( $post ) || count( $seen ) > 100 || members_has_post_roles( $post_id ) ) {
				return true;
			}
			$post_id = isset( $post->post_parent ) ? (int) $post->post_parent : 0;
		}
		return false;
	}

	/**
	 * Mark a post that another page links into, so its headings get ids even when it shows no list of its own. The
	 * mark is one meta row on that post: there is no shared list to fill up, and nothing is ever pushed out.
	 *
	 * @param int $post_id Post id.
	 */
	protected static function remember_linked_post( $post_id ) {
		if ( ( function_exists( 'is_preview' ) && is_preview() ) || '1' === (string) get_post_meta( $post_id, '_jiggly_toc_linked', true ) ) {
			return;
		}
		add_post_meta( $post_id, '_jiggly_toc_linked', '1', true );
		// A cached copy of the post has no ids yet. Page cache plugins that follow this clear it.
		clean_post_cache( $post_id );
		do_action( 'jiggly_toc_post_linked', $post_id );
	}

	/** Stands where a part of another post was left out, which may have held headings. */
	const GAP = '<!--jiggly-toc-gap-->';

	/** Core blocks that are built when the page is shown and can print headings. */
	const UNREAD_BLOCKS = array( 'core/pattern', 'core/post-title', 'core/query-title', 'core/comments', 'core/comments-title', 'core/query', 'core/template-part', 'core/post-content', 'core/widget-group', 'core/legacy-widget' );

	/**
	 * Parsed blocks as markup, keeping only core blocks that carry no visibility setting. A block from another plugin
	 * can hide what it wraps from some readers, so it is left out with everything inside it. Synced patterns that are
	 * published without a password are read.
	 *
	 * @param array $block Parsed block.
	 * @param int   $depth How many synced patterns deep.
	 * @return string
	 */
	protected static function public_block_html( array $block, $depth = 0 ) {
		$name  = isset( $block['blockName'] ) ? (string) $block['blockName'] : '';
		$attrs = isset( $block['attrs'] ) && is_array( $block['attrs'] ) ? $block['attrs'] : array();
		if ( 'jiggly-toc/table-of-contents' === $name ) {
			return '';
		}
		if ( ( '' !== $name && 0 !== strpos( $name, 'core/' ) ) ||isset( $attrs['blockVisibility'] ) || isset( $attrs['metadata']['blockVisibility'] ) || in_array( $name, self::UNREAD_BLOCKS, true ) ) {
			return self::GAP;
		}
		if ( 'core/block' === $name ) {
			return self::synced_html( $attrs, $depth );
		}
		$out   = '';
		$inner = 0;
		foreach ( isset( $block['innerContent'] ) && is_array( $block['innerContent'] ) ? $block['innerContent'] : array() as $chunk ) {
			if ( is_string( $chunk ) ) {
				$out .= $chunk;
			} elseif ( isset( $block['innerBlocks'][ $inner ] ) ) {
				$out .= self::public_block_html( $block['innerBlocks'][ $inner ], $depth );
				++$inner;
			}
		}
		return $out;
	}

	/**
	 * The readable markup of a synced pattern. The depth limit also ends a pattern that holds itself.
	 *
	 * @param array $attrs Block attributes.
	 * @param int   $depth How many synced patterns deep.
	 * @return string
	 */
	protected static function synced_html( array $attrs, $depth ) {
		$ref     = isset( $attrs['ref'] ) ? (int) $attrs['ref'] : 0;
		$pattern = $ref > 0 ? get_post( $ref ) : null;
		// Overrides change the text where the pattern is used, so the saved heading text would not match.
		if ( $depth >= 3 || ! empty( $attrs['content'] ) || ! is_object( $pattern ) || ! isset( $pattern->post_type, $pattern->post_status, $pattern->post_content )
			|| 'wp_block' !== $pattern->post_type || 'publish' !== $pattern->post_status || ! empty( $pattern->post_password ) ) {
			return self::GAP;
		}
		// A page break inside a pattern does not split the post that uses it.
		$content = str_replace( '<!--nextpage-->', '', (string) $pattern->post_content );
		$paywall = strpos( $content, '<!-- wp:jetpack/paywall' );
		$out     = '';
		foreach ( parse_blocks( false === $paywall ? $content : substr( $content, 0, $paywall ) ) as $block ) {
			$out .= self::public_block_html( $block, $depth + 1 );
		}
		return false === $paywall ? $out : $out . self::GAP;
	}

	/**
	 * The part of a saved post that is safe to read headings from. Text inside a shortcode is dropped, because a
	 * shortcode can show it to some readers only. Custom fields are never read.
	 *
	 * @param string $content Raw post content.
	 * @return string
	 */
	protected static function public_source( $content ) {
		$content = (string) $content;
		$raw     = $content;
		// Everything after a Jetpack paywall block is for subscribers.
		$paywall = strpos( $content, '<!-- wp:jetpack/paywall' );
		if ( false !== $paywall ) {
			$content = substr( $content, 0, $paywall );
		}
		if ( false !== strpos( $content, '<!-- wp:' ) ) {
			$out = '';
			foreach ( parse_blocks( $content ) as $block ) {
				$out .= self::public_block_html( $block );
			}
			$content = $out;
		}
		if ( false !== $paywall ) {
			$content .= self::GAP;
		}
		$content = self::without_broken_pairs( $content, $raw );
		// This plugin's own lists print no heading, so they leave nothing out.
		// The old [no-toc] tags print nothing either.
		foreach ( array( '[jiggly_toc_post', '[jiggly_toc', '[no-toc', '[no-ez-toc' ) as $tag ) {
			$from = 0;
			while ( false !== ( $start = strpos( $content, $tag, $from ) ) ) {
				$end  = strpos( $content, ']', $start );
				$next = substr( $content, $start + strlen( $tag ), 1 );
				if ( false === $end || ( ']' !== $next && ' ' !== $next ) ) {
					$from = $start + strlen( $tag );
					continue;
				}
				$content = substr( $content, 0, $start ) . substr( $content, $end + 1 );
				$from    = $start;
			}
		}
		$stripped = strip_shortcodes( $content );
		if ( $stripped === $content ) {
			return $content;
		}
		// Mark where the first shortcode was, outside any tag.
		$at     = strspn( $stripped ^ $content, "\0" );
		$before = substr( $stripped, 0, $at );
		$open   = strrpos( $before, '<' );
		if ( false !== $open && false === strpos( $before, '>', $open ) ) {
			$at = $open;
		}
		return substr( $stripped, 0, $at ) . self::GAP . substr( $stripped, $at );
	}

	/**
	 * A pair of shortcode tags may wrap text that only some readers get. When leaving parts out took one tag of a
	 * pair and not the other, nothing from there on is listed.
	 *
	 * @param string $content Readable markup.
	 * @param string $raw     Saved content.
	 * @return string
	 */
	protected static function without_broken_pairs( $content, $raw ) {
		$from = 0;
		$cut  = strlen( $content );
		while ( false !== ( $start = strpos( $raw, '[/', $from ) ) ) {
			$from = $start + 2;
			$end  = strpos( $raw, ']', $from );
			$name = false === $end ? '' : substr( $raw, $from, $end - $from );
			if ( '' === $name || strlen( $name ) !== strcspn( $name, " <>[\r\n\t" ) ) {
				continue;
			}
			$lost = array();
			foreach ( array( $raw, $content ) as $text ) {
				$lost[] = array(
					substr_count( $text, '[' . $name . ']' ) + substr_count( $text, '[' . $name . ' ' ),
					substr_count( $text, '[/' . $name . ']' ),
				);
			}
			if ( $lost[0][0] - $lost[1][0] === $lost[0][1] - $lost[1][1] ) {
				continue;
			}
			foreach ( array( self::GAP, '[' . $name . ']', '[' . $name . ' ', '[/' . $name . ']' ) as $mark ) {
				$at  = strpos( $content, $mark );
				$cut = false === $at ? $cut : min( $cut, $at );
			}
		}
		return strlen( $content ) === $cut ? $content : substr( $content, 0, $cut ) . self::GAP;
	}

	/**
	 * The ids a link may point to. A heading's own anchor is certain. A made-up id is certain only when nothing
	 * unread can have changed its number: the post is read in full and places no list of its own, or the heading
	 * text occurs once, got no number and stands before anything left out.
	 *
	 * @param string $page    Readable markup of one page of the post.
	 * @param array  $opts    Parser options used for it.
	 * @param array  $heads   Headings the parser found.
	 * @param string $raw     Saved post content.
	 * @return array Set of ids.
	 */
	protected static function sure_ids( $page, array $opts, array $heads, $raw ) {
		$scan   = Jiggly_Toc_Parser::scan( $page, $opts['classes'] );
		$gap    = strpos( $page, self::GAP );
		$unsure = false !== $gap || has_shortcode( $raw, 'jiggly_toc' ) || false !== strpos( $raw, '<!-- wp:jiggly-toc/' );
		$format = isset( $opts['anchor_format'] ) ? $opts['anchor_format'] : 'readable';
		$lower  = ! empty( $opts['lowercase'] );
		$counts = array();
		$early  = array();
		if ( $unsure ) {
			foreach ( $scan['headings'] as $h ) {
				$slug            = Jiggly_Toc_Parser::anchor_slug( $h['text'], $format, $lower );
				$counts[ $slug ] = isset( $counts[ $slug ] ) ? $counts[ $slug ] + 1 : 1;
			}
			if ( false !== $gap ) {
				$before = substr( $page, 0, $gap );
				// A heading that is still open at the gap is not complete.
				$open = strripos( $before, '<h' );
				if ( false !== $open && ( false === strripos( $before, '</h' ) || strripos( $before, '</h' ) < $open ) ) {
					$before = substr( $before, 0, $open );
				}
				foreach ( Jiggly_Toc_Parser::scan( $before, $opts['classes'] )['headings'] as $h ) {
					$early[ Jiggly_Toc_Parser::anchor_slug( $h['text'], $format, $lower ) ] = true;
				}
			}
		}
		$prefix = (string) jiggly_toc_get( 'anchor_prefix' );
		$legacy = Jiggly_Toc_Legacy_Anchors::is_format( $format );
		$sure   = array();
		foreach ( $heads as $h ) {
			$id = (string) $h['id'];
			// A custom anchor is only as certain as the id it was saved for.
			$made = isset( $h['_jiggly_toc_original_id'] ) ? (string) $h['_jiggly_toc_original_id'] : $id;
			if ( isset( $scan['ids'][ $made ] ) || ! $unsure ) {
				$sure[ $id ] = true;
				continue;
			}
			// The link formats of other plugins number headings their own way, so a made-up id is never certain here.
			if ( $legacy ) {
				continue;
			}
			$slug = Jiggly_Toc_Parser::anchor_slug( $h['text'], $format, $lower );
			if ( '' === $slug || $prefix . $slug !== $made || 1 !== ( isset( $counts[ $slug ] ) ? $counts[ $slug ] : 0 ) ) {
				continue;
			}
			// The left out part may also give its own element this id.
			if ( false !== $gap && ( ! isset( $early[ $slug ] ) || false !== strpos( $raw, 'id="' . $made . '"' ) || false !== strpos( $raw, 'id="' . $id . '"' ) ) ) {
				continue;
			}
			$sure[ $id ] = true;
		}
		return $sure;
	}

	/**
	 * The list of another post's headings, linked to that post. Nothing is stored or cached.
	 *
	 * @param int   $post_id   Post id.
	 * @param array $overrides Sanitized shortcode overrides.
	 * @return string Markup, or empty when the post may not be listed or has too few headings.
	 */
	public static function other_post_html( $post_id, array $overrides ) {
		static $printed = array();
		if ( ! jiggly_toc_get( 'enabled' ) || is_feed() || doing_filter( 'get_the_excerpt' ) || doing_filter( 'wp_trim_excerpt' ) ) {
			return '';
		}
		// get_post( 0 ) would be the current post, never what a mistyped post_id asked for.
		$post = (int) $post_id > 0 ? get_post( (int) $post_id ) : null;
		if ( ! self::can_list_post( $post ) ) {
			return '';
		}
		$post_id = (int) $post->ID;

		// Pro can change the free settings by post type, and the ids follow the listed post's type.
		$use_type = is_callable( array( 'Jiggly_Toc_Pro_Settings', 'use_post_type' ) );
		$previous = $use_type ? Jiggly_Toc_Pro_Settings::use_post_type( isset( $post->post_type ) ? $post->post_type : '' ) : null;
		try {
			$html = self::other_post_list( $post, $post_id, $overrides, $printed );
		} finally {
			if ( $use_type ) {
				Jiggly_Toc_Pro_Settings::use_post_type( $previous );
			}
		}
		return $html;
	}

	/**
	 * The body of other_post_html(), after its gates.
	 *
	 * @param object $post      Listed post.
	 * @param int    $post_id   Its id.
	 * @param array  $overrides Sanitized shortcode overrides.
	 * @param array  $printed   How often each post was listed on this page.
	 * @return string
	 */
	protected static function other_post_list( $post, $post_id, array $overrides, array &$printed ) {
		// The same levels and site rules as the post's own page, so both assign the same ids.
		$own            = self::post_overrides( $post_id );
		$site_levels    = isset( $own['levels'] ) ? $own['levels'] : jiggly_toc_get( 'heading_levels' );
		if ( self::widget_is_candidate() ) {
			$own['levels'] = array( 'h1', 'h2', 'h3', 'h4', 'h5', 'h6' );
		}
		$opts           = self::parser_opts( $own );
		$wanted         = self::level_ints( isset( $overrides['levels'] ) ? $overrides['levels'] : $site_levels );
		$rules          = isset( $overrides['rules'] ) && is_array( $overrides['rules'] ) ? $overrides['rules'] : array();
		$pages          = self::split_pages( self::public_source( $post->post_content ) );
		$headings       = array();
		foreach ( $pages as $index => $page_content ) {
			$page_number     = $index + 1;
			$anchor_overrides = self::post_anchor_overrides( $post, true, $page_number );
			// Custom anchors that only some visitors get leave no id to link to for certain.
			$varies = null === $anchor_overrides ? self::post_anchor_overrides( $post, false, $page_number ) : null;
			$varies = ! empty( $varies['custom_anchors'] );
			$page_content = Jiggly_Toc_Parser::saved_html( $page_content );
			$result       = Jiggly_Toc_Parser::process( $page_content, $opts );
			$result       = self::apply_block_anchor_edits( $result, is_array( $anchor_overrides ) ? $anchor_overrides : array() );
			$url    = self::page_url( $post_id, $page_number );
			$sure   = self::sure_ids( $page_content, $opts, $result['headings'], (string) $post->post_content );
			foreach ( $result['headings'] as $heading ) {
				// Without a certain id the link opens the post, never the wrong heading.
				$heading['url'] = ! $varies && isset( $sure[ (string) $heading['id'] ] ) ? $url . '#' . $heading['id'] : $url;
				$headings[]     = $heading;
			}
		}

		/** This filter is documented in process_content(). Per post hidden and renamed headings apply through it. */
		self::$listing_other = true;
		$headings            = apply_filters( 'jiggly_toc_headings', $headings, $post_id );
		self::$listing_other = false;
		$listed              = array();
		foreach ( is_array( $headings ) ? $headings : array() as $heading ) {
			if ( ! isset( $heading['id'], $heading['level'], $heading['text'], $heading['url'] ) || ! in_array( (int) $heading['level'], $wanted, true ) ) {
				continue;
			}
			foreach ( $rules as $rule ) {
				if ( Jiggly_Toc_Parser::text_matches_rule( $heading['text'], $rule ) ) {
					continue 2;
				}
			}
			// Reading times would count parts that are not listed.
			unset( $heading['minutes'], $heading['chapter_minutes'] );
			$listed[] = $heading;
		}
		$minimum =isset( $overrides['min'] ) ? $overrides['min'] : max( 1, (int) jiggly_toc_get( 'min_headings' ) );
		if ( count( $listed ) < $minimum ) {
			return '';
		}

		$ropts  = self::render_opts( $overrides );
		$number = isset( $printed[ $post_id ] ) ? $printed[ $post_id ] + 1 : 1;
		$printed[ $post_id ] = $number;
		$ropts['nav_id']     = 'jiggly-toc-post-' . $post_id . ( $number > 1 ? '-' . $number : '' );
		$ropts['box_class']  = array_merge( array( 'jiggly-toc--other-post' ), (array) $ropts['box_class'] );
		// These follow the reader through the page that holds the headings.
		$ropts['sticky']     = false;
		$ropts['scroll_spy'] = false;
		$ropts['back']       = false;
		$html                = Jiggly_Toc_Renderer::render( $listed, $ropts );
		self::remember_linked_post( $post_id );

		self::enqueue_css();
		if ( ( $ropts['mobile'] && $ropts['open'] ) || '' !== jiggly_toc_sanitize_offset_selector( jiggly_toc_get( 'scroll_offset_selector' ) ) ) {
			self::enqueue_js();
		}
		return self::finish_nav( $html, isset( $overrides['title_row'] ) ? $overrides['title_row'] : '' );
	}

	/**
	 * Whether an active sidebar widget may become the only placement.
	 *
	 * @return bool
	 */
	public static function widget_is_candidate() {
		return ( function_exists( 'is_active_widget' )
			&& ( is_active_widget( false, false, 'jiggly_toc_widget', true ) || is_active_widget( false, false, 'jiggly_toc_compact_widget', true ) ) )
			|| self::sticky_tag_in_sidebar();
	}

	/**
	 * Prepare the shared widget context and all parsed headings.
	 *
	 * @param array $overrides Sanitized widget overrides.
	 * @return array|null Post id, headings and merged overrides, or null when no widget may render.
	 */
	protected static function widget_data( array $overrides ) {
		if ( ! jiggly_toc_get( 'enabled' ) || ! is_singular() ) {
			return null;
		}
		$post = get_queried_object();
		if ( ! is_object( $post ) || ! isset( $post->ID, $post->post_type ) || ! self::base_gate( (int) $post->ID, (string) $post->post_type ) ) {
			return null;
		}
		$post_id   = (int) $post->ID;
		$overrides = array_merge( self::post_overrides( $post_id ), $overrides );
		if ( isset( self::$widget_output[ $post_id ] ) ) {
			return null;
		}
		$raw = isset( $post->post_content ) ? (string) $post->post_content : '';
		if ( self::has_content_placement( $raw, $post ) ) {
			return null;
		}

		if ( isset( self::$widget_headings[ $post_id ] ) ) {
			$headings = self::$widget_headings[ $post_id ];
		} else {
			$opts        = self::parser_opts( array_merge( $overrides, array( 'levels' => array( 'h1', 'h2', 'h3', 'h4', 'h5', 'h6' ) ) ) );
			$opts['min'] = 1;
			$source      = $raw;
			// Read the current page only; combined_result() adds the other pages, with their URLs, when that option is on.
			if ( false !== strpos( $raw, '<!--nextpage-->' ) ) {
				$parts   = self::split_pages( $raw );
				$current = isset( $GLOBALS['page'] ) ? max( 1, (int) $GLOBALS['page'] ) : 1;
				if ( isset( $parts[ $current - 1 ] ) ) {
					$source = $parts[ $current - 1 ];
				}
			}
			$source = Jiggly_Toc_Parser::saved_html( $source );
			$res    = self::combined_result( $source, $opts, $post_id, $overrides );
			if ( null === $res ) {
				$res = Jiggly_Toc_Parser::process( $source, $opts );
			}
			if ( ! $res['applied'] ) {
				return null;
			}
			$headings = apply_filters( 'jiggly_toc_headings', $res['headings'], $post_id );
			if ( ! is_array( $headings ) ) {
				return null;
			}
			self::$widget_headings[ $post_id ] = $headings;
		}

		return array(
			'post_id'   => $post_id,
			'headings'  => $headings,
			'overrides' => $overrides,
		);
	}

	/**
	 * Render the first eligible sidebar widget for the current singular post.
	 *
	 * The raw post is parsed when a sidebar appears before the content. The content filter later repeats the same
	 * deterministic all-level parse to add the matching heading ids to the displayed post.
	 *
	 * @param array $overrides Sanitized widget levels, preset and open state.
	 * @return string
	 */
	public static function widget_html( array $overrides ) {
		$data = self::widget_data( $overrides );
		if ( null === $data ) {
			return '';
		}
		$post_id   = $data['post_id'];
		$headings  = $data['headings'];
		$overrides = $data['overrides'];

		$levels   = self::level_ints( isset( $overrides['levels'] ) ? $overrides['levels'] : jiggly_toc_get( 'heading_levels' ) );
		$headings = array_values(
			array_filter(
				$headings,
				function ( $heading ) use ( $levels ) {
					return isset( $heading['level'] ) && in_array( (int) $heading['level'], $levels, true );
				}
			)
		);
		$minimum = isset( $overrides['min'] ) ? $overrides['min'] : max( 1, (int) jiggly_toc_get( 'min_headings' ) );
		if ( count( $headings ) < $minimum ) {
			return '';
		}

		$ropts           = self::render_opts( $overrides );
		$ropts['nav_id'] = 'jiggly-toc-widget';
		$html            = Jiggly_Toc_Renderer::render( $headings, $ropts );
		$html  = (string) apply_filters( 'jiggly_toc_html', $html, $headings, $post_id );
		if ( '' === $html ) {
			return '';
		}
		$html = self::finish_nav( $html ) . self::schema_markup( $headings, $ropts, $post_id );
		self::$widget_output[ $post_id ] = true;
		self::enqueue_css();
		// A sticky sidebar list needs the script too: it gives the list room to travel in the sidebar.
		if ( ! self::is_amp() && ( ( $ropts['mobile'] && $ropts['open'] ) || $ropts['back'] || $ropts['scroll_spy'] || $ropts['sticky'] || self::measures_header() || '' !== jiggly_toc_sanitize_offset_selector( jiggly_toc_get( 'scroll_offset_selector' ) ) ) ) {
			self::enqueue_js();
		}
		return $html;
	}

	/**
	 * Render the compact widget with links from the first heading level in use.
	 *
	 * @param array $overrides Sanitized title and preset overrides.
	 * @param int   $limit     Links shown before the nested remainder. Zero shows all links.
	 * @return string
	 */
	public static function compact_widget_html( array $overrides, $limit = 0 ) {
		$data = self::widget_data( $overrides );
		if ( null === $data ) {
			return '';
		}
		$post_id   = $data['post_id'];
		$headings  = $data['headings'];
		$overrides = $data['overrides'];
		$minimum   = isset( $overrides['min'] ) ? $overrides['min'] : max( 1, (int) jiggly_toc_get( 'min_headings' ) );
		if ( count( $headings ) < $minimum ) {
			return '';
		}

		$top_level = 7;
		foreach ( $headings as $heading ) {
			if ( isset( $heading['level'] ) ) {
				$top_level = min( $top_level, (int) $heading['level'] );
			}
		}
		$headings = array_values(
			array_filter(
				$headings,
				function ( $heading ) use ( $top_level ) {
					return isset( $heading['level'] ) && $top_level === (int) $heading['level'];
				}
			)
		);
		if ( empty( $headings ) ) {
			return '';
		}

		$limit      = max( 0, min( 30, (int) $limit ) );
		$visible    = 0 === $limit ? $headings : array_slice( $headings, 0, $limit );
		$remainder  = 0 === $limit ? array() : array_slice( $headings, $limit );
		$title      = isset( $overrides['title'] ) ? $overrides['title'] : Jiggly_Toc_Multilingual::translate( 'toc_title', (string) jiggly_toc_get( 'toc_title' ) );
		$title      = '' !== trim( (string) $title ) ? (string) $title : __( 'Contents', 'jiggly-table-of-contents' );
		$preset     = isset( $overrides['preset'] ) ? $overrides['preset'] : jiggly_toc_get( 'theme_preset' );
		$preset     = in_array( $preset, array( 'minimal', 'card', 'boxed', 'dark', 'transparent' ), true ) ? $preset : 'minimal';
		$ropts          = self::render_opts( $overrides );
		$link_nosnippet = 'off' !== $ropts['nosnippet'];
		$label_nosnippet = 'toc_and_labels' === $ropts['nosnippet'];
		$list_html      = self::compact_list_html( $visible, $ropts['nofollow'], $link_nosnippet );
		if ( ! empty( $remainder ) ) {
			$show_all = esc_html__( 'Show all', 'jiggly-table-of-contents' );
			$show_all = $label_nosnippet ? '<span data-nosnippet>' . $show_all . '</span>' : $show_all;
			$list_html .= '<details class="jiggly-toc__remainder"><summary>' . $show_all . '</summary>' . self::compact_list_html( $remainder, $ropts['nofollow'], $link_nosnippet ) . '</details>';
		}
		$class       = 'jiggly-toc jiggly-toc--' . $preset . ' jiggly-toc--bullets jiggly-toc--compact';
		$color_theme = jiggly_toc_sanitize_color_theme( $ropts['color_theme'] );
		if ( 'none' !== $color_theme ) {
			$class .= ' jiggly-toc--color-' . $color_theme;
		}
		if ( ! empty( $ropts['auto_dark'] ) && 'none' === $color_theme ) {
			$class .= ' jiggly-toc--auto-dark';
		}
		foreach ( array_diff( array( 'phone', 'tablet', 'desktop' ), $ropts['devices'] ) as $device ) {
			$class .= ' jiggly-toc--hide-' . $device;
		}
		foreach ( $ropts['type_styles'] as $name ) {
			$class .= ' jiggly-toc--has-' . $name;
		}
		$label_attr = $label_nosnippet ? ' data-nosnippet' : '';
		$html  = '<nav class="' . esc_attr( $class ) . '" aria-label="' . esc_attr( $title ) . '">';
		$title_tag = $ropts['title_tag'];
		$html .= '<details class="jiggly-toc__details"><summary class="jiggly-toc__summary"><' . $title_tag . ' class="jiggly-toc__title"' . $label_attr . '>' . esc_html( $title ) . '</' . $title_tag . '></summary>' . $list_html . '</details></nav>';

		self::$widget_output[ $post_id ] = true;
		self::enqueue_css();
		if ( self::measures_header() || '' !== jiggly_toc_sanitize_offset_selector( jiggly_toc_get( 'scroll_offset_selector' ) ) ) {
			self::enqueue_js();
		}
		return self::finish_nav( $html );
	}

	/**
	 * Render a flat compact widget list.
	 *
	 * @param array $headings Heading items.
	 * @param bool  $nofollow  Whether links use rel="nofollow".
	 * @param bool  $nosnippet Whether link text uses data-nosnippet.
	 * @return string
	 */
	protected static function compact_list_html( array $headings, $nofollow = false, $nosnippet = false ) {
		$links = ! jiggly_toc_get( 'disable_links' );
		$html  = '<ul class="jiggly-toc__list">';
		foreach ( $headings as $heading ) {
			$url       = isset( $heading['url'] ) ? (string) $heading['url'] : '#' . (string) $heading['id'];
			$link_text = esc_html( $heading['text'] );
			$link_text = $nosnippet ? '<span data-nosnippet>' . $link_text . '</span>' : $link_text;
			$html .= $links
				? '<li class="jiggly-toc__item"><a class="jiggly-toc__link" href="' . esc_url( $url ) . '"' . ( $nofollow ? ' rel="nofollow"' : '' ) . '>' . $link_text . '</a></li>'
				: '<li class="jiggly-toc__item"><span class="jiggly-toc__text">' . $link_text . '</span></li>';
		}
		return $html . '</ul>';
	}

	/**
	 * Whether raw post content already contains an in-content placement.
	 *
	 * @param string $raw  Raw post content.
	 * @param object $post Queried post.
	 * @return bool
	 */
	protected static function has_content_placement( $raw, $post ) {
		if ( has_block( 'jiggly-toc/table-of-contents', $post ) || has_shortcode( $raw, 'jiggly_toc' ) ) {
			return true;
		}
		if ( jiggly_toc_get( 'compat_shortcodes' ) ) {
			foreach ( Jiggly_Toc_Shortcode::compat_tags() as $tag ) {
				if ( has_shortcode( $raw, $tag ) ) {
					return true;
				}
			}
			foreach ( Jiggly_Toc_Shortcode::compat_blocks() as $name ) {
				if ( has_block( $name, $post ) && Jiggly_Toc_Shortcode::takes_over_block( $name ) ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * How many times the_content is on the filter stack (more than one means a nested call).
	 *
	 * @return int
	 */
	public static function content_depth() {
		$stack = isset( $GLOBALS['wp_current_filter'] ) && is_array( $GLOBALS['wp_current_filter'] ) ? $GLOBALS['wp_current_filter'] : array();
		$n     = 0;
		foreach ( $stack as $name ) {
			if ( 'the_content' === $name ) {
				++$n;
			}
		}
		return $n;
	}

	/**
	 * Whether Pro is loaded and licensed. Pro without an active license handles nothing, so free settings stay in force.
	 *
	 * @return bool
	 */
	protected static function pro_licensed() {
		// Every Pro version has this license check. Versions up to 1.4.1 do not answer the framework's go_pro filter.
		return class_exists( 'Jiggly_Toc_Pro_Settings', false )
			&& function_exists( 'jiggly_toc_pro_entitled' )
			&& jiggly_toc_pro_entitled();
	}

	/**
	 * Whether either jump offset is left at its default, so the script may raise it to clear a taller sticky header.
	 *
	 * @return bool
	 */
	protected static function measures_header() {
		return 80 === (int) jiggly_toc_get( 'scroll_offset' ) || 80 === (int) jiggly_toc_get( 'mobile_scroll_offset' );
	}

	/**
	 * Whether Pro will add its own total reading time.
	 *
	 * @return bool
	 */
	protected static function pro_reading_time_active() {
		return self::pro_licensed()
			&& is_callable( array( 'Jiggly_Toc_Pro_Settings', 'get' ) )
			&& (bool) Jiggly_Toc_Pro_Settings::get( 'total_time' );
	}

	/**
	 * Renderer options from settings and overrides.
	 *
	 * @param array $overrides Sanitized overrides.
	 * @return array
	 */
	protected static function render_opts( array $overrides ) {
		$preset = isset( $overrides['preset'] ) ? $overrides['preset'] : jiggly_toc_get( 'theme_preset' );
		$amp    = self::is_amp();
		$title  = isset( $overrides['title'] ) ? $overrides['title'] : Jiggly_Toc_Multilingual::translate( 'toc_title', (string) jiggly_toc_get( 'toc_title' ) );
		$nosnippet = apply_filters( 'jiggly_toc_nosnippet', jiggly_toc_get( 'nosnippet' ) );
		$pro_active = self::pro_licensed();
		$devices    = $pro_active ? array( 'phone', 'tablet', 'desktop' ) : jiggly_toc_sanitize_devices( jiggly_toc_get( 'show_devices' ) );
		return array(
			'title'    => $title,
			'title_tag' => jiggly_toc_sanitize_title_tag( jiggly_toc_get( 'title_tag' ) ),
			'number_format' => jiggly_toc_sanitize_number_format( jiggly_toc_get( 'number_format' ) ),
			'box_class' => isset( $overrides['box_class'] ) ? $overrides['box_class'] : array(),
			'box_style' => isset( $overrides['box_style'] ) ? $overrides['box_style'] : '',
			'preset'   => $preset,
			'color_theme' => (string) jiggly_toc_get( 'color_theme' ),
			'custom_colors' => (bool) ( sanitize_hex_color( (string) jiggly_toc_get( 'bg_color' ) ) || sanitize_hex_color( (string) jiggly_toc_get( 'border_color' ) ) ),
			'auto_dark' => isset( $overrides['auto_dark'] ) ? (bool) $overrides['auto_dark'] : (bool) jiggly_toc_get( 'auto_dark' ),
			'numbered' => isset( $overrides['numbered'] ) ? (bool) $overrides['numbered'] : (bool) jiggly_toc_get( 'numbered' ),
			'numbering_style' => (string) jiggly_toc_get( 'numbering_style' ),
			'columns'  => $pro_active ? '0' : ( isset( $overrides['columns'] ) ? $overrides['columns'] : jiggly_toc_sanitize_columns( jiggly_toc_get( 'columns' ) ) ),
			'devices'  => $devices,
			'nofollow' => (bool) jiggly_toc_get( 'nofollow_links' ),
			'split_after' => isset( $overrides['split_after'] ) ? $overrides['split_after'] : jiggly_toc_sanitize_split_after( jiggly_toc_get( 'split_after' ) ),
			'bullet_style' => (string) jiggly_toc_get( 'bullet_style' ),
			'number_suffix' => (string) jiggly_toc_get( 'number_suffix' ),
			'max_length' => max( 0, (int) jiggly_toc_get( 'max_entry_length' ) ),
			'no_links' => (bool) jiggly_toc_get( 'disable_links' ),
			'width'   => isset( $overrides['width'] ) ? $overrides['width'] : (string) jiggly_toc_get( 'toc_width' ),
			'align'    => isset( $overrides['align'] ) ? $overrides['align'] : (string) jiggly_toc_get( 'toc_align' ),
			'font_size' => isset( $overrides['font_size'] ) ? $overrides['font_size'] : (string) jiggly_toc_get( 'font_size' ),
			'flat'     => isset( $overrides['flat'] ) ? (bool) $overrides['flat'] : (bool) jiggly_toc_get( 'list_flat' ),
			'open'     => isset( $overrides['open'] ) ? (bool) $overrides['open'] : (bool) jiggly_toc_get( 'default_open' ),
			'smooth'   => (bool) jiggly_toc_get( 'smooth_scroll' ),
			'mobile'   => ! $amp && ( isset( $overrides['mobile'] ) ? (bool) $overrides['mobile'] : (bool) jiggly_toc_get( 'collapse_mobile' ) ),
			'sticky'   => ! $amp && ( isset( $overrides['sticky'] ) ? (bool) $overrides['sticky'] : (bool) jiggly_toc_get( 'sticky' ) ),
			'sticky_offset' => jiggly_toc_sanitize_sticky_offset( jiggly_toc_get( 'sticky_offset' ) ),
			'scroll_spy' => ! $amp && ( isset( $overrides['scroll_spy'] ) ? (bool) $overrides['scroll_spy'] : (bool) jiggly_toc_get( 'scroll_spy' ) ),
			'icon'     => (string) jiggly_toc_get( 'collapse_icon' ),
			'back'          => (bool) jiggly_toc_get( 'back_to_toc' ),
			'back_position' => (string) jiggly_toc_get( 'back_to_toc_position' ),
			'back_label'    => Jiggly_Toc_Multilingual::translate( 'back_to_toc_label', (string) jiggly_toc_get( 'back_to_toc_label' ) ),
			'show_label'    => Jiggly_Toc_Multilingual::translate( 'toggle_show_label', (string) jiggly_toc_get( 'toggle_show_label' ) ),
			'hide_label'    => Jiggly_Toc_Multilingual::translate( 'toggle_hide_label', (string) jiggly_toc_get( 'toggle_hide_label' ) ),
			'toggle_labels_visible' => (bool) jiggly_toc_get( 'toggle_labels_visible' ),
			'more_label'    => Jiggly_Toc_Multilingual::translate( 'show_more_label', (string) jiggly_toc_get( 'show_more_label' ) ),
			'less_label'    => Jiggly_Toc_Multilingual::translate( 'show_less_label', (string) jiggly_toc_get( 'show_less_label' ) ),
			'title_align'   => jiggly_toc_sanitize_title_align( jiggly_toc_get( 'title_align' ) ),
			'no_css'        => (bool) jiggly_toc_get( 'disable_css' ),
			'nosnippet'     => jiggly_toc_sanitize_nosnippet( $nosnippet ),
			'lang'          => Jiggly_Toc_Multilingual::lang(),
			'rtl'           => function_exists( 'is_rtl' ) && is_rtl(),
			'amp'           => $amp,
			'type_styles'   => array_keys( jiggly_toc_type_styles( (array) jiggly_toc_get() ) ),
		);
	}

	/**
	 * Register the style and script handles once.
	 */
	/** Dark mode rules, printed inline, plus the kit color tokens they use. Returns the style dependencies. */
	public static function style_deps() {
		if ( ! wp_style_is( 'jiggly-toc-dark-mode', 'registered' ) ) {
			$tokens = method_exists( '\Jiggly\Kit\V1\Kit', 'ui_tokens' ) ? array( \Jiggly\Kit\V1\Kit::ui_tokens() ) : array();
			wp_register_style( 'jiggly-toc-dark-mode', false, $tokens, JIGGLY_TOC_VERSION );
			wp_add_inline_style( 'jiggly-toc-dark-mode', (string) file_get_contents( __DIR__ . '/../assets/css/dark-mode.css' ) );
		}
		return array( 'jiggly-toc-dark-mode' );
	}

	protected static function register_assets() {
		if ( self::$registered ) {
			return;
		}
		self::$registered = true;
		// With the plugin CSS off the handle stays, without a file, so styles that depend on it still load.
		if ( jiggly_toc_get( 'disable_css' ) ) {
			wp_register_style( 'jiggly-toc-frontend', false, array(), JIGGLY_TOC_VERSION );
		} else {
			wp_register_style( 'jiggly-toc-frontend', JIGGLY_TOC_URL . 'assets/css/frontend.css', self::style_deps(), JIGGLY_TOC_VERSION );
		}
		// In the footer and not deferred, so it runs before the scripts that read the list's links.
		wp_register_script( 'jiggly-toc-local-links', JIGGLY_TOC_URL . 'assets/js/local-links.js', array(), JIGGLY_TOC_VERSION, true );
		wp_register_script(
			'jiggly-toc-frontend',
			JIGGLY_TOC_URL . 'assets/js/frontend.js',
			array(),
			JIGGLY_TOC_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		$selector = jiggly_toc_sanitize_offset_selector( jiggly_toc_get( 'scroll_offset_selector' ) );
		if ( '' !== $selector ) {
			wp_add_inline_script( 'jiggly-toc-frontend', 'window.jigglyTocOffsetSelector=' . wp_json_encode( $selector ) . ';', 'before' );
		}
	}

	/**
	 * The settings-driven CSS: custom properties only, no style attributes in the markup.
	 *
	 * @return string
	 */
	public static function inline_css() {
		$offset        = max( 0, min( 400, (int) jiggly_toc_get( 'scroll_offset' ) ) );
		$mobile_offset = max( 0, min( 400, (int) jiggly_toc_get( 'mobile_scroll_offset' ) ) );
		$css           = ':root{--jiggly-toc-scroll-margin:' . $offset . 'px;}@media(max-width:767px){:root{--jiggly-toc-scroll-margin:' . $mobile_offset . 'px;}}';
		// Tells the script which screen sizes still use the default offset. A selected element is measured separately.
		if ( self::measures_header() || '' !== jiggly_toc_sanitize_offset_selector( jiggly_toc_get( 'scroll_offset_selector' ) ) ) {
			$css .= ':root{--jiggly-toc-auto-offset:' . (int) ( 80 === $offset ) . ';}@media(max-width:767px){:root{--jiggly-toc-auto-offset:' . (int) ( 80 === $mobile_offset ) . ';}}';
		}
		$vars   = '';
		$custom_vars = '';
		$custom_colors = array(
			'bg_color'     => '--jiggly-toc-bg:',
			'text_color'   => '--jiggly-toc-text:',
			'border_color' => '--jiggly-toc-border:',
			'link_color'   => '--jiggly-toc-link:',
		);
		foreach ( $custom_colors as $setting => $property ) {
			$color = sanitize_hex_color( (string) jiggly_toc_get( $setting ) );
			if ( $color ) {
				$custom_vars .= $property . $color . ';';
			}
		}
		$accent = sanitize_hex_color( (string) jiggly_toc_get( 'accent_color' ) );
		if ( $accent ) {
			$vars .= '--jiggly-toc-accent:' . $accent . ';';
		}
		$number = sanitize_hex_color( (string) jiggly_toc_get( 'number_color' ) );
		if ( $number ) {
			$vars .= '--jiggly-toc-number-color:' . $number . ';';
		}
		$bullet = sanitize_hex_color( (string) jiggly_toc_get( 'bullet_color' ) );
		if ( $bullet ) {
			$vars .= '--jiggly-toc-bullet-color:' . $bullet . ';';
		}
		$title_bg = sanitize_hex_color( (string) jiggly_toc_get( 'title_bg_color' ) );
		if ( $title_bg ) {
			$vars .= '--jiggly-toc-title-bg:' . $title_bg . ';';
		}
		$spacing = jiggly_toc_sanitize_optional_pixels( jiggly_toc_get( 'item_spacing' ) );
		if ( $spacing ) {
			$vars .= '--jiggly-toc-item-spacing:' . $spacing . 'px;';
		}
		$line_height = jiggly_toc_sanitize_line_height( jiggly_toc_get( 'line_height' ) );
		if ( $line_height ) {
			$vars .= '--jiggly-toc-line-height:' . ( $line_height / 100 ) . ';';
		}
		$border_width = jiggly_toc_sanitize_optional_pixels( jiggly_toc_get( 'border_width' ) );
		if ( $border_width ) {
			$vars .= '--jiggly-toc-border-width:' . $border_width . 'px;';
		}
		$radius = jiggly_toc_sanitize_optional_pixels( jiggly_toc_get( 'border_radius' ) );
		if ( $radius ) {
			$vars .= '--jiggly-toc-radius:' . $radius . 'px;';
		}
		$gradient_start = sanitize_hex_color( (string) jiggly_toc_get( 'gradient_start' ) );
		$gradient_end   = sanitize_hex_color( (string) jiggly_toc_get( 'gradient_end' ) );
		if ( $gradient_start && $gradient_end ) {
			$vars .= '--jiggly-toc-gradient:linear-gradient(135deg,' . $gradient_start . ',' . $gradient_end . ');';
		}
		foreach ( jiggly_toc_type_styles( (array) jiggly_toc_get() ) as $style ) {
			$vars .= $style[0] . ':' . $style[1] . ';';
		}
		$width_mode = (string) jiggly_toc_get( 'toc_width' );
		$width = jiggly_toc_sanitize_width_custom( jiggly_toc_get( 'toc_width_custom' ) );
		if ( 'custom' === $width_mode ) {
			$vars .= '--jiggly-toc-max-width:' . $width . 'px;';
		} elseif ( 'full' !== $width_mode ) {
			// Maximum width, as the admin preview shows it. 0 sets no limit.
			$limit = max( 0, min( 1200, (int) jiggly_toc_get( 'max_width' ) ) );
			if ( $limit > 0 ) {
				$vars .= '--jiggly-toc-max-width:' . $limit . 'px;';
			}
		}
		if ( '' !== $vars ) {
			$css .= '.jiggly-toc{' . $vars . '}';
		}
		if ( '' !== $custom_vars ) {
			$css .= '.jiggly-toc.jiggly-toc{' . $custom_vars . '}';
		}
		// These rules exist only when the option is set, so the theme's own styles stay in charge otherwise.
		if ( $bullet ) {
			$css .= '.jiggly-toc--bullets .jiggly-toc__item::marker{color:var(--jiggly-toc-bullet-color);}';
		}
		if ( $title_bg ) {
			$css .= '.jiggly-toc .jiggly-toc__summary{background-color:var(--jiggly-toc-title-bg);}';
		}
		if ( $line_height ) {
			$css .= '.jiggly-toc .jiggly-toc__item{line-height:var(--jiggly-toc-line-height);}';
		}
		if ( self::needs_options_css() ) {
			$css .= (string) file_get_contents( __DIR__ . '/../assets/css/options.css' );
		}
		$css .= jiggly_toc_counter_css( jiggly_toc_get( 'number_format' ) );
		return class_exists( 'Jiggly_Toc_Extras' ) ? Jiggly_Toc_Extras::append_css( $css ) : $css;
	}

	/** Whether a setting that needs options.css is in use. */
	protected static function needs_options_css() {
		return in_array( jiggly_toc_get( 'title_row' ), array( 'static', 'hidden' ), true )
			|| in_array( jiggly_toc_get( 'bullet_style' ), array( 'disc', 'circle', 'square', 'hyphen', 'disclosure-open', 'disclosure-closed', 'none' ), true )
			|| 'paren' === jiggly_toc_get( 'number_suffix' )
			|| array() !== jiggly_toc_type_styles( (array) jiggly_toc_get() )
			|| 'span' !== jiggly_toc_sanitize_title_tag( jiggly_toc_get( 'title_tag' ) )
			|| 'default' !== jiggly_toc_sanitize_number_format( jiggly_toc_get( 'number_format' ) );
	}

	/**
	 * Enqueue the front end CSS once, with the settings CSS.
	 */
	public static function enqueue_css() {
		if ( self::$css_done ) {
			return;
		}
		self::$css_done = true;
		self::register_assets();
		wp_enqueue_style( 'jiggly-toc-frontend' );
		if ( ! jiggly_toc_get( 'disable_css' ) ) {
			wp_add_inline_style( 'jiggly-toc-frontend', self::inline_css() );
		}
	}

	/**
	 * Enqueue the small mobile-collapse script.
	 */
	public static function enqueue_js() {
		if ( self::is_amp() ) {
			return;
		}
		self::register_assets();
		wp_enqueue_script( 'jiggly-toc-frontend' );
	}

	/**
	 * Head enqueue, driven by a prediction for the queried post, so the CSS is in the head when a TOC will render.
	 */
	public static function maybe_enqueue_assets() {
		if ( ! is_singular() ) {
			return;
		}
		$post = get_queried_object();
		if ( ! is_object( $post ) || ! isset( $post->ID, $post->post_type ) ) {
			return;
		}
		$raw = isset( $post->post_content ) ? (string) $post->post_content : '';
		// A list of another post shows wherever its shortcode is, so its styles do not wait for this post's own list.
		// Registered ahead of the list, so that a script loading after it can depend on it.
		if ( jiggly_toc_get( 'full_url_links' ) ) {
			self::register_assets();
		}
		if ( has_shortcode( $raw, 'jiggly_toc_post' ) ) {
			self::enqueue_css();
		}
		if ( ! self::base_gate( (int) $post->ID, (string) $post->post_type ) ) {
			return;
		}

		$manual = self::has_content_placement( $raw, $post );

		// A placed block or shortcode, or automatic placement, only renders with at least min_headings headings.
		$predicted = false;
		if ( $manual || ( 'manual' !== self::position_for( (int) $post->ID ) && ! self::skips_front_page() ) ) {
			if ( ! isset( self::$counts[ $post->ID ] ) ) {
				self::$counts[ $post->ID ] = Jiggly_Toc_Parser::count( $raw, self::parser_opts( self::post_overrides( (int) $post->ID ) ) );
			}
			$post_overrides = self::post_overrides( (int) $post->ID );
			$minimum        = isset( $post_overrides['min'] ) ? $post_overrides['min'] : max( 1, (int) jiggly_toc_get( 'min_headings' ) );
			$predicted      = self::$counts[ $post->ID ] >= $minimum;
		}
		$predicted = (bool) apply_filters( 'jiggly_toc_should_display', $predicted, $raw );
		if ( $predicted ) {
			// The script is enqueued only when a table of contents is actually rendered (see filter_content).
			self::enqueue_css();
		}
	}
}

/**
 * Public context gate for the content filter.
 *
 * @param string $content Content being filtered.
 * @return bool
 */
function jiggly_toc_should_process( $content ) {
	return Jiggly_Toc_Frontend::should_process( $content );
}
