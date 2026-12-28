<?php
/**
 * Anchor formats that keep heading links from other table of contents plugins working.
 *
 * @package Jiggly\TableOfContents
 */

defined( 'ABSPATH' ) || exit;

/**
 * Builds anchor ids the way Easy Table of Contents and LuckyWP Table of Contents build them.
 * The editor preview port in blocks/table-of-contents/slug.js follows the same steps.
 */
class Jiggly_Toc_Legacy_Anchors {

	const FORMATS = array( 'ezt_underscore', 'ezt_hyphen', 'lwp_underscore', 'lwp_hyphen', 'lwp_native', 'lwp_native_hyphen', 'lwp_counter' );

	/** Whether a format is one of these. */
	public static function is_format( $format ) {
		return is_string( $format ) && in_array( $format, self::FORMATS, true );
	}

	/** Whether a format is a LuckyWP one. These number every heading and repeat ids as id1, id2. */
	public static function is_lucky( $format ) {
		return self::is_format( $format ) && 0 === strpos( $format, 'lwp_' );
	}

	/**
	 * Anchor for one heading, before duplicates are numbered.
	 *
	 * @param string $text      Plain heading text.
	 * @param string $format    One of FORMATS.
	 * @param bool   $lowercase Lowercase the anchor.
	 * @param int    $number    Position of the heading among all headings with text, used by the counter format.
	 * @return string
	 */
	public static function slug( $text, $format, $lowercase, $number = 1 ) {
		if ( 'lwp_counter' === $format ) {
			return 'lwptoc' . max( 1, (int) $number );
		}
		if ( self::is_lucky( $format ) ) {
			return self::lucky( (string) $text, 0 === strpos( $format, 'lwp_native' ), $lowercase, '_hyphen' === substr( $format, -7 ) );
		}
		return self::easy( (string) $text, $lowercase, 'ezt_hyphen' === $format );
	}

	/**
	 * Make an id unique the way the source plugin numbers repeats, and record it.
	 *
	 * @param string $slug   Candidate.
	 * @param string $format One of FORMATS.
	 * @param array  $used   Used ids set (by reference).
	 * @return string
	 */
	public static function unique( $slug, $format, array &$used ) {
		$lucky = self::is_lucky( $format );
		$id    = $slug;
		$n     = $lucky ? 1 : 2;
		while ( isset( $used[ $id ] ) ) {
			$id = $slug . ( $lucky ? '' : '-' ) . $n;
			++$n;
		}
		$used[ $id ] = true;
		return $id;
	}

	/** Easy Table of Contents: underscores, punctuation removed, other bytes percent encoded. */
	protected static function easy( $text, $lowercase, $hyphenate ) {
		$text = trim( wp_strip_all_tags( $text ) );
		$text = function_exists( 'remove_accents' ) ? remove_accents( $text ) : $text;
		$text = str_replace( array( '&', "\xC2\xA0" ), ' ', $text );
		$text = str_replace( "\xC2\xAD", '', $text );
		$text = str_replace( array_map( 'chr', array_merge( range( 0, 31 ), array( 127 ) ) ), '', $text );
		$text = str_replace( array( '*', '\'', '(', ')', ';', '@', '=', '+', '$', ',', '/', '?', '#', '[', ']', '%', '{', '}', '|', '\\', '^', '~', '`', '.', '!', "\xE2\x80\x99" ), '', $text );
		$text = str_replace( array( ':', ' ' ), '_', $text );
		$text = rtrim( self::single( self::single( $text, '-' ), '_' ), '-_' );
		// Every byte outside the characters a link may carry unchanged is percent encoded.
		$plain   = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ_.!~*\'();,/?:@&=+$#-';
		$encoded = '';
		for ( $i = 0, $length = strlen( $text ); $i < $length; ++$i ) {
			$encoded .= false !== strpos( $plain, $text[ $i ] ) ? $text[ $i ] : sprintf( '%%%02X', ord( $text[ $i ] ) );
		}
		$text = $encoded;
		if ( $lowercase ) {
			$text = strtolower( $text );
		}
		if ( '' === $text ) {
			$text = 'i';
		}
		if ( $hyphenate ) {
			$text = self::single( str_replace( '_', '-', $text ), '-' );
		}
		return $text;
	}

	/** Reduce every run of one character to a single one. */
	protected static function single( $text, $character ) {
		while ( false !== strpos( $text, $character . $character ) ) {
			$text = str_replace( $character . $character, $character, $text );
		}
		return $text;
	}

	/** Keep only ASCII letters, digits, hyphens, underscores and spaces. */
	protected static function ascii_only( $text ) {
		$allowed = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ-_ ';
		$out     = '';
		for ( $i = 0, $length = strlen( $text ); $i < $length; ++$i ) {
			if ( false !== strpos( $allowed, $text[ $i ] ) ) {
				$out .= $text[ $i ];
			}
		}
		return $out;
	}

	/** LuckyWP Table of Contents: underscores, either romanized or in the heading's own letters. */
	protected static function lucky( $text, $native, $lowercase, $hyphenate ) {
		if ( $native ) {
			$text  = str_replace( '\'', '_039', $text );
			$text  = str_replace( array( '&', "\xC2\xA0", '#', chr( 13 ), chr( 10 ), ':' ), '_', $text );
			$clean = preg_replace( '/[^\p{L}\p{M}\p{Nd}\-_ ]+/u', '', $text );
			$text  = null === $clean ? self::ascii_only( $text ) : $clean;
		} else {
			$latin = function_exists( 'transliterator_transliterate' ) ? transliterator_transliterate( 'Any-Latin; Latin-ASCII;', $text ) : false;
			if ( ! is_string( $latin ) ) {
				$latin = function_exists( 'remove_accents' ) ? remove_accents( $text ) : $text;
			}
			$text = self::ascii_only( $latin );
		}
		$text = str_replace( ' ', '_', trim( self::single( $text, ' ' ) ) );
		$text = trim( self::single( $text, '_' ), '-_' );
		if ( $lowercase ) {
			$text = function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
		}
		if ( $hyphenate ) {
			$text = self::single( str_replace( '_', '-', $text ), '-' );
		}
		return '' === $text ? 'lwptoc' : $text;
	}
}
