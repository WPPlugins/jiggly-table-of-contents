<?php
/**
 * Notices manager (STEP-0-CONTRACTS 2.5).
 *
 * Notices::add( $id, array( 'scope' => 'own_screens', 'message' => ..., 'type' =>
 * 'info'|'success'|'warning', 'after_days' => 0, 'cap' => ..., 'block' => false, 'class' => '' ) ).
 * 'message' may be a string or a callable returning one (built at render time, so nonces in it stay fresh).
 * Always dismissible, dismissal per user and permanent. There is deliberately no admin-wide scope.
 * An id ending in "_upsell" is ignored because Pro is
 * shown only inline (the Pro chip on the Overview card and the Pro tag on Pro-only rows), never as a notice.
 *
 * @package Jiggly\Kit
 */

namespace Jiggly\Kit\V1;

defined( 'ABSPATH' ) || exit;

/**
 * Public notices API.
 */
class Notices {

	const DISMISS_ACTION = 'jiggly_kit_dismiss_notice';
	const USER_META      = 'jiggly_kit_dismissed_notices';
	const OLD_KIT_PREFIX = 'oldkit_';
	const FIRST_SEEN     = 'jiggly_kit_first_seen';
	const SETUP_ALL      = 'jiggly_kit_setup_all'; // Combined Quick setup notice (kit 1.8.0); records setup_{id} per listed plugin.

	/** @var array id => args */
	private static $notices = array();

	/** @var array plugin_id => tab => position => list of notices */
	private static $inline = array();

	/**
	 * Register an inline notice for a specific plugin tab and position ('top' or 'above-save').
	 *
	 * @param string $plugin_id Plugin id.
	 * @param string $tab       Tab id.
	 * @param string $type      Notice type: success, info, warning, error.
	 * @param string $text      Plain text message.
	 * @param string $position  Position: 'top' or 'above-save'.
	 */
	public static function inline( $plugin_id, $tab, $type, $text, $position = 'top' ) {
		$pos = in_array( $position, array( 'top', 'above-save' ), true ) ? $position : 'top';
		self::$inline[ (string) $plugin_id ][ (string) $tab ][ $pos ][] = array(
			'type' => in_array( $type, array( 'success', 'info', 'warning', 'error' ), true ) ? $type : 'info',
			'text' => (string) $text,
		);
	}

	/**
	 * Render inline notices for a plugin tab and position.
	 *
	 * @internal
	 * @param string $plugin_id Plugin id.
	 * @param string $tab       Tab id.
	 * @param string $position  Position: 'top' or 'above-save'.
	 */
	public static function render_inline( $plugin_id, $tab, $position = 'top' ) {
		if ( empty( self::$inline[ $plugin_id ][ $tab ][ $position ] ) ) {
			return;
		}
		foreach ( self::$inline[ $plugin_id ][ $tab ][ $position ] as $item ) {
			$role = in_array( $item['type'], array( 'error', 'warning' ), true ) ? 'alert' : 'status';
			echo '<div class="jiggly-inline-notice notice notice-' . esc_attr( $item['type'] ) . '" role="' . esc_attr( $role ) . '"><p>' . esc_html( $item['text'] ) . '</p></div>';
		}
	}

	/**
	 * Store a one-request flash notice in a per-user transient for the next load of that plugin's screen.
	 *
	 * @param string $plugin_id Plugin id.
	 * @param string $type      Notice type: success, info, warning, error.
	 * @param string $text      Plain text message.
	 */
	public static function flash( $plugin_id, $type, $text ) {
		$key   = 'jiggly_kit_flash_' . get_current_user_id() . '_' . sanitize_key( (string) $plugin_id );
		$items = get_transient( $key );
		if ( ! is_array( $items ) ) {
			$items = array();
		}
		$items[] = array(
			'type' => in_array( $type, array( 'success', 'info', 'warning', 'error' ), true ) ? $type : 'info',
			'text' => (string) $text,
		);
		set_transient( $key, $items, 5 * MINUTE_IN_SECONDS );
	}

