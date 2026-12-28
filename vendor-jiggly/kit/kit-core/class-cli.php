<?php
/**
 * WP-CLI commands for Jiggly kit (FREE in every plugin).
 *
 * Loaded only when WP_CLI is defined and truthy.
 *
 * @package Jiggly\Kit
 */

namespace Jiggly\Kit\V1;

defined( 'ABSPATH' ) || exit;

if ( defined( 'ABSPATH' ) && defined( 'WP_CLI' ) && WP_CLI ) {

/**
 * Manage Jiggly plugins and their settings from WP-CLI.
 */
class Cli {

	/**
	 * List all registered Jiggly plugins.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : Output format (table, json, csv). Default: table.
	 *
	 * @subcommand list
	 * @param array $args       Positional args.
	 * @param array $assoc_args Associative args.
	 */
	public function list_plugins( $args, $assoc_args ) {
		$format  = isset( $assoc_args['format'] ) ? strtolower( (string) $assoc_args['format'] ) : 'table';
		$plugins = Kit::plugins();
		$rows    = array();
		foreach ( $plugins as $id => $p ) {
			$st     = Kit::setup_state( $id );
			$rows[] = array(
				'id'             => $id,
				'name'           => Kit::name( $id ),
				'plugin_version' => isset( $p['version'] ) ? (string) $p['version'] : '',
				'kit_version'    => Kit::version(),
				'pro_active'     => Kit::pro_active( $id ) ? 'yes' : 'no',
				'setup_state'    => '' !== $st ? $st : ( Kit::has_setup( $id ) ? 'unset' : 'none' ),
			);
		}
		$fields = array( 'id', 'name', 'plugin_version', 'kit_version', 'pro_active', 'setup_state' );
		$this->format_rows( $rows, $fields, $format );
	}

	/**
	 * Get one setting or all merged settings for a plugin.
	 *
	 * ## OPTIONS
	 *
	 * <plugin>
	 * : Registered plugin id.
	 *
	 * [<key>]
	 * : Optional setting key.
	 *
	 * [--format=<format>]
	 * : Optional format (json).
	 *
	 * @param array $args       Positional args.
	 * @param array $assoc_args Associative args.
	 */
	public function get( $args, $assoc_args ) {
		$id     = $this->require_plugin( isset( $args[0] ) ? $args[0] : '' );
		$key    = isset( $args[1] ) ? (string) $args[1] : null;
		$format = isset( $assoc_args['format'] ) ? strtolower( (string) $assoc_args['format'] ) : '';
		$all    = Kit::get( $id );

		if ( null !== $key && '' !== $key ) {
			if ( ! array_key_exists( $key, $all ) ) {
				\WP_CLI::error( "Unknown or inactive key '$key' for plugin '$id'." );
				return;
			}
			$val = $all[ $key ];
			if ( 'json' === $format ) {
				\WP_CLI::line( wp_json_encode( $val ) );
			} else {
				\WP_CLI::line( is_scalar( $val ) ? (string) $val : wp_json_encode( $val ) );
			}
			return;
		}

		\WP_CLI::line( wp_json_encode( $all, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) );
	}

	/**
	 * Set one setting value for a plugin through the kit sanitizer.
	 *
	 * ## OPTIONS
	 *
	 * <plugin>
	 * : Registered plugin id.
	 *
	 * <key>
	 * : Setting key in the plugin schema.
	 *
	 * <value>
	 * : Value to sanitize and store.
	 *
	 * @param array $args       Positional args.
	 * @param array $assoc_args Associative args.
	 */
	public function set( $args, $assoc_args ) {
		$id = $this->require_plugin( isset( $args[0] ) ? $args[0] : '' );
		if ( ! isset( $args[1] ) || ! array_key_exists( 2, $args ) ) {
			\WP_CLI::error( 'Usage: wp jiggly set <plugin> <key> <value>' );
			return;
		}
		$key     = (string) $args[1];
		$raw_val = $args[2];
		if ( '_' === substr( $key, 0, 1 ) ) {
			\WP_CLI::error( "Unknown setting '$key' for plugin '$id'." );
			return;
		}
		$schema = Kit::schema( $id );
		if ( ! isset( $schema[ $key ] ) || ! Fields::stores( $schema[ $key ] ) ) {
			\WP_CLI::error( "Unknown setting '$key' for plugin '$id'." );
			return;
		}
		$field = $schema[ $key ];
		$type  = isset( $field['type'] ) ? (string) $field['type'] : '';
		$tier  = Fields::tier( $field );
		if ( 'pro' === $tier && ! Kit::pro_field_available( $id, $key, $field ) ) {
			\WP_CLI::error( "Setting '$key' requires an active Pro license." );
			return;
		}

		$input_val = $raw_val;
		if ( 'checkbox' === $type && is_string( $raw_val ) ) {
			$low = strtolower( $raw_val );
			if ( 'false' === $low ) {
				$input_val = '0';
			} elseif ( 'true' === $low ) {
				$input_val = '1';
			}
		} elseif ( 'multi' === $type && is_string( $raw_val ) ) {
			$trimmed = trim( $raw_val );
			if ( '' !== $trimmed && '[' === substr( $trimmed, 0, 1 ) ) {
				$decoded = json_decode( $trimmed, true );
				if ( is_array( $decoded ) ) {
					$input_val = $decoded;
				}
			} elseif ( '' === $trimmed ) {
				$input_val = array();
			} else {
				$input_val = array_map( 'trim', explode( ',', $trimmed ) );
			}
		}

		Kit::store_values( $id, $tier, array( $key => $input_val ) );
		$stored = Kit::get( $id, $key );

		if ( $this->value_changed( $field, $input_val, $stored ) ) {
			$shown = is_scalar( $stored ) ? (string) $stored : wp_json_encode( $stored );
			\WP_CLI::warning( "Value sanitized; saved as $shown." );
		}
		\WP_CLI::line( is_scalar( $stored ) ? (string) $stored : wp_json_encode( $stored ) );
	}

	/**
	 * Export a plugin's free settings as JSON (same payload as Tools tab).
	 *
	 * ## OPTIONS
	 *
	 * <plugin>
	 * : Registered plugin id.
	 *
	 * The JSON is printed to stdout only. To save it, redirect the output: wp jiggly export <plugin> > settings.json
	 *
	 * @param array $args       Positional args.
	 * @param array $assoc_args Associative args.
	 */
	public function export( $args, $assoc_args ) {
		$id = $this->require_plugin( isset( $args[0] ) ? $args[0] : '' );
		if ( ! empty( $assoc_args['file'] ) ) {
			// Kit 1.13.5: the kit never writes files to a path it is given.
			\WP_CLI::error( 'The --file option was removed. Redirect the output instead: wp jiggly export ' . $id . ' > settings.json' );
			return;
		}
		$json = wp_json_encode( Kit::export_data( $id ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
		\WP_CLI::line( (string) $json );
	}

	/**
	 * Import a plugin's settings from a JSON export file.
	 *
	 * ## OPTIONS
	 *
	 * <plugin>
	 * : Registered plugin id.
	 *
	 * <file>
	 * : Path to JSON export file.
	 *
	 * [--dry-run]
	 * : Show what would change without saving.
	 *
	 * @param array $args       Positional args.
	 * @param array $assoc_args Associative args.
	 */
	public function import( $args, $assoc_args ) {
		$id   = $this->require_plugin( isset( $args[0] ) ? $args[0] : '' );
		$file = isset( $args[1] ) ? (string) $args[1] : '';
		if ( '' === $file || ! is_readable( $file ) ) {
			\WP_CLI::error( "File not found or unreadable: '$file'." );
			return;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- CLI local file import.
		$raw     = (string) file_get_contents( $file );
		$dry_run = ! empty( $assoc_args['dry-run'] );
		$res     = Kit::import_data( $id, $raw, $dry_run );
		if ( empty( $res['ok'] ) ) {
			\WP_CLI::error( 'That is not an export from this plugin.' );
			return;
		}
		if ( $dry_run ) {
			if ( empty( $res['changed'] ) ) {
				\WP_CLI::line( 'Dry run: no changes.' );
			} else {
				\WP_CLI::line( 'Dry run: would change:' );
				foreach ( $res['changed'] as $k => $diff ) {
					\WP_CLI::line( sprintf( '  %s: %s -> %s', $k, wp_json_encode( $diff['old'] ), wp_json_encode( $diff['new'] ) ) );
				}
			}
			return;
		}
		\WP_CLI::success( "Settings imported for '$id'." );
	}

	/**
	 * Reset a plugin's free settings to defaults.
	 *
	 * ## OPTIONS
	 *
	 * <plugin>
	 * : Registered plugin id.
	 *
	 * [--yes]
	 * : Skip confirmation prompt.
	 *
	 * @param array $args       Positional args.
	 * @param array $assoc_args Associative args.
	 */
	public function reset( $args, $assoc_args ) {
		$id = $this->require_plugin( isset( $args[0] ) ? $args[0] : '' );
		\WP_CLI::confirm( "Reset settings for '$id' to defaults?", $assoc_args );
		Kit::reset_data( $id );
		\WP_CLI::success( "Settings reset to defaults for '$id'." );
	}

	/**
	 * Read or update a plugin's Quick setup state.
	 *
	 * ## OPTIONS
	 *
	 * <plugin>
	 * : Registered plugin id.
	 *
	 * <action>
	 * : One of status, done, skip, clear.
	 *
	 * @param array $args       Positional args.
	 * @param array $assoc_args Associative args.
	 */
	public function setup( $args, $assoc_args ) {
		$id     = $this->require_plugin( isset( $args[0] ) ? $args[0] : '' );
		$action = isset( $args[1] ) ? strtolower( (string) $args[1] ) : 'status';
		switch ( $action ) {
			case 'status':
				$st = Kit::setup_state( $id );
				\WP_CLI::line( '' !== $st ? $st : 'unset' );
				break;

			case 'done':
				Kit::set_setup_state( $id, 'done' );
				\WP_CLI::success( "Quick setup marked done for '$id'." );
				break;

			case 'skip':
				Kit::set_setup_state( $id, 'skipped' );
				\WP_CLI::success( "Quick setup marked skipped for '$id'." );
				break;

			case 'clear':
				Kit::set_setup_state( $id, '' );
				\WP_CLI::success( "Quick setup state cleared for '$id'." );
				break;

			default:
				\WP_CLI::error( "Unknown setup action '$action'. Use status, done, skip, or clear." );
		}
	}

	/** Validate plugin id against the registry. */
	private function require_plugin( $raw_id ) {
		$id      = sanitize_key( (string) $raw_id );
		$plugins = Kit::plugins();
		if ( '' === $id || ! isset( $plugins[ $id ] ) ) {
			\WP_CLI::error( "Unknown plugin '$raw_id'." );
		}
		return $id;
	}

	/** Determine whether sanitization altered the submitted CLI value. */
	private function value_changed( array $field, $input_val, $stored ) {
		$type = isset( $field['type'] ) ? (string) $field['type'] : '';
		if ( 'checkbox' === $type ) {
			$valid_tokens = array( '0', '1', 0, 1, true, false );
			if ( ! in_array( $input_val, $valid_tokens, true ) ) {
				return true;
			}
			$expected = ( ! empty( $input_val ) && '0' !== $input_val ) ? 1 : 0;
			return $stored !== $expected;
		}
		if ( 'number' === $type ) {
			if ( ! is_numeric( $input_val ) ) {
				return true;
			}
			return (string) $stored !== (string) ( $input_val + 0 );
		}
		if ( 'multi' === $type ) {
			return array_values( (array) $input_val ) !== array_values( (array) $stored );
		}
		return (string) $stored !== (string) $input_val;
	}

	/** Format list rows using WP_CLI\Utils\format_items or a built-in fallback. */
	private function format_rows( array $rows, array $fields, $format ) {
		if ( function_exists( '\WP_CLI\Utils\format_items' ) ) {
			\WP_CLI\Utils\format_items( $format, $rows, $fields );
			return;
		}
		if ( 'json' === $format ) {
			\WP_CLI::line( (string) wp_json_encode( $rows ) );
			return;
		}
		if ( 'csv' === $format ) {
			\WP_CLI::line( implode( ',', $fields ) );
			foreach ( $rows as $row ) {
				$vals = array();
				foreach ( $fields as $f ) {
					$vals[] = isset( $row[ $f ] ) ? (string) $row[ $f ] : '';
				}
				\WP_CLI::line( implode( ',', $vals ) );
			}
			return;
		}
		\WP_CLI::line( implode( "\t", $fields ) );
		foreach ( $rows as $row ) {
			$vals = array();
			foreach ( $fields as $f ) {
				$vals[] = isset( $row[ $f ] ) ? (string) $row[ $f ] : '';
			}
			\WP_CLI::line( implode( "\t", $vals ) );
		}
	}
}
}
