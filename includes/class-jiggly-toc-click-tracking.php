<?php
/**
 * Privacy limited table of contents link click counters.
 *
 * @package Jiggly\TableOfContents
 */

defined( 'ABSPATH' ) || exit;

/**
 * Records aggregate click counts without visitor identifiers.
 */
class Jiggly_Toc_Click_Tracking {

	const OPTION           = 'jiggly_toc_click_counts';
	const NONCE_ACTION     = 'jiggly_toc_count_click';
	const MAX_ROWS         = 10000;
	const RATE_MAX         = 120;
	const RATE_POST_MAX    = 600;
	const MAX_ANCHOR_BYTES = 768;

	/** @var bool Whether the tracking script was enqueued this request. */
	protected static $enqueued = false;

	/** Register public and administrator actions. */
	public static function hooks() {
		add_action( 'wp_ajax_jiggly_toc_count_click', array( __CLASS__, 'receive' ) );
		add_action( 'wp_ajax_nopriv_jiggly_toc_count_click', array( __CLASS__, 'receive' ) );
		add_action( 'admin_post_jiggly_toc_clear_click_counts', array( __CLASS__, 'clear' ) );
	}

	/** Reset request state for tests. */
	public static function reset() {
		self::$enqueued = false;
	}

	/**
	 * Enqueue the same site click sender after a table of contents renders.
	 *
	 * @param int $post_id Current post id.
	 */
	public static function enqueue( $post_id ) {
		if ( self::$enqueued || ! jiggly_toc_get( 'count_link_clicks' ) || Jiggly_Toc_Frontend::is_amp() ) {
			return;
		}
		self::$enqueued = true;
		// A logged in user's nonce only verifies with the login cookie, and a protected post counts only when the
		// request carries the password cookie.
		$post         = get_post( (int) $post_id );
		$send_cookies = is_user_logged_in() || ( is_object( $post ) && ! empty( $post->post_password ) );
		wp_register_script(
			'jiggly-toc-click-tracking',
			JIGGLY_TOC_URL . 'assets/js/click-tracking.js',
			array(),
			JIGGLY_TOC_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_localize_script(
			'jiggly-toc-click-tracking',
			'jigglyTocClickTracking',
			array(
				'url'    => admin_url( 'admin-ajax.php' ),
				'action' => 'jiggly_toc_count_click',
				'postId' => (int) $post_id,
				'page'   => isset( $GLOBALS['page'] ) ? max( 1, min( 20, (int) $GLOBALS['page'] ) ) : 1,
				'nonce'  => wp_create_nonce( self::NONCE_ACTION ),
				'credentials' => $send_cookies ? 'same-origin' : 'omit',
			)
		);
		wp_enqueue_script( 'jiggly-toc-click-tracking' );
	}

	/** Receive one nonce-protected public click request. */
	public static function receive() {
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';
		if ( 'POST' !== strtoupper( $method ) ) {
			wp_send_json_error( array( 'message' => __( 'Method not allowed.', 'jiggly-table-of-contents' ) ), 405 );
			return;
		}
		$nonce = isset( $_POST['nonce'] ) && is_scalar( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
		if ( '' === $nonce || ! wp_verify_nonce( $nonce, self::NONCE_ACTION ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed.', 'jiggly-table-of-contents' ) ), 403 );
			return;
		}
		$post_id = isset( $_POST['post_id'] ) && is_scalar( $_POST['post_id'] ) ? absint( wp_unslash( $_POST['post_id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- The sanitized nonce is verified above.
		$anchor  = isset( $_POST['anchor'] ) && is_scalar( $_POST['anchor'] ) ? wp_unslash( (string) $_POST['anchor'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- The sanitized nonce is verified above, and record_click() runs sanitize_anchor() before use; core text sanitizers would break non-Latin anchors.
		$page    = isset( $_POST['page'] ) && is_scalar( $_POST['page'] ) ? max( 1, min( 20, absint( wp_unslash( $_POST['page'] ) ) ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- The sanitized nonce is verified above.
		$result  = self::record_click( $post_id, $anchor, null, true, $page );
		if ( true !== $result ) {
			$status = 'rate_limited' === $result ? 429 : 400;
			wp_send_json_error( array( 'message' => __( 'Request rejected.', 'jiggly-table-of-contents' ) ), $status );
			return;
		}
		wp_send_json_success();
	}

	/**
	 * Keep a decoded parser anchor intact while rejecting unsafe request characters.
	 *
	 * @param mixed $anchor Candidate anchor.
	 * @return string
	 */
	public static function sanitize_anchor( $anchor ) {
		if ( ! is_scalar( $anchor ) ) {
			return '';
		}
		$anchor = (string) $anchor;
		if ( '' === $anchor || strlen( $anchor ) > self::MAX_ANCHOR_BYTES ) {
			return '';
		}
		$valid_utf8 = function_exists( 'wp_check_invalid_utf8' ) ? wp_check_invalid_utf8( $anchor, true ) : ( false === wp_json_encode( $anchor ) ? '' : $anchor );
		if ( $valid_utf8 !== $anchor || false !== strpbrk( $anchor, "<>\"'" ) ) {
			return '';
		}
		$length = strlen( $anchor );
		for ( $index = 0; $index < $length; ++$index ) {
			$byte = ord( $anchor[ $index ] );
			if ( $byte <= 32 || 127 === $byte || ( 194 === $byte && $index + 1 < $length && ord( $anchor[ $index + 1 ] ) >= 128 && ord( $anchor[ $index + 1 ] ) <= 160 ) ) {
				return '';
			}
		}
		$unicode_spaces = array(
			"\xE1\x9A\x80",
			"\xE2\x80\x80",
			"\xE2\x80\x81",
			"\xE2\x80\x82",
			"\xE2\x80\x83",
			"\xE2\x80\x84",
			"\xE2\x80\x85",
			"\xE2\x80\x86",
			"\xE2\x80\x87",
			"\xE2\x80\x88",
			"\xE2\x80\x89",
			"\xE2\x80\x8A",
			"\xE2\x80\xA8",
			"\xE2\x80\xA9",
			"\xE2\x80\xAF",
			"\xE2\x81\x9F",
			"\xE3\x80\x80",
		);
		foreach ( $unicode_spaces as $space ) {
			if ( false !== strpos( $anchor, $space ) ) {
				return '';
			}
		}
		return $anchor;
	}

	/**
	 * Record one validated click.
	 *
	 * @param int         $post_id Post id.
	 * @param mixed       $anchor  Heading anchor.
	 * @param string|null $rendered Optional rendered markup for tests and integrations.
	 * @param bool        $rate_limit Whether to apply the public request limit.
	 * @param int         $page_number Split post page number.
	 * @return true|string True, or a short failure code.
	 */
	public static function record_click( $post_id, $anchor, $rendered = null, $rate_limit = true, $page_number = 1 ) {
		if ( ! jiggly_toc_get( 'count_link_clicks' ) ) {
			return 'disabled';
		}
		$post_id = absint( $post_id );
		$anchor  = self::sanitize_anchor( $anchor );
		$post    = $post_id ? get_post( $post_id ) : null;
		if ( ! is_object( $post ) || '' === $anchor ) {
			return 'invalid';
		}
		if ( function_exists( 'is_post_publicly_viewable' ) && ! is_post_publicly_viewable( $post ) ) {
			return 'invalid';
		}
		// A password protected post shows no headings to a visitor without the password, so none are confirmed here.
		if ( function_exists( 'post_password_required' ) && post_password_required( $post ) ) {
			return 'invalid';
		}
		// The anchor must belong to a real heading before anything about the click is stored, the rate limit included.
		$ids = null === $rendered ? self::post_heading_ids( $post_id, $post, $page_number ) : self::heading_ids( (string) $rendered );
		if ( ! self::id_listed( $anchor, $ids ) ) {
			return 'invalid';
		}
		if ( $rate_limit && ! self::within_rate_limit( $post_id, $anchor ) ) {
			return 'rate_limited';
		}

		$rows = get_option( self::OPTION, array() );
		$rows = is_array( $rows ) ? $rows : array();
		$key  = md5( $post_id . '|' . $anchor );
		$day  = (int) gmdate( 'Ymd', function_exists( 'current_time' ) ? (int) current_time( 'timestamp', true ) : time() );
		if ( isset( $rows[ $key ] ) && is_array( $rows[ $key ] ) ) {
			$rows[ $key ]['clicks']   = min( PHP_INT_MAX, max( 0, (int) $rows[ $key ]['clicks'] ) + 1 );
			$rows[ $key ]['last_day'] = $day;
		} else {
			if ( count( $rows ) >= self::MAX_ROWS ) {
				uasort(
					$rows,
					function ( $a, $b ) {
						return (int) $a['last_day'] <=> (int) $b['last_day'];
					}
				);
				array_shift( $rows );
			}
			$rows[ $key ] = array(
				'post_id'  => $post_id,
				'anchor'   => $anchor,
				'clicks'   => 1,
				'last_day' => $day,
			);
		}
		update_option( self::OPTION, $rows, false );
		return true;
	}

	/**
	 * Confirm that the anchor belongs to a heading in the rendered post.
	 *
	 * @param string $anchor   Sanitized anchor.
	 * @param string $rendered Rendered post markup.
	 * @return bool
	 */
	public static function anchor_exists( $anchor, $rendered ) {
		return self::id_listed( $anchor, self::heading_ids( $rendered ) );
	}

	/**
	 * Heading ids of a post, rendered at most once an hour and again after the post or the anchor settings change.
	 *
	 * One transient per publicly viewable post, so a flood of made up anchors does not render the post every time
	 * and storage does not grow with the number of anchors tried.
	 *
	 * @param int    $post_id Post id.
	 * @param object $post    Post object.
	 * @param int    $page_number Split post page number.
	 * @return string[]
	 */
	protected static function post_heading_ids( $post_id, $post, $page_number ) {
		$content = isset( $post->post_content ) ? (string) $post->post_content : '';
		$split_content = 0 === strpos( $content, '<!--nextpage-->' ) ? substr( $content, strlen( '<!--nextpage-->' ) ) : $content;
		$page_count    = min( 20, count( explode( '<!--nextpage-->', $split_content ) ) );
		$page_number   = max( 1, min( $page_count, (int) $page_number ) );
		$combine       = (bool) jiggly_toc_get( 'combine_pages' );
		$page_numbers  = $combine ? range( 1, $page_count ) : array( $page_number );
		$version = md5(
			implode(
				'|',
				array(
					isset( $post->post_modified_gmt ) ? (string) $post->post_modified_gmt : '',
					md5( $content ),
					(string) jiggly_toc_get( 'anchor_format' ),
					(int) jiggly_toc_get( 'lowercase_ids' ),
					(string) jiggly_toc_get( 'exclude_classes' ),
					(string) jiggly_toc_get( 'exclude_ids' ),
					(string) jiggly_toc_get( 'anchor_prefix' ),
					(string) get_post_meta( $post_id, '_jiggly_toc_levels', true ),
					(string) get_post_meta( $post_id, '_jiggly_toc_exclude', true ),
					(int) $combine,
					JIGGLY_TOC_VERSION,
				)
			)
		);
		$key     = 'jiggly_toc_click_ids_' . (int) $post_id;
		$cached  = get_transient( $key );
		$cached_ids = is_array( $cached ) && isset( $cached['version'], $cached['ids'] ) && $version === $cached['version'] && is_array( $cached['ids'] ) ? $cached['ids'] : array();
		$ids         = array();
		$changed     = false;
		foreach ( $page_numbers as $number ) {
			// A combined list reads the other pages as saved, so its entries depend on the displayed page too.
			$slot = $combine ? $page_number . ':' . $number : $number;
			if ( ! isset( $cached_ids[ $slot ] ) || ! is_array( $cached_ids[ $slot ] ) ) {
				$changed = true;
				$source = is_callable( array( 'Jiggly_Toc_Frontend', 'post_page_content' ) ) ? Jiggly_Toc_Frontend::post_page_content( $post, $number ) : $content;
				$rendered = '' === $source ? '' : ( $number === $page_number ? apply_filters( 'the_content', $source ) : Jiggly_Toc_Parser::saved_html( $source ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- This is the WordPress core content filter.
				$result = self::heading_result( (string) $rendered );
				if ( is_callable( array( 'Jiggly_Toc_Frontend', 'post_anchor_overrides' ) ) && is_callable( array( 'Jiggly_Toc_Frontend', 'apply_block_anchor_edits' ) ) ) {
					$overrides = Jiggly_Toc_Frontend::post_anchor_overrides( $post, false, $number );
					$result = Jiggly_Toc_Frontend::apply_block_anchor_edits( $result, is_array( $overrides ) ? $overrides : array() );
				}
				$cached_ids[ $slot ] = array_values( array_filter( array_map( 'strval', array_column( $result['headings'], 'id' ) ) ) );
			}
			$ids = array_merge( $ids, $cached_ids[ $slot ] );
		}
		if ( $changed ) {
			set_transient(
				$key,
				array(
					'version' => $version,
					'ids'     => $cached_ids,
				),
				HOUR_IN_SECONDS
			);
		}
		return array_values( array_unique( $ids ) );
	}

	/**
	 * Whether an anchor matches one of the heading ids, encoded or decoded.
	 *
	 * @param string   $anchor Sanitized anchor.
	 * @param string[] $ids    Heading ids.
	 * @return bool
	 */
	protected static function id_listed( $anchor, array $ids ) {
		foreach ( $ids as $id ) {
			$id = (string) $id;
			if ( hash_equals( $anchor, $id ) || hash_equals( $anchor, rawurldecode( $id ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Parse the heading ids out of rendered post markup.
	 *
	 * @param string $rendered Rendered post markup.
	 * @return string[]
	 */
	protected static function heading_ids( $rendered ) {
		$result = self::heading_result( $rendered );
		$ids    = array();
		foreach ( $result['headings'] as $heading ) {
			$id = isset( $heading['id'] ) ? (string) $heading['id'] : '';
			if ( '' !== $id ) {
				$ids[] = $id;
			}
		}
		return $ids;
	}

	/** Parse rendered headings into the same result shape used by custom anchor edits. */
	protected static function heading_result( $rendered ) {
		$opts = array(
			'levels'        => array( 1, 2, 3, 4, 5, 6 ),
			'classes'       => Jiggly_Toc_Parser::class_list( (string) jiggly_toc_get( 'exclude_classes' ) ),
			'rules'         => array(),
			'min'           => 1,
			'anchor'        => '',
			'anchor_format' => (string) jiggly_toc_get( 'anchor_format' ),
			'lowercase'     => (bool) jiggly_toc_get( 'lowercase_ids' ),
		);
		return Jiggly_Toc_Parser::process( $rendered, $opts );
	}

	/**
	 * Limit an anchor to 120 requests and its post to 600 requests in each minute.
	 *
	 * One transient per post holds both counts, so storage does not grow with the number of anchors or minutes.
	 * Only anchors that belong to a real heading reach this method.
	 */
	protected static function within_rate_limit( $post_id, $anchor ) {
		$minute = (int) floor( time() / 60 );
		$key    = 'jiggly_toc_click_rate_' . md5( (string) $post_id );
		$state  = get_transient( $key );
		if ( ! is_array( $state ) || ! isset( $state['minute'], $state['total'], $state['anchors'] ) || $minute !== $state['minute'] || ! is_array( $state['anchors'] ) ) {
			$state = array(
				'minute'  => $minute,
				'total'   => 0,
				'anchors' => array(),
			);
		}
		$anchor_key   = md5( $anchor );
		$anchor_count = isset( $state['anchors'][ $anchor_key ] ) ? (int) $state['anchors'][ $anchor_key ] : 0;
		if ( $state['total'] >= self::RATE_POST_MAX || $anchor_count >= self::RATE_MAX ) {
			return false;
		}
		++$state['total'];
		$state['anchors'][ $anchor_key ] = $anchor_count + 1;
		set_transient( $key, $state, 70 );
		return true;
	}

	/** Return the top 50 aggregate rows for the administrator table. */
	public static function top_rows() {
		$rows = get_option( self::OPTION, array() );
		$rows = is_array( $rows ) ? array_values( array_filter( $rows, 'is_array' ) ) : array();
		usort(
			$rows,
			function ( $a, $b ) {
				$click_order = (int) $b['clicks'] <=> (int) $a['clicks'];
				return 0 !== $click_order ? $click_order : (int) $b['last_day'] <=> (int) $a['last_day'];
			}
		);
		return array_slice( $rows, 0, 50 );
	}

	/** Render the read-only click count table and clear button. */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$rows = self::top_rows();
		echo '<div class="jiggly-toc-click-counts">';
		if ( empty( $rows ) ) {
			echo '<p>' . esc_html__( 'No link clicks have been counted.', 'jiggly-table-of-contents' ) . '</p>';
		} else {
			echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Post', 'jiggly-table-of-contents' ) . '</th><th>' . esc_html__( 'Anchor', 'jiggly-table-of-contents' ) . '</th><th>' . esc_html__( 'Clicks', 'jiggly-table-of-contents' ) . '</th><th>' . esc_html__( 'Last day', 'jiggly-table-of-contents' ) . '</th></tr></thead><tbody>';
			foreach ( $rows as $row ) {
				$post_id = isset( $row['post_id'] ) ? absint( $row['post_id'] ) : 0;
				$day     = isset( $row['last_day'] ) ? str_pad( (string) absint( $row['last_day'] ), 8, '0', STR_PAD_LEFT ) : '';
				$day     = 8 === strlen( $day ) ? substr( $day, 0, 4 ) . '-' . substr( $day, 4, 2 ) . '-' . substr( $day, 6, 2 ) : '';
				echo '<tr><td>' . esc_html( get_the_title( $post_id ) ) . '</td><td><code>' . esc_html( isset( $row['anchor'] ) ? (string) $row['anchor'] : '' ) . '</code></td><td>' . esc_html( number_format_i18n( isset( $row['clicks'] ) ? absint( $row['clicks'] ) : 0 ) ) . '</td><td>' . esc_html( $day ) . '</td></tr>';
			}
			echo '</tbody></table>';
		}
		echo '<p><button type="submit" class="button" name="action" value="jiggly_toc_clear_click_counts" formaction="' . esc_url( admin_url( 'admin-post.php' ) ) . '" formmethod="post">' . esc_html__( 'Clear counts', 'jiggly-table-of-contents' ) . '</button></p>';
		wp_nonce_field( 'jiggly_toc_clear_click_counts', 'jiggly_toc_click_counts_nonce' );
		echo '</div>';
	}

	/** The custom settings row stores no value. */
	public static function sanitize_row() {
		return '';
	}

	/** Clear all aggregate counters after administrator authorization. */
	public static function clear() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to clear click counts.', 'jiggly-table-of-contents' ), '', array( 'response' => 403 ) );
		}
		$nonce = isset( $_POST['jiggly_toc_click_counts_nonce'] ) && is_scalar( $_POST['jiggly_toc_click_counts_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['jiggly_toc_click_counts_nonce'] ) ) : '';
		if ( '' === $nonce || ! wp_verify_nonce( $nonce, 'jiggly_toc_clear_click_counts' ) ) {
			wp_die( esc_html__( 'Security check failed. Please try again.', 'jiggly-table-of-contents' ), '', array( 'response' => 403 ) );
		}
		delete_option( self::OPTION );
		$return = wp_get_referer();
		wp_safe_redirect( $return ? $return : admin_url( 'admin.php' ) );
		exit;
	}
}
