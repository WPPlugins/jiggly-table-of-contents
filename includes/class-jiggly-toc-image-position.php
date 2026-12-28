<?php
/**
 * Finds where the first image of a post ends, for the "after the first image" placement.
 *
 * Loaded only when that placement is used, after WordPress has its HTML API.
 *
 * @package Jiggly\TableOfContents
 */

defined( 'ABSPATH' ) || exit;

/**
 * A tag processor that can tell where the current tag ends.
 */
class Jiggly_Toc_Image_Position extends WP_HTML_Tag_Processor {

	/** Elements that hold an image and its caption or its neighbors. The list never goes inside them. */
	const HOLDERS = array( 'FIGURE', 'PICTURE', 'A', 'BUTTON', 'P', 'UL', 'OL', 'DL', 'TABLE', 'H1', 'H2', 'H3', 'H4', 'H5', 'H6' );

	/** Blocks and wrappers of any element that own their image, known by class. */
	const HOLDER_CLASSES = array( 'wp-caption', 'gallery', 'wp-block-cover', 'wp-block-media-text' );

	/** Elements that never have a closing tag. */
	const VOIDS = array( 'AREA', 'BASE', 'BR', 'COL', 'EMBED', 'HR', 'IMG', 'INPUT', 'LINK', 'META', 'SOURCE', 'TRACK', 'WBR' );

	/**
	 * Byte position just after the current tag.
	 *
	 * @return int|null
	 */
	protected function tag_end() {
		if ( ! $this->set_bookmark( 'jiggly-toc-here' ) ) {
			return null;
		}
		$span = $this->bookmarks['jiggly-toc-here'];
		$this->release_bookmark( 'jiggly-toc-here' );
		return $span->start + $span->length;
	}

	/**
	 * Byte position after the first content image (or a later one), or after the outermost element that holds it.
	 *
	 * @param string $html  Content HTML.
	 * @param int    $count Which content image, 1 for the first.
	 * @return int|null Null when there are fewer images than that.
	 */
	public static function after_first_image( $html, $count = 1 ) {
		$seen   = 0;
		$p      = new self( (string) $html );
		$stack  = array();
		$holder = -1;
		$image  = null;
		while ( $p->next_tag( array( 'tag_closers' => 'visit' ) ) ) {
			$tag = (string) $p->get_tag();
			if ( $p->is_tag_closer() ) {
				for ( $i = count( $stack ) - 1; $i >= 0; --$i ) {
					if ( $tag !== $stack[ $i ]['tag'] ) {
						continue;
					}
					if ( $holder >= 0 && $i <= $holder ) {
						return $p->tag_end();
					}
					$stack = array_slice( $stack, 0, $i );
					break;
				}
				continue;
			}
			$class = ' ' . (string) $p->get_attribute( 'class' ) . ' ';
			// Emoji are drawn as images but are part of the text.
			if ( null === $image && 'IMG' === $tag && false === strpos( $class, ' wp-smiley ' ) && false === strpos( $class, ' emoji ' ) ) {
				if ( ++$seen < $count ) {
					continue;
				}
				$image = $p->tag_end();
				foreach ( $stack as $i => $open ) {
					if ( $open['holds'] ) {
						$holder = $i;
						break;
					}
				}
				if ( $holder < 0 ) {
					return $image;
				}
				continue;
			}
			if ( in_array( $tag, self::VOIDS, true ) ) {
				continue;
			}
			$holds   = in_array( $tag, self::HOLDERS, true );
			foreach ( self::HOLDER_CLASSES as $holder_class ) {
				$holds = $holds || false !== strpos( $class, ' ' . $holder_class . ' ' );
			}
			$stack[] = array(
				'tag'   => $tag,
				'holds' => $holds,
			);
		}
		// A holder that is never closed: keep the list right after the image itself.
		return $image;
	}
}
