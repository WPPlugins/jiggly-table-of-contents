<?php
/**
 * Sidebar widget for Jiggly Table of Contents.
 *
 * @package Jiggly\TableOfContents
 */

defined( 'ABSPATH' ) || exit;

/**
 * Shows the table of contents for the current singular post or page.
 */
class Jiggly_Toc_Widget extends WP_Widget {

	/**
	 * Set up the widget.
	 */
	public function __construct() {
		parent::__construct(
			'jiggly_toc_widget',
			__( 'Table of Contents', 'jiggly-table-of-contents' ),
			array(
				'description' => __( 'Use for a full table of contents with nested heading levels. The list also shows in the content unless you hide it in Settings. Only the first of these sidebar widgets on a page shows.', 'jiggly-table-of-contents' ),
			)
		);
	}

	/**
	 * Register the widget class.
	 */
	public static function register() {
		register_widget( __CLASS__ );
	}

	/**
	 * Sanitize saved widget settings.
	 *
	 * @param array $new_instance Submitted settings.
	 * @param array $old_instance Existing settings.
	 * @return array
	 */
	public function update( $new_instance, $old_instance ) {
		unset( $old_instance );
		$raw       = is_array( $new_instance ) ? $new_instance : array();
		$levels    = isset( $raw['levels'] ) ? Jiggly_Toc_Shortcode::sanitize_levels( $raw['levels'] ) : array();
		$style     = isset( $raw['style'] ) && in_array( $raw['style'], array( 'minimal', 'card', 'boxed', 'dark', 'transparent' ), true ) ? $raw['style'] : '';
		$title     = isset( $raw['title'] ) && is_scalar( $raw['title'] ) ? sanitize_text_field( $raw['title'] ) : '';
		$minimum   = isset( $raw['min_headings'] ) && is_scalar( $raw['min_headings'] ) ? trim( (string) $raw['min_headings'] ) : '';
		$minimum   = '' === $minimum || ! is_numeric( $minimum ) ? '' : max( 1, min( 20, (int) $minimum ) );

		return array(
			'title'  => $title,
			'levels' => implode(
				',',
				array_map(
					function ( $level ) {
						return (int) substr( $level, 1 );
					},
					$levels
				)
			),
			'style'     => $style,
			'auto_dark' => empty( $raw['auto_dark'] ) ? 0 : 1,
			'open'      => empty( $raw['open'] ) ? 0 : 1,
			'sticky'    => self::boolean_override( isset( $raw['sticky'] ) ? $raw['sticky'] : '' ),
			'scroll_spy' => self::boolean_override( isset( $raw['scroll_spy'] ) ? $raw['scroll_spy'] : '' ),
			'numbering' => self::boolean_override( isset( $raw['numbering'] ) ? $raw['numbering'] : '' ),
			'min_headings' => $minimum,
			'mobile_collapse' => self::boolean_override( isset( $raw['mobile_collapse'] ) ? $raw['mobile_collapse'] : '' ),
			'active_color' => self::color( isset( $raw['active_color'] ) ? $raw['active_color'] : '' ),
			'active_bg'    => self::color( isset( $raw['active_bg'] ) ? $raw['active_bg'] : '' ),
		);
	}

	/**
	 * A saved hex color, or empty for none.
	 *
	 * @param mixed $value Candidate value.
	 * @return string
	 */
	protected static function color( $value ) {
		return is_scalar( $value ) ? (string) sanitize_hex_color( trim( (string) $value ) ) : '';
	}

