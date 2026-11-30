<?php

namespace W4OS\WP;

/**
 * The addresses of the site the plugin serves or links to: the pictures of the grid, the profile of an avatar, its admin pages.
 * The slugs are the options of w4os 2.x, kept.
 */
final class Routes {

	/** The slug of the profile page (option `w4os_profile_slug` of 2.x). */
	public static function profileSlug(): string {
		return trim( (string) get_option( 'w4os_profile_slug', 'profile' ), '/' ) ?: 'profile';
	}

	/** The slug the pictures of the grid are served under (option `w4os_assets_slug` of 2.x). */
	public static function assetsSlug(): string {
		return trim( (string) get_option( 'w4os_assets_slug', 'assets' ), '/' ) ?: 'assets';
	}

	/** The address the pictures of the grid are under on the site (<UUID>.<format>). */
	public static function picturesUrl(): string {
		return home_url( '/' . self::assetsSlug() );
	}

	/** The address of the profile page, of an avatar by its name (First Last) or the visitor's own. */
	public static function profileUrl( string $name = '' ): string {
		$name = trim( $name );
		$page = home_url( user_trailingslashit( '/' . self::profileSlug() ) );
		// On a site of several languages, the profile page in the language of the visitor
		$page = Languages::url( $page );

		return '' === $name ? $page : user_trailingslashit( untrailingslashit( $page ) . '/' . str_replace( ' ', '.', $name ) );
	}

	/** The pattern of the profile address the helpers put a name in ([AGENT_NAME]). */
	public static function profilePattern(): string {
		return home_url( '/' . self::profileSlug() . '/[AGENT_NAME]' );
	}

	/**
	 * The address of an admin page of the plugin.
	 *
	 * @param array<string,scalar> $query
	 */
	public static function admin( string $page = 'w4os', array $query = array() ): string {
		return add_query_arg( array( 'page' => $page ) + $query, admin_url( 'admin.php' ) );
	}

	/**
	 * The address of the silhouette of a person without a picture: the engine's file, served from the plugin; null without it.
	 * Shown for a person only (`person`), never for a place.
	 */
	public static function silhouetteUrl( ?string $kind = 'person' ): ?string {
		if ( 'person' !== $kind || ! class_exists( \W4OS\Engine\Assets\WebAssets::class ) ) {
			return null;
		}

		return plugins_url( 'vendor/way4os/w4os-engine/' . \W4OS\Engine\Assets\WebAssets::PERSON_FILE, W4OS_PLUGIN_FILE );
	}

	/**
	 * The version a file of the plugin is served with: the plugin's, and when the file last changed, so that a browser never
	 * keeps an older copy of it.
	 */
	public static function version( string $file ): string {
		$path = dirname( W4OS_PLUGIN_FILE ) . '/' . ltrim( $file, '/' );

		return W4OS_VERSION . ( is_file( $path ) ? '.' . filemtime( $path ) : '' );
	}
}
