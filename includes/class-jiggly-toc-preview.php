<?php
/**
 * Live server-rendered TOC preview and Advanced settings search for Jiggly Table of Contents.
 *
 * @package Jiggly\TableOfContents
 */

defined( 'ABSPATH' ) || exit;

/**
 * Renders the live preview panel, handles the preview AJAX endpoint, and outputs the settings search bar.
 */
class Jiggly_Toc_Preview {

	const NONCE_ACTION = 'jiggly_toc_live_preview';
	const ADVANCED_TABS = array( 'placement', 'headings', 'appearance', 'compatibility' );

	/**
	 * Register admin hooks for preview, search, and assets.
	 */
	public static function hooks() {
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_action( 'wp_ajax_jiggly_toc_live_preview', array( __CLASS__, 'ajax_preview' ) );
		add_filter( 'jiggly/table-of-contents/easy/cards', array( __CLASS__, 'add_easy_preview_card' ) );

		foreach ( self::ADVANCED_TABS as $tab ) {
			add_action( "jiggly/table-of-contents/tab/{$tab}/before", array( __CLASS__, 'render_advanced_toolbar' ) );
			add_action( "jiggly/table-of-contents/tab/{$tab}/aside", array( __CLASS__, 'render_aside_panel' ) );
		}
	}