	/**
	 * Display the widget controls.
	 *
	 * @param array $instance Saved settings.
	 */
	public function form( $instance ) {
		$instance = wp_parse_args(
			(array) $instance,
			array(
				'title'     => '',
				'levels'    => '',
				'style'     => '',
				'auto_dark' => 0,
				'open'      => 0,
				'sticky'    => '',
				'scroll_spy' => '',
				'numbering' => '',
				'min_headings' => '',
				'mobile_collapse' => '',
				'active_color' => '',
				'active_bg' => '',
			)
		);
		?>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>"><?php esc_html_e( 'Title', 'jiggly-table-of-contents' ); ?></label>
			<input class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'title' ) ); ?>" type="text" value="<?php echo esc_attr( $instance['title'] ); ?>">
		</p>
		<p>
			<input class="checkbox" id="<?php echo esc_attr( $this->get_field_id( 'auto_dark' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'auto_dark' ) ); ?>" type="checkbox" value="1" <?php checked( ! empty( $instance['auto_dark'] ) ); ?>>
			<label for="<?php echo esc_attr( $this->get_field_id( 'auto_dark' ) ); ?>"><?php esc_html_e( 'Follow dark mode', 'jiggly-table-of-contents' ); ?></label>
			<small><?php echo esc_html( __( "Switches the light styles to dark colors when the visitor's device or your theme uses dark mode.", 'jiggly-table-of-contents' ) ); ?></small>
		</p>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'levels' ) ); ?>"><?php esc_html_e( 'Heading levels', 'jiggly-table-of-contents' ); ?></label>
			<input class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'levels' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'levels' ) ); ?>" type="text" value="<?php echo esc_attr( $instance['levels'] ); ?>" placeholder="2,3">
		</p>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'style' ) ); ?>"><?php esc_html_e( 'Style', 'jiggly-table-of-contents' ); ?></label>
			<select class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'style' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'style' ) ); ?>">
				<?php foreach ( self::style_choices() as $value => $label ) : ?>
					<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $instance['style'], $value ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
		</p>
		<p>
			<input class="checkbox" id="<?php echo esc_attr( $this->get_field_id( 'open' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'open' ) ); ?>" type="checkbox" value="1" <?php checked( ! empty( $instance['open'] ) ); ?>>
			<label for="<?php echo esc_attr( $this->get_field_id( 'open' ) ); ?>"><?php esc_html_e( 'Open by default', 'jiggly-table-of-contents' ); ?></label>
		</p>
		<?php foreach ( self::override_fields() as $key => $label ) : ?>
			<p>
				<label for="<?php echo esc_attr( $this->get_field_id( $key ) ); ?>"><?php echo esc_html( $label ); ?></label>
				<select class="widefat" id="<?php echo esc_attr( $this->get_field_id( $key ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( $key ) ); ?>">
					<?php foreach ( self::boolean_choices() as $value => $choice_label ) : ?>
						<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $instance[ $key ], $value ); ?>><?php echo esc_html( $choice_label ); ?></option>
					<?php endforeach; ?>
				</select>
			</p>
		<?php endforeach; ?>
		<?php
		$colors = array(
			'active_color' => __( 'Current heading text color', 'jiggly-table-of-contents' ),
			'active_bg'    => __( 'Current heading background color', 'jiggly-table-of-contents' ),
		);
		foreach ( $colors as $key => $label ) :
			?>
			<p>
				<label for="<?php echo esc_attr( $this->get_field_id( $key ) ); ?>"><?php echo esc_html( $label ); ?></label>
				<input class="widefat" id="<?php echo esc_attr( $this->get_field_id( $key ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( $key ) ); ?>" type="text" value="<?php echo esc_attr( $instance[ $key ] ); ?>" placeholder="#1d4ed8">
				<small><?php esc_html_e( 'A hex color. Shows when the current heading is highlighted.', 'jiggly-table-of-contents' ); ?></small>
			</p>
		<?php endforeach; ?>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'min_headings' ) ); ?>"><?php esc_html_e( 'Minimum headings', 'jiggly-table-of-contents' ); ?></label>
			<input class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'min_headings' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'min_headings' ) ); ?>" type="number" min="1" max="20" value="<?php echo esc_attr( $instance['min_headings'] ); ?>">
			<small><?php esc_html_e( 'Leave empty to use the site setting.', 'jiggly-table-of-contents' ); ?></small>
		</p>
		<?php
	}

	/**
	 * Display the widget only when it can be the single placement.
	 *
	 * @param array $args     Theme wrapper markup.
	 * @param array $instance Saved settings.
	 */
	public function widget( $args, $instance ) {
		if ( ! is_singular() ) {
			return;
		}
		$instance = is_array( $instance ) ? $instance : array();
		$overrides = array(
			'title'     => isset( $instance['title'] ) && is_scalar( $instance['title'] ) ? $instance['title'] : '',
			'levels'    => isset( $instance['levels'] ) ? $instance['levels'] : '',
			'preset'    => isset( $instance['style'] ) ? $instance['style'] : '',
			'auto_dark' => empty( $instance['auto_dark'] ) ? '0' : '1',
			'open'      => empty( $instance['open'] ) ? '0' : '1',
			'sticky'    => isset( $instance['sticky'] ) ? $instance['sticky'] : '',
			'scroll_spy' => isset( $instance['scroll_spy'] ) ? $instance['scroll_spy'] : '',
			'numbering' => isset( $instance['numbering'] ) ? $instance['numbering'] : '',
			'min_headings' => isset( $instance['min_headings'] ) ? $instance['min_headings'] : '',
			'mobile_collapse' => isset( $instance['mobile_collapse'] ) ? $instance['mobile_collapse'] : '',
		);
		$clean   = Jiggly_Toc_Frontend::sanitize_overrides( $overrides );
		$classes = array();
		$style   = '';
		foreach ( array( 'active_color' => 'active-color', 'active_bg' => 'active-bg' ) as $key => $name ) {
			$color = self::color( isset( $instance[ $key ] ) ? $instance[ $key ] : '' );
			if ( '' !== $color ) {
				$classes[] = 'jiggly-toc--' . $name;
				$style    .= '--jiggly-toc-' . $name . ':' . $color . ';';
			}
		}
		if ( ! empty( $classes ) ) {
			$clean['box_class'] = $classes;
			$clean['box_style'] = $style;
		}
		$html = Jiggly_Toc_Frontend::widget_html( $clean );
		if ( '' === $html ) {
			return;
		}

		$before = isset( $args['before_widget'] ) ? (string) $args['before_widget'] : '';
		echo wp_kses_post( self::sticky_wrapper( $before, $html ) );
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by Jiggly_Toc_Renderer.
		echo isset( $args['after_widget'] ) ? wp_kses_post( $args['after_widget'] ) : '';
	}

	/**
	 * Make the theme wrapper the sticky element, because the wrapper is only as tall as the box inside it.
	 *
	 * @param string $before Theme opening wrapper markup.
	 * @param string $html   Rendered table of contents.
	 * @return string
	 */
	public static function sticky_wrapper( $before, $html ) {
		$key = '--jiggly-toc-sticky-top:';
		$at  = strpos( $html, $key );
		if ( false === strpos( $html, 'jiggly-toc--sticky' ) || false === $at || false === strpos( $before, 'class="' ) ) {
			return $before;
		}
		$end = strpos( $html, 'px', $at );
		$top = false === $end ? 24 : (int) substr( $html, $at + strlen( $key ), $end - $at - strlen( $key ) );
		$class_at = strpos( $before, 'class="' );
		$before   = substr( $before, 0, $class_at + 7 ) . 'jiggly-toc-widget--sticky ' . substr( $before, $class_at + 7 );
		$close    = strpos( $before, '>' );
		if ( false === strpos( $before, ' style="' ) && false !== $close ) {
			$before = substr( $before, 0, $close ) . ' style="' . esc_attr( $key . $top . 'px;' ) . '"' . substr( $before, $close );
		}
		return $before;
	}

	/**
	 * Style choices shared with the block.
	 *
	 * @return array
	 */
	protected static function style_choices() {
		return array(
			''        => __( 'Use the site setting', 'jiggly-table-of-contents' ),
			'minimal' => __( 'Minimal', 'jiggly-table-of-contents' ),
			'card'    => __( 'Card', 'jiggly-table-of-contents' ),
			'boxed'   => __( 'Boxed', 'jiggly-table-of-contents' ),
			'dark'        => __( 'Dark', 'jiggly-table-of-contents' ),
			'transparent' => __( 'Transparent', 'jiggly-table-of-contents' ),
		);
	}

	/**
	 * Sanitize a site setting, on or off choice.
	 *
	 * @param mixed $value Submitted value.
	 * @return string
	 */
	protected static function boolean_override( $value ) {
		$value = is_scalar( $value ) ? (string) $value : '';
		return in_array( $value, array( '1', '0' ), true ) ? $value : '';
	}

	/**
	 * Boolean override choices.
	 *
	 * @return array
	 */
	protected static function boolean_choices() {
		return array(
			''  => __( 'Use the site setting', 'jiggly-table-of-contents' ),
			'1' => __( 'On', 'jiggly-table-of-contents' ),
			'0' => __( 'Off', 'jiggly-table-of-contents' ),
		);
	}

	/**
	 * Boolean override fields.
	 *
	 * @return array
	 */
	protected static function override_fields() {
		return array(
			'sticky'          => __( 'Sticky', 'jiggly-table-of-contents' ),
			'scroll_spy'      => __( 'Highlight the current heading', 'jiggly-table-of-contents' ),
			'numbering'       => __( 'Numbered list', 'jiggly-table-of-contents' ),
			'mobile_collapse' => __( 'Close on phones', 'jiggly-table-of-contents' ),
		);
	}
}
