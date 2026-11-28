<?php

namespace W4OS\WP\Admin;

use W4OS\WP\Connection;

/**
 * The first page of the menu: the dashboard the contract describes, or, for a site without a grid, where to connect it.
 */
final class StatusPage {

	/**
	 * @param array<string,mixed> $part the dashboard part of the contract
	 */
	public static function render( array $part = array() ): void {
		if ( ! Connection::get()->configured() ) {
			printf( '<div class="notice notice-warning inline"><p>%s <a href="%s">%s</a></p></div>', esc_html__( 'The site is not connected to a grid yet.', 'w4os' ), esc_url( OwnSettings::url() ), esc_html__( 'Connect it', 'w4os' ) );

			return;
		}
		Dashboard::render( $part );
	}
}
