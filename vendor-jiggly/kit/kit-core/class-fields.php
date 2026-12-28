<?php
/**
 * Settings schema types: render, sanitize, defaults and lint (STEP-0-CONTRACTS 2.3, 2.4).
 *
 * Rendering is deliberately plain: one table row per setting, an info toggle carrying the help text.
 * The admin screen may restyle the look; the schema keys and the stored values stay the same.
 *
 * @package Jiggly\Kit
 */

namespace Jiggly\Kit\V1;

defined( 'ABSPATH' ) || exit;

/**
 * Field helpers. Internal to the kit; plugins never call this class directly.
 *
 * @internal
 */
class Fields {

	/** Types that render but store nothing. */
	const NO_STORAGE = array( 'heading', 'disabled', 'teaser' );

	/** Every type the kit knows. */
	const TYPES = array( 'checkbox', 'number', 'text', 'textarea', 'select', 'multi', 'color', 'template', 'template_area', 'selectors', 'heading', 'disabled', 'custom', 'teaser' );

	/**
	 * Does this field store a value?
	 *
	 * @param array $field Field definition.
	 * @return bool
	 */
	public static function stores( array $field ) {
		return ! in_array( isset( $field['type'] ) ? $field['type'] : '', self::NO_STORAGE, true );
	}

	/**
	 * Default values for the stored fields of one tier.
	 *
	 * @param array  $schema Schema keyed by id.
	 * @param string $tier   free | pro.
	 * @return array
	 */
	public static function defaults( array $schema, $tier ) {
		$out = array();
		foreach ( $schema as $id => $field ) {
			if ( self::stores( $field ) && self::tier( $field ) === $tier ) {
				$out[ $id ] = isset( $field['default'] ) ? $field['default'] : null;
			}
		}
		return $out;
	}

	/**
	 * Tier of a field, free when missing (the lint reports the missing key).
	 *
	 * @param array $field Field definition.
	 * @return string
	 */
	public static function tier( array $field ) {
		return ( isset( $field['tier'] ) && 'pro' === $field['tier'] ) ? 'pro' : 'free';
	}

	/**
	 * Is this a full-width custom row (CR-017 'layout' => 'full')?
	 *
	 * @param array $field Field definition.
	 * @return bool
	 */
	public static function is_full( array $field ) {
		return isset( $field['type'], $field['layout'] ) && 'custom' === $field['type'] && 'full' === $field['layout'];
	}

