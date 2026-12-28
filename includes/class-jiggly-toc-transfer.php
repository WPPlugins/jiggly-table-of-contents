<?php
/**
 * Settings import and export for Jiggly Table of Contents.
 *
 * @package Jiggly\TableOfContents
 */

defined( 'ABSPATH' ) || exit;

/**
 * Handles versioned settings transfers without involving any other plugin.
 */
class Jiggly_Toc_Transfer {

	const SCHEMA_VERSION = 1;
	const PLUGIN_ID      = 'jiggly-table-of-contents';
	const KIT_ID         = 'table-of-contents';
	const MAX_BYTES      = 1048576;

	/** Register admin actions. */
	public static function hooks() {
		add_action( 'admin_post_jiggly_toc_export', array( __CLASS__, 'download' ) );
		add_action( 'admin_post_jiggly_toc_import_preview', array( __CLASS__, 'preview' ) );
		add_action( 'admin_post_jiggly_toc_import_apply', array( __CLASS__, 'apply' ) );
	}

	/**
	 * Build the portable document.
	 *
	 * @param array|null $settings Optional settings source.
	 * @return array
	 */
	public static function export_data( $settings = null ) {
		$settings = is_array( $settings ) ? $settings : jiggly_toc_get();
		return array(
			'header'   => array(
				'plugin'  => self::PLUGIN_ID,
				'version' => JIGGLY_TOC_VERSION,
				'schema'  => self::SCHEMA_VERSION,
			),
			'settings' => self::sanitize_settings( $settings ),
		);
	}

	/**
	 * Validate and sanitize an imported document.
	 *
	 * @param mixed $data Decoded JSON value.
	 * @return array|WP_Error Sanitized settings, or an error.
	 */
	public static function import_data( $data ) {
		if ( ! is_array( $data ) ) {
			return new WP_Error( 'jiggly_toc_import_shape', __( 'The JSON file is not a Jiggly Table of Contents settings export.', 'jiggly-table-of-contents' ) );
		}
		if ( isset( $data['header'], $data['settings'] ) && is_array( $data['header'] ) && is_array( $data['settings'] ) ) {
			$plugin   = isset( $data['header']['plugin'] ) && is_scalar( $data['header']['plugin'] ) ? (string) $data['header']['plugin'] : '';
			$schema   = isset( $data['header']['schema'] ) && is_numeric( $data['header']['schema'] ) ? (int) $data['header']['schema'] : 0;
			$settings = $data['settings'];
		} elseif ( isset( $data['plugin'], $data['version'], $data['free'] ) && is_scalar( $data['plugin'] ) && is_scalar( $data['version'] ) && is_array( $data['free'] ) ) {
			$plugin   = (string) $data['plugin'];
			$schema   = self::SCHEMA_VERSION;
			$settings = $data['free'];
			// The shared Export and import tab writes the kit registration id, not the plugin folder name.
			if ( self::KIT_ID === $plugin ) {
				$plugin = self::PLUGIN_ID;
			}
		} else {
			return new WP_Error( 'jiggly_toc_import_shape', __( 'The JSON file is not a Jiggly Table of Contents settings export.', 'jiggly-table-of-contents' ) );
		}
		if ( self::PLUGIN_ID !== $plugin ) {
			return new WP_Error( 'jiggly_toc_import_plugin', __( 'These settings belong to a different plugin.', 'jiggly-table-of-contents' ) );
		}
		if ( self::SCHEMA_VERSION !== $schema ) {
			return new WP_Error( 'jiggly_toc_import_schema', __( 'This settings schema version is not supported.', 'jiggly-table-of-contents' ) );
		}
		return self::sanitize_settings( $settings );
	}

	/**
	 * Keep known stored settings and pass every value through the kit sanitizer.
	 *
	 * @param array $settings Raw settings.
	 * @return array
	 */
	public static function sanitize_settings( array $settings ) {
		$out    = array();
		$schema = jiggly_toc_settings_schema();
		foreach ( $schema as $key => $field ) {
			if ( ! array_key_exists( $key, $settings ) || ! \Jiggly\Kit\V1\Fields::stores( $field ) || 'custom' === $field['type'] ) {
				continue;
			}
			$out[ $key ] = \Jiggly\Kit\V1\Fields::sanitize( $field, $settings[ $key ], $settings );
		}
		return $out;
	}

	/**
	 * Return keys whose imported values differ from current values.
	 *
	 * @param array $settings Sanitized imported settings.
	 * @param array $current  Current effective settings.
	 * @return array
	 */
	public static function changed_keys( array $settings, array $current ) {
		$changed = array();
		foreach ( $settings as $key => $value ) {
			if ( ! array_key_exists( $key, $current ) || $value !== $current[ $key ] ) {
				$changed[] = $key;
			}
		}
		return $changed;
	}

