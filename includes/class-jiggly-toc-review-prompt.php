<?php
/**
 * Polite review prompt for Jiggly Table of Contents.
 *
 * @package Jiggly\TableOfContents
 */

defined( 'ABSPATH' ) || exit;

/**
 * Counts a few successful front end displays and shows one dismissible admin notice.
 */
class Jiggly_TOC_Review_Prompt {

	const OPTION_STATE   = 'jiggly_toc_review_state';
	const PAGE_SLUG      = 'jiggly-table-of-contents';
	const NONCE_DISMISS  = 'jiggly_toc_review_dismiss';
	const NONCE_REVIEW   = 'jiggly_toc_review_visit';
	const REVIEW_URL     = 'https://wordpress.org/support/plugin/jiggly-table-of-contents/reviews/#new-post';
	const REQUIRED_DAYS  = 14;
	const REQUIRED_PAGES = 3;

	/** @var bool Whether a table of contents was already counted during this request. */
	protected static $counted = false;

	/**
	 * Register activation and admin hooks.
	 */
	public static function hooks() {
		add_action( 'activated_plugin', array( __CLASS__, 'on_activated_plugin' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
		add_action( 'admin_post_jiggly_toc_review_dismiss', array( __CLASS__, 'handle_dismiss' ) );
		add_action( 'admin_post_jiggly_toc_review_visit', array( __CLASS__, 'handle_review' ) );
	}

	/**
	 * Initialize state when this plugin is activated.
	 *
	 * @param string $plugin Plugin basename.
	 */
	public static function on_activated_plugin( $plugin ) {
		if ( defined( 'JIGGLY_TOC_FILE' ) && function_exists( 'plugin_basename' ) && plugin_basename( JIGGLY_TOC_FILE ) === $plugin ) {
			self::on_activate();
		}
	}

	/**
	 * Store the activation timestamp without autoloading the option.
	 */
	public static function on_activate() {
		if ( false === get_option( self::OPTION_STATE, false ) ) {
			update_option(
				self::OPTION_STATE,
				array(
					'activated_at' => time(),
					'pages_shown'  => 0,
					'dismissed'    => false,
				),
				false
			);
		}
	}

	/**
	 * Read and normalize prompt state, setting the activation timestamp on the first read.
	 *
	 * @return array{activated_at:int,pages_shown:int,dismissed:bool}
	 */
	public static function get_state() {
		$stored = get_option( self::OPTION_STATE, false );
		$state  = is_array( $stored ) ? $stored : array();
		$write  = ! isset( $state['activated_at'] ) || (int) $state['activated_at'] <= 0;
		$state  = array(
			'activated_at' => $write ? time() : (int) $state['activated_at'],
			'pages_shown'  => isset( $state['pages_shown'] ) ? max( 0, min( self::REQUIRED_PAGES, (int) $state['pages_shown'] ) ) : 0,
			'dismissed'    => isset( $state['dismissed'] ) && true === $state['dismissed'],
		);
		if ( $write ) {
			update_option( self::OPTION_STATE, $state, false );
		}
		return $state;
	}

	/**
	 * Count one real front end request after a table of contents renders.
	 */
	public static function record_render() {
		if ( self::$counted || is_admin() || wp_doing_ajax() || is_feed() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || Jiggly_Toc_Frontend::is_amp() ) {
			return;
		}
		self::$counted = true;
		$state         = self::get_state();
		if ( $state['pages_shown'] >= self::REQUIRED_PAGES ) {
			return;
		}
		++$state['pages_shown'];
		update_option( self::OPTION_STATE, $state, false );
	}

	/**
	 * Reset the request counter for isolated tests.
	 */
	public static function reset_request() {
		self::$counted = false;
	}

	/**
	 * Return whether WordPress core already knows this plugin from WordPress.org.
	 *
	 * The reviews page does not exist before the directory lists the plugin. This reads the
	 * update data core has already stored, so it makes no request of its own.
	 *
	 * @return bool
	 */
	public static function is_listed_on_wporg() {
		$updates = get_site_transient( 'update_plugins' );
		if ( ! is_object( $updates ) || ! defined( 'JIGGLY_TOC_FILE' ) ) {
			return false;
		}
		$basename = plugin_basename( JIGGLY_TOC_FILE );
		foreach ( array( 'response', 'no_update' ) as $group ) {
			if ( ! isset( $updates->$group ) || ! is_array( $updates->$group ) || ! isset( $updates->{$group}[ $basename ] ) ) {
				continue;
			}
			$entry = (array) $updates->{$group}[ $basename ];
			if ( isset( $entry['id'] ) && is_string( $entry['id'] ) && 0 === strpos( $entry['id'], 'w.org/plugins/' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Return whether the prompt is eligible on the current screen.
	 *
	 * @return bool
	 */
	public static function should_show() {
		if ( ! is_admin() || ( function_exists( 'is_network_admin' ) && is_network_admin() ) || ! current_user_can( 'manage_options' ) ) {
			return false;
		}
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only settings screen routing check.
		if ( self::PAGE_SLUG !== $page ) {
			return false;
		}
		// One prompt at a time: the review waits while the setup notice is showing.
		if ( class_exists( 'Jiggly_Toc_Wizard', false ) && Jiggly_Toc_Wizard::is_pending() ) {
			return false;
		}
		$state = self::get_state();
		return ! $state['dismissed']
			&& time() - $state['activated_at'] >= self::REQUIRED_DAYS * DAY_IN_SECONDS
			&& $state['pages_shown'] >= self::REQUIRED_PAGES
			&& self::is_listed_on_wporg();
	}

	/**
	 * Return a nonce-protected admin action URL.
	 *
	 * @param bool $review Whether the action should continue to WordPress.org.
	 * @return string
	 */
	public static function action_url( $review = false ) {
		$action = $review ? 'jiggly_toc_review_visit' : 'jiggly_toc_review_dismiss';
		$nonce  = $review ? self::NONCE_REVIEW : self::NONCE_DISMISS;
		return wp_nonce_url( admin_url( 'admin-post.php?action=' . $action ), $nonce );
	}

	/**
	 * Render the eligible settings-page notice.
	 */
	public static function notice() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( is_object( $screen ) && isset( $screen->id ) && 'jiggly_page_jiggly-table-of-contents' !== $screen->id ) {
			return;
		}
		if ( ! self::should_show() ) {
			return;
		}
		echo '<div class="notice notice-info inline jiggly-toc-review-notice"><p>';
		echo esc_html__( 'Does Jiggly Table of Contents help? A short review helps others find it.', 'jiggly-table-of-contents' ) . ' ';
		echo '<a class="button button-primary" href="' . esc_url( self::action_url( true ) ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Review on WordPress.org', 'jiggly-table-of-contents' ) . '</a> ';
		echo '<a class="button button-secondary" href="' . esc_url( self::action_url( false ) ) . '">' . esc_html__( 'Dismiss', 'jiggly-table-of-contents' ) . '</a>';
		echo '</p></div>';
	}

	/**
	 * Validate an action and persist dismissal.
	 *
	 * @param string $nonce  Nonce value.
	 * @param bool   $review Whether the action continues to WordPress.org.
	 * @return string|WP_Error Redirect URL or refusal.
	 */
	public static function process_action( $nonce, $review = false ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return new WP_Error( 'jiggly_toc_cap', __( 'You do not have permission to dismiss this notice.', 'jiggly-table-of-contents' ) );
		}
		$action = $review ? self::NONCE_REVIEW : self::NONCE_DISMISS;
		$nonce = sanitize_text_field( wp_unslash( (string) $nonce ) );
		if ( ! wp_verify_nonce( $nonce, $action ) ) {
			return new WP_Error( 'jiggly_toc_nonce', __( 'Security check failed. Please try again.', 'jiggly-table-of-contents' ) );
		}
		$state              = self::get_state();
		$state['dismissed'] = true;
		update_option( self::OPTION_STATE, $state, false );
		if ( $review ) {
			return self::REVIEW_URL;
		}
		$referer = function_exists( 'wp_get_referer' ) ? wp_get_referer() : false;
		return $referer ? $referer : admin_url( 'admin.php?page=' . self::PAGE_SLUG );
	}

	/**
	 * Read the nonce from the request.
	 *
	 * @return string
	 */
	protected static function request_nonce() {
		return isset( $_REQUEST['_wpnonce'] ) && is_scalar( $_REQUEST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Sanitized here and verified by process_action().
	}

	/**
	 * Handle a dismissal and return to the previous admin page.
	 */
	public static function handle_dismiss() {
		$result = self::process_action( self::request_nonce(), false );
		if ( is_wp_error( $result ) ) {
			wp_die( esc_html( $result->get_error_message() ), '', array( 'response' => 403 ) );
		}
		wp_safe_redirect( $result );
		exit;
	}

	/**
	 * Handle a review click and continue to WordPress.org.
	 */
	public static function handle_review() {
		$result = self::process_action( self::request_nonce(), true );
		if ( is_wp_error( $result ) ) {
			wp_die( esc_html( $result->get_error_message() ), '', array( 'response' => 403 ) );
		}
		wp_redirect( $result ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- fixed WordPress.org destination.
		exit;
	}
}