	/**
	 * Sanitize one value for its field.
	 *
	 * @param array  $field Field definition.
	 * @param mixed  $value Raw value.
	 * @param array  $input Whole submitted array (passed to custom sanitizers).
	 * @param mixed  $stored Value saved now. A select or multi keeps a saved choice that is not offered at the moment
	 *                       (for example a Pro choice while the license is off) when the same value is submitted.
	 * @return mixed
	 */
	public static function sanitize( array $field, $value, array $input = array(), $stored = null ) {
		$default = isset( $field['default'] ) ? $field['default'] : null;
		if ( ! empty( $field['sanitize'] ) && is_callable( $field['sanitize'] ) ) {
			// A function name that does not start with "jiggly" is a PHP or WordPress function (trim, esc_url_raw) and gets
			// the value only: extra arguments throw in PHP or fill its optional parameters (the second parameter of
			// esc_url_raw is its protocol list, so the field array there empties every URL). Arrays, closures,
			// 'Class::method' and jiggly_ functions get the value, the field and the whole input.
			if ( is_string( $field['sanitize'] ) && false === strpos( $field['sanitize'], '::' ) && 0 !== stripos( $field['sanitize'], 'jiggly' ) ) {
				return call_user_func( $field['sanitize'], $value );
			}
			return call_user_func( $field['sanitize'], $value, $field, $input );
		}
		switch ( $field['type'] ) {
			case 'checkbox':
				return ( ! empty( $value ) && '0' !== $value ) ? 1 : 0;

			case 'number':
				if ( ! is_numeric( $value ) ) {
					return $default;
				}
				$step  = isset( $field['step'] ) ? $field['step'] : 1;
				$whole = ( (float) $step === floor( (float) $step ) );
				$num   = $whole ? (int) round( (float) $value ) : (float) $value;
				if ( isset( $field['min'] ) && $num < $field['min'] ) {
					$num = $field['min'];
				}
				if ( isset( $field['max'] ) && $num > $field['max'] ) {
					$num = $field['max'];
				}
				return $num;

			case 'select':
				$choices = self::choices( $field );
				$value   = is_scalar( $value ) ? (string) $value : '';
				if ( array_key_exists( $value, $choices ) ) {
					return $value;
				}
				return ( '' !== $value && is_scalar( $stored ) && (string) $stored === $value ) ? $value : $default;

			case 'multi':
				$choices = self::choices( $field );
				$saved   = array_map( 'strval', array_filter( (array) $stored, 'is_scalar' ) );
				$out     = array();
				foreach ( (array) $value as $item ) {
					$item = is_scalar( $item ) ? (string) $item : '';
					if ( '' !== $item && ( array_key_exists( $item, $choices ) || in_array( $item, $saved, true ) ) && ! in_array( $item, $out, true ) ) {
						$out[] = $item;
					}
				}
				return $out;

			case 'color':
				$value = is_scalar( $value ) ? trim( (string) $value ) : '';
				if ( '' === $value ) {
					return '';
				}
				$hex = sanitize_hex_color( $value );
				return $hex ? $hex : $default;

			case 'textarea':
			case 'template_area':
				return is_scalar( $value ) ? sanitize_textarea_field( (string) $value ) : $default;

			case 'selectors':
				// One CSS selector per line: tags stripped, lines trimmed, empty lines dropped.
				$lines = array();
				foreach ( explode( chr( 10 ), is_scalar( $value ) ? str_replace( chr( 13 ), '', (string) $value ) : '' ) as $line ) {
					$line = trim( wp_strip_all_tags( $line ) );
					if ( '' !== $line ) {
						$lines[] = $line;
					}
				}
				return implode( chr( 10 ), $lines );

			case 'custom':
				// A custom field without its own sanitizer keeps nothing it cannot vouch for.
				return $default;

			case 'text':
			case 'template':
			default:
				return is_scalar( $value ) ? sanitize_text_field( (string) $value ) : $default;
		}
	}

	/**
	 * Lint a plugin's OWN schema (before any filter), per contract 2.3.
	 *
	 * @param array  $schema Schema keyed by id.
	 * @param array  $tabs   Registered tabs.
	 * @return string[] Problems, empty when clean.
	 */
	/**
	 * Check whether a string contains an em dash or en dash (or their HTML entities).
	 *
	 * @param string $text Text to check.
	 * @return bool
	 */
	public static function has_dash( $text ) {
		if ( ! is_string( $text ) || '' === $text ) {
			return false;
		}
		$pattern = '/\x{2014}|\x{2013}|&' . 'mdash;|&' . 'ndash;|&#' . '8212;|&#' . '8211;/u';
		return (bool) preg_match( $pattern, $text );
	}

