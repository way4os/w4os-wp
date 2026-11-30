<?php

namespace W4OS\WP\Users;

use W4OS\Engine\Client\EngineException;
use W4OS\WP\Connection;

/**
 * The avatar of the visitor. Two ways to have one: a user of the site that owns avatars (Links) is its default one; an avatar
 * signed in with no user of the site has a session of its own, in a signed cookie. Either way the avatar is read from the engine,
 * which says whether it still may come in and at which level.
 */
final class Viewer {

	/** The option that says how the avatars and the users of the site go together. */
	public const OPTION = 'w4os_sync';

	/** No synchronization: avatars and accounts apart. */
	public const NONE = 'none';

	/** Avatars have an account, their links checked and repaired by the site once a day. */
	public const AUTOMATIC = 'automatic';

	/** Avatars have an account, their links checked and repaired from the Diagnostics page only. */
	public const MANUAL = 'manual';

	/** Avatars and users of the site apart: an avatar signs in without a user, a user owns avatars only when linked on purpose. */
	public const SEPARATE = 'separate';

	/** Each avatar that signs in has a user of the site, as w4os 2.x. */
	public const LINKED = 'linked';

	public const COOKIE = 'w4os_avatar';

	/** How long a session lasts, in seconds: a day, a year when it is remembered. */
	private const SHORT = 86400;
	private const LONG  = 31536000;

	/** How long what the engine says of an avatar is believed, in seconds. */
	private const TRUSTED = 300;

	/** @var array{0: ?string}|null the UUID of the visitor's avatar, once found */
	private static ?array $found = null;

	public static function register(): void {
		add_action( 'wp_logout', array( self::class, 'end' ) );
	}

	public static function reset(): void {
		self::$found = null;
	}

	/** How the avatars and the users of the site go together here. */
	public static function mode(): string {
		return self::NONE === self::sync() ? self::SEPARATE : self::LINKED;
	}

	/** How avatars and accounts are synchronized: not at all, by the site once a day, or by hand. */
	public static function sync(): string {
		$said = (string) get_option( self::OPTION, self::NONE );

		return in_array( $said, array( self::AUTOMATIC, self::MANUAL ), true ) ? $said : self::NONE;
	}

	/** The UUID of the avatar of the visitor, null without one. */
	public static function uuid(): ?string {
		if ( null === self::$found ) {
			$uuid        = is_user_logged_in() ? Links::default( get_current_user_id() ) : self::session();
			self::$found = array( null !== $uuid && null !== self::read( $uuid ) ? $uuid : null );
		}

		return self::$found[0];
	}

	/**
	 * The avatar of the visitor as the engine gives it (uuid, name, level...), null without one.
	 *
	 * @return ?array<string,mixed>
	 */
	public static function avatar(): ?array {
		$uuid = self::uuid();

		return null === $uuid ? null : self::read( $uuid );
	}

	/** Whether the visitor is somebody: a user of the site, or an avatar. */
	public static function signedIn(): bool {
		return is_user_logged_in() || null !== self::uuid();
	}

	/** Whether the avatar of the visitor is signed in on its own, with no user of the site. */
	public static function alone(): bool {
		return ! is_user_logged_in() && null !== self::uuid();
	}

	/**
	 * An avatar that may come in, as the engine says it now (believed for a short while): null when it is gone or may not.
	 * While the engine does not answer, what it said last is kept.
	 *
	 * @return ?array<string,mixed>
	 */
	public static function read( string $uuid ): ?array {
		$key    = 'w4os_avatar_' . md5( $uuid );
		$cached = get_transient( $key );
		if ( is_array( $cached ) ) {
			return array() === $cached ? null : $cached;
		}
		try {
			$avatar = Connection::get()->engine()->avatar( $uuid );
			unset( $avatar['meta'] );
			$avatar = 'active' === ( $avatar['status'] ?? 'active' ) ? $avatar : array();
		} catch ( EngineException $e ) {
			if ( 404 !== $e->status ) {
				return null;
			}
			$avatar = array();
		}
		set_transient( $key, $avatar, self::TRUSTED );

		return array() === $avatar ? null : $avatar;
	}

	/** Forgets what the engine said of an avatar: asked again at the next read. */
	public static function forget( string $uuid ): void {
		delete_transient( 'w4os_avatar_' . md5( $uuid ) );
		self::reset();
	}

	/** The value of the cookie of a session: the avatar, when it ends, and their signature by the site. */
	public static function token( string $uuid, int $until ): string {
		return $uuid . '|' . $until . '|' . hash_hmac( 'sha256', $uuid . '|' . $until, wp_salt( 'auth' ) );
	}

	/** The avatar a token of the site names, null when it is not one of its own or is over. */
	public static function named( string $token, ?int $now = null ): ?string {
		$parts = explode( '|', $token );
		if ( 3 !== count( $parts ) || '' === Links::uuid( $parts[0] ) || (int) $parts[1] < ( $now ?? time() ) ) {
			return null;
		}

		return hash_equals( self::token( $parts[0], (int) $parts[1] ), $token ) ? $parts[0] : null;
	}

	/** The avatar of the session of the visitor, null without one. */
	private static function session(): ?string {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- checked by its signature
		return isset( $_COOKIE[ self::COOKIE ] ) ? self::named( (string) wp_unslash( $_COOKIE[ self::COOKIE ] ) ) : null;
	}

	/** Opens the session of an avatar that proved who it is. */
	public static function start( string $uuid, bool $remember = false ): void {
		$until = time() + ( $remember ? self::LONG : self::SHORT );
		self::cookie( self::token( $uuid, $until ), $remember ? $until : 0 );
		self::forget( $uuid );
		self::$found = array( $uuid );
	}

	/** Closes the session of the avatar of the visitor. */
	public static function end(): void {
		if ( isset( $_COOKIE[ self::COOKIE ] ) ) {
			self::cookie( '', time() - 3600 );
			unset( $_COOKIE[ self::COOKIE ] );
		}
		self::reset();
	}

	private static function cookie( string $value, int $expires ): void {
		headers_sent() || setcookie(
			self::COOKIE,
			$value,
			array(
				'expires'  => $expires,
				'path'     => defined( 'COOKIEPATH' ) && '' !== COOKIEPATH ? COOKIEPATH : '/',
				'domain'   => defined( 'COOKIE_DOMAIN' ) ? (string) COOKIE_DOMAIN : '',
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Lax',
			)
		);
	}
}
