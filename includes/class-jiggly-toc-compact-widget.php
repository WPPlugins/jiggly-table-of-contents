<?php
/**
 * Compact sidebar widget for Jiggly Table of Contents.
 *
 * @package Jiggly\TableOfContents
 */

defined( 'ABSPATH' ) || exit;

/**
 * Shows a collapsed, top-level table of contents for narrow widget areas.
 */
class Jiggly_Toc_Compact_Widget extends WP_Widget {

	/**
	 * Set up the widget.
	 */
	public function __construct() {
		parent::__construct(
			'jiggly_toc_compact_widget',
			__( 'Table of Contents (compact)', 'jiggly-table-of-contents' ),
			array(
				'description' => __( 'Use for a short, collapsed list in a narrow area. The list also shows in the content unless you hide it in Settings. Only the first of these sidebar widgets on a page shows.', 'jiggly-table-of-contents' ),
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
		$raw   = is_array( $new_instance ) ? $new_instance : array();
		$title = isset( $raw['title'] ) && is_scalar( $raw['title'] ) ? sanitize_text_field( $raw['title'] ) : '';
		$limit = isset( $raw['link_limit'] ) && is_scalar( $raw['link_limit'] ) && is_numeric( $raw['link_limit'] ) ? (int) $raw['link_limit'] : 0;
		$style = isset( $raw['style'] ) && in_array( $raw['style'], array( 'minimal', 'card', 'boxed', 'dark', 'transparent' ), true ) ? $raw['style'] : '';

		return array(
			'title'      => $title,
			'link_limit' => max( 0, min( 30, $limit ) ),
			'style'      => $style,
		);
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
				'title'      => '',
				'link_limit' => 0,
				'style'      => '',
			)
		);
		?>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>"><?php esc_html_e( 'Title', 'jiggly-table-of-contents' ); ?></label>
			<input class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'title' ) ); ?>" type="text" value="<?php echo esc_attr( $instance['title'] ); ?>">
		</p>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'link_limit' ) ); ?>"><?php esc_html_e( 'Links before Show all', 'jiggly-table-of-contents' ); ?></label>
			<input class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'link_limit' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'link_limit' ) ); ?>" type="number" min="0" max="30" value="<?php echo esc_attr( $instance['link_limit'] ); ?>">
			<small><?php esc_html_e( 'Enter 0 to show all links.', 'jiggly-table-of-contents' ); ?></small>
		</p>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'style' ) ); ?>"><?php esc_html_e( 'Style', 'jiggly-table-of-contents' ); ?></label>
			<select class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'style' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'style' ) ); ?>">
				<?php foreach ( self::style_choices() as $value => $label ) : ?>
					<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $instance['style'], $value ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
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
		$instance  = is_array( $instance ) ? $instance : array();
		$overrides = array(
			'title'  => isset( $instance['title'] ) && is_scalar( $instance['title'] ) ? $instance['title'] : '',
			'preset' => isset( $instance['style'] ) ? $instance['style'] : '',
		);
		$limit     = isset( $instance['link_limit'] ) ? $instance['link_limit'] : 0;
		$html      = Jiggly_Toc_Frontend::compact_widget_html( Jiggly_Toc_Frontend::sanitize_overrides( $overrides ), $limit );
		if ( '' === $html ) {
			return;
		}

		echo isset( $args['before_widget'] ) ? wp_kses_post( $args['before_widget'] ) : '';
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by compact_widget_html().
		echo isset( $args['after_widget'] ) ? wp_kses_post( $args['after_widget'] ) : '';
	}

	/**
	 * Style choices shared with the main widget.
	 *
	 * @return array
	 */
	protected static function style_choices() {
		return array(
			''            => __( 'Use the site setting', 'jiggly-table-of-contents' ),
			'minimal'     => __( 'Minimal', 'jiggly-table-of-contents' ),
			'card'        => __( 'Card', 'jiggly-table-of-contents' ),
			'boxed'       => __( 'Boxed', 'jiggly-table-of-contents' ),
			'dark'        => __( 'Dark', 'jiggly-table-of-contents' ),
			'transparent' => __( 'Transparent', 'jiggly-table-of-contents' ),
		);
	}
}
