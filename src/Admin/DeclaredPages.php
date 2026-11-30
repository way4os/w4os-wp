<?php

namespace W4OS\WP\Admin;

use W4OS\Engine\Client\EngineException;
use W4OS\WP\Connection;
use W4OS\WP\Front\AccountForms;

/**
 * The pages of the grid the site serves, declared to the engine at their address on the site (its site pages): the grid then
 * announces them where it has none of its own (the registration, while no registration page is set). Declared again only when
 * an address changes; a page the grid has from elsewhere stays the grid's.
 */
final class DeclaredPages {

	/** The option that keeps the addresses declared last, by page. */
	public const OPTION = 'w4os_declared_pages';

	/** @return array<string,string> the address of each page the site serves for the grid */
	public static function served(): array {
		return array( 'register' => AccountForms::own( 'register' ) );
	}

	/**
	 * The pages to declare: the ones whose address is not the one declared last.
	 *
	 * @param array<string,string> $served
	 * @param array<string,string> $declared
	 * @return array<string,string>
	 */
	public static function pending( array $served, array $declared ): array {
		return array_filter( $served, static fn ( string $url, string $page ): bool => '' !== $url && ( $declared[ $page ] ?? '' ) !== $url, ARRAY_FILTER_USE_BOTH );
	}

	/** Declares what is pending, for a manager; what the engine leaves to do after it (a restart) is told as its reminders. */
	public static function sync(): void {
		$connection = Connection::get();
		if ( ! $connection->configured() ) {
			return;
		}
		$declared = (array) get_option( self::OPTION, array() );
		$pending  = self::pending( self::served(), array_map( 'strval', $declared ) );
		if ( array() === $pending ) {
			return;
		}
		$reminders = array();
		foreach ( $pending as $page => $url ) {
			try {
				$reminders        = array( ...$reminders, ...array_values( (array) ( $connection->engine()->declareSitePage( $page, $url )['meta']['reminders'] ?? array() ) ) );
				$declared[ $page ] = $url;
			} catch ( EngineException $e ) {
				// The grid keeps a page it has from elsewhere, or has no file here: settled; any other failure is asked again
				if ( in_array( $e->problemCode, array( 'page-set-elsewhere', 'channel-unavailable' ), true ) ) {
					$declared[ $page ] = $url;
				}
			}
		}
		update_option( self::OPTION, $declared, false );
		Pages::remind( $reminders );
	}
}
