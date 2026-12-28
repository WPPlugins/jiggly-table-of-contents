<?php
/**
 * Copies per-post choices from Easy Table of Contents and LuckyWP Table of Contents.
 *
 * @package Jiggly\TableOfContents
 */

defined( 'ABSPATH' ) || exit;

/**
 * Works through posts in batches. A choice already made here is never replaced, and every post handled gets a
 * marker holding what was written, so a second run does nothing and undo removes only unchanged values.
 */
class Jiggly_Toc_Migrate_Posts {

	const STATE_OPTION = 'jiggly_toc_post_migration';
	const CRON_HOOK    = 'jiggly_toc_post_migration_batch';
	const BATCH        = 100;
	// One lock keeps two batches from running at once, the other guards each replacement of the saved job.
	const BATCH_LOCK   = 'jiggly_toc_post_migration';
	const STATE_LOCK   = 'jiggly_toc_post_migration_state';
	const LOCK_SECONDS = 300;
	const MARKERS      = array(
		'easy-table-of-contents'    => '_jiggly_toc_from_ezt',
		'luckywp-table-of-contents' => '_jiggly_toc_from_lwp',
	);

	/** Register the background batch and the continue action. */
	public static function hooks() {
		add_action( self::CRON_HOOK, array( __CLASS__, 'run_scheduled' ) );
		add_action( 'admin_post_jiggly_toc_post_migration_continue', array( __CLASS__, 'handle_continue' ) );
	}

	/**
	 * Drop the waiting batch when the plugin is deactivated. The saved job stays.
	 *
	 * @param bool $network_wide Deactivated for the whole network.
	 */
	public static function on_deactivate( $network_wide = false ) {
		self::on_each_site(
			$network_wide,
			function () {
				wp_clear_scheduled_hook( self::CRON_HOOK );
			}
		);
	}

	/**
	 * Queue the next batch again when a job was left unfinished at deactivation.
	 *
	 * @param bool $network_wide Activated for the whole network.
	 */
	public static function on_activate( $network_wide = false ) {
		self::on_each_site(
			$network_wide,
			function () {
				if ( ! empty( self::current_state() ) ) {
					self::schedule_next();
				}
			}
		);
	}

