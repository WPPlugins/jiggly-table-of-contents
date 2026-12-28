<?php
/**
 * Heading parser for Jiggly Table of Contents. Uses the WordPress HTML API only, never a regex over HTML.
 * It never writes to the database: ids and classes are added to the rendered string only.
 *
 * @package Jiggly\TableOfContents
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-jiggly-toc-legacy-anchors.php';

/**
 * Finds headings, builds readable anchor ids and adds ids and classes at render time.
 */
class Jiggly_Toc_Parser {

	/** Void elements never start or end an exclusion. */
	const VOID_TAGS = ' area base br col embed hr img input link meta source track wbr ';

	/** Inline phrasing tags that never separate words inside a heading (upper case, as the HTML API reports them). */
	const INLINE_TAGS = ' A ABBR B BDI BDO CITE CODE DATA DFN EM I KBD MARK Q S SAMP SMALL SPAN STRONG SUB SUP TIME U VAR ';

	/** Whether an Ultimate Blocks Content Toggle element is its panel title. */
	protected static function is_content_toggle_title( $processor ) {
		foreach ( array( 'wp-block-ub-content-toggle-accordion-title', 'wp-block-ub-content-toggle-accordion-title-wrap', 'ub-content-toggle-accordion-title', 'ub-expand-toggle-button' ) as $class ) {
			if ( $processor->has_class( $class ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Class names to skip: the configured list plus the always-skipped no-toc.
	 *
	 * @param mixed $raw Setting text, one class per line.
	 * @return string[]
	 */
	public static function class_list( $raw ) {
		$allowed = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789_-';
		// The second is the class Easy Table of Contents reads, so content marked for it stays out.
		$out     = array( 'no-toc', 'ez-toc-exclude-headings' );
		$text    = is_scalar( $raw ) ? str_replace( chr( 13 ), '', (string) $raw ) : '';
		foreach ( explode( chr( 10 ), $text ) as $line ) {
			$line = trim( $line );
			if ( '' !== $line && '.' === substr( $line, 0, 1 ) ) {
				$line = substr( $line, 1 );
			}
			// Plain class tokens only: anything with a space, #, >, [ or other selector syntax is ignored.
			if ( '' === $line || strlen( $line ) !== strspn( $line, $allowed ) ) {
				continue;
			}
			if ( ! in_array( $line, $out, true ) ) {
				$out[] = $line;
			}
		}
		return $out;
	}

	/**
	 * HTML ids to skip, one per line, with or without the leading #. Ids are case sensitive.
	 *
	 * @param mixed $raw Setting text.
	 * @return string[]
	 */
	public static function id_list( $raw ) {
		$out  = array();
		$text = is_scalar( $raw ) ? str_replace( chr( 13 ), '', (string) $raw ) : '';
		foreach ( explode( chr( 10 ), $text ) as $line ) {
			$line = trim( $line );
			if ( '#' === substr( $line, 0, 1 ) ) {
				$line = substr( $line, 1 );
			}
			// An id holds no white space.
			if ( '' === $line || false !== strpos( $line, ' ' ) || false !== strpos( $line, chr( 9 ) ) || in_array( $line, $out, true ) ) {
				continue;
			}
			$out[] = $line;
		}
		return $out;
	}

	/**
	 * The ids saved in the settings, so every caller of the parser skips the same headings.
	 *
	 * @return string[]
	 */
	protected static function saved_ids() {
		return function_exists( 'jiggly_toc_get' ) ? self::id_list( jiggly_toc_get( 'exclude_ids' ) ) : array();
	}

	/**
	 * Collapse whitespace using plain string functions.
	 *
	 * @param string $text Raw text.
	 * @return string
	 */
	public static function clean_text( $text ) {
		// The non-breaking space is matched as its two UTF-8 bytes. The single byte A0 is part of many letters.
		$text  = str_replace( array( chr( 9 ), chr( 10 ), chr( 13 ), "\xC2\xA0" ), ' ', (string) $text );
		$parts = array_filter( explode( ' ', $text ), 'strlen' );
		return implode( ' ', $parts );
	}

	/**
	 * Lowercase with multibyte support when available.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	protected static function lower( $text ) {
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
	}

	/**
	 * Convert stored or shortcode rules to a normalized list.
	 *
	 * @param mixed  $raw       Rule text.
	 * @param string $separator Line or shortcode separator.
	 * @return string[]
	 */
	public static function text_rules( $raw, $separator = "\n" ) {
		$out  = array();
		$text = is_scalar( $raw ) ? str_replace( chr( 13 ), '', (string) $raw ) : '';
		foreach ( explode( $separator, $text ) as $rule ) {
			$rule = self::clean_text( trim( wp_strip_all_tags( $rule ) ) );
			if ( '' !== $rule ) {
				$out[] = self::lower( $rule );
			}
		}
		return $out;
	}

	/**
	 * Text with the curly quotes, dashes and signs of WordPress typography turned back into what a keyboard types.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function plain_punctuation( $text ) {
		$text = str_replace(
			array( "\u{2018}", "\u{2019}", "\u{201A}", "\u{201B}", "\u{2032}", "\u{201C}", "\u{201D}", "\u{201E}", "\u{201F}", "\u{2033}" ),
			array( '\'', '\'', '\'', '\'', '\'', '"', '"', '"', '"', '"' ),
			(string) $text
		);
		$text = str_replace( array( "\u{2010}", "\u{2011}", "\u{2012}", "\u{2013}", "\u{2014}", "\u{2015}" ), '-', $text );
		// WordPress prints a typed " (tm)" as the trademark sign.
		return str_replace( array( "\u{2026}", "\u{D7}", "\u{2122}" ), array( '...', 'x', '(tm)' ), $text );
	}

	/**
	 * The hyphens WordPress typography most likely made each dash from. A dash between spaces comes from one
	 * hyphen (short dash) or two (long dash); inside a word from two (short dash) or three (long dash).
	 *
	 * @param string $text Text.
	 * @return string Text with short and long dashes turned back into hyphens.
	 */
	public static function typed_hyphens( $text ) {
		$text = (string) $text;
		foreach ( array(
			"\u{2013}" => array( '-', '--' ),
			"\u{2014}" => array( '--', '---' ),
		) as $dash => $typed ) {
			$parts = explode( $dash, $text );
			$out   = $parts[0];
			for ( $i = 1, $count = count( $parts ); $i < $count; ++$i ) {
				$before = '' === $out || ' ' === substr( $out, -1 );
				$after  = '' === $parts[ $i ] ? $i === $count - 1 : ' ' === $parts[ $i ][0];
				$out   .= ( $before && $after ? $typed[0] : $typed[1] ) . $parts[ $i ];
			}
			$text = $out;
		}
		return $text;
	}

	/**
	 * One spelling of punctuation for comparing a heading with a rule, however each of them was typed.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	protected static function comparable( $text ) {
		$text = self::lower( self::clean_text( self::plain_punctuation( $text ) ) );
		while ( false !== strpos( $text, '--' ) ) {
			$text = str_replace( '--', '-', $text );
		}
		return $text;
	}

	/**
	 * Match one normalized heading against an exact or star wildcard rule.
	 *
	 * @param string $text Heading text.
	 * @param string $rule Normalized rule.
	 * @return bool
	 */
	public static function text_matches_rule( $text, $rule ) {
		$text = self::comparable( $text );
		$rule = self::comparable( $rule );
		if ( false === strpos( $rule, '*' ) ) {
			return $text === $rule;
		}

		$parts    = explode( '*', $rule );
		$leading  = '' === $parts[0];
		$trailing = '' === $parts[ count( $parts ) - 1 ];
		$parts    = array_values( array_filter( $parts, 'strlen' ) );
		$offset   = 0;
		foreach ( $parts as $index => $part ) {
			$last = $index === count( $parts ) - 1;
			if ( $last && ! $trailing ) {
				$pos = strlen( $text ) - strlen( $part );
				if ( $pos < $offset || substr( $text, $pos ) !== $part ) {
					return false;
				}
			} else {
				$pos = strpos( $text, $part, $offset );
			}
			if ( false === $pos || ( 0 === $index && ! $leading && 0 !== $pos ) ) {
				return false;
			}
			$offset = $pos + strlen( $part );
		}
		if ( empty( $parts ) ) {
			return true;
		}
		return true;
	}

	/**
	 * Whether a heading text matches any skip rule.
	 *
	 * @param string   $text  Heading text.
	 * @param string[] $rules Normalized rules.
	 * @return bool
	 */
	protected static function text_is_skipped( $text, array $rules ) {
		foreach ( $rules as $rule ) {
			if ( self::text_matches_rule( $text, $rule ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Readable, Unicode-safe slug from plain heading text. The parser's one regular expression call runs here, over plain text.
	 * Combining marks stay with the letter or number they follow (Hindi, Thai, Bengali and others need them to stay readable).
	 * Emoji variation selectors, enclosing marks and marks with no letter or number before them are removed.
	 *
	 * @param string $text      Heading text.
	 * @param bool   $lowercase Lowercase the slug.
	 * @return string Empty when nothing usable remains.
	 */
	public static function slugify( $text, $lowercase = true ) {
		$text = function_exists( 'remove_accents' ) ? remove_accents( (string) $text ) : (string) $text;
		if ( $lowercase ) {
			$text = self::lower( $text );
		}
		$slug = preg_replace( array( '/[\x{FE00}-\x{FE0F}\x{20D0}-\x{20FF}]+/u', '/(?:(?<![\p{L}\p{M}\p{N}])\p{M}|[^\p{L}\p{M}\p{N}])+/u' ), array( '', '-' ), $text );
		$slug = is_string( $slug ) ? trim( $slug, '-' ) : '';
		if ( function_exists( 'mb_strlen' ) && mb_strlen( $slug, 'UTF-8' ) > 64 ) {
			$cut  = mb_substr( $slug, 0, 64, 'UTF-8' );
			$next = mb_substr( $slug, 64, 1, 'UTF-8' );
			if ( '-' !== $next ) {
				// Byte position and byte cut: safe in UTF-8 because a hyphen is never part of another character.
				$pos = strrpos( $cut, '-' );
				if ( false !== $pos && $pos > 0 ) {
					$cut = substr( $cut, 0, $pos );
				}
			}
			$slug = trim( $cut, '-' );
		}
		return $slug;
	}

	/**
	 * Format a generated anchor according to the selected setting.
	 *
	 * @param string $text      Heading text or filtered anchor text.
	 * @param string $format    readable, lowercase_dashes, latin_only or a Jiggly_Toc_Legacy_Anchors format.
	 * @param bool   $lowercase Lowercase choice for the readable and legacy formats.
	 * @return string
	 */
	public static function anchor_slug( $text, $format = 'readable', $lowercase = true ) {
		if ( Jiggly_Toc_Legacy_Anchors::is_format( $format ) ) {
			return Jiggly_Toc_Legacy_Anchors::slug( $text, $format, $lowercase );
		}
		if ( 'latin_only' === $format ) {
			if ( function_exists( 'sanitize_title' ) ) {
				$text = sanitize_title( (string) $text );
			} else {
				$text = function_exists( 'remove_accents' ) ? remove_accents( (string) $text ) : (string) $text;
				$text = self::lower( $text );
			}
			$slug = '';
			$dash = false;
			for ( $i = 0, $length = strlen( $text ); $i < $length; ++$i ) {
				$character = $text[ $i ];
				if ( '%' === $character && $i + 2 < $length && 2 === strspn( strtolower( $text[ $i + 1 ] . $text[ $i + 2 ] ), '0123456789abcdef' ) ) {
					$i += 2;
					continue;
				}
				if ( ( $character >= 'a' && $character <= 'z' ) || ( $character >= '0' && $character <= '9' ) ) {
					$slug .= $character;
					$dash  = false;
				} elseif ( '' !== $slug && ! $dash ) {
					$slug .= '-';
					$dash  = true;
				}
			}
			return self::slugify( trim( $slug, '-' ), true );
		}
		if ( 'lowercase_dashes' === $format ) {
			return self::slugify( str_replace( '_', ' ', (string) $text ), true );
		}
		return self::slugify( $text, $lowercase );
	}

	/**
	 * Does this opener carry a skipped class (or is it a table of contents nav)?
	 *
	 * @param WP_HTML_Tag_Processor $p       Processor on an opener.
	 * @param string                $tag     Upper case tag name.
	 * @param string[]              $classes Skipped classes.
	 * @return bool
	 */
	protected static function is_excluder( $p, $tag, array $classes ) {
		$attr = $p->get_attribute( 'class' );
		if ( ! is_string( $attr ) || '' === $attr ) {
			return false;
		}
		$have = explode( ' ', str_replace( array( chr( 9 ), chr( 10 ), chr( 13 ) ), ' ', $attr ) );
		foreach ( $have as $name ) {
			if ( in_array( $name, array( 'wp-block-yoast-seo-table-of-contents', 'yoast-table-of-contents', 'wp-block-rank-math-toc-block' ), true ) ) {
				return true;
			}
			if ( '' !== $name && in_array( $name, $classes, true ) ) {
				return true;
			}
		}
		return 'NAV' === $tag && in_array( 'jiggly-toc', $have, true );
	}

	/**
	 * Detect a tested Yoast or Rank Math table of contents container.
	 *
	 * @param string $html Content HTML.
	 * @return bool
	 */
	public static function has_seo_toc( $html ) {
		return false !== strpos( (string) $html, 'wp-block-yoast-seo-table-of-contents' )
			|| false !== strpos( (string) $html, 'yoast-table-of-contents' )
			|| false !== strpos( (string) $html, 'wp-block-rank-math-toc-block' );
	}

	/**
	 * Saved content with the typography WordPress applies when it prints a post (curly quotes, dashes). Every
	 * caller that reads headings from saved content uses this, so it builds the ids of the post's own page.
	 * Content that already went through the content filters must not be passed here.
	 *
	 * @param string $html Saved content.
	 * @return string
	 */
	public static function saved_html( $html ) {
		$html = (string) $html;
		// A theme or builder that turns the typography off prints the text as saved.
		if ( '' === $html || ! function_exists( 'wptexturize' ) || false === has_filter( 'the_content', 'wptexturize' ) ) {
			return $html;
		}
		return wptexturize( $html );
	}

	/**
	 * Pass 1, read only: every id on the page and every heading with its text and exclusion state.
	 *
	 * @param string   $html    Content HTML.
	 * @param string[] $classes Skipped classes.
	 * @param string[] $skip_ids Skipped HTML ids, or null for the saved setting.
	 * @return array array( 'ids' => set, 'headings' => list ).
	 */
	public static function scan( $html, array $classes, $skip_ids = null, $content_toggle_titles = false ) {
		$skip_ids = is_array( $skip_ids ) ? $skip_ids : self::saved_ids();
		$out      = array(
			'ids'      => array(),
			'headings' => array(),
		);
		$p        = new WP_HTML_Tag_Processor( (string) $html );
		$ex_tag   = '';
		$ex_depth = 0;
		$cur      = -1;
		$cur_tag  = '';

		while ( $p->next_token() ) {
			$type = $p->get_token_type();
			if ( '#text' === $type ) {
				if ( $cur >= 0 ) {
					$out['headings'][ $cur ]['text'] .= $p->get_modifiable_text();
				}
				continue;
			}
			if ( '#tag' !== $type ) {
				continue;
			}
			$tag = (string) $p->get_tag();
			// A line break or a block tag inside a heading separates words; inline tags add nothing (Hel<em>lo</em> stays Hello).
			if ( $cur >= 0 && false === strpos( self::INLINE_TAGS, ' ' . $tag . ' ' ) ) {
				$out['headings'][ $cur ]['text'] .= ' ';
			}
			if ( $p->is_tag_closer() ) {
				if ( $ex_depth > 0 && $tag === $ex_tag ) {
					--$ex_depth;
				}
				if ( $cur >= 0 && $tag === $cur_tag ) {
					$cur = -1;
				}
				continue;
			}

			$id = $p->get_attribute( 'id' );
			if ( is_string( $id ) && '' !== $id ) {
				$out['ids'][ $id ] = true;
			}

			if ( $ex_depth > 0 ) {
				if ( $tag === $ex_tag ) {
					++$ex_depth;
				}
			} elseif ( false === strpos( self::VOID_TAGS, ' ' . strtolower( $tag ) . ' ' )
				&& ( self::is_excluder( $p, $tag, $classes ) || ( is_string( $id ) && in_array( $id, $skip_ids, true ) ) ) ) {
				$ex_tag   = $tag;
				$ex_depth = 1;
			}

			$is_heading = strlen( $tag ) === 2 && 'H' === $tag[0] && $tag[1] >= '1' && $tag[1] <= '6';
			$is_toggle  = $content_toggle_titles && ! $is_heading && self::is_content_toggle_title( $p );
			if ( $is_heading || $is_toggle ) {
				$out['headings'][] = array(
					// Set on a heading this parser already handled, so a second pass adds no second alias.
					'done'     => true === $p->has_class( 'jiggly-toc-heading' ),
					'level'    => $is_heading ? (int) $tag[1] : 3,
					'text'     => '',
					'id'       => is_string( $id ) ? $id : '',
					'excluded' => $ex_depth > 0,
				);
				$cur               = count( $out['headings'] ) - 1;
				$cur_tag           = $tag;
			}
		}

		foreach ( $out['headings'] as $i => $h ) {
			$out['headings'][ $i ]['text'] = self::clean_text( $h['text'] );
		}
		return $out;
	}

	/**
	 * Count the headings that would be listed (read only, no rewriting).
	 *
	 * @param string $html Content HTML.
	 * @param array  $opts levels (int[]), classes (string[]), rules (string[]).
	 * @return int
	 */
	public static function count( $html, array $opts ) {
		$scan  = self::scan( $html, $opts['classes'], isset( $opts['exclude_ids'] ) ? $opts['exclude_ids'] : null, ! empty( $opts['ultimate_blocks_toggle_titles'] ) );
		$count = 0;
		foreach ( $scan['headings'] as $h ) {
			if ( self::included( $h, $opts['levels'], isset( $opts['rules'] ) ? $opts['rules'] : array() ) ) {
				++$count;
			}
		}
		return $count;
	}

	/**
	 * Is this heading listed?
	 *
	 * @param array $h      Heading record.
	 * @param int[]    $levels Wanted levels.
	 * @param string[] $rules  Heading text skip rules.
	 * @return bool
	 */
	protected static function included( array $h, array $levels, array $rules = array() ) {
		return ! $h['excluded'] && '' !== $h['text'] && in_array( $h['level'], $levels, true ) && ! self::text_is_skipped( $h['text'], $rules );
	}

	/**
	 * Make a unique id and record it as used.
	 *
	 * @param string $slug Candidate slug.
	 * @param array  $used Used ids set (by reference).
	 * @return string
	 */
	protected static function unique( $slug, array &$used ) {
		$id = $slug;
		$n  = 2;
		while ( isset( $used[ $id ] ) ) {
			$id = $slug . '-' . $n;
			++$n;
		}
		$used[ $id ] = true;
		return $id;
	}

	/**
	 * Find headings, give them ids and classes, and return the rewritten string.
	 * When fewer than opts['min'] headings qualify, the original string comes back untouched.
	 *
	 * @param string $html Content HTML.
	 * @param array  $opts levels (int[]), classes (string[]), lowercase (bool), anchor_format (string), min (int), anchor (string, temporary marker attribute value or empty).
	 * @return array html, headings (level, text, id), applied (bool).
	 */
	public static function process( $html, array $opts ) {
		$html = (string) $html;
		$scan = self::scan( $html, $opts['classes'], isset( $opts['exclude_ids'] ) ? $opts['exclude_ids'] : null, ! empty( $opts['ultimate_blocks_toggle_titles'] ) );
		$used = $scan['ids'];
		$ids  = array();
		$list = array();
		// Extra ids for headings that keep their own id, keyed like the ids.
		$aliases = array();
		// Marks where an extra id goes. It comes from the content, so the content cannot hold the same text.
		$token = substr( md5( $html ), 0, 12 );
		$n     = 0;
		// Read here like the skipped ids, so every list and every caller makes the same ids.
		$prefix = function_exists( 'jiggly_toc_get' ) ? (string) jiggly_toc_get( 'anchor_prefix' ) : '';

		$format = isset( $opts['anchor_format'] ) ? $opts['anchor_format'] : 'readable';
		$legacy = Jiggly_Toc_Legacy_Anchors::is_format( $format );
		if ( ! $legacy && ! in_array( $format, array( 'readable', 'lowercase_dashes', 'latin_only' ), true ) ) {
			$format = 'readable';
		}
		// LuckyWP numbers every heading that has text, including the ones it leaves out of the list.
		$numbered = array();
		if ( Jiggly_Toc_Legacy_Anchors::is_lucky( $format ) ) {
			$seen  = array();
			$count = 0;
			foreach ( $scan['headings'] as $i => $h ) {
				if ( '' === $h['text'] ) {
					continue;
				}
				++$count;
				$candidate      = Jiggly_Toc_Legacy_Anchors::slug( $h['text'], $format, ! empty( $opts['lowercase'] ), $count );
				$numbered[ $i ] = Jiggly_Toc_Legacy_Anchors::unique( $candidate, $format, $seen );
			}
		}

		foreach ( $scan['headings'] as $i => $h ) {
			if ( ! self::included( $h, $opts['levels'], isset( $opts['rules'] ) ? $opts['rules'] : array() ) ) {
				continue;
			}
			++$n;
			if ( '' !== $h['id'] ) {
				$id = $h['id']; // An existing id is always kept.
				// The other plugin also gave this heading an inner anchor of its own, which old links point to.
				if ( $legacy && ! $h['done'] ) {
					if ( isset( $numbered[ $i ] ) ) {
						if ( ! isset( $used[ $numbered[ $i ] ] ) ) {
							$aliases[ $i ]          = $numbered[ $i ];
							$used[ $numbered[ $i ] ] = true;
						}
					} else {
						$slug = self::anchor_slug( $h['text'], $format, ! empty( $opts['lowercase'] ) );
						if ( $slug !== $id ) {
							$aliases[ $i ] = Jiggly_Toc_Legacy_Anchors::unique( $slug, $format, $used );
						}
					}
				}
			} else {
				$slug = isset( $numbered[ $i ] ) ? $numbered[ $i ] : self::anchor_slug( $h['text'], $format, ! empty( $opts['lowercase'] ) );
				/**
				 * Filter a generated anchor id before it is made unique. The return value is cleaned and de-duplicated.
				 *
				 * @param string $slug  Generated slug.
				 * @param string $text  Heading text.
				 * @param int    $level Heading level.
				 */
				$filtered = apply_filters( 'jiggly_toc_anchor_id', $slug, $h['text'], $h['level'] );
				$filtered = is_scalar( $filtered ) ? (string) $filtered : $slug;
				if ( ! $legacy ) {
					$slug = self::anchor_slug( $filtered, $format, ! empty( $opts['lowercase'] ) );
				} elseif ( $filtered !== $slug ) {
					// A legacy anchor is already final, so only a value changed by the filter is cleaned.
					$slug = implode( '_', array_filter( explode( ' ', self::clean_text( wp_strip_all_tags( $filtered ) ) ), 'strlen' ) );
				}
				if ( '' === $slug ) {
					$slug = 'toc-heading-' . $n;
				}
				// The prefix is never put in front of another plugin's link format, or old deep links would stop working.
				$id = $legacy ? Jiggly_Toc_Legacy_Anchors::unique( $slug, $format, $used ) : self::unique( $prefix . $slug, $used );
			}
			$ids[ $i ] = $id;
			$list[]    = array(
				'level' => $h['level'],
				'text'  => $h['text'],
				'id'    => $id,
			);
		}

		if ( empty( $list ) || count( $list ) < max( 1, (int) $opts['min'] ) ) {
			return array(
				'html'     => $html,
				'headings' => $list,
				'applied'  => false,
			);
		}

		// Pass 2: a fresh processor visits the headings in the same order and writes ids and classes.
		$p      = new WP_HTML_Tag_Processor( $html );
		$k      = -1;
		$marked = false;
		while ( $p->next_token() ) {
			if ( '#tag' !== $p->get_token_type() || $p->is_tag_closer() ) {
				continue;
			}
			$tag = (string) $p->get_tag();
			$is_heading = strlen( $tag ) === 2 && 'H' === $tag[0] && $tag[1] >= '1' && $tag[1] <= '6';
			if ( ! $is_heading && ( empty( $opts['ultimate_blocks_toggle_titles'] ) || ! self::is_content_toggle_title( $p ) ) ) {
				continue;
			}
			++$k;
			if ( ! isset( $ids[ $k ] ) ) {
				continue;
			}
			if ( '' === $scan['headings'][ $k ]['id'] ) {
				$p->set_attribute( 'id', $ids[ $k ] );
			}
			$p->add_class( 'jiggly-toc-heading' );
			if ( ! $marked && ! empty( $opts['anchor'] ) ) {
				$p->set_attribute( 'data-jiggly-toc-anchor', (string) $opts['anchor'] );
				$marked = true;
			}
			if ( isset( $aliases[ $k ] ) ) {
				$p->set_attribute( 'data-jiggly-toc-alias', $k . '-' . $token );
			}
		}

		return array(
			'html'     => self::insert_aliases( $p->get_updated_html(), $aliases, $token ),
			'headings' => $list,
			'applied'  => true,
		);
	}

	/**
	 * Put an empty span with the alias id inside each marked heading, and take the marker off again.
	 *
	 * @param string   $html    Rewritten content.
	 * @param string[] $aliases Alias ids keyed by the number in the marker.
	 * @param string   $token   Part of the marker that the content itself cannot contain.
	 * @return string
	 */
	protected static function insert_aliases( $html, array $aliases, $token ) {
		foreach ( $aliases as $k => $alias ) {
			$marker = ' data-jiggly-toc-alias="' . $k . '-' . $token . '"';
			$from   = strpos( $html, $marker );
			if ( false === $from ) {
				continue;
			}
			$html = substr( $html, 0, $from ) . substr( $html, $from + strlen( $marker ) );
			// The end of the opening tag: the first ">" outside a quoted attribute value.
			$quote  = '';
			$equals = false;
			for ( $i = $from, $length = strlen( $html ); $i < $length; ++$i ) {
				$c = $html[ $i ];
				if ( '' !== $quote ) {
					$quote = $c === $quote ? '' : $quote;
				} elseif ( '>' === $c ) {
					$html = substr( $html, 0, $i + 1 ) . '<span id="' . esc_attr( $alias ) . '" class="jiggly-toc-alias"></span>' . substr( $html, $i + 1 );
					break;
				} elseif ( $equals && ( '"' === $c || '\'' === $c ) ) {
					$quote  = $c;
					$equals = false;
				} elseif ( '=' === $c ) {
					$equals = true;
				} elseif ( false === strpos( " \t\r\n\f", $c ) ) {
					$equals = false;
				}
			}
		}
		return $html;
	}
}
