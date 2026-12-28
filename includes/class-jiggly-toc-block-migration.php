<?php
/** Explicit, previewed conversion of compatible table of contents blocks. */
defined( 'ABSPATH' ) || exit;

class Jiggly_Toc_Block_Migration {
	const BACKUP_META = '_jiggly_toc_block_migration_backup';
	const PREVIEW_PREFIX = 'jiggly_toc_block_preview_';
	const BATCH = 50;

	public static function hooks() {
		add_action( 'admin_post_jiggly_toc_block_preview', array( __CLASS__, 'handle_preview' ) );
		add_action( 'admin_post_jiggly_toc_block_apply', array( __CLASS__, 'handle_apply' ) );
		add_action( 'admin_post_jiggly_toc_block_undo', array( __CLASS__, 'handle_undo' ) );
		add_action( 'admin_post_jiggly_toc_block_discard', array( __CLASS__, 'handle_discard' ) );
	}

	public static function source_blocks() {
		return array( 'yoast-seo/table-of-contents', 'aioseo/table-of-contents', 'rank-math/toc-block', 'ub/table-of-contents' );
	}

	public static function has_source_block( $content ) {
		$content = (string) $content;
		foreach ( self::source_blocks() as $name ) {
			if ( false !== strpos( $content, '<!-- wp:' . $name ) ) {
				return true;
			}
		}
		return false;
	}

	/** Convert compatible blocks recursively while leaving every unrelated byte to core serialization. */
	public static function convert_content( $content ) {
		if ( ! self::has_source_block( $content ) || ! function_exists( 'parse_blocks' ) || ! function_exists( 'serialize_blocks' ) ) {
			return (string) $content;
		}
		$blocks = parse_blocks( (string) $content );
		$changed = false;
		$convert = function ( array $items ) use ( &$convert, &$changed ) {
			foreach ( $items as &$block ) {
				if ( isset( $block['blockName'] ) && in_array( $block['blockName'], self::source_blocks(), true ) ) {
					$attrs = isset( $block['attrs'] ) && is_array( $block['attrs'] ) ? $block['attrs'] : array();
					$title = '';
					foreach ( array( 'title', 'heading', 'headerTitle', 'content' ) as $key ) {
						if ( isset( $attrs[ $key ] ) && is_scalar( $attrs[ $key ] ) ) {
							$title = sanitize_text_field( wp_strip_all_tags( (string) $attrs[ $key ] ) );
							if ( '' !== $title ) { break; }
						}
					}
					$block = array( 'blockName' => 'jiggly-toc/table-of-contents', 'attrs' => '' !== $title ? array( 'title' => $title ) : array(), 'innerBlocks' => array(), 'innerHTML' => '', 'innerContent' => array() );
					$changed = true;
				} elseif ( ! empty( $block['innerBlocks'] ) ) {
					$block['innerBlocks'] = $convert( $block['innerBlocks'] );
				}
			}
			unset( $block );
			return $items;
		};
		$blocks = $convert( $blocks );
		return $changed ? serialize_blocks( $blocks ) : (string) $content;
	}

