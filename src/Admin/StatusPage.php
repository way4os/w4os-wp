<?php

namespace W4OS\WP\Admin;

use W4OS\Bridge\BlockUnavailable;
use W4OS\Bridge\EngineException;
use W4OS\WP\Connection;
use W4OS\WP\Routes;
use W4OS\WP\Texts;

/**
 * The first page of the menu: the grid as its helpers show it (grid info, grid status, recent avatars), and its health in short,
 * with a link to its page.
 */
final class StatusPage {

	public static function render(): void {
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
		self::health();
		echo '</div>';
	}

	/** The card of the health of the grid: how many errors and warnings, when it was checked, a link to the details. */
	private static function health(): void {
		echo '<div class="postbox w4os-card w4os-card-health"><div class="inside"><h2>' . esc_html__( 'Health', 'w4os' ) . '</h2>';
		try {
			$health                = Connection::get()->engine()->health();
			[ $errors, $warnings ] = HealthPage::counts( $health );
			printf( '<p><span class="w4os-indicator w4os-tone-%s">%s</span></p>', esc_attr( $errors > 0 ? 'failed' : ( $warnings > 0 ? 'warning' : 'ok' ) ), esc_html( HealthPage::summary( $errors, $warnings ) ) );
			$checked = HealthPage::checked( $health );
			'' === $checked || print( '<p class="description">' . esc_html( $checked ) . '</p>' );
		} catch ( EngineException $e ) {
			printf( '<p class="w4os-tone-failed">%s</p>', esc_html( Texts::error( $e ) ) );
		}
		printf( '<p class="w4os-more"><a href="%s">%s</a></p></div></div>', esc_url( Routes::admin( 'w4os-health' ) ), esc_html__( 'Details', 'w4os' ) );
	}
}
