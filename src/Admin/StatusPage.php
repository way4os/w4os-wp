<?php

namespace W4OS\WP\Admin;

use W4OS\Bridge\BlockUnavailable;
use W4OS\Bridge\EngineException;
use W4OS\WP\Connection;
use W4OS\WP\Notices;
use W4OS\WP\Routes;
use W4OS\WP\Texts;

/**
 * The first page of the menu: the grid as its helpers show it (grid info, grid status), then its health as the engine checks it
 * (each address and requirement, what was expected and what answered).
 */
final class StatusPage {

	/** Checks the health again when asked (its nonce checked), then comes back to the page. */
	public static function load(): void {
		UpgradePanel::act();
		if ( ! isset( $_GET['w4os_refresh'] ) ) {
			return;
		}
		check_admin_referer( 'w4os-health' );
		try {
			Connection::get()->engine()->health( true );
		} catch ( EngineException $e ) {
			Notices::add( 'error', Texts::error( $e ) );
			Notices::keep();
		}
		wp_safe_redirect( remove_query_arg( array( 'w4os_refresh', '_wpnonce' ) ) );
		exit;
	}

	public static function render(): void {
		echo '<h1>OpenSimulator</h1>';
		$connection = Connection::get();
		if ( ! $connection->configured() ) {
			printf( '<div class="notice notice-warning inline"><p>%s <a href="%s">%s</a></p></div>', esc_html__( 'The site is not connected to a grid yet.', 'w4os' ), esc_url( Routes::admin( 'w4os-settings' ) ), esc_html__( 'Connect it', 'w4os' ) );

			return;
		}
		UpgradePanel::render();
		echo '<div class="w4os-cards">';
		foreach ( array( 'grid-info', 'grid-status', 'new_users' ) as $block ) {
			try {
				$html = $connection->block( $block, array( 'level' => 'h2' ) );
				'' === $html || print( '<div class="postbox w4os-card"><div class="inside">' . $html . '</div></div>' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML of the helpers
			} catch ( BlockUnavailable $e ) {
				printf( '<div class="notice notice-error inline"><p>%s: %s</p></div>', esc_html( $block ), esc_html( $e->getMessage() ) );
			}
		}
		echo '</div>';
		try {
			$health = $connection->engine()->health();
		} catch ( EngineException $e ) {
			printf( '<div class="notice notice-error inline"><p>%s</p></div>', esc_html( Texts::error( $e ) ) );

			return;
		}
		printf(
			'<h2>%s <a class="page-title-action" href="%s">%s</a></h2>',
			esc_html__( 'Health', 'w4os' ),
			esc_url( wp_nonce_url( add_query_arg( 'w4os_refresh', 1 ), 'w4os-health' ) ),
			esc_html__( 'Check again', 'w4os' )
		);
		if ( isset( $health['checkedAt'] ) ) {
			/* translators: %s: a date and time */
			echo '<p class="description">' . esc_html( sprintf( __( 'Checked %s.', 'w4os' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) ( is_numeric( $health['checkedAt'] ) ? $health['checkedAt'] : strtotime( (string) $health['checkedAt'] ) ) ) ) ) . '</p>';
		}
		foreach ( (array) ( $health['groups'] ?? array() ) as $group ) {
			$title = (string) ( $group['title'] ?? '' ) ?: (string) ( $group['file'] ?? '' );
			echo '<h3><code>' . esc_html( $title ) . '</code></h3><table class="widefat striped w4os-health"><tbody>';
			foreach ( (array) ( $group['rows'] ?? array() ) as $row ) {
				$name   = isset( $row['name'] ) && Texts::has( (string) $row['name'] ) ? Texts::t( (string) $row['name'] ) : (string) ( $row['label'] ?? '' );
				$detail = isset( $row['description'] ) && Texts::has( (string) $row['description'] ) ? Texts::t( (string) $row['description'] ) : '';
				$level  = (string) ( $row['level'] ?? '' );
				$said   = trim( (string) ( $row['status'] ?? '' ) . ( isset( $row['expectedStatus'] ) && 'ok' !== $level ? ' ≠ ' . $row['expectedStatus'] : '' ) );
				printf(
					'<tr><th scope="row">%s%s</th><td><code>%s</code>%s</td><td><span class="w4os-indicator w4os-tone-%s">%s</span></td></tr>',
					esc_html( $name ),
					'' === $detail ? '' : '<p class="description">' . esc_html( $detail ) . '</p>',
					esc_html( (string) ( $row['url'] ?? $row['value'] ?? '' ) ),
					isset( $row['message'] ) ? '<p class="description">' . esc_html( (string) $row['message'] ) . '</p>' : '',
					esc_attr( 'ok' === $level ? 'ok' : ( 'warning' === $level ? 'warning' : 'failed' ) ),
					esc_html( '' === $said ? $level : $said )
				);
			}
			echo '</tbody></table>';
		}
	}
}
