<?php
/**
 * Runtime translation integration for saved front end labels.
 *
 * @package Jiggly\TableOfContents
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers and translates labels without requiring a translation plugin.
 */
class Jiggly_Toc_Multilingual {

	/** Translation group shown by string translation plugins. */
	const CONTEXT = 'Jiggly Table of Contents';

	/**
	 * Saved settings that appear in front end output.
	 *
	 * @return array
	 */
	public static function strings() {
		return array(
			'toc_title'          => 'Table of contents title',
			'back_to_toc_label'  => 'Back to contents label',
			'toggle_show_label'  => 'Show toggle label',
			'toggle_hide_label'  => 'Hide toggle label',
			'show_more_label'    => 'Show more label',
			'show_less_label'    => 'Show less label',
			'no_headings_message' => 'No headings message',
		);
	}

	/** Add settings-save hooks. */
	public static function hooks() {
		add_action( 'updated_option', array( __CLASS__, 'updated_option' ), 10, 3 );
		add_action( 'added_option', array( __CLASS__, 'added_option' ), 10, 2 );
		// Polylang keeps registrations for one request only, and a settings Reset deletes the option without an update hook.
		add_action( 'admin_init', array( __CLASS__, 'register_current' ) );
	}

	/** Register the labels in use now, saved or default. */
	public static function register_current() {
		self::register_strings( (array) jiggly_toc_get() );
	}

	/**
	 * Register labels after the plugin option is updated.
	 *
	 * @param string $option    Option name.
	 * @param mixed  $old_value Previous value.
	 * @param mixed  $value     New value.
	 */
	public static function updated_option( $option, $old_value, $value ) {
		unset( $old_value );
		if ( 'jiggly_toc_settings' === $option && is_array( $value ) ) {
			self::register_strings( $value );
		}
	}

	/**
	 * Register labels after the plugin option is first added.
	 *
	 * @param string $option Option name.
	 * @param mixed  $value  Saved value.
	 */
	public static function added_option( $option, $value ) {
		if ( 'jiggly_toc_settings' === $option && is_array( $value ) ) {
			self::register_strings( $value );
		}
	}

	/**
	 * Register all nonempty saved labels with supported string translation plugins.
	 *
	 * @param array $settings Saved settings.
	 */
	public static function register_strings( array $settings ) {
		$defaults = jiggly_toc_defaults();
		foreach ( self::strings() as $key => $name ) {
			$value = isset( $settings[ $key ] ) && is_scalar( $settings[ $key ] ) ? (string) $settings[ $key ] : ( isset( $defaults[ $key ] ) ? (string) $defaults[ $key ] : '' );
			if ( '' === $value ) {
				continue;
			}
			if ( function_exists( 'has_action' ) && has_action( 'wpml_register_single_string' ) ) {
				do_action( 'wpml_register_single_string', self::CONTEXT, $name, $value ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Third-party WPML hook.
			}
			if ( function_exists( 'pll_register_string' ) ) {
				pll_register_string( $name, $value, self::CONTEXT, false );
			}
		}
	}

	/**
	 * Translate one saved label at render time.
	 *
	 * @param string $key   Setting key.
	 * @param string $value Stored fallback value.
	 * @return string
	 */
	public static function translate( $key, $value ) {
		$value   = (string) $value;
		$strings = self::strings();
		if ( ! isset( $strings[ $key ] ) ) {
			return $value;
		}
		if ( function_exists( 'has_filter' ) && has_filter( 'wpml_translate_single_string' ) ) {
			$translated = apply_filters( 'wpml_translate_single_string', $value, self::CONTEXT, $strings[ $key ] ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Third-party WPML hook.
			return is_scalar( $translated ) ? (string) $translated : $value;
		}
		if ( function_exists( 'pll__' ) ) {
			$translated = pll__( $value );
			return is_scalar( $translated ) ? (string) $translated : $value;
		}
		// TranslatePress and Weglot translate this plain escaped value in the final page output.
		return $value;
	}

	/**
	 * Whether the current locale was selected by WPML or Polylang.
	 *
	 * @return bool
	 */
	public static function switches_locale() {
		return ( function_exists( 'has_filter' ) && has_filter( 'wpml_translate_single_string' ) ) || function_exists( 'pll__' );
	}

	/**
	 * Current locale as a safe HTML language tag.
	 *
	 * @return string
	 */
	public static function lang() {
		if ( ! self::switches_locale() || ! function_exists( 'get_locale' ) ) {
			return '';
		}
		$locale = str_replace( '_', '-', (string) get_locale() );
		$lang   = '';
		foreach ( str_split( $locale ) as $character ) {
			if ( ctype_alnum( $character ) || '-' === $character ) {
				$lang .= $character;
			}
		}
		return substr( $lang, 0, 35 );
	}
}
