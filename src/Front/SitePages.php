<?php

namespace W4OS\WP\Front;

use W4OS\WP\Access;
use W4OS\WP\Connection;
use W4OS\WP\Routes;

/**
 * The pages WordPress sends people to by itself (its login, its registration, the profile of a user, where one lands after
 * signing in or out) are the ones the grid's settings say, through the filters WordPress has for them. Another plugin that
 * sets its own pages by the same filters wins when it runs after: the priority of these is a setting of the site.
 */
final class SitePages {

	/** The option that holds the priority of the filters. */
	public const PRIORITY = 'w4os_pages_priority';

	public static function priority(): int {
		return (int) get_option( self::PRIORITY, 10 );
	}

	/** The option that says, by purpose, whether the page of the grid replaces the one of WordPress (true without a word). */
	public const OVERRIDES = 'w4os_override';

	/** The purposes a page of WordPress exists for: the ones the grid may be given, and the site may keep. */
	public const PURPOSES = array( 'login', 'register', 'password', 'profile' );

	/** The page WordPress has of its own for a purpose (its login, its registration, its lost password), null for none. */
	public static function native( string $purpose ): ?string {
		return match ( $purpose ) {
			'login'    => site_url( 'wp-login.php' ),
			'register' => site_url( 'wp-login.php?action=register' ),
			'password' => site_url( 'wp-login.php?action=lostpassword' ),
			default    => null,
		};
	}

	/** Whether an address is a page WordPress has of its own (chosen as the page of a purpose: its own address stays as it is). */
	public static function kept( string $page ): bool {
		return str_starts_with( $page, site_url( 'wp-login.php' ) );
	}

	/** The page of the grid, or the address of WordPress when that page is its own. */
	private static function unlessKept( string $page, string $url ): string {
		return self::kept( $page ) ? $url : $page;
	}

	/** Whether the page of the grid for a purpose replaces the one of WordPress: yes unless the site says no. */
	public static function overrides( string $purpose ): bool {
		$said = (array) get_option( self::OVERRIDES, array() );

		return ! array_key_exists( $purpose, $said ) || (bool) $said[ $purpose ];
	}

	/**
	 * Keeps what a form says of it, by purpose.
	 *
	 * @param array<string,mixed> $posted purpose => '1' or ''
	 */
	public static function keep( array $posted ): void {
		$said = (array) get_option( self::OVERRIDES, array() );
		foreach ( array_intersect_key( $posted, array_flip( self::PURPOSES ) ) as $purpose => $value ) {
			$said[ $purpose ] = in_array( $value, array( '1', 1, true, 'on' ), true );
		}
		update_option( self::OVERRIDES, $said );
	}

	public static function register(): void {
		$priority = self::priority();
		add_filter( 'lostpassword_url', array( self::class, 'password' ), $priority, 2 );
		add_filter( 'login_url', array( self::class, 'login' ), $priority, 3 );
		add_filter( 'register_url', array( self::class, 'registration' ), $priority );
		add_filter( 'edit_profile_url', array( self::class, 'profile' ), $priority, 2 );
		add_filter( 'login_redirect', array( self::class, 'signedIn' ), $priority, 3 );
		add_filter( 'logout_redirect', array( self::class, 'signedOut' ), $priority, 2 );
	}

	/** Whether the site has a grid, and so pages of its own for these. */
	private static function ready(): bool {
		return Connection::get()->configured();
	}

	/**
	 * The login page of the site, with where to go after; WordPress' own when it asks to sign in again (a session to confirm).
	 *
	 * @param string $url
	 * @param string $redirect
	 * @param bool   $reauth
	 */
	public static function login( $url, $redirect = '', $reauth = false ) {
		if ( ! self::ready() || $reauth || ! self::overrides( 'login' ) ) {
			return $url;
		}
		$page = AccountForms::pageOf( 'signIn' );
		if ( self::kept( $page ) ) {
			return $url;
		}

		return '' === (string) $redirect ? $page : add_query_arg( 'redirect_to', rawurlencode( (string) $redirect ), $page );
	}

	/**
	 * The registration page of the site, while the grid takes new avatars.
	 *
	 * @param string $url
	 */
	public static function registration( $url ) {
		return self::ready() && self::overrides( 'register' ) && AccountForms::open() ? self::unlessKept( AccountForms::pageOf( 'register' ), (string) $url ) : $url;
	}

	/**
	 * The page where a password is asked again: the one the grid is given, else the form of the site.
	 *
	 * @param string $url
	 * @param string $redirect
	 */
	public static function password( $url, $redirect = '' ) {
		return self::ready() && self::overrides( 'password' ) ? self::unlessKept( AccountForms::pageOf( 'forgot' ), (string) $url ) : $url;
	}

	/**
	 * The profile page of the site for a user that has an avatar, in place of its profile in the admin of WordPress.
	 *
	 * @param string $url
	 * @param int    $user
	 */
	public static function profile( $url, $user = 0 ) {
		return self::ready() && self::overrides( 'profile' ) && null !== Access::uuid( (int) $user ) && ! user_can( (int) $user, 'edit_posts' ) ? Routes::profileUrl() : $url;
	}

	/**
	 * Where a user lands after signing in when nothing asked for another place: its profile on the site when it has an avatar
	 * and does not write on the site, instead of the admin of WordPress.
	 *
	 * @param string           $redirect
	 * @param string           $requested
	 * @param \WP_User|\WP_Error $user
	 */
	public static function signedIn( $redirect, $requested = '', $user = null ) {
		if ( ! self::ready() || ! self::overrides( 'profile' ) || '' !== (string) $requested || ! $user instanceof \WP_User || user_can( $user, 'edit_posts' ) ) {
			return $redirect;
		}

		return null === Access::uuid( (int) $user->ID ) ? $redirect : Routes::profileUrl();
	}

	/**
	 * Where one lands after signing out when nothing asked for another place: the login page of the site.
	 *
	 * @param string $redirect
	 * @param string $requested
	 */
	public static function signedOut( $redirect, $requested = '' ) {
		return self::ready() && self::overrides( 'login' ) && '' === (string) $requested ? AccountForms::pageOf( 'signIn' ) : $redirect;
	}
}