	/** Every site keeps its own cron events and job, so a network-wide change visits each one. */
	protected static function on_each_site( $network_wide, $change ) {
		if ( ! $network_wide || ! function_exists( 'is_multisite' ) || ! is_multisite() ) {
			$change();
			return;
		}
		foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $blog_id ) {
			switch_to_blog( $blog_id );
			$change();
			restore_current_blog();
		}
	}

	/** Whether a migration source stores per-post choices. */
	public static function supports( $source_id ) {
		return isset( self::MARKERS[ $source_id ] );
	}

	/** Post meta keys that show a post carries choices from a source. */
	public static function rival_keys( $source_id ) {
		if ( 'easy-table-of-contents' === $source_id ) {
			return array( '_ez-toc-disabled', '_ez-toc-insert', '_ez-toc-header-label', '_ez-toc-position-specific', '_ez-toc-heading-levels', '_ez-toc-exclude', '_ez-toc-visibility_hide_by_default' );
		}
		return 'luckywp-table-of-contents' === $source_id ? array( '_lwptoc_settings' ) : array();
	}

	/**
	 * Number of posts that still have choices to look at.
	 *
	 * @param string $source_id Source id.
	 * @return int
	 */
	public static function pending_count( $source_id ) {
		if ( ! self::supports( $source_id ) ) {
			return 0;
		}
		return self::count_posts( $source_id, 'copy' );
	}

	/** Whether any post still carries a marker, so there is something to undo. */
	public static function has_copied() {
		foreach ( array_keys( self::MARKERS ) as $source_id ) {
			if ( self::post_ids( $source_id, 'undo', 1 ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Start copying or undoing, handle the first batch now and leave the rest to the background.
	 *
	 * @param string $mode      copy or undo.
	 * @param string $source_id Source id for copy.
	 * @return array State after the first batch.
	 */
	public static function start( $mode, $source_id = '' ) {
		if ( 'undo' !== $mode && ! self::supports( $source_id ) ) {
			return array();
		}
		// Undo takes one source when the last migration is known, otherwise every source.
		$queue = self::supports( $source_id ) ? array( $source_id ) : array_keys( self::MARKERS );
		// A running batch holds this lock only while it saves. The new job is written even if the wait runs out.
		$locked = self::lock( self::STATE_LOCK, 60 );
		for ( $try = 0; ! $locked && $try < 20; ++$try ) {
			usleep( 100000 );
			$locked = self::lock( self::STATE_LOCK, 60 );
		}
		update_option(
			self::STATE_OPTION,
			array(
				'mode'  => 'undo' === $mode ? 'undo' : 'copy',
				'queue' => $queue,
				'done'  => 0,
				// A batch of an earlier job sees a different id and stops without saving.
				'job'   => uniqid( '', true ),
			),
			false
		);
		if ( $locked ) {
			self::unlock( self::STATE_LOCK );
		}
		return self::step();
	}

	/**
	 * Handle one batch of the running job.
	 *
	 * @param int $limit Posts per batch.
	 * @return array Remaining state, empty when finished.
	 */
	public static function step( $limit = self::BATCH ) {
		$state = self::current_state();
		if ( empty( $state ) ) {
			// Only an unreadable leftover is removed, so a job being written at this moment is left alone.
			if ( false !== get_option( self::STATE_OPTION, false ) ) {
				delete_option( self::STATE_OPTION );
			}
			return array();
		}
		// Scheduled before any work, so a batch that dies does not stall the job.
		self::schedule_next();
		if ( ! self::lock( self::BATCH_LOCK, self::LOCK_SECONDS ) ) {
			return $state;
		}
		try {
			return self::run_batch( $limit );
		} finally {
			self::unlock( self::BATCH_LOCK );
		}
	}

	/** The batch itself. Only step() calls this, with the batch lock held. */
	protected static function run_batch( $limit ) {
		$state = self::current_state();
		if ( empty( $state ) ) {
			return array();
		}
		$job       = self::job_id( $state );
		$source_id = (string) reset( $state['queue'] );
		$handled   = 0;
		if ( self::supports( $source_id ) ) {
			foreach ( self::post_ids( $source_id, $state['mode'], $limit ) as $post_id ) {
				$now = self::current_state();
				if ( empty( $now ) || self::job_id( $now ) !== $job ) {
					return $now;
				}
				if ( 'undo' === $state['mode'] ) {
					self::undo_post( (int) $post_id, $source_id );
				} else {
					self::copy_post( (int) $post_id, $source_id );
				}
				++$handled;
				// Keep the lock fresh, so a long batch is not taken for a dead one.
				update_option( self::BATCH_LOCK . '.lock', time(), false );
			}
		}
		$state['done'] = (int) $state['done'] + $handled;
		if ( $handled < $limit ) {
			array_shift( $state['queue'] );
		}
		if ( ! self::lock( self::STATE_LOCK, 60 ) ) {
			// A new job is being written. Handled posts carry their marker, so nothing is lost by not saving.
			return self::current_state();
		}
		try {
			$now = self::current_state();
			if ( empty( $now ) || self::job_id( $now ) !== $job ) {
				return $now;
			}
			if ( empty( $state['queue'] ) ) {
				delete_option( self::STATE_OPTION );
				wp_clear_scheduled_hook( self::CRON_HOOK );
				return array();
			}
			update_option( self::STATE_OPTION, $state, false );
			return $state;
		} finally {
			self::unlock( self::STATE_LOCK );
		}
	}

	/** The saved job as it is now, not as this request first read it. Empty when there is none. */
	protected static function current_state() {
		self::forget( self::STATE_OPTION );
		$state = get_option( self::STATE_OPTION, false );
		return is_array( $state ) && ! empty( $state['queue'] ) && isset( $state['mode'] ) ? $state : array();
	}

	/** Which job a saved state belongs to. */
	protected static function job_id( array $state ) {
		return isset( $state['job'] ) ? (string) $state['job'] : '';
	}

	/** Drop a cached copy of an option, which another request may have changed. */
	protected static function forget( $option ) {
		wp_cache_delete( $option, 'options' );
		wp_cache_delete( 'notoptions', 'options' );
	}

	/** Take one of the two locks, using the lock WordPress uses for its own updates. */
	protected static function lock( $name, $seconds ) {
		if ( ! class_exists( 'WP_Upgrader' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		}
		self::forget( $name . '.lock' );
		return (bool) WP_Upgrader::create_lock( $name, $seconds );
	}

	/** Release a lock. */
	protected static function unlock( $name ) {
		WP_Upgrader::release_lock( $name );
	}

	/** Queue the next background batch unless one is waiting. */
	protected static function schedule_next() {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_single_event( time() + 30, self::CRON_HOOK );
		}
	}

	/** Background batch. The job was authorized when it was started. */
	public static function run_scheduled() {
		self::step();
	}

	/** Run the next batch from the settings page, for sites where scheduled tasks do not run. */
	public static function handle_continue() {
		$nonce = isset( $_POST['jiggly_toc_post_migration_nonce'] ) && is_scalar( $_POST['jiggly_toc_post_migration_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['jiggly_toc_post_migration_nonce'] ) ) : '';
		if ( ! current_user_can( 'manage_options' ) || '' === $nonce || ! wp_verify_nonce( $nonce, 'jiggly_toc_post_migration_continue' ) ) {
			wp_die( esc_html__( 'You are not allowed to migrate these settings.', 'jiggly-table-of-contents' ), '', array( 'response' => 403 ) );
		}
		self::step();
		$return = wp_get_referer();
		wp_safe_redirect( $return ? $return : admin_url( 'admin.php' ) );
		exit;
	}

	/** Progress line and continue button while a job is running. */
	public static function render_progress() {
		$state = get_option( self::STATE_OPTION, false );
		if ( ! is_array( $state ) ) {
			return;
		}
		/* translators: %d: number of posts handled so far. */
		$message = sprintf( __( 'Choices saved on single posts are still being processed. Posts handled so far: %d.', 'jiggly-table-of-contents' ), (int) $state['done'] );
		echo '<p>' . esc_html( $message ) . '</p>';
		wp_nonce_field( 'jiggly_toc_post_migration_continue', 'jiggly_toc_post_migration_nonce' );
		echo '<p><button type="submit" class="button" name="action" value="jiggly_toc_post_migration_continue" formaction="' . esc_url( admin_url( 'admin-post.php' ) ) . '" formmethod="post">' . esc_html__( 'Process the next posts now', 'jiggly-table-of-contents' ) . '</button></p>';
	}

	/**
	 * Copy one post's choices.
	 *
	 * @param int    $post_id   Post id.
	 * @param string $source_id Source id.
	 * @return array Values written.
	 */
	public static function copy_post( $post_id, $source_id ) {
		if ( ! self::supports( $source_id ) || metadata_exists( 'post', $post_id, self::MARKERS[ $source_id ] ) ) {
			return array();
		}
		$wanted  = 'easy-table-of-contents' === $source_id ? self::easy_choices( $post_id ) : self::lucky_choices( $post_id );
		$written = array();
		// Hiding and placement are one choice: if either was set here, neither is touched.
		$placed = metadata_exists( 'post', $post_id, '_jiggly_toc_disable' ) || metadata_exists( 'post', $post_id, '_jiggly_toc_position' );
		foreach ( $wanted as $key => $value ) {
			if ( $placed && in_array( $key, array( '_jiggly_toc_disable', '_jiggly_toc_position', '_jiggly_toc_paragraph', '_jiggly_toc_image' ), true ) ) {
				continue;
			}
			$value = (string) Jiggly_Toc_Metabox::sanitize_meta( $value, $key );
			if ( '' === $value || metadata_exists( 'post', $post_id, $key ) ) {
				continue;
			}
			$written[ $key ] = $value;
		}
		// The marker goes first: if a fatal error stops this post halfway, undo still knows what to remove.
		update_post_meta( $post_id, self::MARKERS[ $source_id ], wp_slash( $written ) );
		foreach ( $written as $key => $value ) {
			update_post_meta( $post_id, $key, wp_slash( $value ) );
		}
		return $written;
	}

	/** Remove the values a copy wrote, unless they were changed since. */
	public static function undo_post( $post_id, $source_id ) {
		if ( ! self::supports( $source_id ) ) {
			return;
		}
		$written = get_post_meta( $post_id, self::MARKERS[ $source_id ], true );
		foreach ( is_array( $written ) ? $written : array() as $key => $value ) {
			if ( 0 === strpos( (string) $key, '_jiggly_toc_' ) && self::same_value( get_post_meta( $post_id, $key, true ), $value ) ) {
				delete_post_meta( $post_id, $key );
			}
		}
		delete_post_meta( $post_id, self::MARKERS[ $source_id ] );
	}

	/** Whether a stored value is still the one written. A form turns line ends into CRLF when a post is saved again. */
	protected static function same_value( $stored, $written ) {
		return str_replace( "\r\n", "\n", (string) $stored ) === str_replace( "\r\n", "\n", (string) $written );
	}

	/**
	 * Ids of the posts one batch works on. Handled posts drop out, so no offset is needed.
	 *
	 * @param string $source_id Source id.
	 * @param string $mode      copy or undo.
	 * @param int    $limit     Posts wanted.
	 * @return int[]
	 */
	protected static function post_ids( $source_id, $mode, $limit ) {
		global $wpdb;
		list( $done, $keys, $types, $statuses ) = self::query_lists( $source_id, $mode );

		$values       = array_merge( array( $done ), $keys, $types, $statuses, array( max( 1, (int) $limit ) ) );
		$key_marks    = implode( ',', array_fill( 0, count( $keys ), '%s' ) );
		$type_marks   = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		$status_marks = implode( ',', array_fill( 0, count( $statuses ), '%s' ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Only %s lists are interpolated; a migration must read the saved rows.
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT p.ID FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID LEFT JOIN {$wpdb->postmeta} done ON done.post_id = p.ID AND done.meta_key = %s AND done.meta_key <> '' WHERE m.meta_key IN ($key_marks) AND p.post_type IN ($type_marks) AND p.post_status IN ($status_marks) AND done.meta_id IS NULL ORDER BY p.ID ASC LIMIT %d", $values ) );
		return array_map( 'intval', (array) $ids );
	}

	/** How many posts match. */
	protected static function count_posts( $source_id, $mode ) {
		global $wpdb;
		list( $done, $keys, $types, $statuses ) = self::query_lists( $source_id, $mode );

		$values       = array_merge( array( $done ), $keys, $types, $statuses );
		$key_marks    = implode( ',', array_fill( 0, count( $keys ), '%s' ) );
		$type_marks   = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		$status_marks = implode( ',', array_fill( 0, count( $statuses ), '%s' ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Only %s lists are interpolated; a migration must read the saved rows.
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT p.ID) FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID LEFT JOIN {$wpdb->postmeta} done ON done.post_id = p.ID AND done.meta_key = %s AND done.meta_key <> '' WHERE m.meta_key IN ($key_marks) AND p.post_type IN ($type_marks) AND p.post_status IN ($status_marks) AND done.meta_id IS NULL", $values ) );
	}

	/**
	 * The values a migration query matches: marker to skip, meta keys, post types and post statuses.
	 *
	 * One join reads all keys of the other plugin. A join for each key makes the database multiply a post's rows with
	 * each other, and the query does not finish. Reading the tables directly also sees every language.
	 *
	 * @param string $source_id Source id.
	 * @param string $mode      copy or undo.
	 * @return array
	 */
	protected static function query_lists( $source_id, $mode ) {
		$marker = self::MARKERS[ $source_id ];
		// Named lists, because posts in the trash and types hidden from search count too.
		$types    = array_values( (array) get_post_types() );
		$statuses = array_values( array_unique( array_merge( array( 'publish', 'future', 'draft', 'pending', 'private', 'trash' ), array_values( (array) get_post_stati( array( '_builtin' => false ) ) ) ) ) );
		if ( 'undo' === $mode ) {
			// Undo looks for the marker itself, so there is no marker to skip. The empty name joins nothing.
			return array( '', array( $marker ), $types, $statuses );
		}
		return array( $marker, self::rival_keys( $source_id ), $types, $statuses );
	}

	/** A source plugin's saved option as an array. */
	protected static function rival_option( $name ) {
		$value = get_option( $name, array() );
		return is_array( $value ) ? $value : array();
	}

	/** Whether this site places the list only where a block or shortcode is. */
	protected static function manual_site() {
		return 'manual' === (string) jiggly_toc_get( 'insert_position' );
	}

	/** Whether the post places a list itself with a shortcode or block, which hiding would remove too. */
	protected static function has_own_list( $post_id ) {
		$post    = get_post( $post_id );
		$content = is_object( $post ) && isset( $post->post_content ) ? (string) $post->post_content : '';
		foreach ( array( '[ez-toc', '[lwptoc', '[toc]', '[toc ', '[jiggly_toc', 'wp:jiggly-toc/', 'wp:luckywp/' ) as $needle ) {
			if ( false !== strpos( $content, $needle ) ) {
				return true;
			}
		}
		return false;
	}

	/** Hide the automatic list and keep any list the post places itself. */
	protected static function hidden_choice( $post_id ) {
		return self::has_own_list( $post_id ) ? array( '_jiggly_toc_position' => 'manual' ) : array( '_jiggly_toc_disable' => '1' );
	}

	/** Heading levels as stored here, from a list of numbers. */
	protected static function level_list( array $numbers ) {
		$out = array();
		foreach ( $numbers as $number ) {
			$out[] = 'h' . (int) $number;
		}
		return implode( ',', $out );
	}

	/** Pipe separated rules as one rule per line, with stored entities turned back into characters. */
	protected static function rule_lines( $value ) {
		$value = is_string( $value ) ? html_entity_decode( $value, ENT_QUOTES, 'UTF-8' ) : '';
		$lines = array();
		foreach ( explode( '|', $value ) as $rule ) {
			if ( '' !== trim( $rule ) ) {
				$lines[] = trim( $rule );
			}
		}
		return implode( "\n", $lines );
	}

	/** Choices saved on one post by Easy Table of Contents. */
	protected static function easy_choices( $post_id ) {
		$options  = self::rival_option( 'ez-toc-settings' );
		$type     = (string) get_post_type( $post_id );
		$auto     = in_array( $type, (array) ( isset( $options['auto_insert_post_types'] ) ? $options['auto_insert_post_types'] : array() ), true );
		$disabled = '1' === (string) get_post_meta( $post_id, '_ez-toc-disabled', true );
		$inserted = '1' === (string) get_post_meta( $post_id, '_ez-toc-insert', true );
		$out      = array();

		if ( $disabled ) {
			$out = self::hidden_choice( $post_id );
		} else {
			$position = (string) get_post_meta( $post_id, '_ez-toc-position-specific', true );
			$map      = array(
				'before' => 'before_first_heading',
				'after'  => 'after_first_heading',
				'top'    => 'top',
				'bottom' => 'bottom',
			);
			// The post's own paragraph or image number is kept where it differs from the site's number.
			$count = array();
			if ( 'afterpara' === $position ) {
				$map[ $position ] = 'after_first_paragraph';
			} elseif ( 'aftercustompara' === $position ) {
				$number = (int) get_post_meta( $post_id, '_ez-toc-s_custom_para_number', true );
				if ( 1 === $number ) {
					$map[ $position ] = 'after_first_paragraph';
				} elseif ( 1 < $number ) {
					$map[ $position ] = 'after_n_paragraphs';
					if ( jiggly_toc_sanitize_paragraph_count( jiggly_toc_get( 'insert_paragraph_count' ) ) !== $number ) {
						$count['_jiggly_toc_paragraph'] = (string) $number;
					}
				}
			} elseif ( 'aftercustomimg' === $position ) {
				$number           = max( 1, (int) get_post_meta( $post_id, '_ez-toc-s_custom_img_number', true ) );
				$map[ $position ] = 'after_first_image';
				if ( max( 1, (int) jiggly_toc_get( 'insert_image_count' ) ) !== $number ) {
					$count['_jiggly_toc_image'] = (string) $number;
				}
			}
			$shown = $auto || $inserted;
			if ( $shown && isset( $map[ $position ] ) ) {
				if ( (string) jiggly_toc_get( 'insert_position' ) !== $map[ $position ] ) {
					$out['_jiggly_toc_position'] = $map[ $position ];
				}
				$out = array_merge( $out, $count );
			} elseif ( $inserted && ! $auto && self::manual_site() ) {
				$out['_jiggly_toc_position'] = 'before_first_heading';
			}
		}

		$title = get_post_meta( $post_id, '_ez-toc-header-label', true );
		if ( is_string( $title ) && '' !== trim( $title ) && (string) jiggly_toc_get( 'toc_title' ) !== $title ) {
			$out['_jiggly_toc_title'] = $title;
		}
		if ( '1' === (string) get_post_meta( $post_id, '_ez-toc-visibility_hide_by_default', true ) ) {
			$out['_jiggly_toc_collapsed'] = 'closed';
		}
		$levels = get_post_meta( $post_id, '_ez-toc-heading-levels', true );
		if ( is_array( $levels ) && ! empty( $levels ) ) {
			$out['_jiggly_toc_levels'] = self::level_list( $levels );
		}
		$exclude = self::rule_lines( get_post_meta( $post_id, '_ez-toc-exclude', true ) );
		if ( '' !== $exclude ) {
			$out['_jiggly_toc_exclude'] = $exclude;
		}
		return $out;
	}

	/** Choices saved on one post by LuckyWP Table of Contents. */
	protected static function lucky_choices( $post_id ) {
		$data = get_post_meta( $post_id, '_lwptoc_settings', true );
		if ( ! is_array( $data ) ) {
			return array();
		}
		$insert  = self::rival_option( 'lwptoc_autoInsert' );
		$general = self::rival_option( 'lwptoc_general' );
		$auto    = ( ! array_key_exists( 'enable', $insert ) || ! empty( $insert['enable'] ) )
			&& in_array( (string) get_post_type( $post_id ), (array) ( isset( $insert['postTypes'] ) ? $insert['postTypes'] : array() ), true );
		$enabled = array_key_exists( 'enabled', $data ) ? ! empty( $data['enabled'] ) : $auto;
		$out     = array();

		// LuckyWP's "process headings" gives a post heading ids without a list. A saved "off" has no match here.
		$processed = ! empty( $data['processHeadings'] );

		// Saved "off" is a choice only where the list would otherwise have been added.
		if ( ! $enabled && $auto ) {
			$out = self::hidden_choice( $post_id );
		} elseif ( $enabled ) {
			$map      = array(
				'beforefirstheading' => 'before_first_heading',
				'afterfirstheading'  => 'after_first_heading',
				'afterfirstblock'    => 'after_first_paragraph',
				'top'                => 'top',
				'bottom'             => 'bottom',
			);
			$position = isset( $data['position'] ) && is_string( $data['position'] ) && isset( $map[ $data['position'] ] ) ? $map[ $data['position'] ] : '';
			if ( '' !== $position && (string) jiggly_toc_get( 'insert_position' ) !== $position ) {
				$out['_jiggly_toc_position'] = $position;
			} elseif ( ! $auto && self::manual_site() ) {
				$out['_jiggly_toc_position'] = 'before_first_heading';
			}
		}

		if ( isset( $data['title'] ) && is_string( $data['title'] ) && '' !== trim( $data['title'] ) && (string) jiggly_toc_get( 'toc_title' ) !== $data['title'] ) {
			$out['_jiggly_toc_title'] = $data['title'];
		}
		if ( isset( $data['min'] ) && is_numeric( $data['min'] ) ) {
			$out['_jiggly_toc_min_headings'] = (string) max( 1, (int) $data['min'] );
		}
		if ( isset( $data['hideItems'] ) && ( ! isset( $data['toggle'] ) || $data['toggle'] ) && (bool) $data['hideItems'] !== ! empty( $general['hideItems'] ) ) {
			$out['_jiggly_toc_collapsed'] = $data['hideItems'] ? 'closed' : 'open';
		}
		if ( isset( $data['skipHeadingLevel'] ) && is_string( $data['skipHeadingLevel'] ) && '' !== $data['skipHeadingLevel'] ) {
			$skip = array_map( 'trim', explode( ',', strtolower( $data['skipHeadingLevel'] ) ) );
			$kept = array();
			for ( $level = 1; $level <= 6; ++$level ) {
				if ( ! in_array( 'h' . $level, $skip, true ) ) {
					$kept[] = $level;
				}
			}
			$out['_jiggly_toc_levels'] = self::level_list( $kept );
		}
		$exclude = self::rule_lines( isset( $data['skipHeadingText'] ) ? $data['skipHeadingText'] : '' );
		if ( '' !== $exclude ) {
			$out['_jiggly_toc_exclude'] = $exclude;
		}
		if ( $processed ) {
			$out['_jiggly_toc_ids'] = '1';
		}
		return $out;
	}
}
