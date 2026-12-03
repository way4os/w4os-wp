<?php

namespace W4OS\WP\Admin;

/**
 * The icons of the admin: the ones the engine names, by their names in Tabler Icons, the set the plugin serves (Assets), as the
 * Grav plugin draws them.
 */
final class Icons {

	/**
	 * The icons of an engine that named them by what they mean (3.0.0-beta.16 and before), by their names in Tabler Icons, the
	 * names the engine gives them since.
	 */
	private const NAMED = array(
		'run'            => 'player-play',
		'play'           => 'player-play',
		'pause'          => 'player-pause',
		'online'         => 'world-check',
		'offline'        => 'world-x',
		'console'        => 'terminal-2',
		'screen'         => 'device-desktop',
		'file'           => 'file-text',
		'account'        => 'user',
		'account-online' => 'user-check',
		'account-banned' => 'user-cancel',
		'ban'            => 'world-cancel',
	);

	/** The name in Tabler Icons of an icon the engine names. */
	public static function name( string $icon ): string {
		return self::NAMED[ $icon ] ?? $icon;
	}

	/** The icon the engine names for a link or a button of an item (view, edit, create, more, unlock, check). */
	public static function action( string $name ): string {
		return (string) ( self::shared()['actions'][ $name ] ?? '' );
	}

	/** The icon the engine names for a level of the health (ok, error, warning, slow, unset, none). */
	public static function health( string $level ): string {
		return (string) ( self::shared()['health'][ $level ] ?? '' );
	}

	/** @return array<string,array<string,string>> the icons every page shares, as the contract names them (x-admin icons) */
	private static function shared(): array {
		static $icons = null;

		return $icons ??= (array) ( \W4OS\WP\Connection::get()->contract()->adminOf()['icons'] ?? array() );
	}

	/** An icon, none for no name. */
	public static function tag( string $icon ): string {
		return '' === $icon ? '' : '<i class="ti ti-' . esc_attr( self::name( $icon ) ) . '" aria-hidden="true"></i>';
	}

	/** A text after its icon, escaped. */
	public static function label( string $icon, string $text ): string {
		return '' === $icon ? esc_html( $text ) : self::tag( $icon ) . ' ' . esc_html( $text );
	}

	/** Whether Tabler Icons, as the plugin serves it, has an icon of this name. */
	public static function drawn( string $icon ): bool {
		static $css = null;
		$css ??= (string) @file_get_contents( dirname( W4OS_PLUGIN_FILE ) . '/vendor/npm-asset/tabler-icons-webfont/dist/tabler-icons.min.css' );

		return '' !== $icon && str_contains( $css, '.ti-' . self::name( $icon ) . ':before' );
	}
}
