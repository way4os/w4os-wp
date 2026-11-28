<?php

namespace W4OS\WP\Admin;

use W4OS\Bridge\BlockUnavailable;
use W4OS\Bridge\EngineException;
use W4OS\WP\Connection;
use W4OS\WP\Routes;
use W4OS\WP\Texts;

/**
 * The first page of the menu: what the health report of the grid found wrong, as a notice listing each problem with a link to
 * the page of the report, then the grid as its helpers show it (grid info, grid status, recent avatars).
 */
final class StatusPage {

	public static function render(): void {
		$connection = Connection::get();
		if ( ! $connection->configured() ) {
			printf( '<div class="notice notice-warning inline"><p>%s <a href="%s">%s</a></p></div>', esc_html__( 'The site is not connected to a grid yet.', 'w4os' ), esc_url( OwnSettings::url() ), esc_html__( 'Connect it', 'w4os' ) );

			return;
		}
		self::health();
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
	}

	/** The notice of the health of the grid: how many errors and warnings, each problem on its line, a link to the report. */
	private static function health(): void {
		$url  = Layout::url( array( 'kind' => 'health' ) );
		$link = sprintf( '<a href="%s">%s</a>', esc_url( $url ), esc_html( Texts::t( (string) ( Layout::pages()[ Layout::slug( 'health' ) ]['label'] ?? '' ) ) ) );
		try {
			$health = Connection::get()->engine()->health();
		} catch ( EngineException $e ) {
			printf( '<div class="notice notice-error inline"><p>%s %s</p></div>', esc_html( Texts::error( $e ) ), $link ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped parts

			return;
		}
		[ $errors, $warnings ] = HealthPage::counts( $health );
		if ( 0 === $errors + $warnings ) {
			return;
		}
		$items = '';
		foreach ( HealthPage::problems( $health ) as $problem ) {
			$items .= '<li>' . esc_html( $problem['name'] ) . ( '' === $problem['said'] ? '' : ' <span class="w4os-indicator w4os-tone-' . ( 'error' === $problem['level'] ? 'failed' : 'warning' ) . '">' . esc_html( $problem['said'] ) . '</span>' ) . '</li>';
		}
		printf(
			'<div class="notice notice-%s inline w4os-health-notice"><p><strong>%s</strong></p><ul>%s</ul><p>%s</p></div>',
			$errors > 0 ? 'error' : 'warning',
			esc_html( HealthPage::summary( $errors, $warnings ) ),
			$items, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped parts
			$link // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped parts
		);
	}
}
