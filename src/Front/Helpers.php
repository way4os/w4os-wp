<?php

namespace W4OS\WP\Front;

use W4OS\Helpers\Embedded;
use W4OS\WP\Connection;

/**
 * What the viewers and the simulators of the grid call on the site (search, currency, offline messages, guide): answered by the
 * helpers the plugin bundles, under the slug w4os 2.x served its own (`helpers`), for the addresses the grid sets there and the
 * helpers have a route for; any other address stays WordPress's, its 404 too.
 */
final class Helpers {

	public static function register(): void {
		add_action( 'init', array( self::class, 'serve' ), 4 );
	}

	/** The slug the helpers are under (option `w4os_helpers_slug` of 2.x). */
	public static function slug(): string {
		return trim( (string) get_option( 'w4os_helpers_slug', 'helpers' ), '/' ) ?: 'helpers';
	}

	public static function serve(): void {
		$path   = (string) wp_parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH );
		$prefix = home_url( '/' . self::slug() );
		$under  = '/' . trim( (string) wp_parse_url( $prefix, PHP_URL_PATH ), '/' );
		if ( $path !== $under && ! str_starts_with( $path, "$under/" ) ) {
			return;
		}
		$connection = Connection::get();
		try {
			$grid = $connection->configured() ? $connection->bundled()?->grid() : null;
			if ( null === $grid || ! Embedded::serves( $grid, $path, $prefix ) ) {
				return;
			}
		} catch ( \Throwable ) {
			return;
		}
		// The helpers read the request as it came, not as WordPress escapes it
		$escaped = array( $_GET, $_POST, $_COOKIE, $_REQUEST ); // phpcs:ignore WordPress.Security.NonceVerification -- kept to give them back
		// phpcs:disable WordPress.Security.NonceVerification -- a request of a viewer or a simulator, checked by the helpers
		$_GET     = wp_unslash( $_GET );
		$_POST    = wp_unslash( $_POST );
		$_COOKIE  = wp_unslash( $_COOKIE );
		$_REQUEST = wp_unslash( $_REQUEST );
		// phpcs:enable
		if ( Embedded::serve( static fn ( string $nick ) => $grid ) ) {
			exit;
		}
		// An address the helpers have no route for is the site's: WordPress answers it its own way
		[ $_GET, $_POST, $_COOKIE, $_REQUEST ] = $escaped;
	}
}
