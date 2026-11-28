<?php

namespace W4OS\WP\Admin;

use W4OS\Bridge\EngineException;
use W4OS\WP\Connection;
use W4OS\WP\Notices;
use W4OS\WP\Texts;

/**
 * The health of the grid as the engine checks it: each address and requirement, what was expected and what answered, by group
 * (a file of the grid and its section, what the grid says of itself, the pages, PHP).
 */
final class HealthPage {

	/** Checks the health again when asked (its nonce checked), then comes back to the page. */
	public static function load(): void {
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

	/**
	 * How many rows of a report are errors, and how many warnings.
	 *
	 * @param array<string,mixed> $health
	 * @return array{int, int}
	 */
	public static function counts( array $health ): array {
		$levels = array();
		foreach ( (array) ( $health['groups'] ?? array() ) as $group ) {
			foreach ( (array) ( $group['rows'] ?? array() ) as $row ) {
				$levels[] = (string) ( $row['level'] ?? '' );
			}
		}
		$count = array_count_values( $levels );

		return array( $count['error'] ?? 0, ( $count['warning'] ?? 0 ) + ( $count['slow'] ?? 0 ) );
	}

	/** "2 errors, 1 warning", or that there is no problem. */
	public static function summary( int $errors, int $warnings ): string {
		$parts = array();
		/* translators: %d: a number of errors */
		$errors > 0 && $parts[] = sprintf( _n( '%d error', '%d errors', $errors, 'w4os' ), $errors );
		/* translators: %d: a number of warnings */
		$warnings > 0 && $parts[] = sprintf( _n( '%d warning', '%d warnings', $warnings, 'w4os' ), $warnings );

		return array() === $parts ? __( 'No problem found', 'w4os' ) : implode( ', ', $parts );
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

	/**
	 * The title of a group of the report, in plain words: the file and its section, or what the group checks.
	 *
	 * @param array<string,mixed> $group
	 */
	public static function title( array $group ): string {
		$file    = (string) ( $group['file'] ?? '' );
		$section = trim( (string) ( $group['title'] ?? '' ), '[] ' );
		$named   = array(
			'get_grid_info' => __( 'Grid info', 'w4os' ),
			'pages'         => __( 'Pages', 'w4os' ),
			'guide'         => __( 'Destination guide', 'w4os' ),
			'options'       => __( 'Grid options', 'w4os' ),
			'modules'       => __( 'Modules', 'w4os' ),
			'runtime'       => __( 'Runtime', 'w4os' ),
			'files'         => __( 'Files', 'w4os' ),
			'cache'         => __( 'Cache', 'w4os' ),
		);

		return ( $named[ $file ] ?? $file ) . ( '' === $section ? '' : ' › ' . $section );
	}

	public static function render(): void {
		try {
			$health = Connection::get()->engine()->health();
		} catch ( EngineException $e ) {
			printf( '<div class="notice notice-error inline"><p>%s</p></div>', esc_html( Texts::error( $e ) ) );

			return;
		}
		[ $errors, $warnings ] = self::counts( $health );
		printf(
			'<p class="w4os-health-summary"><span class="w4os-indicator w4os-tone-%s">%s</span> <span class="description">%s</span> <a class="button" href="%s">%s</a></p>',
			esc_attr( $errors > 0 ? 'failed' : ( $warnings > 0 ? 'warning' : 'ok' ) ),
			esc_html( self::summary( $errors, $warnings ) ),
			esc_html( self::checked( $health ) ),
			esc_url( wp_nonce_url( add_query_arg( 'w4os_refresh', 1 ), 'w4os-health' ) ),
			esc_html__( 'Check again', 'w4os' )
		);
		echo '<div class="w4os-health-groups">';
		foreach ( (array) ( $health['groups'] ?? array() ) as $group ) {
			echo '<div class="postbox w4os-card"><div class="inside"><h2>' . esc_html( self::title( (array) $group ) ) . '</h2><table class="widefat striped w4os-health"><tbody>';
			foreach ( (array) ( $group['rows'] ?? array() ) as $row ) {
				$name   = isset( $row['name'] ) && Texts::has( (string) $row['name'] ) ? Texts::t( (string) $row['name'] ) : (string) ( $row['label'] ?? '' );
				$detail = isset( $row['description'] ) && Texts::has( (string) $row['description'] ) ? Texts::t( (string) $row['description'] ) : '';
				$level  = (string) ( $row['level'] ?? '' );
				$said   = trim( (string) ( $row['status'] ?? '' ) . ( isset( $row['expectedStatus'] ) && 'ok' !== $level ? ' ≠ ' . $row['expectedStatus'] : '' ) );
				$url    = (string) ( $row['url'] ?? '' );
				printf(
					'<tr><th scope="row">%s%s</th><td class="w4os-health-value">%s%s</td><td class="w4os-health-level">%s</td></tr>',
					esc_html( $name ),
					'' === $detail ? '' : '<p class="description">' . esc_html( $detail ) . '</p>',
					'' === $url ? esc_html( (string) ( $row['value'] ?? $row['text'] ?? '' ) ) : sprintf( '<a href="%s" target="_blank" rel="noopener">%s</a>', esc_url( $url ), esc_html( (string) ( $row['display'] ?? $url ) ) ),
					isset( $row['message'] ) ? '<p class="description">' . esc_html( (string) $row['message'] ) . '</p>' : '',
					// A plain value has no level to tell
					'' === $said && in_array( $level, array( '', 'none' ), true ) ? '' : sprintf( '<span class="w4os-indicator w4os-tone-%s">%s</span>', esc_attr( 'ok' === $level ? 'ok' : ( in_array( $level, array( 'warning', 'slow' ), true ) ? 'warning' : ( 'error' === $level ? 'failed' : 'none' ) ) ), esc_html( '' === $said ? $level : $said ) ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped parts
				);
			}
			echo '</tbody></table></div></div>';
		}
		echo '</div>';
	}
}