	protected static function selected_ids( $field = 'post_ids' ) {
		$raw = isset( $_POST[ $field ] ) ? (array) wp_unslash( $_POST[ $field ] ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Callers run authorize() first; each value goes through absint below.
		return array_slice( array_values( array_unique( array_filter( array_map( 'absint', $raw ) ) ) ), 0, self::BATCH );
	}

	protected static function authorize( $action ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to convert table of contents blocks.', 'jiggly-table-of-contents' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( $action, $action . '_nonce' );
	}

	protected static function return_url( array $args = array() ) {
		$url = wp_get_referer();
		$url = $url ? remove_query_arg( array( 'jiggly_block_preview', 'jiggly_block_result' ), $url ) : admin_url( 'admin.php' );
		return add_query_arg( $args, $url );
	}

	public static function handle_preview() {
		self::authorize( 'jiggly_toc_block_preview' );
		$preview = array();
		foreach ( self::selected_ids() as $post_id ) {
			if ( ! current_user_can( 'edit_post', $post_id ) ) { continue; }
			$post = get_post( $post_id );
			if ( ! is_object( $post ) || ! self::has_source_block( $post->post_content ) ) { continue; }
			$after = self::convert_content( $post->post_content );
			if ( $after !== $post->post_content ) {
				$preview[ $post_id ] = hash( 'sha256', (string) $post->post_content );
			}
		}
		$token = wp_generate_password( 20, false, false );
		$stored = set_transient( self::PREVIEW_PREFIX . get_current_user_id() . '_' . $token, $preview, 30 * MINUTE_IN_SECONDS );
		wp_safe_redirect( self::return_url( $stored ? array( 'jiggly_block_preview' => $token ) : array( 'jiggly_block_result' => 'preview-failed' ) ) );
		exit;
	}

	/** Rebuild preview rows from current post content without storing that content in a transient. */
	public static function preview_items( $preview ) {
		$items = array();
		foreach ( is_array( $preview ) ? $preview : array() as $post_id => $hash ) {
			$post = get_post( absint( $post_id ) );
			if ( ! is_object( $post ) || ! is_string( $hash ) || ! hash_equals( $hash, hash( 'sha256', (string) $post->post_content ) ) ) { continue; }
			$after = self::convert_content( $post->post_content );
			if ( $after !== $post->post_content ) {
				$items[ absint( $post_id ) ] = array( 'before' => (string) $post->post_content, 'after' => $after, 'hash' => $hash );
			}
		}
		return $items;
	}

	/** Store a slashed backup and prove that WordPress returned every byte unchanged. */
	protected static function store_backup( $post_id, array $backup ) {
		update_post_meta( $post_id, self::BACKUP_META, wp_slash( $backup ) );
		return $backup === get_post_meta( $post_id, self::BACKUP_META, true );
	}

	/** Convert one unchanged post, returning done, stale, unsafe, backup, or update. */
	public static function apply_post( $post_id, $expected_hash ) {
		$post_id = absint( $post_id );
		$post    = get_post( $post_id );
		if ( ! current_user_can( 'edit_post', $post_id ) || ! is_object( $post ) || ! is_string( $expected_hash ) || ! hash_equals( $expected_hash, hash( 'sha256', (string) $post->post_content ) ) ) {
			return 'stale';
		}
		$before = (string) $post->post_content;
		if ( ! current_user_can( 'unfiltered_html' ) && wp_kses_post( $before ) !== $before ) {
			return 'unsafe';
		}
		$after = self::convert_content( $before );
		if ( $after === $before ) { return 'stale'; }
		$backup = array( 'content' => $before, 'after_hash' => hash( 'sha256', $after ), 'time' => time() );
		if ( ! self::store_backup( $post_id, $backup ) ) {
			delete_post_meta( $post_id, self::BACKUP_META );
			return 'backup';
		}
		$result = wp_update_post( wp_slash( array( 'ID' => $post_id, 'post_content' => $after ) ), true );
		if ( is_wp_error( $result ) ) {
			delete_post_meta( $post_id, self::BACKUP_META );
			return 'update';
		}
		$saved = get_post( $post_id );
		$backup['after_hash'] = hash( 'sha256', (string) $saved->post_content );
		if ( ! self::store_backup( $post_id, $backup ) ) {
			wp_update_post( wp_slash( array( 'ID' => $post_id, 'post_content' => $before ) ), true );
			delete_post_meta( $post_id, self::BACKUP_META );
			return 'backup';
		}
		return 'done';
	}

	/** Apply a compact preview and return counts suitable for the admin result notice. */
	public static function apply_preview( $preview ) {
		$counts = array( 'done' => 0, 'stale' => 0, 'unsafe' => 0, 'failed' => 0 );
		foreach ( is_array( $preview ) ? $preview : array() as $post_id => $hash ) {
			$status = self::apply_post( $post_id, $hash );
			if ( isset( $counts[ $status ] ) ) { ++$counts[ $status ]; } else { ++$counts['failed']; }
		}
		return $counts;
	}

	public static function handle_apply() {
		self::authorize( 'jiggly_toc_block_apply' );
		$token = isset( $_POST['preview_token'] ) ? sanitize_key( wp_unslash( $_POST['preview_token'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- authorize() above verifies the nonce.
		$key = self::PREVIEW_PREFIX . get_current_user_id() . '_' . $token;
		$preview = get_transient( $key );
		$counts = self::apply_preview( $preview );
		delete_transient( $key );
		wp_safe_redirect( self::return_url( array( 'jiggly_block_result' => 'applied-' . implode( '-', $counts ) ) ) );
		exit;
	}

	/** Restore exact prior content only while the converted content is unchanged. */
	public static function undo_post( $post_id ) {
		$backup = get_post_meta( $post_id, self::BACKUP_META, true );
		$post = get_post( $post_id );
		if ( ! is_array( $backup ) || ! isset( $backup['content'], $backup['after_hash'] ) || ! is_object( $post ) || ! hash_equals( (string) $backup['after_hash'], hash( 'sha256', (string) $post->post_content ) ) ) {
			return false;
		}
		if ( ! current_user_can( 'unfiltered_html' ) && wp_kses_post( (string) $backup['content'] ) !== (string) $backup['content'] ) { return false; }
		$result = wp_update_post( wp_slash( array( 'ID' => (int) $post_id, 'post_content' => (string) $backup['content'] ) ), true );
		if ( is_wp_error( $result ) ) { return false; }
		delete_post_meta( $post_id, self::BACKUP_META );
		return true;
	}

	public static function handle_undo() {
		self::authorize( 'jiggly_toc_block_undo' );
		$done = 0;
		foreach ( self::selected_ids( 'undo_ids' ) as $post_id ) {
			if ( current_user_can( 'edit_post', $post_id ) && self::undo_post( $post_id ) ) { ++$done; }
		}
		wp_safe_redirect( self::return_url( array( 'jiggly_block_result' => 'undone-' . $done ) ) );
		exit;
	}

	/** Remove backups that can no longer be applied, without changing post content. */
	public static function handle_discard() {
		self::authorize( 'jiggly_toc_block_discard' );
		$done = 0;
		foreach ( self::selected_ids( 'discard_ids' ) as $post_id ) {
			if ( ! current_user_can( 'edit_post', $post_id ) || self::backup_is_current( $post_id ) ) { continue; }
			if ( delete_post_meta( $post_id, self::BACKUP_META ) ) { ++$done; }
		}
		wp_safe_redirect( self::return_url( array( 'jiggly_block_result' => 'discarded-' . $done ) ) );
		exit;
	}

	/** Whether a backup still matches the converted post and can be selected for undo. */
	public static function backup_is_current( $post_id ) {
		$backup = get_post_meta( $post_id, self::BACKUP_META, true );
		$post   = get_post( $post_id );
		return is_array( $backup ) && isset( $backup['after_hash'] ) && is_object( $post ) && hash_equals( (string) $backup['after_hash'], hash( 'sha256', (string) $post->post_content ) );
	}

	protected static function candidates( $after_id = 0 ) {
		global $wpdb;
		$likes = array();
		$args  = array();
		foreach ( self::source_blocks() as $name ) {
			$likes[] = 'post_content LIKE %s';
			$args[]  = '%' . $wpdb->esc_like( '<!-- wp:' . $name ) . '%';
		}
		$args[] = max( 0, absint( $after_id ) );
		// The same post types the undo list reads, so every converted post can be undone.
		$types = array_values( get_post_types( array( 'exclude_from_search' => false ) ) );
		if ( ! $types ) { return array(); }
		$args = array_merge( $args, $types );
		$sql  = "SELECT ID FROM {$wpdb->posts} WHERE post_status IN ('publish','future','draft','pending','private') AND (" . implode( ' OR ', $likes ) . ') AND ID > %d AND post_type IN (' . implode( ',', array_fill( 0, count( $types ), '%s' ) ) . ') ORDER BY ID ASC LIMIT ' . self::BATCH;
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- The query holds only placeholders and the table name; an admin batch must read current rows.
		$ids = $wpdb->get_col( $wpdb->prepare( $sql, $args ) );
		return array_values( array_filter( array_map( 'get_post', array_map( 'absint', (array) $ids ) ) ) );
	}

	/** A button that posts the settings form to admin-post: a form inside that form is not allowed. */
	protected static function button( $action, $label, $class = 'button' ) {
		return '<button type="submit" class="' . esc_attr( $class ) . '" name="action" value="' . esc_attr( $action ) . '" formaction="' . esc_url( admin_url( 'admin-post.php' ) ) . '" formmethod="post">' . esc_html( $label ) . '</button>';
	}

	public static function render() {
		$token = isset( $_GET['jiggly_block_preview'] ) ? sanitize_key( wp_unslash( $_GET['jiggly_block_preview'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Opaque read-only preview token.
		$after_id = isset( $_GET['jiggly_block_after'] ) ? absint( wp_unslash( $_GET['jiggly_block_after'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only stable batch cursor.
		$undo_page = isset( $_GET['jiggly_block_undo_page'] ) ? max( 1, absint( wp_unslash( $_GET['jiggly_block_undo_page'] ) ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only undo pagination.
		$result = isset( $_GET['jiggly_block_result'] ) ? sanitize_key( wp_unslash( $_GET['jiggly_block_result'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only result notice.
		$preview = '' !== $token ? get_transient( self::PREVIEW_PREFIX . get_current_user_id() . '_' . $token ) : array();
		echo '<div class="jiggly-toc-block-migration"><p>' . esc_html__( 'No post is changed until you select it, preview the conversion, and confirm. Up to 50 posts are handled in one batch. WordPress keeps a revision when revisions are enabled and supported.', 'jiggly-table-of-contents' ) . '</p>';
		if ( 'preview-failed' === $result ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html__( 'The conversion preview could not be stored. No posts were changed.', 'jiggly-table-of-contents' ) . '</p></div>';
		} elseif ( 0 === strpos( $result, 'applied-' ) ) {
			$parts = array_map( 'absint', explode( '-', substr( $result, 8 ) ) );
			$parts = array_pad( $parts, 4, 0 );
			/* translators: 1: posts converted, 2: posts changed since the preview, 3: posts skipped to protect filtered markup, 4: backup or write failures. */
			echo '<div class="notice notice-info inline"><p>' . esc_html( sprintf( __( 'Converted: %1$d. Changed since preview: %2$d. Skipped to protect filtered markup: %3$d. Backup or post write failures: %4$d.', 'jiggly-table-of-contents' ), $parts[0], $parts[1], $parts[2], $parts[3] ) ) . '</p></div>';
		}
		$preview_items = self::preview_items( $preview );
		if ( ! empty( $preview_items ) ) {
			foreach ( $preview_items as $post_id => $item ) {
				echo '<details><summary>' . esc_html( get_the_title( $post_id ) ) . '</summary><p><strong>' . esc_html__( 'Before', 'jiggly-table-of-contents' ) . '</strong></p><pre>' . esc_html( $item['before'] ) . '</pre><p><strong>' . esc_html__( 'After', 'jiggly-table-of-contents' ) . '</strong></p><pre>' . esc_html( $item['after'] ) . '</pre></details>';
			}
			echo '<input type="hidden" name="preview_token" value="' . esc_attr( $token ) . '">';
			wp_nonce_field( 'jiggly_toc_block_apply', 'jiggly_toc_block_apply_nonce' );
			echo '<p>' . self::button( 'jiggly_toc_block_apply', __( 'Convert previewed posts', 'jiggly-table-of-contents' ), 'button button-primary' ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in button().
		}
		$found = false;
		$candidates = self::candidates( $after_id );
		foreach ( $candidates as $post ) {
			if ( ! self::has_source_block( $post->post_content ) || ! current_user_can( 'edit_post', $post->ID ) ) { continue; }
			$found = true;
			echo '<p><label><input type="checkbox" name="post_ids[]" value="' . (int) $post->ID . '"> ' . esc_html( get_the_title( $post ) ) . ' <code>#' . (int) $post->ID . '</code></label></p>';
		}
		if ( $found ) {
			wp_nonce_field( 'jiggly_toc_block_preview', 'jiggly_toc_block_preview_nonce' );
			echo '<p>' . self::button( 'jiggly_toc_block_preview', __( 'Preview selected conversions', 'jiggly-table-of-contents' ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in button().
		} else {
			echo '<p>' . esc_html__( 'No compatible blocks were found in this batch.', 'jiggly-table-of-contents' ) . '</p>';
		}
		echo '<p class="jiggly-toc-block-migration__pages">';
		if ( $after_id > 0 ) {
			echo '<a class="button" href="' . esc_url( remove_query_arg( 'jiggly_block_after' ) ) . '">' . esc_html__( 'First batch', 'jiggly-table-of-contents' ) . '</a> ';
		}
		if ( self::BATCH === count( $candidates ) ) {
			$last = end( $candidates );
			echo '<a class="button" href="' . esc_url( add_query_arg( 'jiggly_block_after', (int) $last->ID ) ) . '">' . esc_html__( 'Next batch', 'jiggly-table-of-contents' ) . '</a>';
		}
		echo '</p>';
		$undo = get_posts( array( 'post_type' => 'any', 'post_status' => 'any', 'posts_per_page' => self::BATCH, 'paged' => $undo_page, 'meta_key' => self::BACKUP_META, 'orderby' => 'ID', 'order' => 'ASC' ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Admin settings screen only, one batch of converted posts.
		if ( $undo ) {
			echo '<h4>' . esc_html__( 'Undo converted posts', 'jiggly-table-of-contents' ) . '</h4><p>' . esc_html__( 'Undo restores the exact prior content and skips any post edited after conversion.', 'jiggly-table-of-contents' ) . '</p>';
			wp_nonce_field( 'jiggly_toc_block_undo', 'jiggly_toc_block_undo_nonce' );
			$has_stale = false;
			foreach ( $undo as $post ) {
				$current = self::backup_is_current( $post->ID );
				$has_stale = $has_stale || ! $current;
				echo '<p><label><input type="checkbox" name="' . ( $current ? 'undo_ids[]' : 'discard_ids[]' ) . '" value="' . (int) $post->ID . '"> ' . esc_html( get_the_title( $post ) ) . ( $current ? '' : ' ' . esc_html__( '(edited after conversion)', 'jiggly-table-of-contents' ) ) . '</label></p>';
			}
			echo '<p>' . self::button( 'jiggly_toc_block_undo', __( 'Undo selected posts', 'jiggly-table-of-contents' ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in button().
			if ( $has_stale ) {
				wp_nonce_field( 'jiggly_toc_block_discard', 'jiggly_toc_block_discard_nonce' );
				echo '<p>' . self::button( 'jiggly_toc_block_discard', __( 'Discard selected unavailable backups', 'jiggly-table-of-contents' ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in button().
			}
			echo '<p>';
			if ( $undo_page > 1 ) { echo '<a class="button" href="' . esc_url( add_query_arg( 'jiggly_block_undo_page', $undo_page - 1 ) ) . '">' . esc_html__( 'Previous undo batch', 'jiggly-table-of-contents' ) . '</a> '; }
			if ( self::BATCH === count( $undo ) ) { echo '<a class="button" href="' . esc_url( add_query_arg( 'jiggly_block_undo_page', $undo_page + 1 ) ) . '">' . esc_html__( 'Next undo batch', 'jiggly-table-of-contents' ) . '</a>'; }
			echo '</p>';
		}
		echo '</div>';
	}

	public static function sanitize_row() { return ''; }
}