	/** Render the transfer controls inside the existing settings form. */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$imported = isset( $_GET['jiggly_toc_imported'] ) ? sanitize_key( wp_unslash( $_GET['jiggly_toc_imported'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only result flag from the nonce-protected apply action.
		$action = admin_url( 'admin-post.php' );
		$export = wp_nonce_url( add_query_arg( 'action', 'jiggly_toc_export', $action ), 'jiggly_toc_export' );
		echo '<div class="jiggly-toc-transfer">';
		if ( '1' === $imported ) {
			echo '<div class="notice notice-success inline"><p>' . esc_html__( 'Settings imported.', 'jiggly-table-of-contents' ) . '</p></div>';
		}
		echo '<p><a class="button" href="' . esc_url( $export ) . '">' . esc_html__( 'Export settings', 'jiggly-table-of-contents' ) . '</a></p>';
		echo '<p><label for="jiggly-toc-import-json"><strong>' . esc_html__( 'Paste settings JSON', 'jiggly-table-of-contents' ) . '</strong></label></p>';
		echo '<textarea id="jiggly-toc-import-json" name="jiggly_toc_import_json" rows="6" class="large-text code"></textarea>';
		echo '<p><label for="jiggly-toc-import-file"><strong>' . esc_html__( 'Or upload a JSON file', 'jiggly-table-of-contents' ) . '</strong></label><br>';
		echo '<input id="jiggly-toc-import-file" name="jiggly_toc_import_file" type="file" accept="application/json,.json"></p>';
		wp_nonce_field( 'jiggly_toc_import_preview', 'jiggly_toc_import_nonce' );
		echo '<p><button type="submit" class="button" name="action" value="jiggly_toc_import_preview" formaction="' . esc_url( $action ) . '" formmethod="post" formenctype="multipart/form-data">' . esc_html__( 'Preview import', 'jiggly-table-of-contents' ) . '</button></p>';
		self::render_preview();
		echo '</div>';
	}

	/** The custom settings row stores no value. */
	public static function sanitize_row() {
		return '';
	}

	/** Render a pending preview and its explicit confirmation button. */
	protected static function render_preview() {
		$token = isset( $_GET['jiggly_toc_import_preview'] ) ? sanitize_key( wp_unslash( $_GET['jiggly_toc_import_preview'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only random token for this user's short-lived preview.
		if ( '' === $token ) {
			return;
		}
		$pending = get_transient( self::transient_key( $token ) );
		if ( ! is_array( $pending ) || ! isset( $pending['settings'], $pending['changed'] ) ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html__( 'This import preview has expired. Preview the JSON again.', 'jiggly-table-of-contents' ) . '</p></div>';
			return;
		}
		echo '<h3>' . esc_html__( 'Import preview', 'jiggly-table-of-contents' ) . '</h3>';
		if ( empty( $pending['changed'] ) ) {
			echo '<p>' . esc_html__( 'No settings would change.', 'jiggly-table-of-contents' ) . '</p>';
			return;
		}
		$schema = jiggly_toc_settings_schema();
		echo '<ul>';
		foreach ( $pending['changed'] as $key ) {
			$label = isset( $schema[ $key ]['label'] ) ? $schema[ $key ]['label'] : $key;
			echo '<li><code>' . esc_html( $key ) . '</code>: ' . esc_html( $label ) . '</li>';
		}
		echo '</ul>';
		wp_nonce_field( 'jiggly_toc_import_apply_' . $token, 'jiggly_toc_apply_nonce' );
		echo '<input type="hidden" name="jiggly_toc_import_token" value="' . esc_attr( $token ) . '">';
		echo '<p><button type="submit" class="button button-primary" name="action" value="jiggly_toc_import_apply" formaction="' . esc_url( admin_url( 'admin-post.php' ) ) . '" formmethod="post">' . esc_html__( 'Confirm import', 'jiggly-table-of-contents' ) . '</button></p>';
	}

	/** Download a JSON export. */
	public static function download() {
		self::authorize( 'jiggly_toc_export' );
		$json = wp_json_encode( self::export_data(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="jiggly-table-of-contents-settings-' . JIGGLY_TOC_VERSION . '.json"' );
		echo (string) $json; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON file download, not HTML.
		exit;
	}

	/** Sanitize an upload or pasted document and redirect to its preview. */
	public static function preview() {
		self::authorize( 'jiggly_toc_import_preview', 'jiggly_toc_import_nonce' );
		check_admin_referer( 'jiggly_toc_import_preview', 'jiggly_toc_import_nonce' );
		$json = isset( $_POST['jiggly_toc_import_json'] ) && is_scalar( $_POST['jiggly_toc_import_json'] ) ? trim( (string) wp_unslash( $_POST['jiggly_toc_import_json'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce checked in authorize() above; JSON is decoded and every key sanitized by import_data().
		if ( '' === $json ) {
			$json = self::uploaded_json();
		}
		if ( strlen( $json ) > self::MAX_BYTES ) {
			wp_die( esc_html__( 'The imported JSON must be no larger than 1 MB.', 'jiggly-table-of-contents' ), '', array( 'response' => 400, 'back_link' => true ) );
		}
		$data = json_decode( $json, true );
		if ( JSON_ERROR_NONE !== json_last_error() ) {
			wp_die( esc_html__( 'The imported JSON could not be decoded.', 'jiggly-table-of-contents' ), '', array( 'response' => 400, 'back_link' => true ) );
		}
		$settings = self::import_data( $data );
		if ( is_wp_error( $settings ) ) {
			wp_die( esc_html( $settings->get_error_message() ), '', array( 'response' => 400, 'back_link' => true ) );
		}
		$token   = strtolower( wp_generate_password( 20, false, false ) );
		$current = jiggly_toc_get();
		$return  = wp_get_referer();
		$return  = $return ? $return : admin_url( 'admin.php' );
		set_transient(
			self::transient_key( $token ),
			array(
				'settings' => $settings,
				'changed'  => self::changed_keys( $settings, $current ),
				'return'   => $return,
			),
			10 * MINUTE_IN_SECONDS
		);
		wp_safe_redirect( add_query_arg( 'jiggly_toc_import_preview', $token, $return ) );
		exit;
	}

	/** Apply a previously sanitized preview. */
	public static function apply() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to import these settings.', 'jiggly-table-of-contents' ), '', array( 'response' => 403 ) );
		}
		$token = isset( $_POST['jiggly_toc_import_token'] ) ? sanitize_key( wp_unslash( $_POST['jiggly_toc_import_token'] ) ) : '';
		$nonce = isset( $_POST['jiggly_toc_apply_nonce'] ) && is_scalar( $_POST['jiggly_toc_apply_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['jiggly_toc_apply_nonce'] ) ) : '';
		if ( '' === $nonce || ! wp_verify_nonce( $nonce, 'jiggly_toc_import_apply_' . $token ) ) {
			wp_die( esc_html__( 'Security check failed. Please try again.', 'jiggly-table-of-contents' ), '', array( 'response' => 403 ) );
		}
		$pending = get_transient( self::transient_key( $token ) );
		if ( ! is_array( $pending ) || ! isset( $pending['settings'] ) || ! is_array( $pending['settings'] ) ) {
			wp_die( esc_html__( 'This import preview has expired. Preview the JSON again.', 'jiggly-table-of-contents' ), '', array( 'response' => 400, 'back_link' => true ) );
		}
		$current = get_option( 'jiggly_toc_settings', array() );
		$current = is_array( $current ) ? self::sanitize_settings( $current ) : array();
		update_option( 'jiggly_toc_settings', array_merge( $current, $pending['settings'] ), false );
		delete_transient( self::transient_key( $token ) );
		$return = isset( $pending['return'] ) && is_string( $pending['return'] ) ? $pending['return'] : admin_url( 'admin.php' );
		wp_safe_redirect( add_query_arg( 'jiggly_toc_imported', '1', $return ) );
		exit;
	}

	/**
	 * Read a validated JSON upload.
	 *
	 * @return string
	 */
	protected static function uploaded_json() {
		$file = isset( $_FILES['jiggly_toc_import_file'] ) && is_array( $_FILES['jiggly_toc_import_file'] ) ? $_FILES['jiggly_toc_import_file'] : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Called only after authorize() checked the nonce; name, size, type and upload status are validated below.
		$error = isset( $file['error'] ) ? (int) $file['error'] : UPLOAD_ERR_NO_FILE;
		$size  = isset( $file['size'] ) ? (int) $file['size'] : 0;
		$name  = isset( $file['name'] ) && is_scalar( $file['name'] ) ? sanitize_file_name( wp_unslash( $file['name'] ) ) : '';
		$tmp   = isset( $file['tmp_name'] ) && is_scalar( $file['tmp_name'] ) ? (string) $file['tmp_name'] : '';
		if ( UPLOAD_ERR_OK !== $error || $size < 1 || $size > self::MAX_BYTES || 'json' !== strtolower( pathinfo( $name, PATHINFO_EXTENSION ) ) || ! is_uploaded_file( $tmp ) ) {
			wp_die( esc_html__( 'Choose a valid JSON file no larger than 1 MB, or paste JSON.', 'jiggly-table-of-contents' ), '', array( 'response' => 400, 'back_link' => true ) );
		}
		$json = file_get_contents( $tmp );
		return is_string( $json ) ? $json : '';
	}

	/** Verify capability and nonce for an admin action. */
	protected static function authorize( $action, $field = '_wpnonce' ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to manage these settings.', 'jiggly-table-of-contents' ), '', array( 'response' => 403 ) );
		}
		$nonce = isset( $_REQUEST[ $field ] ) && is_scalar( $_REQUEST[ $field ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ $field ] ) ) : '';
		if ( '' === $nonce || ! wp_verify_nonce( $nonce, $action ) ) {
			wp_die( esc_html__( 'Security check failed. Please try again.', 'jiggly-table-of-contents' ), '', array( 'response' => 403 ) );
		}
	}

	/** Build a per-user transient key. */
	protected static function transient_key( $token ) {
		return 'jiggly_toc_import_' . get_current_user_id() . '_' . $token;
	}
}

