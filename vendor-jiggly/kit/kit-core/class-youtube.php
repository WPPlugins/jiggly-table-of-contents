<?php
/**
 * Privacy-enhanced YouTube facade shared by kit screens and plugins.
 *
 * @package Jiggly\Kit
 */

namespace Jiggly\Kit\V1;

defined( 'ABSPATH' ) || exit;

/** Click-to-load YouTube facade with no Google request before play. */
final class Youtube {
	/** Allowed YouTube video id characters. */
	const ID_CHARS = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789_-';

	/**
	 * Parse a supported YouTube id or URL.
	 *
	 * @param mixed $input Video id or URL.
	 * @return string Valid 11-character id or an empty string.
	 */
	public static function parse_id( $input ) {
		$input = is_scalar( $input ) ? trim( (string) $input ) : '';
		if ( self::valid_id( $input ) ) {
			return $input;
		}
		$parts = wp_parse_url( $input );
		if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) || ! in_array( strtolower( $parts['scheme'] ), array( 'http', 'https' ), true ) ) {
			return '';
		}
		$host = strtolower( $parts['host'] );
		$path = isset( $parts['path'] ) ? trim( $parts['path'], '/' ) : '';
		$id   = '';
		if ( in_array( $host, array( 'youtube.com', 'www.youtube.com', 'm.youtube.com' ), true ) ) {
			if ( 'watch' === $path ) {
				$query = array();
				parse_str( isset( $parts['query'] ) ? $parts['query'] : '', $query );
				$id = isset( $query['v'] ) && is_scalar( $query['v'] ) ? (string) $query['v'] : '';
			} elseif ( 0 === strpos( $path, 'embed/' ) ) {
				$id = substr( $path, 6 );
			} elseif ( 0 === strpos( $path, 'shorts/' ) ) {
				$id = substr( $path, 7 );
			}
		} elseif ( in_array( $host, array( 'youtu.be', 'www.youtu.be' ), true ) ) {
			$id = $path;
		} elseif ( in_array( $host, array( 'youtube-nocookie.com', 'www.youtube-nocookie.com' ), true ) && 0 === strpos( $path, 'embed/' ) ) {
			$id = substr( $path, 6 );
		}
		return self::valid_id( $id ) ? $id : '';
	}

	/**
	 * Whether a video config explicitly uses YouTube or has a valid YouTube URL.
	 *
	 * @param mixed $video Video config.
	 * @return bool
	 */
	public static function is_youtube( $video ) {
		return is_array( $video ) && ( array_key_exists( 'youtube', $video ) || ( isset( $video['url'] ) && '' !== self::parse_id( $video['url'] ) ) );
	}

	/**
	 * Build the privacy-enhanced embed URL used only after play.
	 *
	 * @param mixed $id   Video id.
	 * @param array $args Optional start time in seconds.
	 * @return string Empty when the id is invalid.
	 */
	public static function embed_url( $id, array $args = array() ) {
		$id = self::parse_id( $id );
		if ( '' === $id ) {
			return '';
		}
		$query = 'rel=0&modestbranding=1&playsinline=1&autoplay=1&cc_load_policy=0';
		if ( isset( $args['start'] ) && (int) $args['start'] > 0 ) {
			$query .= '&start=' . (int) $args['start'];
		}
		return 'https://www.youtube-nocookie.com/embed/' . rawurlencode( $id ) . '?' . $query;
	}

	/**
	 * Return facade HTML. The caller must call Youtube::enqueue().
	 *
	 * @param array $args Id, title, local poster URL, start time, class, and optional privacy_text (replaces the kit line).
	 * @return string Escaped facade HTML or an empty string for an invalid id.
	 */
	public static function render( array $args ) {
		$id = self::parse_id( isset( $args['id'] ) ? $args['id'] : '' );
		if ( '' === $id ) {
			return '';
		}
		$title  = isset( $args['title'] ) && '' !== trim( (string) $args['title'] ) ? (string) $args['title'] : __( 'Watch the video', 'jiggly-table-of-contents' );
		$start  = isset( $args['start'] ) ? max( 0, (int) $args['start'] ) : 0;
		$poster = isset( $args['poster'] ) && self::local_poster( $args['poster'] ) ? (string) $args['poster'] : '';
		$class  = 'jiggly-yt';
		foreach ( explode( ' ', isset( $args['class'] ) ? (string) $args['class'] : '' ) as $extra_class ) {
			$extra_class = sanitize_html_class( $extra_class );
			if ( '' !== $extra_class ) {
				$class .= ' ' . $extra_class;
			}
		}
		/* translators: %s: video title. */
		$label = sprintf( __( 'Play video: %s.', 'jiggly-table-of-contents' ), $title );
		$html  = '<div class="' . esc_attr( $class ) . '" data-jiggly-yt="' . esc_attr( $id ) . '" data-title="' . esc_attr( $title ) . '" data-start="' . esc_attr( $start ) . '" data-loaded="' . esc_attr__( 'Video loaded.', 'jiggly-table-of-contents' ) . '" data-sound="' . esc_attr__( 'Tap for sound', 'jiggly-table-of-contents' ) . '">';
		// 1.12.3: no aria-label. The name is this hidden text plus the visible privacy line, so the visible text stays in the accessible name (WCAG 2.5.3).
		$html .= '<button type="button" class="jiggly-yt-play"><span class="jiggly-yt-sr screen-reader-text">' . esc_html( $label ) . ' </span>';
		if ( '' !== $poster ) {
			$html .= '<img class="jiggly-yt-poster" src="' . esc_url( $poster ) . '" alt="" loading="lazy" decoding="async">';
		} else {
			$html .= '<span class="jiggly-yt-neutral" aria-hidden="true"></span>';
		}
		$html .= '<span class="jiggly-yt-glyph" aria-hidden="true"><svg viewBox="0 0 24 24" width="32" height="32" focusable="false"><path d="M8 5v14l11-7z" fill="currentColor"/></svg></span>';
		$html .= '<span class="jiggly-yt-privacy">' . ( isset( $args['privacy_text'] ) && '' !== trim( (string) $args['privacy_text'] ) ? esc_html( (string) $args['privacy_text'] ) : esc_html__( 'Plays from YouTube (privacy-enhanced mode) when you press play.', 'jiggly-table-of-contents' ) ) . '</span>';
		$html .= '</button></div>';
		return $html;
	}

	/** Register and enqueue the standalone facade assets. */
	public static function enqueue() {
		$version = class_exists( __NAMESPACE__ . '\\Kit', false ) ? Kit::version() : '1.13.30';
		wp_register_style( 'jiggly-kit-youtube', plugins_url( 'assets/kit-youtube.css', __FILE__ ), array(), $version );
		wp_register_script( 'jiggly-kit-youtube', plugins_url( 'assets/kit-youtube.js', __FILE__ ), array(), $version, true );
		wp_enqueue_style( 'jiggly-kit-youtube' );
		wp_enqueue_script( 'jiggly-kit-youtube' );
	}

	/** Validate an exact YouTube id without a regular expression. */
	private static function valid_id( $id ) {
		return is_string( $id ) && 11 === strlen( $id ) && 11 === strspn( $id, self::ID_CHARS );
	}

	/** Accept relative URLs and absolute URLs on the current site's host only. */
	public static function local_poster( $poster ) {
		$poster = is_scalar( $poster ) ? trim( (string) $poster ) : '';
		if ( '' === $poster ) {
			return false;
		}
		$host = wp_parse_url( $poster, PHP_URL_HOST );
		if ( null === $host || false === $host || '' === $host ) {
			return 0 === strpos( $poster, '/' );
		}
		$home_host = wp_parse_url( home_url( '/' ), PHP_URL_HOST );
		return is_string( $home_host ) && strtolower( $host ) === strtolower( $home_host );
	}
}
