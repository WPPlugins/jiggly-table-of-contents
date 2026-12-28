<?php
/**
 * Server rendered sitemap shortcode.
 *
 * @package Jiggly\TableOfContents
 */

defined( 'ABSPATH' ) || exit;

/**
 * Build and cache the [jiggly_toc_sitemap] page list.
 */
class Jiggly_Toc_Sitemap {

	const CACHE_VERSION_OPTION = 'jiggly_toc_sitemap_cache_version';

	/** Register cache invalidation hooks. */
	public static function hooks() {
		add_action( 'save_post', array( __CLASS__, 'invalidate' ) );
		add_action( 'deleted_post', array( __CLASS__, 'invalidate' ) );
		add_action( 'transition_post_status', array( __CLASS__, 'invalidate' ) );
	}

	/** Register the shortcode. */
	public static function register() {
		add_shortcode( 'jiggly_toc_sitemap', array( __CLASS__, 'render' ) );
	}

	/** Advance the cache generation after post changes. */
	public static function invalidate() {
		$version = max( 1, (int) get_option( self::CACHE_VERSION_OPTION, 1 ) );
		update_option( self::CACHE_VERSION_OPTION, $version + 1, false );
	}

	/**
	 * Normalize shortcode attributes.
	 *
	 * @param array|string $atts Raw attributes.
	 * @return array
	 */
	public static function sanitize_atts( $atts ) {
		$atts = shortcode_atts(
			array(
				'post_type' => 'page',
				'depth'     => '0',
				'orderby'   => 'title',
				'exclude'   => '', // phpcs:ignore -- Shortcode attribute name only; excluded IDs are filtered in PHP, not in the query.
				'show_date' => '0',
			),
			is_array( $atts ) ? $atts : array(),
			'jiggly_toc_sitemap'
		);

		$public = get_post_types( array( 'public' => true ), 'names' );
		$types  = array();
		foreach ( (array) $public as $key => $value ) {
			$types[] = is_string( $key ) && ! is_numeric( $key ) ? $key : (string) $value;
		}
		$post_type = sanitize_key( is_scalar( $atts['post_type'] ) ? (string) $atts['post_type'] : '' );
		if ( 'attachment' === $post_type || ! in_array( $post_type, $types, true ) ) {
			$post_type = 'page';
		}
		$orderby = is_scalar( $atts['orderby'] ) ? (string) $atts['orderby'] : '';
		$orderby = in_array( $orderby, array( 'title', 'date', 'menu_order' ), true ) ? $orderby : 'title';
		$exclude = array();
		foreach ( explode( ',', is_scalar( $atts['exclude'] ) ? (string) $atts['exclude'] : '' ) as $id ) {
			$id = absint( trim( $id ) );
			if ( $id > 0 ) {
				$exclude[] = $id;
			}
		}

		return array(
			'post_type' => $post_type,
			'depth'     => max( 0, min( 5, (int) $atts['depth'] ) ),
			'orderby'   => $orderby,
			'skip_ids'  => array_values( array_unique( $exclude ) ),
			'show_date' => '1' === (string) $atts['show_date'] ? 1 : 0,
		);
	}

	/**
	 * Render the sitemap.
	 *
	 * @param array|string $atts Shortcode attributes.
	 * @return string
	 */
	public static function render( $atts ) {
		$atts    = self::sanitize_atts( $atts );
		$version = max( 1, (int) get_option( self::CACHE_VERSION_OPTION, 1 ) );
		$key     = 'jiggly_toc_sitemap_' . md5( wp_json_encode( array( $version, $atts ) ) );
		$cached  = get_transient( $key );
		if ( is_string( $cached ) ) {
			return $cached;
		}

		$query = new WP_Query(
			array(
				'post_type'           => $atts['post_type'],
				'post_status'         => 'publish',
				'has_password'        => false,
				'posts_per_page'      => 500,
				'orderby'             => $atts['orderby'],
				'order'               => 'ASC',
				'ignore_sticky_posts' => true,
				'no_found_rows'       => true,
			)
		);
		$posts = array();
		foreach ( (array) $query->posts as $post ) {
			if ( is_object( $post ) && ! in_array( (int) $post->ID, $atts['skip_ids'], true ) && self::is_visible( $post ) ) {
				$posts[ (int) $post->ID ] = $post;
				if ( 500 === count( $posts ) ) {
					break;
				}
			}
		}

		$children = array();
		foreach ( $posts as $id => $post ) {
			$parent = isset( $post->post_parent ) ? (int) $post->post_parent : 0;
			$parent = isset( $posts[ $parent ] ) ? $parent : 0;
			$children[ $parent ][] = $id;
		}
		$html = '<nav class="jiggly-toc-sitemap" aria-label="' . esc_attr__( 'Sitemap', 'jiggly-table-of-contents' ) . '">';
		$html .= self::list_html( 0, $children, $posts, $atts, 1 );
		$html .= '</nav>';
		set_transient( $key, $html, DAY_IN_SECONDS );
		return $html;
	}

	/** Determine whether a published query result is safe to list. */
	protected static function is_visible( $post ) {
		if ( 'publish' !== ( isset( $post->post_status ) ? $post->post_status : '' ) || ! empty( $post->post_password ) ) {
			return false;
		}
		$yoast = get_post_meta( $post->ID, '_yoast_wpseo_meta-robots-noindex', true );
		$rank  = get_post_meta( $post->ID, 'rank_math_robots', true );
		$aio   = get_post_meta( $post->ID, '_aioseo_posts_robots_noindex', true );
		$rank_text = is_scalar( $rank ) ? strtolower( (string) $rank ) : '';
		return '1' !== (string) $yoast && 'on' !== (string) $yoast
			&& ! ( is_array( $rank ) && in_array( 'noindex', $rank, true ) )
			&& false === strpos( $rank_text, 'noindex' )
			&& empty( $aio );
	}

	/** Render one nested list level. */
	protected static function list_html( $parent, array $children, array $posts, array $atts, $level ) {
		if ( empty( $children[ $parent ] ) || ( $atts['depth'] > 0 && $level > $atts['depth'] ) ) {
			return '';
		}
		$html = '<ul class="jiggly-toc-sitemap__list">';
		foreach ( $children[ $parent ] as $id ) {
			$post  = $posts[ $id ];
			$title = isset( $post->post_title ) ? $post->post_title : get_the_title( $id );
			$html .= '<li class="jiggly-toc-sitemap__item"><a href="' . esc_url( get_permalink( $id ) ) . '">' . esc_html( $title ) . '</a>';
			if ( $atts['show_date'] && ! empty( $post->post_date ) ) {
				$html .= ' <time datetime="' . esc_attr( mysql2date( 'c', $post->post_date, false ) ) . '">' . esc_html( mysql2date( get_option( 'date_format', 'F j, Y' ), $post->post_date, false ) ) . '</time>';
			}
			$html .= self::list_html( $id, $children, $posts, $atts, $level + 1 ) . '</li>';
		}
		return $html . '</ul>';
	}
}