	/**
	 * Render and delete any pending flash notices for a plugin's screen.
	 *
	 * @internal
	 * @param string $plugin_id Plugin id.
	 */
	public static function render_flash( $plugin_id ) {
		$key   = 'jiggly_kit_flash_' . get_current_user_id() . '_' . sanitize_key( (string) $plugin_id );
		$items = get_transient( $key );
		if ( ! is_array( $items ) || empty( $items ) ) {
			return;
		}
		delete_transient( $key );
		foreach ( $items as $item ) {
			if ( ! is_array( $item ) || empty( $item['text'] ) ) {
				continue;
			}
			$type = isset( $item['type'] ) && in_array( $item['type'], array( 'success', 'info', 'warning', 'error' ), true ) ? $item['type'] : 'info';
			$role = in_array( $type, array( 'error', 'warning' ), true ) ? 'alert' : 'status';
			echo '<div class="jiggly-flash-notice notice notice-' . esc_attr( $type ) . '" role="' . esc_attr( $role ) . '"><p>' . esc_html( (string) $item['text'] ) . '</p></div>';
		}
	}

	/**
	 * Hooks. Called once by the loader.
	 *
	 * @internal
	 */
	public static function init() {
		add_action( 'admin_notices', array( __CLASS__, 'render' ) );
		add_action( 'admin_post_' . self::DISMISS_ACTION, array( __CLASS__, 'dismiss' ) );
		add_action( 'admin_init', array( __CLASS__, 'mark_first_seen' ) );
	}

	/**
	 * Remember when an administrator first loaded wp-admin (for after_days notices). admin_init also runs for
	 * anonymous admin-post.php and admin-ajax.php requests, so the write needs manage_options.
	 *
	 * @internal
	 */
	public static function mark_first_seen() {
		if ( wp_doing_ajax() || ! current_user_can( 'manage_options' ) || get_option( self::FIRST_SEEN ) ) {
			return;
		}
		add_option( self::FIRST_SEEN, time(), '', false );
	}

	/**
	 * Add a notice for this request. Call on every load (for example on admin_init); dismissal is remembered.
	 *
	 * @param string $id   Unique id, prefixed with the plugin's prefix.
	 * @param array  $args scope, message, type, after_days, cap.
	 */
	public static function add( $id, array $args ) {
		if ( self::is_upsell( $id ) ) {
			return; // Kit 1.12.0: no upsell banners; Pro is shown inline only.
		}
		$args = wp_parse_args(
			$args,
			array(
				'scope'      => 'own_screens',
				'message'    => '',
				'type'       => 'info',
				'after_days' => 0,
				'cap'        => 'manage_options',
				'block'      => false, // true: message is block HTML (paragraphs, a table), not wrapped in one <p>.
				'class'      => '',    // Extra CSS class on the notice wrapper.
			)
		);
		if ( 'first_activation' === $args['scope'] ) {
			// Legacy callers stay functional, but their notice is confined to Jiggly screens.
			$args['scope'] = 'own_screens';
		}
		if ( 'own_screens' !== $args['scope'] ) {
			_doing_it_wrong( __METHOD__, esc_html( "Notice $id: scope must be own_screens." ), '1.0.0' );
			return;
		}
		if ( ! in_array( $args['type'], array( 'info', 'success', 'warning' ), true ) ) {
			$args['type'] = 'info';
		}
		self::$notices[ sanitize_key( $id ) ] = $args;
	}

	/**
	 * Is this notice id an upsell banner? The kit ignores those notices.
	 *
	 * @internal
	 * @param string $id Notice id.
	 * @return bool
	 */
	public static function is_upsell( $id ) {
		$id     = strtolower( (string) $id );
		$suffix = '_upsell';
		return strlen( $id ) >= strlen( $suffix ) && substr( $id, -strlen( $suffix ) ) === $suffix;
	}

	/**
	 * Print the notices that apply to this screen.
	 *
	 * @internal
	 */
	public static function render() {
		if ( empty( self::$notices ) ) {
			return;
		}
		$dismissed = (array) get_user_meta( get_current_user_id(), self::USER_META, true );
		$own       = Kit::is_own_screen();
		$age_days  = ( time() - (int) get_option( self::FIRST_SEEN, time() ) ) / DAY_IN_SECONDS;
		foreach ( self::$notices as $id => $n ) {
			if ( in_array( $id, $dismissed, true ) || ! current_user_can( $n['cap'] ) ) {
				continue;
			}
			if ( 'own_screens' === $n['scope'] && ! $own ) {
				continue;
			}
			if ( $age_days < (float) $n['after_days'] ) {
				continue;
			}
			$url = wp_nonce_url(
				add_query_arg(
					array(
						'action' => self::DISMISS_ACTION,
						'notice' => $id,
					),
					admin_url( 'admin-post.php' )
				),
				self::DISMISS_ACTION . '_' . $id
			);
			$class   = 'notice notice-' . $n['type'] . ' jiggly-notice' . ( '' !== $n['class'] ? ' ' . $n['class'] : '' );
			$dismiss = '<a class="jiggly-dismiss" href="' . esc_url( $url ) . '">' . esc_html__( 'Dismiss', 'jiggly-table-of-contents' ) . '</a>';
			// Only closures and array callables count as callables: a plain string message is never called.
			$is_cb   = $n['message'] instanceof \Closure || ( is_array( $n['message'] ) && is_callable( $n['message'] ) );
			$message = $is_cb ? (string) call_user_func( $n['message'] ) : ( is_string( $n['message'] ) ? $n['message'] : '' );
			if ( '' === $message ) {
				continue;
			}
			echo '<div class="' . esc_attr( $class ) . '" data-jiggly-notice="' . esc_attr( $id ) . '">';
			if ( $n['block'] ) {
				echo wp_kses_post( $message ) . '<p>' . $dismiss . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $dismiss is escaped above.
			} else {
				echo '<p>' . wp_kses_post( $message ) . ' ' . $dismiss . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $dismiss is escaped above.
			}
			echo '</div>';
		}
	}

