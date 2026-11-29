<?php

namespace W4OS\WP\Admin;

use W4OS\Bridge\EngineException;
use W4OS\Views\HealthReport;
use W4OS\WP\Connection;
use W4OS\WP\Notices;
use W4OS\WP\Texts;

/**
 * The report of the health of the grid as the engine checks it, read with the shared HealthReport (counts, titles): its sections one under the other (a file of the grid and its
 * section, what the grid says of itself, the pages, PHP), each folded under its title, which says how many errors and warnings
 * it has, and holding a table of its rows: what was checked, its address or value, what answered.
 */
final class HealthPage {

	/** Checks the health again when asked (its nonce checked), then comes back to the page. */
	public static function load(): void {
		if ( ! isset( $_GET['w4os_refresh'] ) ) {
			return;
		}
		check_admin_referer( 'w4os-health' );
		Connection::get()->forgetContract();
		try {
			Connection::get()->engine()->health( true );
		} catch ( EngineException $e ) {
			Notices::add( 'error', Texts::error( $e ) );
			Notices::keep();
		}
		wp_safe_redirect( remove_query_arg( array( 'w4os_refresh', '_wpnonce' ) ) );
		exit;
	}

	/**
	 * When a report was made, as a sentence; empty when it does not say.
	 *
	 * @param array<string,mixed> $health
	 */
	public static function checked( array $health ): string {
		if ( ! isset( $health['checkedAt'] ) ) {
			return '';
		}
		$time = (int) ( is_numeric( $health['checkedAt'] ) ? $health['checkedAt'] : strtotime( (string) $health['checkedAt'] ) );

		/* translators: %s: a date and time */
		return sprintf( __( 'Last checked: %s', 'w4os' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $time ) );
	}

	public static function render(): void {
		try {
			$health = Connection::get()->engine()->health();
		} catch ( EngineException $e ) {
			printf( '<div class="notice notice-error inline"><p>%s</p></div>', esc_html( Texts::error( $e ) ) );

			return;
		}
		[ $errors, $warnings ] = HealthReport::counts( $health );
		printf(
			'<p class="w4os-health-summary"><span class="w4os-indicator w4os-tone-%s">%s</span> <span class="description">%s</span> <a class="button" href="%s">%s</a></p>',
			esc_attr( HealthReport::tone( $errors, $warnings ) ),
			esc_html( HealthReport::summary( $errors, $warnings, Texts::t( ... ) ) ),
			esc_html( self::checked( $health ) ),
			esc_url( wp_nonce_url( add_query_arg( 'w4os_refresh', 1 ), 'w4os-health' ) ),
			esc_html__( 'Check again', 'w4os' )
		);
		foreach ( (array) ( $health['groups'] ?? array() ) as $group ) {
			$group = (array) $group;
			if ( array() === (array) ( $group['rows'] ?? array() ) ) {
				continue;
			}
			[ $wrong, $unsure ] = HealthReport::counts( $group );
			printf(
				'<details class="w4os-report"><summary><span class="w4os-report-title">%s</span>%s</summary><table class="widefat striped w4os-health"><tbody>',
				esc_html( HealthReport::title( $group, Texts::t( ... ) ) ),
				0 === $wrong + $unsure ? '' : sprintf( ' <span class="w4os-indicator w4os-tone-%s">%s</span>', esc_attr( HealthReport::tone( $wrong, $unsure ) ), esc_html( HealthReport::summary( $wrong, $unsure, Texts::t( ... ) ) ) )
			);
			foreach ( (array) $group['rows'] as $row ) {
				echo self::row( (array) $row ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by row()
			}
			echo '</tbody></table></details>';
		}
	}

	/**
	 * A row of the report: what is checked (its name in plain words, what it is for), its address or its value, what answered;
	 * a link to where it is set when the engine says where.
	 *
	 * @param array<string,mixed> $row
	 */
	public static function row( array $row ): string {
		$name   = isset( $row['name'] ) && Texts::has( (string) $row['name'] ) ? Texts::t( (string) $row['name'] ) : (string) ( $row['label'] ?? '' );
		$detail = isset( $row['description'] ) && Texts::has( (string) $row['description'] ) ? Texts::t( (string) $row['description'] ) : '';
		$level  = (string) ( $row['level'] ?? '' );
		$status = (array) ( $row['texts']['status'] ?? array() );
		$said   = isset( $status['key'] ) && Texts::has( (string) $status['key'] ) ? Texts::t( (string) $status['key'], array_values( (array) ( $status['params'] ?? array() ) ) ) : (string) ( $row['status'] ?? '' );
		$said   = trim( $said . ( isset( $row['expectedStatus'] ) && 'ok' !== $level ? ' ≠ ' . $row['expectedStatus'] : '' ) );
		$url    = (string) ( $row['url'] ?? '' );
		$tone   = 'ok' === $level ? 'ok' : ( in_array( $level, array( 'warning', 'slow' ), true ) ? 'warning' : ( 'error' === $level ? 'failed' : 'none' ) );
		// Where the engine says the setting is changed: the page of the admin that shows that part, at its field when it names one
		$where = is_array( $row['part'] ?? null ) ? Layout::url( $row['part'] ) . ( isset( $row['field'] ) ? '#w4os-field-' . rawurlencode( (string) $row['field'] ) : '' ) : '';

		return sprintf(
			'<tr><th scope="row">%s%s%s</th><td class="w4os-health-value">%s%s</td><td class="w4os-health-level">%s</td></tr>',
			esc_html( $name ),
			'' === $where ? '' : sprintf( ' <a class="w4os-health-where" href="%s">%s</a>', esc_url( $where ), esc_html( Texts::t( 'action_edit' ) ) ),
			'' === $detail ? '' : '<p class="description">' . esc_html( $detail ) . '</p>',
			'' === $url ? esc_html( (string) ( $row['value'] ?? $row['text'] ?? '' ) ) : sprintf( '<a href="%s" target="_blank" rel="noopener">%s</a>', esc_url( $url ), esc_html( (string) ( $row['display'] ?? $url ) ) ),
			isset( $row['message'] ) ? '<p class="description">' . esc_html( (string) $row['message'] ) . '</p>' : '',
			// A plain value has no level to tell
			'' === $said && in_array( $level, array( '', 'none' ), true ) ? '' : sprintf( '<span class="w4os-indicator w4os-tone-%s">%s</span>', esc_attr( $tone ), esc_html( '' === $said ? $level : $said ) )
		);
	}
}
