<?php

namespace W4OS\WP\Admin;

use W4OS\Views\AdminMenu;
use W4OS\WP\Connection;
use W4OS\WP\Routes;

/**
 * The admin as the contract of the engine lays it out (`x-admin`): its pages in their order, their tabs, the parts each shows.
 * Nothing here places a page or a setting; only the slugs are the plugin's own (`w4os`, `w4os-<name>`).
 */
final class Layout {

	/** @var ?array<string,array<string,mixed>> */
	private static ?array $pages = null;

	/** Forgets the pages read (the connection changed). */
	public static function reset(): void {
		self::$pages = null;
	}

	/** The slug of a page of the contract. */
	public static function slug( string $name ): string {
		return 'dashboard' === $name ? 'w4os' : 'w4os-' . $name;
	}

	/**
	 * The pages of the menu, by slug, in the order of the contract; the pages under a heading listed in its place. Without a
	 * grid, the dashboard and what connects the site only.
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
		$flat       = static function ( array $pages ) use ( &$flat ): array {
			$list = array();
			foreach ( $pages as $page ) {
				$list = isset( $page['pages'] ) ? array( ...$list, ...$flat( (array) $page['pages'] ) ) : array( ...$list, $page );
			}

			return $list;
		};
		self::$pages = array();
		foreach ( $flat( AdminMenu::of( $contract->adminOf()['pages'], $shows ) ) as $page ) {
			self::$pages[ self::slug( (string) $page['name'] ) ] = $page;
		}

		return self::$pages;
	}

	/**
	 * The tabs of a page, by name; none for a page without tabs.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public static function tabs( string $slug ): array {
		return array_column( (array) ( self::pages()[ $slug ]['tabs'] ?? array() ), null, 'name' );
	}

	/**
	 * The parts a page shows, on one of its tabs when it has some (its first one when none is named).
	 *
	 * @return list<array<string,mixed>>
	 */
	public static function parts( string $slug, string $tab = '' ): array {
		$page = self::pages()[ $slug ] ?? array();
		$tabs = self::tabs( $slug );

		return array_values( (array) ( array() === $tabs ? ( $page['parts'] ?? array() ) : ( $tabs[ $tab ] ?? reset( $tabs ) )['parts'] ) );
	}

	/**
	 * The address of the admin page that shows a part; the dashboard when none does.
	 *
	 * @param array<string,mixed> $part
	 */
	public static function url( array $part ): string {
		$where = AdminMenu::where( Connection::get()->contract()->adminOf()['pages'], $part );
		if ( null === $where ) {
			return Routes::admin();
		}
		$tabs = self::tabs( self::slug( $where['page'] ) );

		return Routes::admin( self::slug( $where['page'] ), null === $where['tab'] || array_key_first( $tabs ) === $where['tab'] ? array() : array( 'tab' => $where['tab'] ) );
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
