<?php
/**
 * Shared UI helpers for Jiggly plugins.
 *
 * @package Jiggly\Kit
 */

namespace Jiggly\Kit\V1;

defined( 'ABSPATH' ) || exit;

/**
 * Public UI helpers for Jiggly plugins.
 *
 * Methods:
 * - Ui::panel( array $args ): Render a settings panel with the same markup as a schema group.
 *   Keys: id (string), title (string), info (string), help (string),
 *   collapse (bool|string: true uses 'open' bool [default false], or a setting id with 'values' array),
 *   open (bool), values (array), illus (string), plugin (array), body (callable).
 */
final class Ui {

	/**
	 * Render a settings panel matching Kit::render_group() markup.
	 *
	 * @param array $args Panel arguments: id, title, info, help, collapse (bool|setting id),
	 *                    open (bool), values (array), illus, plugin, body.
	 */
	public static function panel( array $args ) {
		$gid      = isset( $args['id'] ) ? (string) $args['id'] : 'panel';
		$title    = isset( $args['title'] ) ? (string) $args['title'] : '';
		$help     = isset( $args['help'] ) ? (string) $args['help'] : '';
		$info     = isset( $args['info'] ) && '' !== (string) $args['info'] ? (string) $args['info'] : $help;
		$illus    = isset( $args['illus'] ) ? (string) $args['illus'] : '';
		$plugin   = isset( $args['plugin'] ) && is_array( $args['plugin'] ) ? $args['plugin'] : array();
		$raw_col  = isset( $args['collapse'] ) ? $args['collapse'] : false;
		$collapse = is_bool( $raw_col ) ? $raw_col : ( '' !== (string) $raw_col );
		$values   = isset( $args['values'] ) && is_array( $args['values'] ) ? $args['values'] : array();
		if ( is_string( $raw_col ) && '' !== $raw_col && isset( $args['values'] ) && is_array( $args['values'] ) ) {
			$on = ! empty( $values[ $raw_col ] );
		} elseif ( isset( $args['open'] ) ) {
			$on = ! empty( $args['open'] );
		} else {
			$on = ! empty( $args['on'] );
		}
		$slug     = str_replace( '_', '-', sanitize_key( $gid ) );
		$body_id  = 'jiggly-group-' . $slug;

		echo '<section class="jiggly-panel' . ( $collapse ? ' jiggly-collapsible' : '' ) . '" data-group="' . esc_attr( $gid ) . '">';
		if ( $collapse ) {
			echo '<header class="jiggly-panel-head">';
			echo '<button type="button" class="jiggly-panel-toggle" aria-expanded="' . ( $on ? 'true' : 'false' ) . '" aria-controls="' . esc_attr( $body_id ) . '">';
			echo '<span class="jiggly-panel-toggle-text">' . esc_html( $title ) . '</span>';
			echo '<span class="jiggly-chevron" aria-hidden="true"><svg viewBox="0 0 24 24" width="18" height="18" focusable="false"><path d="M6 9l6 6 6-6z" fill="currentColor"/></svg></span>';
			echo '<span class="jiggly-state-pill ' . ( $on ? 'jiggly-on' : 'jiggly-off' ) . '" aria-hidden="true">' . ( $on ? esc_html__( 'On', 'jiggly-table-of-contents' ) : esc_html__( 'Off', 'jiggly-table-of-contents' ) ) . '</span>';
			echo '</button></header>';
		} elseif ( '' !== $title || '' !== $help ) {
			echo '<header class="jiggly-panel-head">';
			if ( '' !== $title && '' !== $info ) {
				$illus_html = '' !== $illus ? Fields::illustration( $illus, $plugin ) : '';
				echo '<div class="jiggly-panel-title-row"><h2 class="jiggly-panel-title">' . esc_html( $title ) . '</h2>';
				echo Fields::info_button( 'group-' . $slug, $title, $info, $illus_html ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside info_button().
				echo '</div>';
			} elseif ( '' !== $title ) {
				echo '<h2 class="jiggly-panel-title">' . esc_html( $title ) . '</h2>';
			}
			if ( '' !== $help ) {
				echo '<p class="jiggly-panel-help">' . esc_html( $help ) . '</p>';
			}
			echo '</header>';
		}

		echo '<div class="jiggly-panel-body" id="' . esc_attr( $body_id ) . '"' . ( $collapse && ! $on ? ' hidden' : '' ) . '>';
		if ( $collapse && '' !== $help ) {
			echo '<p class="jiggly-panel-help">' . esc_html( $help ) . '</p>';
		}
		if ( ! empty( $args['body'] ) && is_callable( $args['body'] ) ) {
			call_user_func( $args['body'] );
		}
		echo '</div></section>';
	}
}
