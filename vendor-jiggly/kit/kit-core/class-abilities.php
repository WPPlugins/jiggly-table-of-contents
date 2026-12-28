<?php
/**
 * WordPress Abilities API bridge (kit 1.7.0): lets an AI assistant discover and set up every Jiggly plugin.
 *
 * Per registered plugin the kit registers the abilities jiggly-{id}/describe, get-settings, update-settings,
 * reset-settings, export-settings and import-settings, plus any plugin actions declared through the optional
 * register_plugin() key 'abilities'. Every ability checks the plugin's own screen capability, sanitizes through the
 * kit's own field sanitizers and returns arrays or WP_Error, never output.
 *
 * Everything is guarded with function_exists(): on WordPress older than 6.9 this class does nothing and nothing
 * breaks. The MCP Adapter plugin is NOT bundled; the Overview panel only explains how to install it.
 *
 * kit-core makes no outbound HTTP request of any kind (contract 2.6).
 *
 * @package Jiggly\Kit
 */

namespace Jiggly\Kit\V1;

defined( 'ABSPATH' ) || exit;

/**
 * Abilities API registration and the "Connect an AI assistant" panel.
 *
 * @internal
 */
class Abilities {

	/** Ability category slug. */
	const CATEGORY = 'jiggly';

	/** Shown instead of a value the assistant must never read. */
	const HIDDEN = '(hidden)';

	/** Standard verbs registered for every plugin. A plugin action may not reuse one. */
	const VERBS = array( 'describe', 'get-settings', 'update-settings', 'reset-settings', 'export-settings', 'import-settings' );

	/** The official MCP Adapter plugin's main class. */
	const MCP_CLASS = 'WP\\MCP\\Core\\McpAdapter';

	/** Largest import payload an assistant may send, in bytes. */
	const MAX_IMPORT_BYTES = 1048576;

