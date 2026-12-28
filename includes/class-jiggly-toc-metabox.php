<?php
/**
 * Per-post meta box: hide the table of contents or choose its placement.
 *
 * @package Jiggly\TableOfContents
 */

defined( 'ABSPATH' ) || exit;

/**
 * Meta box and its save handler. Only _jiggly_toc_* meta is ever written, and only when it differs from the default.
 */
class Jiggly_Toc_Metabox {

	const NONCE_ACTION = 'jiggly_toc_meta';
	const NONCE_FIELD  = 'jiggly_toc_meta_nonce';

	/**
	 * Whether the current user chose Advanced mode for this plugin.
	 *
	 * @return bool
	 */
	public static function is_advanced_mode() {
		$modes = (array) get_user_meta( get_current_user_id(), 'jiggly_kit_mode', true );
		return isset( $modes['table-of-contents'] ) && 'advanced' === $modes['table-of-contents'];
	}

	/**
	 * Hook the meta box (admin only). Needs settings, so call on init or later.
	 */
	public static function hooks() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'add' ) );
		$types = jiggly_toc_get( 'post_types' );
		foreach ( is_array( $types ) ? $types : array() as $type ) {
			add_action( 'save_post_' . sanitize_key( $type ), array( __CLASS__, 'save' ), 10, 1 );
		}
	}

	/**
	 * Register the meta keys for all post types (not exposed in REST).
	 */
	public static function register_meta() {
		$keys = array(
			'_jiggly_toc_disable'      => 'string',
			'_jiggly_toc_position'     => 'string',
			'_jiggly_toc_min_headings' => 'integer',
			'_jiggly_toc_title'        => 'string',
			'_jiggly_toc_collapsed'    => 'string',
			'_jiggly_toc_sticky'       => 'string',
			'_jiggly_toc_levels'       => 'string',
			'_jiggly_toc_exclude'      => 'string',
			'_jiggly_toc_ids'          => 'string',
			'_jiggly_toc_paragraph'    => 'integer',
			'_jiggly_toc_image'        => 'integer',
		);
		foreach ( $keys as $key => $type ) {
			register_post_meta(
				'',
				$key,
				array(
					'single'            => true,
					'type'              => $type,
					'show_in_rest'      => false,
					'sanitize_callback' => array( __CLASS__, 'sanitize_meta' ),
					'auth_callback'     => array( __CLASS__, 'auth' ),
				)
			);
		}
	}

	/**
	 * Meta auth: the user must be able to edit the post.
	 *
	 * @param bool   $allowed  Default.
	 * @param string $meta_key Key.
	 * @param int    $post_id  Post id.
	 * @return bool
	 */
	public static function auth( $allowed, $meta_key, $post_id ) {
		unset( $allowed, $meta_key );
		return current_user_can( 'edit_post', $post_id );
	}

	/**
	 * Whitelist a meta value.
	 *
	 * @param mixed  $value    Raw.
	 * @param string $meta_key Key.
	 * @return string|int
	 */
	public static function sanitize_meta( $value, $meta_key = '' ) {
		$value = is_scalar( $value ) ? (string) $value : '';
		if ( '_jiggly_toc_disable' === $meta_key || '_jiggly_toc_ids' === $meta_key ) {
			return '1' === $value ? '1' : '';
		}
		if ( '_jiggly_toc_position' === $meta_key ) {
			return in_array( $value, Jiggly_Toc_Frontend::position_values(), true ) ? $value : '';
		}
		if ( '_jiggly_toc_min_headings' === $meta_key ) {
			return '' !== $value && is_numeric( $value ) ? max( 1, min( 20, (int) $value ) ) : '';
		}
		if ( '_jiggly_toc_paragraph' === $meta_key || '_jiggly_toc_image' === $meta_key ) {
			return '' !== $value && is_numeric( $value ) ? max( 1, min( 20, (int) $value ) ) : '';
		}
		if ( '_jiggly_toc_title' === $meta_key ) {
			return sanitize_text_field( $value );
		}
		if ( '_jiggly_toc_collapsed' === $meta_key ) {
			return in_array( $value, array( 'open', 'closed' ), true ) ? $value : '';
		}
		if ( '_jiggly_toc_sticky' === $meta_key ) {
			return in_array( $value, array( 'on', 'off' ), true ) ? $value : '';
		}
		if ( '_jiggly_toc_levels' === $meta_key ) {
			// Written as h2,h3. The shortcode form 2,3 is read the same way.
			$levels = Jiggly_Toc_Shortcode::sanitize_levels( $value );
			sort( $levels );
			return implode( ',', $levels );
		}
		if ( '_jiggly_toc_exclude' === $meta_key ) {
			return trim( sanitize_textarea_field( $value ) );
		}
		return '';
	}

	/**
	 * Add the meta box to every enabled post type.
	 */
	public static function add() {
		$types = jiggly_toc_get( 'post_types' );
		foreach ( is_array( $types ) ? $types : array() as $type ) {
			add_meta_box(
				'jiggly-toc-meta',
				__( 'Table of contents', 'jiggly-table-of-contents' ),
				array( __CLASS__, 'render' ),
				$type,
				'side',
				'default'
			);
		}
	}

	/**
	 * Render the box.
	 *
	 * @param WP_Post $post Post.
	 */
	public static function render( $post ) {
		$disabled  = '1' === (string) get_post_meta( $post->ID, '_jiggly_toc_disable', true );
		$position  = (string) get_post_meta( $post->ID, '_jiggly_toc_position', true );
		$minimum   = (string) get_post_meta( $post->ID, '_jiggly_toc_min_headings', true );
		$title     = (string) get_post_meta( $post->ID, '_jiggly_toc_title', true );
		$collapsed = (string) get_post_meta( $post->ID, '_jiggly_toc_collapsed', true );
		$sticky    = (string) get_post_meta( $post->ID, '_jiggly_toc_sticky', true );
		$levels    = explode( ',', (string) get_post_meta( $post->ID, '_jiggly_toc_levels', true ) );
		$exclude   = (string) get_post_meta( $post->ID, '_jiggly_toc_exclude', true );
		$paragraph = (string) get_post_meta( $post->ID, '_jiggly_toc_paragraph', true );
		$image     = (string) get_post_meta( $post->ID, '_jiggly_toc_image', true );
		$choices   = array(
			''                     => __( 'Use site default', 'jiggly-table-of-contents' ),
			'before_first_heading' => __( 'Before the first heading', 'jiggly-table-of-contents' ),
			'top'                  => __( 'Top of the content', 'jiggly-table-of-contents' ),
			'after_first_heading'  => __( 'After the first heading', 'jiggly-table-of-contents' ),
			'before_second_heading' => __( 'Before the second heading', 'jiggly-table-of-contents' ),
			'after_second_heading' => __( 'After the second heading', 'jiggly-table-of-contents' ),
			'after_first_paragraph' => __( 'After the first paragraph', 'jiggly-table-of-contents' ),
			'after_n_paragraphs'   => __( 'After a number of paragraphs', 'jiggly-table-of-contents' ),
			'after_first_image'    => __( 'After the first image', 'jiggly-table-of-contents' ),
			'float_left'           => __( 'Float left before the first heading', 'jiggly-table-of-contents' ),
			'float_right'          => __( 'Float right before the first heading', 'jiggly-table-of-contents' ),
			'bottom'               => __( 'Bottom of the content', 'jiggly-table-of-contents' ),
			'manual'               => __( 'Block or shortcode only', 'jiggly-table-of-contents' ),
		);
		wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD );
		?>
		<p>
			<label>
				<input type="checkbox" name="jiggly_toc_disable" value="1" <?php checked( $disabled ); ?>>
				<?php esc_html_e( 'Hide the table of contents on this post', 'jiggly-table-of-contents' ); ?>
			</label>
		</p>
		<?php
		if ( ! self::is_advanced_mode() ) {
			return;
		}
		?>
		<p>
			<label for="jiggly_toc_position"><?php esc_html_e( 'Placement', 'jiggly-table-of-contents' ); ?></label><br>
			<select name="jiggly_toc_position" id="jiggly_toc_position">
				<?php foreach ( $choices as $value => $label ) : ?>
					<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $position, $value ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
		</p>
		<p>
			<label for="jiggly_toc_paragraph"><?php esc_html_e( 'Paragraph number', 'jiggly-table-of-contents' ); ?></label><br>
			<input type="number" class="small-text" name="jiggly_toc_paragraph" id="jiggly_toc_paragraph" min="1" max="20" value="<?php echo esc_attr( $paragraph ); ?>" placeholder="<?php echo esc_attr( (string) jiggly_toc_get( 'insert_paragraph_count' ) ); ?>">
		</p>
		<p>
			<label for="jiggly_toc_image"><?php esc_html_e( 'Image number', 'jiggly-table-of-contents' ); ?></label><br>
			<input type="number" class="small-text" name="jiggly_toc_image" id="jiggly_toc_image" min="1" max="20" value="<?php echo esc_attr( $image ); ?>" placeholder="<?php echo esc_attr( (string) jiggly_toc_get( 'insert_image_count' ) ); ?>">
		</p>
		<fieldset>
			<legend><?php esc_html_e( 'Heading levels', 'jiggly-table-of-contents' ); ?></legend>
			<input type="hidden" name="jiggly_toc_lists" value="1">
			<?php for ( $level = 1; $level <= 6; $level++ ) : ?>
				<label style="display:inline-block;margin-inline-end:8px"><input type="checkbox" name="jiggly_toc_levels[]" value="h<?php echo (int) $level; ?>" <?php checked( in_array( 'h' . $level, $levels, true ) ); ?>>H<?php echo (int) $level; ?></label>
			<?php endfor; ?>
			<p class="description"><?php esc_html_e( 'Leave all unchecked to use the site setting.', 'jiggly-table-of-contents' ); ?></p>
		</fieldset>
		<p>
			<label for="jiggly_toc_exclude"><?php esc_html_e( 'Skip headings with this text', 'jiggly-table-of-contents' ); ?></label><br>
			<textarea class="widefat" rows="3" name="jiggly_toc_exclude" id="jiggly_toc_exclude"><?php echo esc_textarea( $exclude ); ?></textarea>
			<span class="description"><?php esc_html_e( 'One per line. A star matches any text.', 'jiggly-table-of-contents' ); ?></span>
		</p>
		<p>
			<label>
				<input type="checkbox" name="jiggly_toc_ids" value="1" <?php checked( '1' === (string) get_post_meta( $post->ID, '_jiggly_toc_ids', true ) ); ?>>
				<?php esc_html_e( 'Add heading ids even without a table of contents', 'jiggly-table-of-contents' ); ?>
			</label>
		</p>
		<p>
			<label for="jiggly_toc_min_headings"><?php esc_html_e( 'Minimum headings', 'jiggly-table-of-contents' ); ?></label><br>
			<input type="number" class="small-text" name="jiggly_toc_min_headings" id="jiggly_toc_min_headings" min="1" max="20" value="<?php echo esc_attr( $minimum ); ?>" placeholder="<?php echo esc_attr( (string) jiggly_toc_get( 'min_headings' ) ); ?>">
		</p>
		<p>
			<label for="jiggly_toc_title"><?php esc_html_e( 'Title', 'jiggly-table-of-contents' ); ?></label><br>
			<input type="text" class="widefat" name="jiggly_toc_title" id="jiggly_toc_title" value="<?php echo esc_attr( $title ); ?>" placeholder="<?php esc_attr_e( 'Use site default', 'jiggly-table-of-contents' ); ?>">
		</p>
		<p>
			<label for="jiggly_toc_collapsed"><?php esc_html_e( 'Initial state', 'jiggly-table-of-contents' ); ?></label><br>
			<select name="jiggly_toc_collapsed" id="jiggly_toc_collapsed">
				<option value="" <?php selected( $collapsed, '' ); ?>><?php esc_html_e( 'Use site default', 'jiggly-table-of-contents' ); ?></option>
				<option value="open" <?php selected( $collapsed, 'open' ); ?>><?php esc_html_e( 'Open', 'jiggly-table-of-contents' ); ?></option>
				<option value="closed" <?php selected( $collapsed, 'closed' ); ?>><?php esc_html_e( 'Closed', 'jiggly-table-of-contents' ); ?></option>
			</select>
		</p>
		<p>
			<label for="jiggly_toc_sticky"><?php esc_html_e( 'Sticky', 'jiggly-table-of-contents' ); ?></label><br>
			<select name="jiggly_toc_sticky" id="jiggly_toc_sticky">
				<option value="" <?php selected( $sticky, '' ); ?>><?php esc_html_e( 'Use site default', 'jiggly-table-of-contents' ); ?></option>
				<option value="on" <?php selected( $sticky, 'on' ); ?>><?php esc_html_e( 'On', 'jiggly-table-of-contents' ); ?></option>
				<option value="off" <?php selected( $sticky, 'off' ); ?>><?php esc_html_e( 'Off', 'jiggly-table-of-contents' ); ?></option>
			</select>
		</p>
		<?php
	}

	/**
	 * Save the box. Returns early without a valid nonce or without edit rights, and deletes empty values.
	 *
	 * @param int $post_id Post id.
	 */
	public static function save( $post_id ) {
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( wp_is_post_revision( $post_id ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- verified by wp_verify_nonce below.
		$nonce = isset( $_POST[ self::NONCE_FIELD ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::NONCE_FIELD ] ) ) : '';
		if ( '' === $nonce || ! wp_verify_nonce( $nonce, self::NONCE_ACTION ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$disable = ( isset( $_POST['jiggly_toc_disable'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['jiggly_toc_disable'] ) ) ) ? '1' : '';
		self::store( $post_id, '_jiggly_toc_disable', $disable );
		if ( ! self::is_advanced_mode() ) {
			return;
		}

		$raw_pos = isset( $_POST['jiggly_toc_position'] ) ? sanitize_text_field( wp_unslash( $_POST['jiggly_toc_position'] ) ) : '';
		$pos     = self::sanitize_meta( $raw_pos, '_jiggly_toc_position' );
		$raw_min = isset( $_POST['jiggly_toc_min_headings'] ) ? sanitize_text_field( wp_unslash( $_POST['jiggly_toc_min_headings'] ) ) : '';
		$minimum = self::sanitize_meta( $raw_min, '_jiggly_toc_min_headings' );
		$raw_title = isset( $_POST['jiggly_toc_title'] ) ? sanitize_text_field( wp_unslash( $_POST['jiggly_toc_title'] ) ) : '';
		$title     = self::sanitize_meta( $raw_title, '_jiggly_toc_title' );
		$raw_collapsed = isset( $_POST['jiggly_toc_collapsed'] ) ? sanitize_text_field( wp_unslash( $_POST['jiggly_toc_collapsed'] ) ) : '';
		$collapsed     = self::sanitize_meta( $raw_collapsed, '_jiggly_toc_collapsed' );
		$raw_sticky = isset( $_POST['jiggly_toc_sticky'] ) ? sanitize_text_field( wp_unslash( $_POST['jiggly_toc_sticky'] ) ) : '';
		$sticky     = self::sanitize_meta( $raw_sticky, '_jiggly_toc_sticky' );

		// A choice made on the post is kept even when it equals the site setting: an add-on can set another
		// value for this post type, and the post's own choice has to win over that.
		self::store( $post_id, '_jiggly_toc_position', $pos );
		self::store( $post_id, '_jiggly_toc_min_headings', $minimum );
		self::store( $post_id, '_jiggly_toc_title', $title );
		self::store( $post_id, '_jiggly_toc_collapsed', $collapsed );
		self::store( $post_id, '_jiggly_toc_sticky', $sticky );

		$ids = ( isset( $_POST['jiggly_toc_ids'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['jiggly_toc_ids'] ) ) ) ? '1' : '';
		self::store( $post_id, '_jiggly_toc_ids', $ids );
		// A number is saved only when its field was sent, so a save without the field keeps the value.
		foreach ( array( 'jiggly_toc_paragraph' => '_jiggly_toc_paragraph', 'jiggly_toc_image' => '_jiggly_toc_image' ) as $field => $key ) {
			if ( isset( $_POST[ $field ] ) ) {
				self::store( $post_id, $key, (string) self::sanitize_meta( sanitize_text_field( wp_unslash( $_POST[ $field ] ) ), $key ) );
			}
		}
		// The two lists are saved only when their fields were on the screen.
		if ( ! isset( $_POST['jiggly_toc_lists'] ) ) {
			return;
		}
		$raw_levels  = isset( $_POST['jiggly_toc_levels'] ) && is_array( $_POST['jiggly_toc_levels'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['jiggly_toc_levels'] ) ) : array();
		$raw_exclude = isset( $_POST['jiggly_toc_exclude'] ) ? sanitize_textarea_field( wp_unslash( $_POST['jiggly_toc_exclude'] ) ) : '';
		self::store( $post_id, '_jiggly_toc_levels', self::sanitize_meta( implode( ',', $raw_levels ), '_jiggly_toc_levels' ) );
		self::store( $post_id, '_jiggly_toc_exclude', wp_slash( self::sanitize_meta( $raw_exclude, '_jiggly_toc_exclude' ) ) );
	}

	/**
	 * Write a value, or delete the row when it is the default, so untouched posts never get meta rows.
	 *
	 * @param int    $post_id Post id.
	 * @param string $key     Meta key.
	 * @param string $value   Whitelisted value, empty for default.
	 */
	protected static function store( $post_id, $key, $value ) {
		if ( '' === $value ) {
			delete_post_meta( $post_id, $key );
		} else {
			update_post_meta( $post_id, $key, $value );
		}
	}
}
