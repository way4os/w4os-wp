<?php

namespace W4OS\WP\Admin;

use W4OS\Engine\Client\EngineException;
use W4OS\Views\HealthReport;
use W4OS\WP\Connection;
use W4OS\WP\Notices;
use W4OS\WP\Texts;
use W4OS\WP\Updates;

/**
 * The report of the health of the grid as the engine checks it, read with the shared HealthReport (counts, titles): its sections one under the other (a file of the grid and its
 * section, what the grid says of itself, the pages, PHP), each folded under its title, which says how many errors and warnings
 * it has, and holding a table of its rows. What a row shows is the engine's (its `cells`, by the columns of the report): the
 * same report as any other client of the engine, the command line included; only the link to the setting is the site's.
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

		return Texts::t( 'admin_health_checked', array( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $time ) ) );
	}

	public static function render(): void {
		try {
			$health = Connection::get()->engine()->health();
		} catch ( EngineException $e ) {
			printf( '<div class="notice notice-error inline"><p>%s</p></div>', esc_html( Texts::error( $e ) ) );
			echo self::updates( array() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by updates()

			return;
		}
		[ $errors, $warnings ] = HealthReport::counts( $health );
		printf(
			'<p class="w4os-health-summary"><span class="w4os-indicator w4os-tone-%s">%s</span> <span class="description">%s</span> <a class="button" href="%s">%s</a></p>',
			esc_attr( HealthReport::tone( $errors, $warnings ) ),
			esc_html( HealthReport::summary( $errors, $warnings, Texts::t( ... ) ) ),
			esc_html( self::checked( $health ) ),
			esc_url( wp_nonce_url( add_query_arg( 'w4os_refresh', 1 ), 'w4os-health' ) ),
			esc_html( Texts::t( 'admin_health_check' ) )
		);
		foreach ( (array) ( $health['groups'] ?? array() ) as $group ) {
			$group = (array) $group;
			if ( array() === (array) ( $group['rows'] ?? array() ) ) {
				continue;
			}
			[ $wrong, $unsure ] = HealthReport::counts( $group );
			$columns = array_values( (array) ( $health['columns'] ?? array() ) );
			$heads   = '';
			foreach ( $columns as $at => $column ) {
				// The first column says what the group lists (settings, extensions, paths)
				$heads .= '<th scope="col">' . esc_html( Texts::t( (string) ( 0 === $at && isset( $group['what'] ) ? $group['what'] : ( $column['label'] ?? '' ) ) ) ) . '</th>';
			}
			printf(
				'<details class="w4os-report"><summary><span class="w4os-report-title">%s</span>%s</summary><table class="widefat striped w4os-health"><thead><tr><td class="w4os-health-level"></td>%s<th scope="col" class="w4os-health-time">%s</th></tr></thead><tbody>',
				esc_html( HealthReport::title( $group, Texts::t( ... ) ) ),
				0 === $wrong + $unsure ? '' : sprintf( ' <span class="w4os-indicator w4os-tone-%s">%s</span>', esc_attr( HealthReport::tone( $wrong, $unsure ) ), esc_html( HealthReport::summary( $wrong, $unsure, Texts::t( ... ) ) ) ),
				$heads, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above
				esc_html( Texts::t( 'admin_health_time' ) )
			);
			foreach ( (array) $group['rows'] as $row ) {
				echo self::row( (array) $row, $columns ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by row()
			}
			echo '</tbody></table></details>';
		}
		echo self::updates( array_values( (array) ( $health['columns'] ?? array() ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by updates()
	}

	/**
	 * The group of the plugin's own updates (Updates::row()), in the columns of the report, or its own when the engine gave none.
	 *
	 * @param list<array<string,mixed>> $columns
	 */
	public static function updates( array $columns ): string {
		$columns = array() === $columns ? array(
			array( 'name' => 'what' ),
			array( 'name' => 'value' ),
			array( 'name' => 'answer' ),
		) : $columns;
		$row     = Updates::row();
		$heads   = '';
		foreach ( $columns as $column ) {
			$heads .= '<th scope="col">' . esc_html( isset( $column['label'] ) ? Texts::t( (string) $column['label'] ) : '' ) . '</th>';
		}
		[ $wrong, $unsure ] = HealthReport::counts( array( 'rows' => array( $row ) ) );

		return sprintf(
			'<details class="w4os-report"%s><summary><span class="w4os-report-title">%s</span>%s</summary><table class="widefat striped w4os-health"><thead><tr><td class="w4os-health-level"></td>%s<th scope="col" class="w4os-health-time">%s</th></tr></thead><tbody>%s</tbody></table></details>',
			0 === $wrong ? '' : ' open',
			esc_html__( 'Updates', 'w4os' ),
			0 === $wrong + $unsure ? '' : sprintf( ' <span class="w4os-indicator w4os-tone-%s">%s</span>', esc_attr( HealthReport::tone( $wrong, $unsure ) ), esc_html( HealthReport::summary( $wrong, $unsure, Texts::t( ... ) ) ) ),
			$heads,
			esc_html( Texts::t( 'admin_health_time' ) ),
			self::row( $row, $columns )
		);
	}

	/** The dashicon of each level of a row. */
	private const ICONS = array(
		'ok'      => 'yes-alt',
		'error'   => 'dismiss',
		'warning' => 'warning',
		'slow'    => 'clock',
		'unset'   => 'marker',
	);

	/**
	 * A row of the report: its level, then the cells the engine gives it, column by column, and nothing else of it; its time;
	 * a link to where its setting is changed when the engine says where.
	 *
	 * @param array<string,mixed>       $row
	 * @param list<array<string,mixed>> $columns the columns of the report
	 */
	public static function row( array $row, array $columns ): string {
		$level = (string) ( $row['level'] ?? '' );
		// Where the engine says the setting is changed: the page of the admin that shows that part, at its field when it names one
		$where = is_array( $row['part'] ?? null ) ? Layout::url( $row['part'] ) . ( isset( $row['field'] ) ? '#w4os-field-' . rawurlencode( (string) $row['field'] ) : '' ) : '';
		$cells = '';
		foreach ( $columns as $at => $column ) {
			$cells .= sprintf(
				'<td class="w4os-health-%s">%s%s</td>',
				esc_attr( (string) ( $column['name'] ?? '' ) ),
				HealthReport::cellHtml( (array) ( $row['cells'][ (string) ( $column['name'] ?? '' ) ] ?? array() ), Texts::t( ... ) ),
				0 === $at && '' !== $where ? sprintf( '<div class="w4os-health-line"><a class="w4os-health-where" href="%s">%s</a></div>', esc_url( $where ), esc_html( Texts::t( 'action_edit' ) ) ) : ''
			);
		}

		return sprintf(
			'<tr class="w4os-health-is-%1$s"><td class="w4os-health-level">%2$s</td>%3$s<td class="w4os-health-time">%4$s</td></tr>',
			esc_attr( $level ),
			isset( self::ICONS[ $level ] ) ? sprintf( '<span class="dashicons dashicons-%s" role="img" aria-label="%s" title="%s"></span>', esc_attr( self::ICONS[ $level ] ), esc_attr( $level ), esc_attr( $level ) ) : '',
			$cells,
			isset( $row['ms'] ) ? esc_html( number_format_i18n( (int) $row['ms'] ) . ' ms' ) : ''
		);
	}
}