	/**
	 * Dismiss handler (permanent, per user).
	 *
	 * @internal
	 */
	public static function dismiss() {
		$id = isset( $_GET['notice'] ) ? sanitize_key( wp_unslash( $_GET['notice'] ) ) : '';
		if ( self::SETUP_ALL === $id ) {
			self::dismiss_setup_all();
			return;
		}
		// The notice's own capability; notices registered only on our screens are unknown here, so administrators.
		$cap = isset( self::$notices[ $id ]['cap'] ) ? self::$notices[ $id ]['cap'] : 'manage_options';
		if ( 0 === strpos( $id, self::OLD_KIT_PREFIX ) ) {
			$cap = 'activate_plugins';
		}
		if ( ! current_user_can( $cap ) ) {
			wp_die( esc_html__( 'You are not allowed to dismiss this notice.', 'jiggly-table-of-contents' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::DISMISS_ACTION . '_' . $id );
		$user      = get_current_user_id();
		$dismissed = (array) get_user_meta( $user, self::USER_META, true );
		$dismissed = array_values( array_filter( $dismissed ) );
		if ( $id && ! in_array( $id, $dismissed, true ) ) {
			$dismissed[] = $id;
			update_user_meta( $user, self::USER_META, $dismissed );
		}
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
		exit;
	}

	/**
	 * Parse a comma list of plugin ids into unique sanitized ids, in order.
	 *
	 * @internal
	 * @param string $raw Comma separated ids.
	 * @return string[]
	 */
	public static function parse_id_list( $raw ) {
		$ids = array();
		foreach ( explode( ',', (string) $raw ) as $part ) {
			$pid = sanitize_key( $part );
			if ( '' !== $pid && ! in_array( $pid, $ids, true ) ) {
				$ids[] = $pid;
			}
		}
		return $ids;
	}

	/**
	 * Nonce action of the combined Quick setup Dismiss link for this exact list of plugin ids.
	 *
	 * @internal
	 * @param string[] $ids Plugin ids, in the order the notice listed them.
	 * @return string
	 */
	public static function setup_all_nonce_action( array $ids ) {
		return self::DISMISS_ACTION . '_' . self::SETUP_ALL . '_' . implode( ',', $ids );
	}

	/**
	 * Combined Quick setup Dismiss (kit 1.8.0): verifies the nonce for the listed ids, then records setup_{id} for
	 * every listed id that is a registered plugin the current user can manage. Unregistered ids are never stored.
	 *
	 * @internal
	 */
	private static function dismiss_setup_all() {
		$raw = isset( $_GET['plugins'] ) ? (string) wp_unslash( $_GET['plugins'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each id is sanitize_key'd in parse_id_list.
		$ids = self::parse_id_list( $raw );
		check_admin_referer( self::setup_all_nonce_action( $ids ) );
		$registered = Kit::plugins();
		$user       = get_current_user_id();
		$dismissed  = (array) get_user_meta( $user, self::USER_META, true );
		$dismissed  = array_values( array_filter( $dismissed ) );
		$changed    = false;
		foreach ( $ids as $pid ) {
			if ( ! isset( $registered[ $pid ] ) || ! current_user_can( Kit::cap( $pid ) ) ) {
				continue;
			}
			$key = 'setup_' . $pid;
			if ( ! in_array( $key, $dismissed, true ) ) {
				$dismissed[] = $key;
				$changed     = true;
			}
		}
		if ( $changed ) {
			update_user_meta( $user, self::USER_META, $dismissed );
		}
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
		exit;
	}
}
