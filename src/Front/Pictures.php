<?php

namespace W4OS\WP\Front;

use W4OS\WP\Connection;
use W4OS\WP\Routes;

/**
 * The pictures of the grid on the site (`/assets/<uuid>.jpg`, the slug of w4os 2.x): the engine converts and keeps them, the site
 * passes them on.
 */
final class Pictures {

	public static function register(): void {
		add_action( 'init', array( self::class, 'serve' ), 5 );
	}

	/** The path asked under the home of the site, without its query. */
	public static function path(): string {
		$path = (string) wp_parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH );
		$home = rtrim( (string) wp_parse_url( home_url(), PHP_URL_PATH ), '/' );

		return '' !== $home && str_starts_with( $path, "$home/" ) ? substr( $path, strlen( $home ) ) : $path;
	}

	/**
	 * The picture an address asks, null when it asks none.
	 *
	 * @return ?array{string, string} its id and its format
	 */
	public static function asked( string $path, string $slug ): ?array {
		return 1 === preg_match( '#^/' . preg_quote( $slug, '#' ) . '/([0-9a-fA-F-]{36})\.(jpe?g|png|webp|gif)$#', $path, $m ) ? array( strtolower( $m[1] ), strtolower( $m[2] ) ) : null;
	}

	public static function serve(): void {
		$asked = self::asked( self::path(), Routes::assetsSlug() );
		if ( null === $asked || ! Connection::get()->configured() ) {
			return;
		}
		try {
			[ $status, $body, $headers ] = self::picture( ...$asked );
		} catch ( \Throwable ) {
			$status = 503;
		}
		if ( 200 !== $status ) {
			status_header( 404 === $status ? 404 : 503 );
			exit;
		}
		status_header( 200 );
		foreach ( $headers + array( 'cache-control' => 'public, max-age=86400' ) as $name => $value ) {
			header( "$name: $value" );
		}
		echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- an image
		exit;
	}

	/**
	 * A picture as the engine gives it: the bundled one's public route, or the API's.
	 *
	 * @return array{int, string, array<string,string>}
	 */
	private static function picture( string $id, string $format ): array {
		$connection = Connection::get();
		if ( 'bundled' === $connection->channel() && null !== $connection->bundled() ) {
			$bundled = $connection->bundled();
			$answer  = $bundled->publicRoute( 'GET', '/grids/' . rawurlencode( $bundled->nick() ) . '/assets/' . rawurlencode( $id ) . '.' . $format );

			return array( (int) $answer[0], (string) $answer[1], array_intersect_key( array_change_key_case( array_map( static fn ( $value ) => implode( ', ', (array) $value ), (array) $answer[2] ) ), array_flip( array( 'content-type', 'content-length', 'cache-control', 'etag', 'last-modified' ) ) ) );
		}

		return $connection->engine()->picture( $id, $format );
	}
}
