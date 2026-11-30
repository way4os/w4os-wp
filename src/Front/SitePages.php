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

	public static function register(): void {
		$priority = self::priority();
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
		if ( ! self::ready() || $reauth ) {
			return $url;
		}
		$page = AccountForms::pageOf( 'signIn' );

		return '' === (string) $redirect ? $page : add_query_arg( 'redirect_to', rawurlencode( (string) $redirect ), $page );
	}

	/**
	 * The registration page of the site, while the grid takes new avatars.
	 *
	 * @param string $url
	 */
	public static function registration( $url ) {
		return self::ready() && AccountForms::open() ? AccountForms::pageOf( 'register' ) : $url;
	}

	/**
	 * The profile page of the site for a user that has an avatar, in place of its profile in the admin of WordPress.
	 *
	 * @param string $url
	 * @param int    $user
	 */
	public static function profile( $url, $user = 0 ) {
		return self::ready() && null !== Access::uuid( (int) $user ) && ! user_can( (int) $user, 'edit_posts' ) ? Routes::profileUrl() : $url;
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
		if ( ! self::ready() || '' !== (string) $requested || ! $user instanceof \WP_User || user_can( $user, 'edit_posts' ) ) {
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
		return self::ready() && '' === (string) $requested ? AccountForms::pageOf( 'signIn' ) : $redirect;
	}
}
