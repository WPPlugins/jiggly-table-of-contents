<?php
/**
 * Four-step setup wizard for Jiggly Table of Contents.
 *
 * @package Jiggly\TableOfContents
 */

defined( 'ABSPATH' ) || exit;

/**
 * First-run setup notice, four-step wizard screen, and non-JS form handlers.
 */
class Jiggly_Toc_Wizard {

	const OPTION_STATE = 'jiggly_toc_wizard_state';
	const PAGE_SLUG    = 'jiggly-table-of-contents-wizard';
	const NONCE_STEP   = 'jiggly_toc_wizard_step';
	const NONCE_SKIP   = 'jiggly_toc_wizard_skip';

	/**
	 * Register activation and admin hooks.
	 */
	public static function hooks() {
		add_action( 'activated_plugin', array( __CLASS__, 'on_activated_plugin' ) );
		add_action( 'admin_init', array( __CLASS__, 'on_admin_init' ) );
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ), 20 );
		add_action( 'admin_notices', array( __CLASS__, 'activation_notice' ) );
		add_action( 'admin_post_jiggly_toc_wizard_step', array( __CLASS__, 'handle_step' ) );
		add_action( 'admin_post_jiggly_toc_wizard_skip', array( __CLASS__, 'handle_skip' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
	}

	/**
	 * Trigger first-run state when this plugin is activated.
	 *
	 * @param string $plugin Plugin basename.
	 */
	public static function on_activated_plugin( $plugin ) {
		if ( defined( 'JIGGLY_TOC_FILE' ) && function_exists( 'plugin_basename' ) && plugin_basename( JIGGLY_TOC_FILE ) === $plugin ) {
			self::on_activate();
		}
	}

	/**
	 * Fallback for installs where the activation hook did not run. admin_init also fires on
	 * admin-ajax and admin-post requests from visitors, so only a site manager may write.
	 */
	public static function on_admin_init() {
		if ( current_user_can( 'manage_options' ) ) {
			self::on_activate();
			self::adopt_setup_state();
			self::sync_setup_state( get_option( self::OPTION_STATE, '' ) );
		}
	}

	/**
	 * Return the framework Quick setup state: 'done', 'skipped' or ''.
	 *
	 * @return string
	 */
	private static function framework_state() {
		if ( ! class_exists( '\Jiggly\Kit\V1\Kit' ) || ! method_exists( '\Jiggly\Kit\V1\Kit', 'setup_state' ) ) {
			return '';
		}
		return (string) \Jiggly\Kit\V1\Kit::setup_state( 'table-of-contents' );
	}

	/**
	 * Take over a setup that was finished or skipped in the framework Quick setup.
	 * A wizard "done" state is never replaced by "skipped".
	 */
	private static function adopt_setup_state() {
		$framework = self::framework_state();
		$current   = get_option( self::OPTION_STATE, '' );
		if ( ( 'done' === $framework && 'done' !== $current ) || ( 'skipped' === $framework && 'pending' === $current ) ) {
			update_option( self::OPTION_STATE, $framework, false );
		}
	}

	/**
	 * Return whether setup has been finished in either wizard. Skipping does not count.
	 *
	 * @return bool
	 */
	public static function setup_done() {
		return 'done' === get_option( self::OPTION_STATE, '' ) || 'done' === self::framework_state();
	}

	/**
	 * Return the label for a link that opens the setup wizard.
	 *
	 * @return string
	 */
	public static function setup_link_label() {
		return self::setup_done() ? __( 'Run guided setup again', 'jiggly-table-of-contents' ) : __( 'Run guided setup', 'jiggly-table-of-contents' );
	}

	/**
	 * Tell the framework that setup was finished or skipped, so Plugin Overview agrees with this wizard.
	 * A framework "done" state is never replaced by "skipped".
	 *
	 * @param string $state Wizard state.
	 */
	private static function sync_setup_state( $state ) {
		if ( ! in_array( $state, array( 'done', 'skipped' ), true ) || ! class_exists( '\Jiggly\Kit\V1\Kit' ) || ! method_exists( '\Jiggly\Kit\V1\Kit', 'set_setup_state' ) ) {
			return;
		}
		$current = \Jiggly\Kit\V1\Kit::setup_state( 'table-of-contents' );
		if ( $current !== $state && 'done' !== $current ) {
			\Jiggly\Kit\V1\Kit::set_setup_state( 'table-of-contents', $state );
		}
	}

	/**
	 * Mark the wizard pending only when neither wizard state nor settings exist.
	 */
	public static function on_activate() {
		$missing = new stdClass();
		if ( $missing !== get_option( self::OPTION_STATE, $missing ) || $missing !== get_option( 'jiggly_toc_settings', $missing ) ) {
			return;
		}
		update_option( self::OPTION_STATE, 'pending', false );
	}

	/**
	 * Return whether the first-run wizard is still pending.
	 *
	 * @return bool
	 */
	public static function is_pending() {
		return 'pending' === get_option( self::OPTION_STATE, '' ) && '' === self::framework_state();
	}

	/**
	 * Return the URL for a wizard step.
	 *
	 * @param int $step Step number (1 to 4).
	 * @return string
	 */
	public static function step_url( $step = 1 ) {
		$step = max( 1, min( 4, (int) $step ) );
		return admin_url( 'admin.php?page=' . self::PAGE_SLUG . '&step=' . $step );
	}

	/**
	 * Return the URL to skip the wizard.
	 *
	 * @return string
	 */
	public static function skip_url() {
		return wp_nonce_url( admin_url( 'admin-post.php?action=jiggly_toc_wizard_skip' ), self::NONCE_SKIP );
	}

	/**
	 * Return the plugin settings page URL.
	 *
	 * @return string
	 */
	public static function settings_url() {
		return admin_url( 'admin.php?page=jiggly-table-of-contents' );
	}

	/**
	 * Register the wizard submenu under the Jiggly menu and hide it once finished or skipped.
	 */
	public static function register_menu() {
		add_submenu_page(
			'jiggly',
			__( 'Table of Contents Setup', 'jiggly-table-of-contents' ),
			__( 'Setup Wizard', 'jiggly-table-of-contents' ),
			'manage_options',
			self::PAGE_SLUG,
			array( __CLASS__, 'render_page' )
		);
		// Every wizard step stays registered while it is open, so "Run guided setup again" works after setup.
		$on_wizard = isset( $_GET['page'] ) && self::PAGE_SLUG === sanitize_key( wp_unslash( $_GET['page'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only wizard routing check.
		if ( ! self::is_pending() && ! $on_wizard ) {
			remove_submenu_page( 'jiggly', self::PAGE_SLUG );
		}
	}

	/**
	 * Show the one-time setup notice when pending, never on multisite network admin.
	 */
	public static function activation_notice() {
		if ( function_exists( 'is_network_admin' ) && is_network_admin() ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) || ! self::is_pending() ) {
			return;
		}
		$screen    = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$screen_id = is_object( $screen ) && isset( $screen->id ) ? (string) $screen->id : '';
		if ( 'jiggly_page_jiggly-table-of-contents' !== $screen_id ) {
			return;
		}
		// The framework Quick setup tab is a wizard already, so a second setup offer does not belong there.
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only tab routing check.
		if ( 'setup' === $tab ) {
			return;
		}
		echo '<div class="notice notice-info jiggly-toc-wizard-notice">';
		echo '<p><strong>' . esc_html__( 'Set up Jiggly Table of Contents, 4 short steps.', 'jiggly-table-of-contents' ) . '</strong> ';
		echo '<a class="button button-primary" href="' . esc_url( self::step_url( 1 ) ) . '">' . esc_html__( 'Start guided setup', 'jiggly-table-of-contents' ) . '</a> ';
		echo '<a class="button button-secondary" href="' . esc_url( self::skip_url() ) . '">' . esc_html__( 'Skip setup', 'jiggly-table-of-contents' ) . '</a>';
		echo '</p></div>';
	}

	/**
	 * Enqueue wizard styles and scripts only on the wizard screen.
	 */
	public static function enqueue_assets() {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only wizard routing check.
		if ( self::PAGE_SLUG !== $page ) {
			return;
		}
		wp_enqueue_style( 'jiggly-toc-frontend', JIGGLY_TOC_URL . 'assets/css/frontend.css', Jiggly_Toc_Frontend::style_deps(), JIGGLY_TOC_VERSION );
		wp_enqueue_style( 'jiggly-toc-admin-ui', JIGGLY_TOC_URL . 'assets/css/admin-ui.css', array( 'jiggly-toc-frontend' ), JIGGLY_TOC_VERSION );
		wp_enqueue_script( 'jiggly-toc-admin-ui', JIGGLY_TOC_URL . 'assets/js/admin-ui.js', array(), JIGGLY_TOC_VERSION, true );
		wp_localize_script(
			'jiggly-toc-admin-ui',
			'jigglyTocAdmin',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( Jiggly_Toc_Preview::NONCE_ACTION ),
			)
		);
	}

	/**
	 * Map a site type selection to sensible minimum headings and heading levels.
	 *
	 * @param string $site_type Site type key.
	 * @return array{min_headings:int,heading_levels:string[]}
	 */
	public static function site_type_defaults( $site_type ) {
		$map = array(
			'blog'          => array(
				'min_headings'   => 3,
				'heading_levels' => array( 'h2', 'h3', 'h4' ),
			),
			'documentation' => array(
				'min_headings'   => 2,
				'heading_levels' => array( 'h2', 'h3', 'h4', 'h5' ),
			),
			'store'         => array(
				'min_headings'   => 3,
				'heading_levels' => array( 'h2', 'h3' ),
			),
			'other'         => array(
				'min_headings'   => 3,
				'heading_levels' => array( 'h2', 'h3', 'h4' ),
			),
		);
		$key = is_scalar( $site_type ) ? sanitize_key( (string) $site_type ) : 'other';
		return isset( $map[ $key ] ) ? $map[ $key ] : $map['other'];
	}

	/**
	 * Process a wizard step submission without redirecting (testable core).
	 *
	 * @param int   $step      Step number (1 to 4).
	 * @param array $post_data Posted data including _wpnonce.
	 * @return int|string|WP_Error Next step number, 'settings', or WP_Error on refusal.
	 */
	public static function process_step( $step, array $post_data ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return new WP_Error( 'jiggly_toc_cap', __( 'You do not have permission to change settings.', 'jiggly-table-of-contents' ) );
		}
		$nonce = isset( $post_data['_wpnonce'] ) && is_scalar( $post_data['_wpnonce'] ) ? sanitize_text_field( wp_unslash( (string) $post_data['_wpnonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, self::NONCE_STEP ) ) {
			return new WP_Error( 'jiggly_toc_nonce', __( 'Security check failed. Please try again.', 'jiggly-table-of-contents' ) );
		}

		$step    = max( 1, min( 4, (int) $step ) );
		$current = get_option( 'jiggly_toc_settings', array() );
		if ( ! is_array( $current ) ) {
			$current = array();
		}

		if ( 1 === $step ) {
			$site_type = isset( $post_data['site_type'] ) ? $post_data['site_type'] : 'blog';
			$mapped    = self::site_type_defaults( $site_type );
			$clean     = Jiggly_Toc_Transfer::sanitize_settings( $mapped );
			update_option( 'jiggly_toc_settings', array_merge( $current, $clean ) );
			return 2;
		}

		if ( 2 === $step ) {
			$allowed   = Jiggly_Toc_Frontend::position_values();
			$position  = isset( $post_data['insert_position'] ) && is_scalar( $post_data['insert_position'] ) ? sanitize_key( (string) $post_data['insert_position'] ) : 'before_first_heading';
			if ( ! in_array( $position, $allowed, true ) ) {
				$position = 'before_first_heading';
			}
			$clean = Jiggly_Toc_Transfer::sanitize_settings( array( 'insert_position' => $position ) );
			update_option( 'jiggly_toc_settings', array_merge( $current, $clean ) );
			return 3;
		}

		if ( 3 === $step ) {
			$raw   = array(
				'theme_preset' => isset( $post_data['theme_preset'] ) && is_scalar( $post_data['theme_preset'] ) ? (string) $post_data['theme_preset'] : 'minimal',
				'color_theme'  => isset( $post_data['color_theme'] ) && is_scalar( $post_data['color_theme'] ) ? (string) $post_data['color_theme'] : 'none',
			);
			$clean = Jiggly_Toc_Transfer::sanitize_settings( $raw );
			update_option( 'jiggly_toc_settings', array_merge( $current, $clean ) );
			update_option( self::OPTION_STATE, 'done', false );
			self::sync_setup_state( 'done' );
			return 4;
		}

		update_option( self::OPTION_STATE, 'done', false );
		self::sync_setup_state( 'done' );
		return 'settings';
	}

	/**
	 * Process a wizard skip request (testable core).
	 *
	 * @param string $nonce Nonce value.
	 * @return true|WP_Error
	 */
	public static function process_skip( $nonce ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return new WP_Error( 'jiggly_toc_cap', __( 'You do not have permission to skip setup.', 'jiggly-table-of-contents' ) );
		}
		$nonce = sanitize_text_field( wp_unslash( (string) $nonce ) );
		if ( ! wp_verify_nonce( $nonce, self::NONCE_SKIP ) ) {
			return new WP_Error( 'jiggly_toc_nonce', __( 'Security check failed. Please try again.', 'jiggly-table-of-contents' ) );
		}
		update_option( self::OPTION_STATE, 'skipped', false );
		self::sync_setup_state( 'skipped' );
		return true;
	}

	/**
	 * Handle admin-post step submission.
	 */
	public static function handle_step() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified inside process_step.
		$step   = isset( $_POST['step'] ) ? (int) $_POST['step'] : 1;
		// Only the fields a step reads, each sanitized.
		$data = array();
		foreach ( array( '_wpnonce', 'site_type', 'insert_position', 'theme_preset', 'color_theme' ) as $field ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified inside process_step.
			if ( isset( $_POST[ $field ] ) && is_scalar( $_POST[ $field ] ) ) {
				// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified inside process_step.
				$data[ $field ] = sanitize_text_field( wp_unslash( $_POST[ $field ] ) );
			}
		}
		$result = self::process_step( $step, $data );
		if ( is_wp_error( $result ) ) {
			wp_die( esc_html( $result->get_error_message() ), '', array( 'response' => 403 ) );
		}
		$target = 'settings' === $result ? self::settings_url() : self::step_url( (int) $result );
		wp_safe_redirect( $target );
		exit;
	}

	/**
	 * Handle admin-post skip submission.
	 */
	public static function handle_skip() {
		$nonce  = isset( $_REQUEST['_wpnonce'] ) && is_scalar( $_REQUEST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Sanitized here and verified inside process_skip().
		$result = self::process_skip( $nonce );
		if ( is_wp_error( $result ) ) {
			wp_die( esc_html( $result->get_error_message() ), '', array( 'response' => 403 ) );
		}
		wp_safe_redirect( self::settings_url() );
		exit;
	}

	/**
	 * Return a sample published post URL, or the new post screen if none exist.
	 *
	 * @return array{url:string,has_post:bool}
	 */
	private static function sample_post_link() {
		if ( function_exists( 'get_posts' ) && function_exists( 'get_permalink' ) ) {
			$posts = get_posts(
				array(
					'post_type'      => 'post',
					'post_status'    => 'publish',
					'posts_per_page' => 1,
					'no_found_rows'  => true,
				)
			);
			if ( ! empty( $posts ) ) {
				return array(
					'url'      => (string) get_permalink( $posts[0] ),
					'has_post' => true,
				);
			}
		}
		return array(
			'url'      => admin_url( 'post-new.php' ),
			'has_post' => false,
		);
	}

	/**
	 * Render the four-step setup wizard screen.
	 */
	public static function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'jiggly-table-of-contents' ), '', array( 'response' => 403 ) );
		}

		$step   = isset( $_GET['step'] ) ? max( 1, min( 4, absint( wp_unslash( $_GET['step'] ) ) ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only wizard step selection.
		$values = jiggly_toc_get();
		$steps  = array(
			1 => __( 'Site type', 'jiggly-table-of-contents' ),
			2 => __( 'Placement', 'jiggly-table-of-contents' ),
			3 => __( 'Look', 'jiggly-table-of-contents' ),
			4 => __( 'Done', 'jiggly-table-of-contents' ),
		);

		echo '<div class="wrap jiggly-toc-wizard-wrap">';
		echo '<h1>' . esc_html__( 'Jiggly Table of Contents Setup', 'jiggly-table-of-contents' ) . '</h1>';

		echo '<nav class="jiggly-toc-wizard-steps" aria-label="' . esc_attr__( 'Setup steps', 'jiggly-table-of-contents' ) . '"><ol>';
		foreach ( $steps as $num => $label ) {
			$cls  = 'jiggly-toc-wizard-step' . ( $num === $step ? ' is-active' : '' ) . ( $num < $step ? ' is-done' : '' );
			$curr = $num === $step ? ' aria-current="step"' : '';
			echo '<li class="' . esc_attr( $cls ) . '"' . $curr . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static attribute.
			echo '<span class="jiggly-toc-wizard-step-num">' . esc_html( (string) $num ) . '</span> ';
			echo '<span class="jiggly-toc-wizard-step-label">' . esc_html( $label ) . '</span>';
			echo '</li>';
		}
		echo '</ol></nav>';

		echo '<div class="jiggly-toc-wizard-card">';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="jiggly-toc-wizard-form">';
		echo '<input type="hidden" name="action" value="jiggly_toc_wizard_step">';
		echo '<input type="hidden" name="step" value="' . esc_attr( (string) $step ) . '">';
		wp_nonce_field( self::NONCE_STEP );

		if ( 1 === $step ) {
			self::render_step_one();
		} elseif ( 2 === $step ) {
			self::render_step_two( $values );
		} elseif ( 3 === $step ) {
			self::render_step_three( $values );
		} else {
			self::render_step_four();
		}

		echo '<div class="jiggly-toc-wizard-actions">';
		if ( $step > 1 && $step < 4 ) {
			echo '<a class="button button-secondary" href="' . esc_url( self::step_url( $step - 1 ) ) . '">' . esc_html__( 'Back', 'jiggly-table-of-contents' ) . '</a> ';
		}
		if ( 4 === $step ) {
			echo '<button type="submit" class="button button-primary">' . esc_html__( 'Go to settings', 'jiggly-table-of-contents' ) . '</button>';
		} else {
			echo '<button type="submit" class="button button-primary">' . esc_html__( 'Save and continue', 'jiggly-table-of-contents' ) . '</button>';
		}
		echo ' <a class="button-link jiggly-toc-wizard-skip" href="' . esc_url( self::skip_url() ) . '">' . esc_html__( 'Skip setup', 'jiggly-table-of-contents' ) . '</a>';
		echo '</div>';

		echo '</form></div></div>';
	}

	/**
	 * Render step 1: site type.
	 */
	private static function render_step_one() {
		$choices = array(
			'blog'          => array(
				'label' => __( 'Blog or personal site', 'jiggly-table-of-contents' ),
				'desc'  => __( 'Shows the table of contents when a post has 3 or more headings (H2 to H4).', 'jiggly-table-of-contents' ),
			),
			'documentation' => array(
				'label' => __( 'Documentation or knowledge base', 'jiggly-table-of-contents' ),
				'desc'  => __( 'Shows from 2 headings and includes deeper levels (H2 to H5).', 'jiggly-table-of-contents' ),
			),
			'store'         => array(
				'label' => __( 'Online store', 'jiggly-table-of-contents' ),
				'desc'  => __( 'Keeps product guides compact with 3 or more headings (H2 to H3).', 'jiggly-table-of-contents' ),
			),
			'other'         => array(
				'label' => __( 'Other', 'jiggly-table-of-contents' ),
				'desc'  => __( 'Balanced defaults: 3 or more headings (H2 to H4).', 'jiggly-table-of-contents' ),
			),
		);
		echo '<h2 id="jiggly-toc-wizard-step-heading" tabindex="-1">' . esc_html__( 'Step 1: What kind of site is this?', 'jiggly-table-of-contents' ) . '</h2>';
		echo '<p>' . esc_html__( 'We use this only to pick sensible defaults for minimum headings and heading levels.', 'jiggly-table-of-contents' ) . '</p>';
		echo '<fieldset class="jiggly-toc-wizard-fieldset"><legend class="screen-reader-text">' . esc_html__( 'What kind of site is this?', 'jiggly-table-of-contents' ) . '</legend>';
		$first = true;
		foreach ( $choices as $key => $info ) {
			$id = 'jiggly-toc-site-type-' . $key;
			echo '<div class="jiggly-toc-wizard-option">';
			echo '<input type="radio" id="' . esc_attr( $id ) . '" name="site_type" value="' . esc_attr( $key ) . '"' . ( $first ? ' checked' : '' ) . '>';
			echo '<label for="' . esc_attr( $id ) . '"><strong>' . esc_html( $info['label'] ) . '</strong><span class="description"> ' . esc_html( $info['desc'] ) . '</span></label>';
			echo '</div>';
			$first = false;
		}
		echo '</fieldset>';
	}

	/**
	 * Render step 2: placement.
	 *
	 * @param array $values Current settings.
	 */
	private static function render_step_two( array $values ) {
		$current = isset( $values['insert_position'] ) ? (string) $values['insert_position'] : 'before_first_heading';
		$choices = array(
			'before_first_heading'  => __( 'Before the first heading', 'jiggly-table-of-contents' ),
			'top'                   => __( 'Top of the content', 'jiggly-table-of-contents' ),
			'after_first_paragraph' => __( 'After the first paragraph', 'jiggly-table-of-contents' ),
			'bottom'                => __( 'Bottom of the content', 'jiggly-table-of-contents' ),
			'manual'                => __( 'Manual (block or shortcode only)', 'jiggly-table-of-contents' ),
		);
		if ( ! isset( $choices[ $current ] ) ) {
			// Offer a saved Advanced placement too, so saving this step does not change it.
			$schema = jiggly_toc_settings_schema();
			if ( isset( $schema['insert_position']['choices'][ $current ] ) ) {
				$choices[ $current ] = $schema['insert_position']['choices'][ $current ];
			} else {
				$current = 'before_first_heading';
			}
		}
		echo '<h2 id="jiggly-toc-wizard-step-heading" tabindex="-1">' . esc_html__( 'Step 2: Where should it appear?', 'jiggly-table-of-contents' ) . '</h2>';
		echo '<p>' . esc_html__( 'Choose automatic placement or insert the table of contents manually.', 'jiggly-table-of-contents' ) . '</p>';
		echo '<fieldset class="jiggly-toc-wizard-fieldset"><legend class="screen-reader-text">' . esc_html__( 'Where should it appear?', 'jiggly-table-of-contents' ) . '</legend>';
		foreach ( $choices as $key => $label ) {
			$id = 'jiggly-toc-pos-' . $key;
			echo '<div class="jiggly-toc-wizard-option">';
			echo '<input type="radio" id="' . esc_attr( $id ) . '" name="insert_position" value="' . esc_attr( $key ) . '"' . checked( $current, $key, false ) . '>';
			echo '<label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>';
			echo '</div>';
		}
		echo '</fieldset>';
	}

	/**
	 * Render step 3: look and color theme with previews.
	 *
	 * @param array $values Current settings.
	 */
	private static function render_step_three( array $values ) {
		$schema        = jiggly_toc_settings_schema();
		$presets       = isset( $schema['theme_preset']['choices'] ) ? $schema['theme_preset']['choices'] : array();
		$color_themes  = isset( $schema['color_theme']['choices'] ) ? $schema['color_theme']['choices'] : array();
		$cur_preset    = isset( $values['theme_preset'] ) ? (string) $values['theme_preset'] : 'minimal';
		$cur_theme     = isset( $values['color_theme'] ) ? (string) $values['color_theme'] : 'none';

		echo '<h2 id="jiggly-toc-wizard-step-heading" tabindex="-1">' . esc_html__( 'Step 3: Choose a look', 'jiggly-table-of-contents' ) . '</h2>';
		echo '<p>' . esc_html__( 'Pick one of the five looks and an optional color theme.', 'jiggly-table-of-contents' ) . '</p>';

		echo '<div class="jiggly-toc-wizard-look-grid">';
		echo '<div class="jiggly-toc-wizard-look-controls">';

		echo '<fieldset class="jiggly-toc-wizard-fieldset"><legend>' . esc_html__( 'Style', 'jiggly-table-of-contents' ) . '</legend>';
		foreach ( $presets as $key => $label ) {
			$id = 'jiggly-toc-preset-' . $key;
			echo '<div class="jiggly-toc-wizard-option">';
			echo '<input type="radio" id="' . esc_attr( $id ) . '" name="theme_preset" value="' . esc_attr( $key ) . '"' . checked( $cur_preset, $key, false ) . '>';
			echo '<label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>';
			echo '</div>';
		}
		echo '</fieldset>';

		echo '<fieldset class="jiggly-toc-wizard-fieldset"><legend>' . esc_html__( 'Color theme', 'jiggly-table-of-contents' ) . '</legend>';
		foreach ( $color_themes as $key => $label ) {
			$id = 'jiggly-toc-theme-' . $key;
			echo '<div class="jiggly-toc-wizard-option">';
			echo '<input type="radio" id="' . esc_attr( $id ) . '" name="color_theme" value="' . esc_attr( $key ) . '"' . checked( $cur_theme, $key, false ) . '>';
			echo '<label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>';
			echo '</div>';
		}
		echo '</fieldset>';

		echo '</div>';
		echo '<div class="jiggly-toc-wizard-preview-box">';
		echo '<h3>' . esc_html__( 'Preview', 'jiggly-table-of-contents' ) . '</h3>';
		echo '<div class="jiggly-toc-preview-stage" data-jiggly-toc-preview-stage data-jiggly-toc-preview-styles="' . esc_attr( wp_json_encode( Jiggly_Toc_Preview::preview_styles( $values ) ) ) . '">';
		echo Jiggly_Toc_Preview::render_preview( $values ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by renderer.
		echo '</div>';
		echo '</div>';
		echo '</div>';
	}

	/**
	 * Render step 4: done screen with shortcode, block name, and sample post link.
	 */
	private static function render_step_four() {
		$sample = self::sample_post_link();
		echo '<h2 id="jiggly-toc-wizard-step-heading" tabindex="-1">' . esc_html__( 'Step 4: You are ready to go', 'jiggly-table-of-contents' ) . '</h2>';
		echo '<p>' . esc_html__( 'Your table of contents is configured. You can also place it by hand in the content of a post or page that can show it, with a block or shortcode (not in widgets or theme templates):', 'jiggly-table-of-contents' ) . '</p>';
		echo '<ul class="jiggly-toc-wizard-summary">';
		echo '<li><strong>' . esc_html__( 'Shortcode:', 'jiggly-table-of-contents' ) . '</strong> <code>[jiggly_toc]</code></li>';
		echo '<li><strong>' . esc_html__( 'Block name:', 'jiggly-table-of-contents' ) . '</strong> ' . esc_html__( 'Table of Contents', 'jiggly-table-of-contents' ) . ' (<code>jiggly-toc/table-of-contents</code>)</li>';
		echo '<li><strong>' . esc_html__( 'Sample post:', 'jiggly-table-of-contents' ) . '</strong> <a href="' . esc_url( $sample['url'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $sample['has_post'] ? __( 'View a sample post', 'jiggly-table-of-contents' ) : __( 'Create your first post', 'jiggly-table-of-contents' ) ) . '</a></li>';
		echo '</ul>';
	}
}