	/** Hooks. Called once by the loader. */
	public static function init() {
		add_action( 'wp_abilities_api_categories_init', array( __CLASS__, 'register_categories' ) );
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'register_abilities' ) );
	}

	/** Does this WordPress have the Abilities API (6.9 or newer)? */
	public static function available() {
		return function_exists( 'wp_register_ability' ) && function_exists( 'wp_register_ability_category' );
	}

	/** Kit-wide switch: may AI assistants reach any Jiggly plugin? */
	public static function enabled_all() {
		return (bool) apply_filters( 'jiggly/abilities/enabled', true );
	}

	/** Per-plugin switch, on top of the kit-wide one. */
	public static function enabled_for( $id ) {
		return self::enabled_all() && (bool) apply_filters( "jiggly/{$id}/abilities/enabled", true );
	}

	/** Ability name for a plugin id and verb (lower case letters, numbers, hyphens and one slash). */
	public static function ability_name( $id, $slug ) {
		return 'jiggly-' . str_replace( '_', '-', (string) $id ) . '/' . $slug;
	}

	/** Is the official MCP Adapter plugin loaded? */
	public static function adapter_active() {
		return class_exists( self::MCP_CLASS );
	}

	/** Address of the default MCP server the adapter exposes. */
	public static function mcp_url() {
		return rest_url( 'mcp/mcp-adapter-default-server' );
	}

	/* ------------------------------------------------------------ registration */

	/** wp_abilities_api_categories_init: the one shared category. */
	public static function register_categories() {
		if ( ! self::available() || ! self::enabled_all() || ! Kit::plugins() ) {
			return;
		}
		wp_register_ability_category(
			self::CATEGORY,
			array(
				'label'       => __( 'Jiggly plugins', 'jiggly-table-of-contents' ),
				'description' => __( 'Read and change the settings of Jiggly plugins.', 'jiggly-table-of-contents' ),
			)
		);
	}

	/** wp_abilities_api_init: every ability of every enabled plugin. */
	public static function register_abilities() {
		if ( ! self::available() || ! self::enabled_all() ) {
			return;
		}
		foreach ( array_keys( Kit::plugins() ) as $id ) {
			if ( ! self::enabled_for( $id ) ) {
				continue;
			}
			foreach ( self::definitions( $id ) as $slug => $args ) {
				wp_register_ability( self::ability_name( $id, $slug ), $args );
			}
		}
	}

	/**
	 * Ability slugs and registration arguments for one plugin (no WordPress function needed, so tests can read them).
	 *
	 * @param string $id Plugin id.
	 * @return array slug => wp_register_ability() arguments.
	 */
	public static function definitions( $id ) {
		$plugins = Kit::plugins();
		if ( ! isset( $plugins[ $id ] ) ) {
			return array();
		}
		$empty_in = self::empty_input();
		$out      = array();

		$out['describe'] = self::args(
			$id,
			__( 'Describe the plugin and its settings', 'jiggly-table-of-contents' ),
			__( 'Returns the plugin name, version, setup state, whether Pro is active and each setting in the plugin\'s shared settings list with type, label, help, default, choices and limits. Settings an add-on keeps on its own screens are not listed. Returns no saved values. Call this first.', 'jiggly-table-of-contents' ),
			static function ( $input = null ) use ( $id ) {
				return Abilities::run_describe( $id );
			},
			$empty_in,
			self::describe_output(),
			true,
			false
		);

		$out['get-settings'] = self::args(
			$id,
			__( 'Read the current settings', 'jiggly-table-of-contents' ),
			__( 'Returns the current value of each setting in the plugin\'s shared settings list, with defaults filled in. Settings an add-on keeps on its own screens are not included. Pro settings appear only while the Pro add-on provides them. Secret and custom fields are returned as (hidden).', 'jiggly-table-of-contents' ),
			static function ( $input = null ) use ( $id ) {
				return Abilities::run_get_settings( $id, $input );
			},
			array(
				'type'                 => 'object',
				'properties'           => array(
					'keys' => array(
						'type'        => 'array',
						'description' => __( 'Optional list of setting ids to return. Leave out to return all.', 'jiggly-table-of-contents' ),
						'items'       => array( 'type' => 'string' ),
					),
				),
				'additionalProperties' => false,
				'default'              => array(),
			),
			array(
				'type'       => 'object',
				'properties' => array(
					'plugin'     => array( 'type' => 'string' ),
					'pro_active' => array( 'type' => 'boolean' ),
					'settings'   => array( 'type' => 'object' ),
				),
			),
			true,
			false
		);

		$out['update-settings'] = self::args(
			$id,
			__( 'Change settings', 'jiggly-table-of-contents' ),
			__( 'Saves the given settings through the same sanitizer as the settings screen. Unknown keys, secret fields, custom fields and Pro settings that the Pro add-on does not currently provide are refused and nothing is saved. Reports the stored value of each key and whether sanitizing changed it. Show the owner the exact change before calling this.', 'jiggly-table-of-contents' ),
			static function ( $input = null ) use ( $id ) {
				return Abilities::run_update_settings( $id, $input );
			},
			array(
				'type'                 => 'object',
				'properties'           => array(
					'settings' => array(
						'type'                 => 'object',
						'description'          => __( 'Setting id to new value. Use the types and choices from describe.', 'jiggly-table-of-contents' ),
						'additionalProperties' => true,
						'minProperties'        => 1,
					),
				),
				'required'             => array( 'settings' ),
				'additionalProperties' => false,
			),
			array(
				'type'       => 'object',
				'properties' => array(
					'plugin' => array( 'type' => 'string' ),
					'saved'  => array( 'type' => 'object' ),
				),
			),
			false,
			false
		);

		$out['reset-settings'] = self::args(
			$id,
			__( 'Reset settings to defaults', 'jiggly-table-of-contents' ),
			__( 'Resets the settings of this plugin to their defaults, exactly like the Reset button on the Export and import tab. Anything stored outside the settings is kept. Needs confirm set to true. Export the settings first if the owner may want them back.', 'jiggly-table-of-contents' ),
			static function ( $input = null ) use ( $id ) {
				return Abilities::run_reset_settings( $id, $input );
			},
			array(
				'type'                 => 'object',
				'properties'           => array(
					'confirm' => array(
						'type'        => 'boolean',
						'description' => __( 'Must be the JSON boolean true in the request body, not the text "true". Ask the owner before sending it.', 'jiggly-table-of-contents' ),
					),
				),
				'required'             => array( 'confirm' ),
				'additionalProperties' => false,
			),
			array(
				'type'       => 'object',
				'properties' => array(
					'plugin' => array( 'type' => 'string' ),
					'reset'  => array( 'type' => 'boolean' ),
				),
			),
			false,
			true,
			false // Not idempotent, so WordPress runs it with POST and the JSON boolean confirm arrives typed.
		);

		$out['export-settings'] = self::args(
			$id,
			__( 'Export settings', 'jiggly-table-of-contents' ),
			__( 'Returns the export from the Export and import tab, as data and as a JSON string that import-settings accepts. Values of secret and custom fields are hidden or left out and are never sent.', 'jiggly-table-of-contents' ),
			static function ( $input = null ) use ( $id ) {
				return Abilities::run_export_settings( $id );
			},
			$empty_in,
			array(
				'type'       => 'object',
				'properties' => array(
					'export' => array( 'type' => 'object' ),
					'json'   => array( 'type' => 'string' ),
				),
			),
			true,
			false
		);

		$out['import-settings'] = self::args(
			$id,
			__( 'Import settings', 'jiggly-table-of-contents' ),
			__( 'Imports an export made by export-settings or the Export and import tab of this plugin and overwrites the settings it contains. Secret, custom, underscore and inactive Pro keys are skipped and listed in skipped_protected, like update-settings. A plugin can also keep the current value of some settings; those are not listed there and can still show as changes in a dry run. Use dry_run first to preview changes to the free settings without saving anything. Changes to an add-on\'s own settings are not listed.', 'jiggly-table-of-contents' ),
			static function ( $input = null ) use ( $id ) {
				return Abilities::run_import_settings( $id, $input );
			},
			array(
				'type'                 => 'object',
				'properties'           => array(
					'json'    => array(
						'type'        => 'string',
						'description' => __( 'The JSON text of an export from this plugin.', 'jiggly-table-of-contents' ),
					),
					'dry_run' => array(
						'type'        => 'boolean',
						'description' => __( 'When true, report the changes and save nothing.', 'jiggly-table-of-contents' ),
						'default'     => false,
					),
				),
				'required'             => array( 'json' ),
				'additionalProperties' => false,
			),
			array(
				'type'       => 'object',
				'properties' => array(
					'plugin'  => array( 'type' => 'string' ),
					'dry_run' => array( 'type' => 'boolean' ),
					'changed' => array( 'type' => 'object' ),
					'skipped_protected' => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
				),
			),
			false,
			true,
			false
		);

		// Optional plugin actions (register_plugin 'abilities' key).
		$declared = isset( $plugins[ $id ]['abilities'] ) && is_array( $plugins[ $id ]['abilities'] ) ? $plugins[ $id ]['abilities'] : array();
		foreach ( $declared as $slug => $def ) {
			$slug = (string) $slug;
			if ( self::action_problems( $slug, $def ) ) {
				continue; // Lint reports it; an invalid action is never registered.
			}
			$readonly    = ! empty( $def['readonly'] );
			$destructive = ! empty( $def['destructive'] );
			$out[ $slug ] = self::args(
				$id,
				(string) $def['label'],
				(string) $def['description'],
				static function ( $input = null ) use ( $id, $slug ) {
					return Abilities::run_action( $id, $slug, $input );
				},
				isset( $def['input_schema'] ) && is_array( $def['input_schema'] ) ? $def['input_schema'] : $empty_in,
				isset( $def['output_schema'] ) && is_array( $def['output_schema'] ) ? $def['output_schema'] : array( 'type' => 'object' ),
				$readonly,
				$destructive,
				$readonly
			);
		}
		return $out;
	}

	/** Empty-object input for abilities that take nothing. The default lets a bare call through validation. */
	private static function empty_input() {
		return array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'default'              => array(),
		);
	}

	/** Output of describe. */
	private static function describe_output() {
		return array(
			'type'       => 'object',
			'properties' => array(
				'plugin'          => array(
					'type'       => 'object',
					'properties' => array(
						'id'          => array( 'type' => 'string' ),
						'name'        => array( 'type' => 'string' ),
						'version'     => array( 'type' => 'string' ),
						'kit_version' => array( 'type' => 'string' ),

						'tagline'     => array( 'type' => 'string' ),
						'features'    => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
						'pro_active'  => array( 'type' => 'boolean' ),
						'setup_state' => array( 'type' => 'string' ),
						'auto_updates' => array( 'type' => array( 'string', 'null' ), 'enum' => array( 'on', 'off', 'forced', 'disabled', null ) ),
						'auto_updates_pro' => array( 'type' => array( 'string', 'null' ), 'enum' => array( 'on', 'off', 'forced', 'disabled', null ) ),
					),
				),
				'settings_schema' => array( 'type' => 'object' ),
				'abilities'       => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
			),
		);
	}

	/** Build wp_register_ability() arguments. */
	private static function args( $id, $label, $description, $execute, array $input_schema, array $output_schema, $readonly, $destructive, $idempotent = true ) {
		return array(
			'label'               => $label,
			'description'         => $description,
			'category'            => self::CATEGORY,
			'input_schema'        => $input_schema,
			'output_schema'       => $output_schema,
			'execute_callback'    => $execute,
			'permission_callback' => static function ( $input = null ) use ( $id ) {
				return Abilities::permit( $id );
			},
			'meta'                => array(
				'public'       => true,
				'show_in_rest' => true,
				'annotations'  => array(
					'readonly'    => (bool) $readonly,
					'destructive' => (bool) $destructive,
					'idempotent'  => (bool) $idempotent,
				),
			),
		);
	}

	/** Permission for every ability of a plugin: the plugin's own screen capability. */
	public static function permit( $id ) {
		$plugins = Kit::plugins();
		return isset( $plugins[ $id ] ) && self::enabled_for( $id ) && current_user_can( Kit::cap( $id ) );
	}

	/* ------------------------------------------------------------ execute callbacks */

	/** Is this field one an assistant must not read or write blind? */
	private static function is_protected( array $field ) {
		return ( isset( $field['type'] ) && 'custom' === $field['type'] ) || ! empty( $field['secret'] );
	}

	/** Plain text of a label or help string. */
	private static function plain( $text ) {
		return trim( wp_strip_all_tags( is_scalar( $text ) ? (string) $text : '' ) );
	}

	/** describe: plugin facts and the settings schema, never a saved value. */
	public static function run_describe( $id ) {
		$plugins = Kit::plugins();
		if ( ! isset( $plugins[ $id ] ) ) {
			return self::unknown_plugin( $id );
		}
		$p     = $plugins[ $id ];
		$state = Kit::setup_state( $id );
		if ( '' === $state ) {
			$state = Kit::has_setup( $id ) ? 'unset' : 'none';
		}
		$fields = array();
		foreach ( Kit::schema( $id ) as $key => $field ) {
			if ( ! is_array( $field ) || ! Fields::stores( $field ) || '_' === substr( (string) $key, 0, 1 ) ) {
				continue;
			}
			$fields[ (string) $key ] = self::describe_field( $id, (string) $key, $field );
		}
		$names = array();
		foreach ( array_keys( self::definitions( $id ) ) as $slug ) {
			$names[] = self::ability_name( $id, $slug );
		}
		return array(
			'plugin'          => array(
				'id'          => $id,
				'name'        => Kit::name( $id ),
				'version'     => (string) $p['version'],
				'kit_version' => (string) Kit::version(),

				'tagline'     => Kit::resolve_plugin_tagline( $p ),
				'features'    => Kit::resolve_plugin_features( $p ),
				'pro_active'  => Kit::pro_active( $id ),
				'setup_state' => $state,
				'auto_updates' => Kit::auto_updates_available() ? Auto_Updates::state( $id ) : null,
				'auto_updates_pro' => Kit::auto_updates_available() ? Auto_Updates::state( $id, 'pro' ) : null,
			),
			'settings_schema' => $fields,
			'abilities'       => $names,
		);
	}

	/** One field of the schema, without any value. */
	private static function describe_field( $id, $key, array $field ) {
		$type      = isset( $field['type'] ) ? (string) $field['type'] : '';
		$tier      = Fields::tier( $field );
		$protected = self::is_protected( $field );
		$pro_on    = 'pro' === $tier && Kit::pro_field_available( $id, $key, $field );
		$out       = array(
			'type'     => $type,
			'tier'     => $tier,
			'pro'      => 'pro' === $tier,
			'label'    => self::plain( isset( $field['label'] ) ? $field['label'] : '' ),
			'help'     => self::plain( isset( $field['help'] ) ? $field['help'] : '' ),
			'tab'      => isset( $field['tab'] ) ? (string) $field['tab'] : '',
			'group'    => isset( $field['group'] ) ? (string) $field['group'] : '',
			'settable' => ! $protected && ( 'pro' !== $tier || $pro_on ),
		);
		if ( $protected ) {
			$out['protected'] = true;
		} else {
			$out['default'] = isset( $field['default'] ) ? $field['default'] : null;
		}
		if ( in_array( $type, array( 'select', 'multi' ), true ) ) {
			// A list of {value,label} objects: PHP turns numeric string keys into integers, which would lose the values.
			$choices = array();
			foreach ( Fields::choices( $field ) as $value => $label ) {
				if ( is_scalar( $label ) ) {
					$choices[] = array( 'value' => (string) $value, 'label' => self::plain( $label ) );
				}
			}
			$out['choices'] = $choices;
		}
		foreach ( array( 'min', 'max', 'step' ) as $limit ) {
			if ( isset( $field[ $limit ] ) && is_numeric( $field[ $limit ] ) ) {
				$out[ $limit ] = $field[ $limit ] + 0;
			}
		}
		return $out;
	}

	/** get-settings: merged values, protected fields hidden. */
	public static function run_get_settings( $id, $input = null ) {
		$plugins = Kit::plugins();
		if ( ! isset( $plugins[ $id ] ) ) {
			return self::unknown_plugin( $id );
		}
		$schema = Kit::schema( $id );
		$want   = null;
		if ( is_array( $input ) && isset( $input['keys'] ) && is_array( $input['keys'] ) && $input['keys'] ) {
			$want    = array();
			$unknown = array();
			foreach ( $input['keys'] as $k ) {
				$k = is_scalar( $k ) ? (string) $k : '';
				if ( '' === $k || ! isset( $schema[ $k ] ) || ! is_array( $schema[ $k ] ) || ! Fields::stores( $schema[ $k ] ) || '_' === substr( $k, 0, 1 ) ) {
					$unknown[] = $k;
				} else {
					$want[ $k ] = true;
				}
			}
			if ( $unknown ) {
				return new \WP_Error(
					'jiggly_unknown_settings',
					/* translators: %s: comma separated setting ids. */
					sprintf( __( 'Unknown settings: %s.', 'jiggly-table-of-contents' ), self::list_keys( $unknown ) ),
					array( 'status' => 400, 'unknown' => array_values( $unknown ) )
				);
			}
		}
		$out = array();
		foreach ( self::readable_values( $id, $schema ) as $key => $value ) {
			$key = (string) $key;
			if ( '_' === substr( $key, 0, 1 ) || ! isset( $schema[ $key ] ) || ! is_array( $schema[ $key ] ) || ! Fields::stores( $schema[ $key ] ) ) {
				continue;
			}
			if ( null !== $want && ! isset( $want[ $key ] ) ) {
				continue;
			}
			$out[ $key ] = self::is_protected( $schema[ $key ] ) ? self::HIDDEN : $value;
		}
		return array(
			'plugin'     => $id,
			'pro_active' => Kit::pro_active( $id ),
			'settings'   => $out,
		);
	}

	/** Kit::get() plus the stored values of the Pro settings a Pro add-on provides one by one. */
	private static function readable_values( $id, array $schema ) {
		$values = Kit::get( $id );
		if ( Kit::pro_active( $id ) ) {
			return $values;
		}
		$pro = null;
		foreach ( $schema as $key => $field ) {
			if ( is_array( $field ) && Fields::stores( $field ) && 'pro' === Fields::tier( $field ) && Kit::pro_field_available( $id, $key, $field ) ) {
				$pro = null === $pro ? Kit::values( $id, 'pro' ) : $pro;
				if ( array_key_exists( $key, $pro ) ) {
					$values[ $key ] = $pro[ $key ];
				}
			}
		}
		return $values;
	}

	/** update-settings: same sanitizer path as a settings save and the WP-CLI set command. */
	public static function run_update_settings( $id, $input = null ) {
		$plugins = Kit::plugins();
		if ( ! isset( $plugins[ $id ] ) ) {
			return self::unknown_plugin( $id );
		}
		$settings = ( is_array( $input ) && isset( $input['settings'] ) && is_array( $input['settings'] ) ) ? $input['settings'] : array();
		if ( ! $settings ) {
			return new \WP_Error( 'jiggly_invalid_input', __( 'Send a settings object with at least one setting.', 'jiggly-table-of-contents' ), array( 'status' => 400 ) );
		}
		$schema   = Kit::schema( $id );
		$unknown  = array();
		$needs_pro = array();
		$by_tier  = array( 'free' => array(), 'pro' => array() );
		foreach ( $settings as $key => $value ) {
			$key = (string) $key;
			if (
				'' === $key || '_' === substr( $key, 0, 1 ) || ! isset( $schema[ $key ] ) || ! is_array( $schema[ $key ] )
				|| ! Fields::stores( $schema[ $key ] ) || self::is_protected( $schema[ $key ] )
			) {
				$unknown[] = $key;
				continue;
			}
			$tier = Fields::tier( $schema[ $key ] );
			if ( 'pro' === $tier && ! Kit::pro_field_available( $id, $key, $schema[ $key ] ) ) {
				$needs_pro[] = $key;
				continue;
			}
			$by_tier[ $tier ][ $key ] = $value;
		}
		if ( $unknown ) {
			return new \WP_Error(
				'jiggly_unknown_settings',
				/* translators: %s: comma separated setting ids. */
				sprintf( __( 'Unknown or protected settings: %s. Nothing was saved.', 'jiggly-table-of-contents' ), self::list_keys( $unknown ) ),
				array( 'status' => 400, 'unknown' => array_values( $unknown ) )
			);
		}
		if ( $needs_pro ) {
			return new \WP_Error(
				'jiggly_pro_required',
				/* translators: %s: comma separated setting ids. */
				sprintf( __( 'These settings need an active Pro license: %s. Nothing was saved.', 'jiggly-table-of-contents' ), self::list_keys( $needs_pro ) ),
				array( 'status' => 403, 'pro_required' => array_values( $needs_pro ) )
			);
		}
		foreach ( $by_tier as $tier => $values ) {
			if ( $values ) {
				Kit::store_values( $id, $tier, $values );
			}
		}
		$saved   = array();
		$current = self::readable_values( $id, $schema );
		foreach ( $settings as $key => $raw ) {
			$key           = (string) $key;
			$stored        = isset( $current[ $key ] ) ? $current[ $key ] : null;
			$saved[ $key ] = array(
				'value'                => $stored,
				'changed_by_sanitizer' => Kit::value_changed( $schema[ $key ], $raw, $stored ),
			);
		}
		return array(
			'plugin' => $id,
			'saved'  => $saved,
		);
	}

	/** reset-settings: the Tools reset, behind an explicit confirm. */
	public static function run_reset_settings( $id, $input = null ) {
		$plugins = Kit::plugins();
		if ( ! isset( $plugins[ $id ] ) ) {
			return self::unknown_plugin( $id );
		}
		if ( ! is_array( $input ) || ! isset( $input['confirm'] ) || true !== $input['confirm'] ) {
			return new \WP_Error( 'jiggly_confirm_required', __( 'Resetting returns the settings to their defaults. Send confirm set to true after the owner agrees.', 'jiggly-table-of-contents' ), array( 'status' => 400 ) );
		}
		Kit::reset_data( $id );
		return array(
			'plugin' => $id,
			'reset'  => true,
		);
	}

	/** export-settings: the Tools export. */
	public static function run_export_settings( $id ) {
		$plugins = Kit::plugins();
		if ( ! isset( $plugins[ $id ] ) ) {
			return self::unknown_plugin( $id );
		}
		// The Tools screen export stays as it is; over the Abilities API the reader is a remote model, so protected values are masked.
		$data = self::mask_export( $id, Kit::export_data( $id ) );
		return array(
			'export' => $data,
			'json'   => (string) wp_json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ),
		);
	}

	/** Replace the value of every protected field in an export's free and pro sections with the hidden marker. */
	private static function mask_export( $id, $data ) {
		if ( ! is_array( $data ) ) {
			return array();
		}
		$schema = Kit::schema( $id );
		foreach ( array( 'free', 'pro' ) as $section ) {
			if ( ! isset( $data[ $section ] ) || ! is_array( $data[ $section ] ) ) {
				continue;
			}
			foreach ( $data[ $section ] as $key => $value ) {
				if ( isset( $schema[ $key ] ) && is_array( $schema[ $key ] ) && self::is_protected( $schema[ $key ] ) ) {
					$data[ $section ][ $key ] = self::HIDDEN;
				}
			}
		}
		return $data;
	}

	/**
	 * Drop from an import payload every key update-settings refuses. Returns the cleaned payload and the dropped keys.
	 *
	 * @return array array( cleaned payload, string[] skipped keys )
	 */
	private static function strip_protected_import( $id, array $data ) {
		$schema  = Kit::schema( $id );
		$pro_on  = Kit::pro_active( $id );
		$skipped = array();
		foreach ( array( 'free', 'pro' ) as $section ) {
			if ( ! isset( $data[ $section ] ) || ! is_array( $data[ $section ] ) ) {
				continue;
			}
			$dropped = false;
			foreach ( array_keys( $data[ $section ] ) as $key ) {
				$k         = (string) $key;
				$field     = ( isset( $schema[ $k ] ) && is_array( $schema[ $k ] ) ) ? $schema[ $k ] : null;
				$needs_pro = 'pro' === $section || ( null !== $field && 'pro' === Fields::tier( $field ) );
				$drop      = '_' === substr( $k, 0, 1 )
					|| ( null !== $field && self::is_protected( $field ) )
					|| ( $needs_pro && ! $pro_on && ! Kit::pro_field_available( $id, $k, null === $field ? array() : $field ) );
				if ( $drop ) {
					unset( $data[ $section ][ $key ] );
					$skipped[ $k ] = true;
					$dropped       = true;
				}
			}
			// A Pro section with nothing left in it must not reach the Pro add-on, which would store it as empty.
			if ( 'pro' === $section && $dropped && ! $data[ $section ] ) {
				unset( $data[ $section ] );
			}
		}
		return array( $data, array_keys( $skipped ) );
	}

	/** import-settings: the Tools import, with an optional dry run. */
	public static function run_import_settings( $id, $input = null ) {
		$plugins = Kit::plugins();
		if ( ! isset( $plugins[ $id ] ) ) {
			return self::unknown_plugin( $id );
		}
		$json = ( is_array( $input ) && isset( $input['json'] ) && is_string( $input['json'] ) ) ? $input['json'] : '';
		if ( '' === $json || strlen( $json ) > self::MAX_IMPORT_BYTES ) {
			return new \WP_Error( 'jiggly_invalid_input', __( 'Send the JSON text of an export from this plugin.', 'jiggly-table-of-contents' ), array( 'status' => 400 ) );
		}
		$dry = is_array( $input ) && ! empty( $input['dry_run'] );
		$decoded = json_decode( $json, true );
		$skipped = array();
		if ( is_array( $decoded ) ) {
			list( $decoded, $skipped ) = self::strip_protected_import( $id, $decoded );
			$res                       = Kit::import_data( $id, $decoded, $dry );
		} else {
			$res = array( 'ok' => false, 'changed' => array() );
		}
		if ( empty( $res['ok'] ) ) {
			return new \WP_Error( 'jiggly_bad_export', __( 'That is not an export made by export-settings or the Export and import tab of this plugin.', 'jiggly-table-of-contents' ), array( 'status' => 400 ) );
		}
		$schema  = Kit::schema( $id );
		$changed = isset( $res['changed'] ) && is_array( $res['changed'] ) ? $res['changed'] : array();
		foreach ( $changed as $key => $diff ) {
			if ( isset( $schema[ $key ] ) && is_array( $schema[ $key ] ) && self::is_protected( $schema[ $key ] ) ) {
				$changed[ $key ] = array( 'old' => self::HIDDEN, 'new' => self::HIDDEN );
			}
		}
		return array(
			'plugin'  => $id,
			'dry_run' => $dry,
			'changed' => $changed,
			'skipped_protected' => $skipped,
		);
	}

	/** A plugin action declared through register_plugin 'abilities'. */
	public static function run_action( $id, $slug, $input = null ) {
		$plugins = Kit::plugins();
		if ( ! isset( $plugins[ $id ]['abilities'][ $slug ] ) || ! is_array( $plugins[ $id ]['abilities'][ $slug ] ) ) {
			return self::unknown_plugin( $id );
		}
		$def  = $plugins[ $id ]['abilities'][ $slug ];
		$args = is_array( $input ) ? $input : array();
		if ( ! empty( $def['destructive'] ) && ( ! isset( $args['confirm'] ) || true !== $args['confirm'] ) ) {
			return new \WP_Error( 'jiggly_confirm_required', __( 'This action changes or deletes data. Send confirm set to true after the owner agrees.', 'jiggly-table-of-contents' ), array( 'status' => 400 ) );
		}
		if ( ! is_callable( $def['callback'] ) ) {
			return new \WP_Error( 'jiggly_action_failed', __( 'This action is not available.', 'jiggly-table-of-contents' ), array( 'status' => 500 ) );
		}
		try {
			$result = call_user_func( $def['callback'], $args, $id );
		} catch ( \Throwable $e ) {
			return new \WP_Error( 'jiggly_action_failed', __( 'This action failed.', 'jiggly-table-of-contents' ), array( 'status' => 500 ) );
		}
		if ( $result instanceof \WP_Error ) {
			return $result;
		}
		return is_array( $result ) ? $result : array( 'result' => $result );
	}

	/** Error for an id that is no longer registered. */
	private static function unknown_plugin( $id ) {
		return new \WP_Error( 'jiggly_unknown_plugin', __( 'Unknown Jiggly plugin.', 'jiggly-table-of-contents' ), array( 'status' => 404 ) );
	}

	/** Setting ids for an error message: tags stripped, at most 20 shown. */
	private static function list_keys( array $keys ) {
		$shown = array();
		foreach ( array_slice( $keys, 0, 20 ) as $k ) {
			$shown[] = self::plain( $k );
		}
		return implode( ', ', $shown ) . ( count( $keys ) > 20 ? ', ...' : '' );
	}

	/* ------------------------------------------------------------ lint of plugin actions */

	/** Lint problems for the abilities key of one plugin (read by Kit::compute_lint). */
	public static function lint( $id ) {
		$plugins = Kit::plugins();
		if ( ! isset( $plugins[ $id ] ) ) {
			return array();
		}
		$collisions = array();
		foreach ( array_keys( $plugins ) as $other ) {
			if ( $other === $id ) {
				break; // Only a later registration is the one that loses.
			}
			if ( self::ability_name( $other, 'x' ) === self::ability_name( $id, 'x' ) ) {
				$collisions[] = "abilities: id '$id' gives the same ability names as '$other' (underscores become hyphens), so its abilities are not registered";
			}
		}
		if ( ! array_key_exists( 'abilities', $plugins[ $id ] ) || array() === $plugins[ $id ]['abilities'] ) {
			return $collisions;
		}
		$declared = $plugins[ $id ]['abilities'];
		if ( ! is_array( $declared ) ) {
			return array( "abilities: must be an array of slug => definition" );
		}
		$problems = $collisions;
		foreach ( $declared as $slug => $def ) {
			foreach ( self::action_problems( (string) $slug, $def ) as $problem ) {
				$problems[] = 'abilities: ' . $problem;
			}
		}
		return $problems;
	}

	/** Problems with one declared plugin action. Empty when the action may be registered. */
	public static function action_problems( $slug, $def ) {
		$problems = array();
		$slug     = (string) $slug;
		$len      = strlen( $slug );
		if ( 0 === $len || $len > 40 || strspn( $slug, 'abcdefghijklmnopqrstuvwxyz0123456789-' ) !== $len || '-' === $slug[0] || '-' === $slug[ $len - 1 ] ) {
			$problems[] = "slug '$slug' must be 1 to 40 lower case letters, numbers and hyphens, not starting or ending with a hyphen";
		}
		if ( in_array( $slug, self::VERBS, true ) ) {
			$problems[] = "slug '$slug' is reserved by the kit";
		}
		if ( ! is_array( $def ) ) {
			$problems[] = "'$slug' definition is not an array";
			return $problems;
		}
		foreach ( array( 'label', 'description' ) as $req ) {
			if ( empty( $def[ $req ] ) || ! is_string( $def[ $req ] ) ) {
				$problems[] = "'$slug' is missing '$req'";
			} elseif ( Fields::has_dash( $def[ $req ] ) ) {
				$problems[] = "'$slug' $req contains an em or en dash";
			}
		}
		if ( empty( $def['callback'] ) || ! is_callable( $def['callback'] ) ) {
			$problems[] = "'$slug' callback is not callable";
		}
		if ( isset( $def['input_schema'] ) && ( ! is_array( $def['input_schema'] ) || ! isset( $def['input_schema']['type'] ) || 'object' !== $def['input_schema']['type'] ) ) {
			$problems[] = "'$slug' input_schema must be an array with type 'object'";
		}
		if ( isset( $def['output_schema'] ) && ! is_array( $def['output_schema'] ) ) {
			$problems[] = "'$slug' output_schema must be an array";
		}
		if ( ! empty( $def['destructive'] ) ) {
			if ( ! empty( $def['readonly'] ) ) {
				$problems[] = "'$slug' cannot be both readonly and destructive";
			}
			if ( ! isset( $def['input_schema']['properties']['confirm'] ) ) {
				$problems[] = "'$slug' is destructive, so its input_schema must declare 'confirm'";
			}
		}
		return $problems;
	}

	/* ------------------------------------------------------------ Overview panel */

	/** "Set up with an AI assistant" panel on the Jiggly > Overview screen (one place for every plugin; heading renamed in kit 1.8.0). */
	public static function render_connect_panel() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$url = self::mcp_url();

		echo '<section id="jiggly-connect-ai" class="jiggly-overview-section jiggly-connect" aria-labelledby="jiggly-connect-h2">';
		echo '<h2 id="jiggly-connect-h2">' . esc_html__( 'Set up with an AI assistant', 'jiggly-table-of-contents' ) . '</h2>';
		echo '<p class="jiggly-overview-section-lead">' . esc_html__( 'Let an assistant such as Claude Code, Claude Desktop, Antigravity or Gemini CLI read and change supported settings in Jiggly plugins that offer WordPress abilities. It works through the WordPress Abilities API, uses the same sanitizers as the settings screens, and can only do what its WordPress user is allowed to do.', 'jiggly-table-of-contents' ) . '</p>';

		if ( ! self::available() ) {
			echo '<p class="jiggly-connect-note jiggly-connect-needs">' . esc_html__( 'Needs WordPress 6.9 or newer.', 'jiggly-table-of-contents' ) . '</p>';
			echo '</section>';
			return;
		}
		if ( ! self::enabled_all() ) {
			echo '<p class="jiggly-connect-note">' . esc_html__( 'AI access to Jiggly plugins is switched off on this site.', 'jiggly-table-of-contents' ) . '</p>';
			echo '</section>';
			return;
		}
		if ( ! self::adapter_active() ) {
			echo '<div class="jiggly-connect-note jiggly-connect-adapter">';
			echo '<p>' . esc_html__( 'Assistants reach WordPress abilities through the official MCP Adapter plugin, which is not active on this site. Jiggly does not bundle it. Install and activate it, then come back to this screen.', 'jiggly-table-of-contents' ) . '</p>';
			echo '<p><a class="button" href="' . esc_url( admin_url( 'plugin-install.php?s=mcp-adapter&tab=search&type=term' ) ) . '">' . esc_html__( 'Find the MCP Adapter plugin', 'jiggly-table-of-contents' ) . '</a></p>';
			echo '</div>';
		}

		echo '<ol class="jiggly-connect-steps">';

		echo '<li><strong>' . esc_html__( 'Create a separate user for the assistant.', 'jiggly-table-of-contents' ) . '</strong> ';
		echo esc_html__( 'Give it only the access it needs. Jiggly abilities need the same access as the Jiggly settings screens, normally an Administrator. Do not hand over your own login.', 'jiggly-table-of-contents' ) . ' ';
		echo '<a href="' . esc_url( admin_url( 'user-new.php' ) ) . '">' . esc_html__( 'Add a user', 'jiggly-table-of-contents' ) . '</a></li>';

		echo '<li><strong>' . esc_html__( 'Create an Application Password for that user.', 'jiggly-table-of-contents' ) . '</strong> ';
		echo esc_html__( 'Open the assistant user from the users list (not your own account), scroll to Application Passwords, name the password after the assistant and copy it once. Application Passwords need an HTTPS site. Jiggly never shows or stores the password. Make one per assistant so you can revoke each on its own.', 'jiggly-table-of-contents' ) . ' ';
		echo '<a href="' . esc_url( admin_url( 'users.php' ) ) . '">' . esc_html__( 'Open the users list', 'jiggly-table-of-contents' ) . '</a></li>';

		echo '<li><strong>' . esc_html__( 'Give the assistant this address.', 'jiggly-table-of-contents' ) . '</strong>';
		echo '<div class="jiggly-connect-copy">';
		echo '<label class="screen-reader-text" for="jiggly-connect-url">' . esc_html__( 'MCP address of this site', 'jiggly-table-of-contents' ) . '</label>';
		echo '<input type="text" id="jiggly-connect-url" class="large-text code" readonly value="' . esc_attr( $url ) . '">';
		echo '<button type="button" class="button jiggly-copy" data-jiggly-copy="#jiggly-connect-url" aria-label="' . esc_attr__( 'Copy MCP address', 'jiggly-table-of-contents' ) . '">' . esc_html__( 'Copy', 'jiggly-table-of-contents' ) . '</button>';
		echo '</div></li>';

		echo '<li><strong>' . esc_html__( 'Connect your assistant.', 'jiggly-table-of-contents' ) . '</strong>';
		echo '<ul class="jiggly-connect-clients">';
		echo '<li><strong>' . esc_html__( 'Claude Code:', 'jiggly-table-of-contents' ) . '</strong> ' . esc_html__( 'run this in a terminal. Replace BASE64 with the base64 text of username:application-password.', 'jiggly-table-of-contents' );
		echo '<pre class="jiggly-connect-code"><code>' . esc_html( 'claude mcp add --transport http my-site ' . $url . ' --header "Authorization: Basic BASE64"' ) . '</code></pre></li>';
		echo '<li><strong>' . esc_html__( 'Claude Desktop, Antigravity and Gemini CLI:', 'jiggly-table-of-contents' ) . '</strong> ' . esc_html__( 'add an MCP server that runs the npx proxy below, with your site address, the assistant user name and its application password.', 'jiggly-table-of-contents' );
		echo '<pre class="jiggly-connect-code"><code>' . esc_html( 'npx -y @automattic/mcp-wordpress-remote@latest' ) . '</code></pre>';
		echo '<p>' . esc_html__( 'Set these three environment values for it:', 'jiggly-table-of-contents' ) . ' <code>WP_API_URL</code> (' . esc_html( home_url( '/' ) ) . '), <code>WP_API_USERNAME</code>, <code>WP_API_PASSWORD</code>.</p></li>';
		echo '</ul></li>';

		echo '<li><strong>' . esc_html__( 'Start with this prompt.', 'jiggly-table-of-contents' ) . '</strong>';
		echo '<div class="jiggly-connect-copy">';
		echo '<label class="screen-reader-text" for="jiggly-connect-prompt">' . esc_html__( 'Starter prompt', 'jiggly-table-of-contents' ) . '</label>';
		echo '<textarea id="jiggly-connect-prompt" class="large-text" rows="5" readonly>' . esc_textarea( self::starter_prompt() ) . '</textarea>';
		echo '<button type="button" class="button jiggly-copy" data-jiggly-copy="#jiggly-connect-prompt" aria-label="' . esc_attr__( 'Copy starter prompt', 'jiggly-table-of-contents' ) . '">' . esc_html__( 'Copy', 'jiggly-table-of-contents' ) . '</button>';
		echo '</div></li>';

		echo '</ol>';
		echo '</section>';
	}

	/** The prompt a site owner pastes into a connected assistant. */
	public static function starter_prompt() {
		return __( 'You are connected to my WordPress site. Call mcp-adapter-discover-abilities, list the abilities whose names start with jiggly-, call each jiggly-*/describe, then tell me which Jiggly plugins are installed and how each is set up. Before you change anything, show me the exact settings you will change and wait for my yes.', 'jiggly-table-of-contents' );
	}
}