	public static function lint( array $schema, array $tabs ) {
		$problems = array();
		// Sanitizers can depend on the current user's capabilities (for example unfiltered_html), so the
		// default-passes-its-own-sanitizer check runs only for administrators, where it is meaningful.
		$check_defaults = ! function_exists( 'current_user_can' ) || current_user_can( 'manage_options' );
		foreach ( $tabs as $tab_id => $entry ) {
			if ( in_array( (string) $tab_id, Kit::RESERVED_TABS, true ) ) {
				$problems[] = "tab id '$tab_id' is reserved by the kit (" . implode( ', ', Kit::RESERVED_TABS ) . ')';
			}
		}
		foreach ( $schema as $id => $field ) {
			if ( ! is_array( $field ) ) {
				$problems[] = "$id: definition is not an array";
				continue;
			}
			$type = isset( $field['type'] ) ? $field['type'] : '';
			if ( ! in_array( $type, self::TYPES, true ) ) {
				$problems[] = "$id: unknown type '$type'";
			}
			foreach ( array( 'tab', 'group', 'label' ) as $req ) {
				if ( empty( $field[ $req ] ) ) {
					$problems[] = "$id: missing '$req'";
				}
			}
			if ( ! empty( $field['tab'] ) ) {
				if ( in_array( (string) $field['tab'], Kit::RESERVED_TABS, true ) ) {
					$problems[] = "row '$id' uses reserved tab id '{$field['tab']}'";
				} elseif ( ! isset( $tabs[ $field['tab'] ] ) ) {
					$problems[] = "$id: tab '{$field['tab']}' is not a registered tab";
				}
			}
			if ( ! isset( $field['tier'] ) || ! in_array( $field['tier'], array( 'free', 'pro' ), true ) ) {
				$problems[] = "$id: missing or bad 'tier' (free | pro)";
			}
			if ( 'heading' !== $type && empty( $field['help'] ) ) {
				$problems[] = "$id: missing 'help'";
			}
			if ( isset( $field['tier'] ) && 'pro' === $field['tier'] && 'teaser' !== $type ) {
				$problems[] = "$id: a free plugin may declare a pro setting only as type 'teaser'";
			}
			if ( 'custom' === $type && empty( $field['drawn_by'] ) && ( empty( $field['render'] ) || empty( $field['sanitize'] ) ) ) {
				$problems[] = "$id: custom type needs 'render' and 'sanitize' callables";
			}
			// CR-017: a drawn_by row stores a value whose control another (full-width custom) row draws.
			if ( ! empty( $field['drawn_by'] ) ) {
				$host = (string) $field['drawn_by'];
				if ( 'custom' !== $type || empty( $field['sanitize'] ) ) {
					$problems[] = "$id: a drawn_by row must be type 'custom' with a 'sanitize' callable";
				}
				if ( ! isset( $schema[ $host ] ) || ! is_array( $schema[ $host ] ) || ! self::is_full( $schema[ $host ] ) ) {
					$problems[] = "$id: drawn_by '$host' is not a full-width custom row of this schema";
				} elseif ( ( isset( $field['tab'] ) ? $field['tab'] : '' ) !== ( isset( $schema[ $host ]['tab'] ) ? $schema[ $host ]['tab'] : '' ) ) {
					$problems[] = "$id: drawn_by '$host' is on another tab";
				}
			}
			if ( isset( $field['layout'] ) && ! ( 'full' === $field['layout'] && 'custom' === $type ) ) {
				$problems[] = "$id: 'layout' => 'full' is only for custom rows";
			}
			foreach ( array( 'label', 'help', 'title', 'desc', 'sentence', 'text' ) as $str_key ) {
				if ( isset( $field[ $str_key ] ) && is_string( $field[ $str_key ] ) && self::has_dash( $field[ $str_key ] ) ) {
					$problems[] = "$id: '$str_key' contains an em dash or en dash";
				}
			}
			if ( in_array( $type, array( 'select', 'multi' ), true ) ) {
				if ( array_key_exists( 'options', $field ) ) {
					$problems[] = "$id: use 'choices', not 'options'";
				}
				if ( empty( self::choices( $field ) ) ) {
					$problems[] = "$id: missing or empty 'choices'";
				}
				if ( 'select' === $type && isset( $field['display'] ) && 'corners' === $field['display'] && 4 !== count( self::choices( $field ) ) ) {
					$problems[] = "$id: corners display needs exactly four choices";
				}
			}
			foreach ( array( 'options', 'choices' ) as $list_key ) {
				$list = 'choices' === $list_key ? self::choices( $field ) : ( ! empty( $field[ $list_key ] ) && is_array( $field[ $list_key ] ) ? $field[ $list_key ] : array() );
				foreach ( $list as $opt_key => $opt_val ) {
					$opt_label = is_array( $opt_val ) && isset( $opt_val['label'] ) ? $opt_val['label'] : ( is_string( $opt_val ) ? $opt_val : '' );
					if ( self::has_dash( $opt_label ) ) {
						$problems[] = "$id: option '$opt_key' contains an em dash or en dash";
					}
				}
			}
			if ( self::stores( $field ) ) {
				if ( ! array_key_exists( 'default', $field ) ) {
					$problems[] = "$id: missing 'default'";
				} elseif ( $check_defaults && empty( $field['guarded'] ) && self::sanitize( $field, $field['default'] ) !== $field['default'] ) {
					// A 'guarded' field's sanitizer returns the stored value to a user without its capability.
					$problems[] = "$id: default does not pass its own sanitizer";
				}
			}
		}
		return $problems;
	}