	/**
	 * Enqueue preview and search assets on the plugin settings page only.
	 */
	public static function enqueue_assets() {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only settings screen routing check.
		if ( 'jiggly-table-of-contents' !== $page ) {
			return;
		}
		wp_enqueue_style( 'jiggly-toc-frontend', JIGGLY_TOC_URL . 'assets/css/frontend.css', Jiggly_Toc_Frontend::style_deps(), JIGGLY_TOC_VERSION );
		// The preview shows unsaved values, so it always needs the rules for the optional settings.
		wp_add_inline_style( 'jiggly-toc-frontend', (string) file_get_contents( __DIR__ . '/../assets/css/options.css' ) . implode( '', array_map( 'jiggly_toc_counter_css', array_keys( jiggly_toc_extra_counters() ) ) ) );
		wp_enqueue_style( 'jiggly-toc-admin-ui', JIGGLY_TOC_URL . 'assets/css/admin-ui.css', array( 'jiggly-toc-frontend' ), JIGGLY_TOC_VERSION );
		wp_enqueue_script( 'jiggly-toc-admin-ui', JIGGLY_TOC_URL . 'assets/js/admin-ui.js', array(), JIGGLY_TOC_VERSION, true );
		wp_localize_script(
			'jiggly-toc-admin-ui',
			'jigglyTocAdmin',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( self::NONCE_ACTION ),
				'noMatch'  => __( 'No settings match', 'jiggly-table-of-contents' ),
				'oneMatch' => __( '1 setting matches', 'jiggly-table-of-contents' ),
				/* translators: %d: number of settings that match the search, always 2 or more. */
				'manyMatch' => __( '%d settings match', 'jiggly-table-of-contents' ),
			)
		);
	}

	/**
	 * Return the built-in sample headings used for the live preview.
	 *
	 * @return array[]
	 */
	public static function sample_headings() {
		return array(
			array(
				'level' => 2,
				'text'  => __( 'Introduction', 'jiggly-table-of-contents' ),
				'id'    => 'jiggly-toc-preview-intro',
			),
			array(
				'level' => 2,
				'text'  => __( 'Getting started', 'jiggly-table-of-contents' ),
				'id'    => 'jiggly-toc-preview-start',
			),
			array(
				'level' => 3,
				'text'  => __( 'First steps', 'jiggly-table-of-contents' ),
				'id'    => 'jiggly-toc-preview-steps',
			),
			array(
				'level' => 3,
				'text'  => __( 'Key options', 'jiggly-table-of-contents' ),
				'id'    => 'jiggly-toc-preview-options',
			),
			array(
				'level' => 2,
				'text'  => __( 'Next steps', 'jiggly-table-of-contents' ),
				'id'    => 'jiggly-toc-preview-next',
			),
		);
	}

	/**
	 * Render the TOC preview HTML from unsaved or saved values without storing anything.
	 *
	 * @param array|null $raw_values Optional unsaved form values.
	 * @return string Escaped HTML ready for output.
	 */
	public static function render_preview( $raw_values = null ) {
		$values = self::preview_values( $raw_values );

		$allowed_levels = array();
		$raw_levels     = isset( $values['heading_levels'] ) && is_array( $values['heading_levels'] ) ? $values['heading_levels'] : array( 'h2', 'h3', 'h4' );
		foreach ( $raw_levels as $lvl ) {
			if ( is_scalar( $lvl ) && 0 === strpos( (string) $lvl, 'h' ) ) {
				$allowed_levels[] = (int) substr( (string) $lvl, 1 );
			}
		}
		if ( empty( $allowed_levels ) ) {
			$allowed_levels = array( 2, 3, 4 );
		}

		$headings = array_values(
			array_filter(
				self::sample_headings(),
				static function ( $heading ) use ( $allowed_levels ) {
					return in_array( (int) $heading['level'], $allowed_levels, true );
				}
			)
		);

		if ( empty( $headings ) ) {
			return '<p class="description">' . esc_html__( 'No sample headings match the selected heading levels.', 'jiggly-table-of-contents' ) . '</p>';
		}

		$ropts = array(
			'title'           => isset( $values['toc_title'] ) ? (string) $values['toc_title'] : __( 'Table of Contents', 'jiggly-table-of-contents' ),
			'title_tag'       => isset( $values['title_tag'] ) ? (string) $values['title_tag'] : 'span',
			'preset'          => isset( $values['theme_preset'] ) ? (string) $values['theme_preset'] : 'minimal',
			'color_theme'     => isset( $values['color_theme'] ) ? (string) $values['color_theme'] : 'none',
			'custom_colors'   => ! empty( $values['bg_color'] ) || ! empty( $values['border_color'] ),
			'auto_dark'       => ! empty( $values['auto_dark'] ),
			'numbered'        => ! empty( $values['numbered'] ),
			'numbering_style' => isset( $values['numbering_style'] ) ? (string) $values['numbering_style'] : 'per_level',
			'number_format'   => isset( $values['number_format'] ) ? (string) $values['number_format'] : 'default',
			'number_suffix'   => isset( $values['number_suffix'] ) ? (string) $values['number_suffix'] : 'period',
			'bullet_style'    => isset( $values['bullet_style'] ) ? (string) $values['bullet_style'] : 'default',
			'max_length'      => isset( $values['max_entry_length'] ) ? max( 0, (int) $values['max_entry_length'] ) : 0,
			'no_links'        => ! empty( $values['disable_links'] ),
			'open'            => isset( $values['default_open'] ) ? (bool) $values['default_open'] : true,
			'smooth'          => ! empty( $values['smooth_scroll'] ),
			'mobile'          => ! empty( $values['collapse_mobile'] ),
			'sticky'          => false,
			'scroll_spy'      => false,
			'icon'            => isset( $values['collapse_icon'] ) ? (string) $values['collapse_icon'] : 'chevron',
			'back'            => false,
			'show_label'      => isset( $values['toggle_show_label'] ) ? (string) $values['toggle_show_label'] : __( 'Show', 'jiggly-table-of-contents' ),
			'hide_label'      => isset( $values['toggle_hide_label'] ) ? (string) $values['toggle_hide_label'] : __( 'Hide', 'jiggly-table-of-contents' ),
			'nosnippet'       => 'off',
			'amp'             => false,
			'nav_id'          => 'jiggly-toc-admin-preview-nav',
			'type_styles'     => array_keys( jiggly_toc_type_styles( $values ) ),
		);

		return Jiggly_Toc_Renderer::render( $headings, $ropts );
	}

	/**
	 * Merge saved settings with sanitized preview values.
	 *
	 * @param array|null $raw_values Optional unsaved form values.
	 * @return array
	 */
	private static function preview_values( $raw_values = null ) {
		$base = jiggly_toc_get();
		if ( ! is_array( $raw_values ) ) {
			return $base;
		}
		$clean = Jiggly_Toc_Transfer::sanitize_settings( $raw_values );
		return array_merge( $base, $clean );
	}

	/**
	 * Build the validated CSS custom property map for a preview.
	 *
	 * @param array|null $raw_values Optional unsaved form values.
	 * @return array<string,string>
	 */
	public static function preview_styles( $raw_values = null ) {
		$values     = self::preview_values( $raw_values );
		$properties = array();
		$custom_map  = array(
			'bg_color'     => '--jiggly-toc-bg',
			'text_color'   => '--jiggly-toc-text',
			'border_color' => '--jiggly-toc-border',
			'link_color'   => '--jiggly-toc-link',
		);
		foreach ( $custom_map as $setting => $prop ) {
			$color = isset( $values[ $setting ] ) ? sanitize_hex_color( (string) $values[ $setting ] ) : '';
			if ( $color ) {
				$properties[ $prop ] = $color;
			}
		}
		$accent = isset( $values['accent_color'] ) ? sanitize_hex_color( (string) $values['accent_color'] ) : '';
		if ( $accent ) {
			$properties['--jiggly-toc-accent'] = $accent;
		}
		$number = isset( $values['number_color'] ) ? sanitize_hex_color( (string) $values['number_color'] ) : '';
		if ( $number ) {
			$properties['--jiggly-toc-number-color'] = $number;
		}
		$width = isset( $values['max_width'] ) ? max( 0, min( 1200, (int) $values['max_width'] ) ) : 0;
		if ( $width > 0 ) {
			$properties['--jiggly-toc-max-width'] = $width . 'px';
		}
		foreach ( jiggly_toc_type_styles( $values ) as $style ) {
			$properties[ $style[0] ] = $style[1];
		}
		return $properties;
	}

	/**
	 * Process a preview AJAX payload without writing any options (testable core).
	 *
	 * @param array $request Request payload with nonce and settings.
	 * @return array{html:string,styles:array<string,string>}|WP_Error
	 */
	public static function process_ajax( array $request ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return new WP_Error( 'jiggly_toc_cap', __( 'You do not have permission to preview settings.', 'jiggly-table-of-contents' ) );
		}
		$nonce = isset( $request['nonce'] ) && is_scalar( $request['nonce'] ) ? sanitize_text_field( wp_unslash( (string) $request['nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, self::NONCE_ACTION ) ) {
			return new WP_Error( 'jiggly_toc_nonce', __( 'Security check failed.', 'jiggly-table-of-contents' ) );
		}
		$raw = isset( $request['settings'] ) && is_array( $request['settings'] ) ? $request['settings'] : array();
		return array(
			'html'   => self::render_preview( $raw ),
			'styles' => self::preview_styles( $raw ),
		);
	}

	/**
	 * AJAX endpoint for live TOC preview.
	 */
	public static function ajax_preview() {
		// Only the nonce and the settings being previewed, each value sanitized.
		$data = array(
			'nonce'    => isset( $_POST['nonce'] ) && is_scalar( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified inside process_ajax.
			'settings' => isset( $_POST['settings'] ) && is_array( $_POST['settings'] ) ? map_deep( wp_unslash( $_POST['settings'] ), 'sanitize_textarea_field' ) : array(), // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- verified inside process_ajax, and map_deep sanitizes every value.
		);
		$result = self::process_ajax( $data );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 403 );
		}
		wp_send_json_success( $result );
	}

	/**
	 * Render the Preview panel markup.
	 */
	public static function render_panel() {
		echo '<div class="jiggly-toc-preview-panel">';
		echo '<div class="jiggly-toc-preview-header">';
		echo '<h3>' . esc_html__( 'Preview', 'jiggly-table-of-contents' ) . '</h3>';
		echo '<a class="jiggly-toc-wizard-rerun" href="' . esc_url( Jiggly_Toc_Wizard::step_url( 1 ) ) . '">' . esc_html( Jiggly_Toc_Wizard::setup_link_label() ) . '</a>';
		echo '</div>';
		echo '<div class="jiggly-toc-preview-stage" data-jiggly-toc-preview-stage data-jiggly-toc-preview-styles="' . esc_attr( wp_json_encode( self::preview_styles() ) ) . '">';
		echo self::render_preview(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by renderer.
		echo '</div>';
		echo '<p class="description jiggly-toc-preview-nojs">' . esc_html__( 'Showing the last saved look. Save changes to update without JavaScript.', 'jiggly-table-of-contents' ) . '</p>';
		echo '</div>';
	}

	/**
	 * Render the preview aside on Advanced tabs.
	 */
	public static function render_aside_panel() {
		self::render_panel();
	}

	/**
	 * Append the live preview card to Easy mode.
	 *
	 * @param array $cards Easy mode cards.
	 * @return array
	 */
	public static function add_easy_preview_card( $cards ) {
		if ( ! is_array( $cards ) ) {
			return $cards;
		}
		$cards[] = array(
			'id'     => 'toc-live-preview',
			'type'   => 'custom',
			'title'  => __( 'Preview', 'jiggly-table-of-contents' ),
			'help'   => __( 'A sample preview of your look and title. Columns, reading time, the Width setting, alignment, font size, flat list and Show more appear only on your site.', 'jiggly-table-of-contents' ),
			'render' => array( __CLASS__, 'render_easy_preview_body' ),
		);
		return $cards;
	}

	/**
	 * Render the body of the Easy mode preview card.
	 */
	public static function render_easy_preview_body() {
		echo '<div class="jiggly-toc-preview-panel jiggly-toc-preview-panel--easy">';
		echo '<div class="jiggly-toc-preview-stage" data-jiggly-toc-preview-stage data-jiggly-toc-preview-styles="' . esc_attr( wp_json_encode( self::preview_styles() ) ) . '">';
		echo self::render_preview(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by renderer.
		echo '</div>';
		echo '<p class="description jiggly-toc-preview-nojs">' . esc_html__( 'Showing the last saved look. Save changes to update without JavaScript.', 'jiggly-table-of-contents' ) . '</p>';
		echo '<p class="jiggly-toc-wizard-rerun-wrap"><a class="jiggly-toc-wizard-rerun" href="' . esc_url( Jiggly_Toc_Wizard::step_url( 1 ) ) . '">' . esc_html( Jiggly_Toc_Wizard::setup_link_label() ) . '</a></p>';
		echo '</div>';
	}

	/**
	 * Return the settings search markup for Advanced tabs (hidden without JS).
	 *
	 * @return string
	 */
	public static function search_markup() {
		$html  = '<div class="jiggly-toc-settings-search" hidden>';
		$html .= '<div class="jiggly-toc-settings-search-row">';
		$html .= '<label for="jiggly-toc-settings-search-input">' . esc_html__( 'Search settings', 'jiggly-table-of-contents' ) . '</label>';
		$html .= '<input type="search" id="jiggly-toc-settings-search-input" class="regular-text" placeholder="' . esc_attr( __( 'Filter settings...', 'jiggly-table-of-contents' ) ) . '" aria-controls="jiggly-toc-search-status">';
		$html .= '<button type="button" class="button jiggly-toc-search-clear" hidden>' . esc_html__( 'Clear', 'jiggly-table-of-contents' ) . '</button>';
		$html .= '</div>';
		$html .= '<p id="jiggly-toc-search-status" class="description" aria-live="polite" aria-atomic="true"></p>';
		$html .= '<p class="jiggly-toc-search-empty notice notice-info inline" hidden>' . esc_html__( 'No settings match', 'jiggly-table-of-contents' ) . '</p>';
		$html .= '</div>';
		return $html;
	}

	/**
	 * Output the Advanced tab toolbar (settings search + Run guided setup again link).
	 */
	public static function render_advanced_toolbar() {
		echo self::search_markup(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in search_markup.
	}
}
