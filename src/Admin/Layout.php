<?php

namespace W4OS\WP\Admin;

use W4OS\Views\AdminMenu;
use W4OS\WP\Connection;
use W4OS\WP\Routes;

/**
 * The admin as the contract of the engine lays it out (`x-admin`): its pages in their order, each showing parts, having children,
 * or both. The pages of the contract are the entries of the menu; the children of a page are its tabs, after its own parts when
 * it has some. Nothing here places a page or a setting; only the slugs are the plugin's own (`w4os`, `w4os-<name>`).
 */
final class Layout {

	/** @var ?array<string,array<string,mixed>> */
	private static ?array $pages = null;

	/** Forgets the pages read (the connection changed). */
	public static function reset(): void {
		self::$pages = null;
	}

	/**
	 * How a tab shows the groups of its parts (page › sections, its tabs › headings): `links` where the page, else the layout,
	 * asks for links under the tabs; titles otherwise.
	 *
	 * @param array<string,mixed> $page the page or the tab shown
	 */
	public static function headings( array $page = array() ): string {
		try {
			return (string) ( $page['headings'] ?? Connection::get()->contract()->adminOf()['headings'] ?? '' );
		} catch ( \Throwable ) {
			return '';
		}
	}

	/** The slug of a page of the contract. */
	public static function slug( string $name ): string {
		return 'dashboard' === $name ? 'w4os' : 'w4os-' . $name;
	}

	/**
	 * The pages of the menu, by slug, in the order of the contract. Without a grid, the dashboard and what connects the site only.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public static function pages(): array {
		if ( null !== self::$pages ) {
			return self::$pages;
		}
		$connection = Connection::get();
		$contract   = $connection->contract();
		$connected  = $connection->configured();
		$shows      = static fn ( array $part ): bool => match ( true ) {
			! $connected                         => 'dashboard' === ( $part['kind'] ?? '' ) || array(
				'kind'    => 'site',
				'section' => 'connection',
			) === $part,
			'list' === ( $part['kind'] ?? '' )     => null !== $contract->listOf( (string) ( $part['type'] ?? '' ) ),
			'settings' === ( $part['kind'] ?? '' ) => null !== $contract->settingsOf( (string) ( $part['group'] ?? '' ) ),
			default                              => true,
		};
		self::$pages = array();
		foreach ( AdminMenu::of( $contract->adminOf()['pages'], $shows ) as $page ) {
			self::$pages[ self::slug( (string) $page['name'] ) ] = $page;
		}

		return self::$pages;
	}

	/**
	 * The tabs of a page, by name: the page itself first when it shows parts of its own (under an empty name), then its
	 * children. None for a page without children, unless an item of its list is open (`$item`): then the page alone.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public static function tabs( string $slug, bool $item = false ): array {
		$page     = self::pages()[ $slug ] ?? array();
		$children = array_column( (array) ( $page['children'] ?? array() ), null, 'name' );
		// An item open is a tab of its own: beside the page alone when the page has no other
		if ( array() === $children ) {
			return $item && isset( $page['parts'] ) ? array( '' => array( 'name' => '' ) + $page ) : array();
		}

		return ( isset( $page['parts'] ) ? array( '' => array( 'name' => '' ) + $page ) : array() ) + $children;
	}

	/**
	 * The parts a page shows, or one of its tabs (the first one when none is named).
	 *
	 * @return list<array<string,mixed>>
	 */
	public static function parts( string $slug, string $tab = '' ): array {
		$tabs = self::tabs( $slug );
		$page = array() === $tabs ? ( self::pages()[ $slug ] ?? array() ) : ( $tabs[ $tab ] ?? reset( $tabs ) );

		return array_values( (array) ( $page['parts'] ?? array() ) );
	}

	/**
	 * The address of the admin page that shows a part; the dashboard when none does.
	 *
	 * @param array<string,mixed> $part
	 */
	public static function url( array $part ): string {
		$path = AdminMenu::where( array_values( self::pages() ), $part );
		if ( null === $path ) {
			return Routes::admin();
		}
		[ $page, $tab ] = explode( '/', $path, 2 ) + array( 1 => '' );
		$slug           = self::slug( $page );

		return Routes::admin( $slug, array_key_first( self::tabs( $slug ) ) === $tab || '' === $tab ? array() : array( 'tab' => $tab ) );
	}

	/** @return list<string> every page and tab, as the `page` of its address (`w4os-avatars&tab=models`) */
	public static function addresses(): array {
		$addresses = array();
		foreach ( array_keys( self::pages() ) as $slug ) {
			$addresses[] = $slug;
			foreach ( array_slice( array_keys( self::tabs( $slug ) ), 1 ) as $tab ) {
				$addresses[] = "$slug&tab=$tab";
			}
		}

		return $addresses;
	}
}