	/**
	 * Resolve field choices (array or callable returning an array).
	 *
	 * @param array $field Field schema.
	 * @return array
	 */
	public static function choices( array $field ) {
		if ( ! isset( $field['choices'] ) ) {
			return array();
		}
		if ( is_array( $field['choices'] ) ) {
			return $field['choices'];
		}
		if ( is_callable( $field['choices'] ) ) {
			$choices = call_user_func( $field['choices'] );
			return is_array( $choices ) ? $choices : array();
		}
		return array();
	}

	/**
	 * Render one schema row.
	 *
	 * @param string $id      Setting id.
	 * @param array  $field   Field definition.
	 * @param mixed  $value   Current value.
	 * @param string $name    Form name, e.g. jiggly_share_buttons_settings[more_after].
	 * @param string $go_pro  URL of the Go Pro tab on this screen.
	 * @param array  $plugin  Plugin manifest (for resolving illus assets).
	 * @param mixed  $default Default value (used for color picker data-default-color).
	 */
	public static function render_row( $id, array $field, $value, $name, $go_pro, array $plugin = array(), $default = null ) {
		$type  = $field['type'];
		$label = isset( $field['label'] ) ? $field['label'] : $id;
		$slug  = str_replace( '_', '-', sanitize_key( $id ) );
		$dom   = 'jiggly-field-' . $slug;

		if ( 'heading' === $type || ! empty( $field['drawn_by'] ) ) {
			return; // CR-017: a drawn_by row's control is drawn by its host row.
		}

		if ( self::is_full( $field ) ) {
			// CR-017: across the card, no label column; the card title's info button carries this row's help.
			echo '<div class="jiggly-row jiggly-row-custom jiggly-row-full" id="' . esc_attr( $dom ) . '">';
			call_user_func( $field['render'], $id, $field, $value, $name );
			echo '</div>';
			return;
		}

		$desc          = isset( $field['desc'] ) ? (string) $field['desc'] : '';
		$desc_id       = '' !== $desc ? $dom . '-desc' : '';
		$info_text_id  = 'jiggly-info-' . $slug . '-text';
		$described_ids = array();
		if ( '' !== $desc_id ) {
			$described_ids[] = $desc_id;
		}
		if ( ! empty( $field['help'] ) ) {
			$described_ids[] = $info_text_id;
		}
		$described = ! empty( $described_ids ) ? ' aria-describedby="' . esc_attr( implode( ' ', $described_ids ) ) . '"' : '';

		$requires       = ! empty( $field['requires'] ) && is_array( $field['requires'] ) ? $field['requires'] : array();
		$requires_attr  = $requires ? ' data-jiggly-requires="' . esc_attr( wp_json_encode( $requires ) ) . '"' : '';
		$requires_unmet = ! empty( $field['_requires_unmet'] );
		$disabled_note  = '';
		if ( $requires ) {
			$disabled_note = '<p class="jiggly-help jiggly-requires"' . ( $requires_unmet ? '' : ' hidden' ) . '>' . esc_html__( 'Has no effect until the setting it depends on is turned on.', 'jiggly-table-of-contents' ) . '</p>';
		}

		$pro_badge = ( 'teaser' === $type ) ? ' <span class="jiggly-pro-badge">' . esc_html__( 'Pro', 'jiggly-table-of-contents' ) . '</span>' : '';

		echo '<div class="jiggly-row jiggly-row-' . esc_attr( $type ) . ( $requires_unmet ? ' jiggly-greyed' : '' ) . '"' . $requires_attr . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON attribute escaped above.
		echo '<div class="jiggly-row-label">';
		if ( in_array( $type, array( 'multi', 'disabled', 'custom', 'teaser' ), true ) ) {
			echo '<span class="jiggly-label-text" id="' . esc_attr( $dom ) . '-label">' . esc_html( $label ) . $pro_badge . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- badge is escaped.
		} else {
			echo '<label class="jiggly-label-text" for="' . esc_attr( $dom ) . '">' . esc_html( $label ) . $pro_badge . '</label>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- badge is escaped.
		}
		$illus = ! empty( $field['illus'] ) ? self::illustration( (string) $field['illus'], $plugin ) : '';
		if ( ! empty( $field['help'] ) ) {
			echo self::info_button( $slug, $label, (string) $field['help'], $illus ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside info_button().
		}
		echo '</div>';

		echo '<div class="jiggly-control">';
		switch ( $type ) {
			case 'teaser':
				// Kit 1.12.0: the Pro tag sits on the label; the link goes to the Pro page on JigglySoftware.com when known.
				$pro_url = ! empty( $plugin['pro']['url'] ) ? (string) $plugin['pro']['url'] : '';
				if ( '' !== $pro_url ) {
					echo '<a class="jiggly-see-pro" href="' . esc_url( $pro_url ) . '" target="_blank" rel="noopener">' . esc_html__( 'See Pro on JigglySoftware.com', 'jiggly-table-of-contents' ) . ' <span class="screen-reader-text">' . esc_html__( '(opens in a new tab)', 'jiggly-table-of-contents' ) . '</span></a>';
				} else {
					echo '<a class="jiggly-see-pro" href="' . esc_url( $go_pro ) . '">' . esc_html__( 'See Pro', 'jiggly-table-of-contents' ) . '</a>';
				}
				break;

			case 'disabled':
				echo '<label class="jiggly-switch is-disabled"><span class="screen-reader-text">' . esc_html( $label ) . '</span><input type="checkbox" role="switch" disabled' . $described . '><span class="jiggly-switch-track" aria-hidden="true"><span class="jiggly-switch-thumb"></span></span></label>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $described escaped above.
				echo ' <span class="jiggly-disabled-note">' . esc_html__( 'Not available on this site.', 'jiggly-table-of-contents' ) . '</span>';
				break;

			case 'checkbox':
				echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="0">';
				echo '<label class="jiggly-switch"><input type="checkbox" role="switch" class="jiggly-switch-input" id="' . esc_attr( $dom ) . '" name="' . esc_attr( $name ) . '" value="1"' . checked( ! empty( $value ), true, false ) . $described . '><span class="jiggly-switch-track" aria-hidden="true"><span class="jiggly-switch-thumb"></span></span></label>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $described escaped above.
				break;

			case 'number':
				$attrs = '';
				foreach ( array( 'min', 'max', 'step' ) as $a ) {
					if ( isset( $field[ $a ] ) ) {
						$attrs .= ' ' . $a . '="' . esc_attr( $field[ $a ] ) . '"';
					}
				}
				echo '<input type="number" class="small-text" id="' . esc_attr( $dom ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '"' . $attrs . $described . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $attrs and $described escaped above.
				break;

			case 'select':
				if ( isset( $field['display'] ) && 'corners' === $field['display'] ) {
					echo '<fieldset class="jiggly-corners jiggly-corners-advanced" id="' . esc_attr( $dom ) . '"' . $described . '><legend class="screen-reader-text">' . esc_html( $label ) . '</legend>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $described escaped above.
					echo '<span class="jiggly-corners-browser" aria-hidden="true"><span class="jiggly-corners-titlebar"><i></i><i></i><i></i></span><span class="jiggly-corners-lines"><i></i><i></i><i></i></span></span>';
					foreach ( self::choices( $field ) as $k => $text ) {
						echo '<label class="jiggly-corner-tile"><input type="radio" name="' . esc_attr( $name ) . '" value="' . esc_attr( $k ) . '"' . checked( (string) $value, (string) $k, false ) . '><span>' . esc_html( $text ) . '</span></label>';
					}
					echo '</fieldset>';
				} else {
					echo '<select id="' . esc_attr( $dom ) . '" name="' . esc_attr( $name ) . '"' . $described . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $described escaped above.
					$choices = self::choices( $field );
					foreach ( $choices as $k => $text ) {
						echo '<option value="' . esc_attr( $k ) . '"' . selected( (string) $value, (string) $k, false ) . '>' . esc_html( $text ) . '</option>';
					}
					// Without this option the browser would post the first choice over the saved one.
					if ( is_scalar( $value ) && '' !== (string) $value && ! array_key_exists( (string) $value, $choices ) ) {
						echo '<option value="' . esc_attr( $value ) . '" selected="selected">' . esc_html__( 'Saved choice (not available now)', 'jiggly-table-of-contents' ) . '</option>';
					}
					echo '</select>';
				}
				break;

			case 'multi':
				echo '<fieldset id="' . esc_attr( $dom ) . '"' . $described . '><legend class="screen-reader-text">' . esc_html( $label ) . '</legend><input type="hidden" name="' . esc_attr( $name ) . '[]" value="">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $described escaped above.
				$choices = self::choices( $field );
				foreach ( $choices as $k => $text ) {
					echo '<label class="jiggly-multi"><input type="checkbox" name="' . esc_attr( $name ) . '[]" value="' . esc_attr( $k ) . '"' . checked( in_array( (string) $k, array_map( 'strval', (array) $value ), true ), true, false ) . '> ' . esc_html( $text ) . '</label> ';
				}
				// Saved choices that are not offered now stay saved.
				foreach ( array_filter( (array) $value, 'is_scalar' ) as $item ) {
					if ( '' !== (string) $item && ! array_key_exists( (string) $item, $choices ) ) {
						echo '<input type="hidden" name="' . esc_attr( $name ) . '[]" value="' . esc_attr( $item ) . '">';
					}
				}
				echo '</fieldset>';
				break;

			case 'color':
				$def_attr = null !== $default ? ' data-default-color="' . esc_attr( (string) $default ) . '"' : '';
				echo '<input type="text" class="jiggly-color" id="' . esc_attr( $dom ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $value ) . '"' . $def_attr . $described . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
				break;

			case 'textarea':
			case 'template_area':
			case 'selectors':
				$rows = isset( $field['rows'] ) ? (int) $field['rows'] : 4;
				echo '<textarea class="large-text code" rows="' . esc_attr( $rows ) . '" id="' . esc_attr( $dom ) . '" name="' . esc_attr( $name ) . '"' . $described . '>' . esc_textarea( (string) $value ) . '</textarea>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $described escaped above.
				break;

			case 'custom':
				// A plugin-drawn control cannot take aria-describedby itself, so a named group carries the row's help.
				if ( ! empty( $described_ids ) ) {
					echo '<div class="jiggly-custom-control" role="group" aria-labelledby="' . esc_attr( $dom ) . '-label" aria-describedby="' . esc_attr( implode( ' ', $described_ids ) ) . '">';
				}
				call_user_func( $field['render'], $id, $field, $value, $name );
				if ( ! empty( $described_ids ) ) {
					echo '</div>';
				}
				break;

			case 'text':
			case 'template':
			default:
				$ph =isset( $field['placeholder'] ) ? ' placeholder="' . esc_attr( $field['placeholder'] ) . '"' : '';
				echo '<input type="text" class="regular-text" id="' . esc_attr( $dom ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $value ) . '"' . $ph . $described . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $ph and $described escaped above.
				break;
		}

		if ( '' !== $desc ) {
			echo '<p class="jiggly-help" id="' . esc_attr( $desc_id ) . '">' . esc_html( $desc ) . '</p>';
		}
		echo $disabled_note; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from esc_html__ above.
		echo '</div></div>';
	}

	/**
	 * Info button with accessible popover (1.4.2 Share Buttons pattern).
	 *
	 * @param string $slug  Sanitized hyphenated id.
	 * @param string $title Row or card title.
	 * @param string $help  Help text.
	 * @param string $illus Optional illustration HTML.
	 * @return string
	 */
	public static function info_button( $slug, $title, $help, $illus = '' ) {
		if ( '' === $help ) {
			return '';
		}
		$dom     = 'jiggly-info-' . $slug;
		$text_id = $dom . '-text';
		/* translators: %s: the setting name, for example Colors. */
		$label = sprintf( __( 'About: %s', 'jiggly-table-of-contents' ), $title );

		return '<span class="jiggly-info-wrap">'
			. '<button type="button" class="jiggly-info" aria-expanded="false" aria-controls="' . esc_attr( $dom ) . '" aria-label="' . esc_attr( $label ) . '">'
			. '<svg viewBox="0 0 24 24" width="12" height="12" aria-hidden="true" focusable="false"><circle cx="12" cy="8.4" r="1.6" fill="currentColor"/><rect x="10.9" y="11" width="2.2" height="6.8" rx="1.1" fill="currentColor"/></svg>'
			. '</button>'
			. '<span class="jiggly-info-pop" id="' . esc_attr( $dom ) . '" hidden>'
			. '<strong class="jiggly-info-title">' . esc_html( $title ) . '</strong>'
			. '<span class="jiggly-info-text" id="' . esc_attr( $text_id ) . '">' . esc_html( $help ) . '</span>'
			. $illus
			. '</span></span>';
	}

	/**
	 * Resolve an illustration id to an <img> from <plugin>/assets/illus/<id>.svg or .webp (CR-016).
	 *
	 * @param string $id     Illustration id.
	 * @param array  $plugin Plugin manifest.
	 * @return string
	 */
	public static function illustration( $id, array $plugin ) {
		if ( '' === $id || empty( $plugin['file'] ) ) {
			return '';
		}
		$slug = sanitize_file_name( $id );
		if ( '' === $slug ) {
			return '';
		}
		$dir = dirname( $plugin['file'] );
		foreach ( array( 'svg', 'webp' ) as $ext ) {
			$rel  = 'assets/illus/' . $slug . '.' . $ext;
			$path = $dir . '/' . $rel;
			if ( is_file( $path ) ) {
				$url   = plugins_url( $rel, $plugin['file'] );
				$dims  = '';
				if ( 'svg' === $ext ) {
					$head = file_get_contents( $path, false, null, 0, 512 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file.
					if ( is_string( $head ) && preg_match( '/viewBox\s*=\s*["\']\s*[\d.\-]+\s+[\d.\-]+\s+([\d.]+)\s+([\d.]+)\s*["\']/i', $head, $m ) ) {
						$dims = ' width="' . esc_attr( (string) (int) round( (float) $m[1] ) ) . '" height="' . esc_attr( (string) (int) round( (float) $m[2] ) ) . '"';
					}
				}
				return '<img class="jiggly-illus" src="' . esc_url( $url ) . '" alt=""' . $dims . '>';
			}
		}
		return '';
	}
}
