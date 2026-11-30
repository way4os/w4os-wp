<?php

namespace W4OS\WP\Users;

use W4OS\Engine\Client\EngineException;
use W4OS\WP\Access;
use W4OS\WP\Connection;
use W4OS\WP\Texts;

/**
 * The avatars that sign in on the site: on the WordPress login form, with their name or email and their password of the grid,
 * which the engine checks. An avatar that belongs to a user of the site comes in as that user; another comes in alone, or as a
 * new user where each avatar has one (Viewer::mode()).
 */
final class SignIn {

	/** The role of an avatar that manages the grid was given by the plugin: taken back with its level. */
	private const GRANTED = 'w4os_admin_granted';

	public static function register(): void {
		add_filter( 'authenticate', array( self::class, 'authenticate' ), 30, 3 );
		add_action( 'password_reset', array( self::class, 'passwordReset' ), 10, 2 );
		add_action( 'user_profile_update_errors', array( self::class, 'profilePassword' ), 20, 3 );
		add_filter( 'gettext', array( self::class, 'loginLabel' ), 10, 3 );
	}

	/** The label of the login field says an avatar name works too. */
	public static function loginLabel( $translation, $text, $domain ) {
		return 'default' === $domain && 'Username or Email Address' === $text && Connection::get()->configured() ? Texts::t( 'login' ) : $translation;
	}

	/**
	 * After WordPress refused a login: the engine is asked, as an avatar name or email. Signed in there, the avatar is the user.
	 *
	 * @param \WP_User|\WP_Error|null $user
	 * @param string                  $login
	 * @param string                  $password
	 */
	public static function authenticate( $user, $login, $password ) {
		if ( $user instanceof \WP_User || '' === trim( (string) $login ) || '' === (string) $password || ! Connection::get()->configured() ) {
			return $user;
		}
		$avatar  = null;
		$refused = null;
		foreach ( self::passwords( (string) $password ) as $typed ) {
			try {
				$avatar = Connection::get()->engine()->signIn( (string) $login, $typed );
				break;
			} catch ( EngineException $e ) {
				// Refused for a reason the person can act on (disabled, banned, email not confirmed): said; else WordPress's own answer
				if ( $e->answered() && 'sign-in-refused' !== $e->problemCode ) {
					return new \WP_Error( 'w4os_' . str_replace( '-', '_', $e->problemCode ), '<strong>' . esc_html( Texts::t( 'sign_in_failed' ) ) . '</strong>: ' . esc_html( Texts::error( $e ) ) );
				}
				$refused = $e->answered() ? $e : $refused;
			}
		}
		if ( null === $avatar ) {
			// The name of an avatar, refused by the grid: said in the words of the grid, not as a password of a user of
			// WordPress that happens to have that name
			return null !== $refused && self::known( (string) $login )
				? new \WP_Error( 'w4os_sign_in_refused', '<strong>' . esc_html( Texts::t( 'sign_in_failed' ) ) . '</strong>: ' . esc_html( Texts::error( $refused ) ) )
				: $user;
		}
		$id = self::account( $avatar );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		if ( $id > 0 ) {
			return get_user_by( 'id', $id );
		}
		// An avatar with no user of the site: its own session, then where the form was leading
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- the login form of WordPress
		Viewer::start( (string) $avatar['uuid'], ! empty( $_POST['rememberme'] ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validated as a redirect
		wp_safe_redirect( wp_validate_redirect( isset( $_POST['redirect_to'] ) ? (string) wp_unslash( $_POST['redirect_to'] ) : '', \W4OS\WP\Routes::profileUrl() ) );
		exit;
	}

	/** A name as names are compared: without case, its words (spaces, dots of a login) a space apart. */
	private static function named( string $name ): string {
		return strtolower( trim( (string) preg_replace( '/[\s.]+/', ' ', $name ) ) );
	}

	/**
	 * The email of the account of the site that holds a name of avatar (its display name or its login, compared as the grid
	 * compares names), where each avatar has an account; null when no account holds it, or where avatars and accounts are apart.
	 * The engine refuses that name to another email (`held` of the registration).
	 */
	public static function holder( string $name ): ?string {
		global $wpdb;
		$asked = self::named( $name );
		if ( '' === $asked || Viewer::LINKED !== Viewer::mode() ) {
			return null;
		}
		$first = $wpdb->esc_like( explode( ' ', $asked )[0] ) . '%';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the accounts whose name starts as this one, compared below
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT user_login, display_name, user_email FROM {$wpdb->users} WHERE LOWER(display_name) LIKE %s OR LOWER(user_login) LIKE %s ORDER BY ID LIMIT 200", $first, $first ) ) as $user ) {
			if ( in_array( $asked, array( self::named( (string) $user->display_name ), self::named( (string) $user->user_login ) ), true ) && '' !== (string) $user->user_email ) {
				return (string) $user->user_email;
			}
		}

		return null;
	}

	/** Whether a login is the name or the email of an avatar of the grid; false when the grid cannot say. */
	public static function known( string $login ): bool {
		$login = trim( $login );
		try {
			$engine         = Connection::get()->engine();
			[ $avatars ]    = str_contains( $login, '@' ) ? $engine->items( 'avatars-by-email', array( 'email' => $login ) ) : $engine->items( 'avatars', array( 'search' => $login ) );
			$name           = strtolower( (string) preg_replace( '/[\s.]+/', ' ', $login ) );
			$named          = array_filter( $avatars, static fn ( array $avatar ): bool => strtolower( (string) ( $avatar['name'] ?? '' ) ) === $name );

			return str_contains( $login, '@' ) ? array() !== $avatars : array() !== $named;
		} catch ( EngineException ) {
			return false;
		}
	}

	/**
	 * A password as the grid has it, from what WordPress hands over: its login form gives it with the slashes it adds to what is
	 * posted (a quote, a backslash), which the grid never had; as typed first, then as given when that differs (a caller that
	 * gives it plain).
	 *
	 * @return list<string>
	 */
	public static function passwords( string $password ): array {
		return array_values( array_unique( array( wp_unslash( $password ), $password ) ) );
	}

	/**
	 * The user of the site an avatar that signed in comes in as: its owner; without one, a new user where each avatar has one
	 * (the linked mode) or for an avatar that manages the grid, which needs the admin of the site. 0 when it comes in alone.
	 * An account that has the email of the avatar is never taken at sign-in: the check of the links proposes it to a manager.
	 *
	 * @param array<string,mixed> $avatar the avatar as the engine gives it
	 * @return int|\WP_Error
	 */
	public static function account( array $avatar ) {
		$uuid  = (string) ( $avatar['uuid'] ?? '' );
		$owner = Links::owner( $uuid );
		if ( null === $owner ) {
			$email = (string) ( $avatar['email'] ?? '' );
			$needs = Viewer::LINKED === Viewer::mode() || Access::levelOf( $avatar ) >= Connection::get()->adminLevel();
			if ( ! $needs || ( '' !== $email && false !== get_user_by( 'email', $email ) ) ) {
				return 0;
			}
			$name  = (string) ( $avatar['name'] ?? '' );
			$owner = wp_insert_user(
				array(
					'user_login'   => self::freeLogin( $name ),
					'user_pass'    => wp_generate_password( 32 ),
					'user_email'   => $email,
					'display_name' => $name,
					'first_name'   => (string) ( $avatar['firstName'] ?? '' ),
					'last_name'    => (string) ( $avatar['lastName'] ?? '' ),
					'role'         => get_option( 'default_role', 'subscriber' ),
				)
			);
			if ( is_wp_error( $owner ) ) {
				return $owner;
			}
			Links::add( (int) $owner, $uuid, Links::SITE );
		}
		self::roles( (int) $owner, $avatar );

		return (int) $owner;
	}

	/**
	 * An avatar whose email was just confirmed by the link mailed to it, where each avatar has a user of the site: it is given
	 * to the user that has that email, since who followed the link reads that mailbox; left alone when it has an owner, or when
	 * no user has its email (its user is made when it signs in). The id of the user it was given to, else 0.
	 *
	 * @param array<string,mixed> $avatar the avatar as the engine gives it
	 */
	public static function confirmed( array $avatar ): int {
		$uuid  = (string) ( $avatar['uuid'] ?? '' );
		$email = (string) ( $avatar['email'] ?? '' );
		if ( Viewer::LINKED !== Viewer::mode() || '' === $uuid || '' === $email || null !== Links::owner( $uuid ) ) {
			return 0;
		}
		$user = get_user_by( 'email', $email );

		return false !== $user && isset( $user->ID ) && self::link( (int) $user->ID, $avatar, Links::BY_EMAIL ) ? (int) $user->ID : 0;
	}

	/**
	 * Gives an avatar to a user of the site, and the roles it brings. False when the avatar has an owner already.
	 *
	 * @param array<string,mixed> $avatar
	 */
	public static function link( int $id, array $avatar, string $origin = Links::SITE ): bool {
		if ( ! Links::add( $id, (string) ( $avatar['uuid'] ?? '' ), $origin ) ) {
			return false;
		}
		Viewer::reset();
		self::roles( $id, $avatar );

		return true;
	}

	/**
	 * The roles the avatars of a user give it: the one that tells it has an avatar, and the administration of the site for an
	 * avatar that manages the grid, until its level says otherwise.
	 *
	 * @param array<string,mixed> $avatar
	 */
	public static function roles( int $id, array $avatar ): void {
		$user = get_user_by( 'id', $id );
		if ( ! $user instanceof \WP_User || ( is_multisite() && is_super_admin( $id ) ) ) {
			return;
		}
		// Who has an avatar on the grid has the role that tells so, beside its own
		self::role();
		$user->add_role( self::ROLE );
		$manages = Access::levelOf( $avatar ) >= Connection::get()->adminLevel();
		$granted = (string) get_user_meta( $id, self::GRANTED, true );
		if ( $manages && ! in_array( 'administrator', $user->roles, true ) ) {
			update_user_meta( $id, self::GRANTED, implode( ',', $user->roles ) ?: 'subscriber' );
			$user->set_role( 'administrator' );
			$user->add_role( self::ROLE );
		} elseif ( ! $manages && '' !== $granted ) {
			delete_user_meta( $id, self::GRANTED );
			$user->set_role( explode( ',', $granted )[0] );
			$user->add_role( self::ROLE );
		}
	}

	/** The role of the users who have an avatar on the grid (the one of w4os 2.x): it only tells them apart in the list of users. */
	public const ROLE = 'grid_user';

	/** Makes the role on a site that has not got it. */
	private static function role(): void {
		null !== get_role( self::ROLE ) || add_role( self::ROLE, __( 'Grid user', 'w4os' ), array( 'read' => true ) );
	}

	/**
	 * Takes an avatar back from its owner. A user left with no avatar loses the role that told it had one, and the one it was
	 * given to manage the grid.
	 */
	public static function unlink( string $uuid ): void {
		$id = Links::owner( $uuid );
		Links::remove( $uuid );
		Viewer::reset();
		$user = null === $id ? false : get_user_by( 'id', $id );
		if ( ! $user instanceof \WP_User || array() !== Links::of( $id ) ) {
			return;
		}
		$granted = (string) get_user_meta( $id, self::GRANTED, true );
		if ( '' !== $granted ) {
			delete_user_meta( $id, self::GRANTED );
			$user->set_role( explode( ',', $granted )[0] );
		}
		$user->remove_role( self::ROLE );
		// A user never left without a role
		array() !== $user->roles || $user->set_role( (string) get_option( 'default_role', 'subscriber' ) );
	}

	/**
	 * A password typed in the profile screen of WordPress, once it is accepted, is the one of the avatar too.
	 *
	 * @param \WP_Error $errors
	 * @param bool      $update
	 * @param \stdClass $user
	 */
	public static function profilePassword( $errors, $update, $user ): void {
		if ( $update && ! empty( $user->user_pass ) && ! $errors->has_errors() && isset( $user->ID ) ) {
			self::passwordReset( $user, (string) $user->user_pass );
		}
	}

	/** A login no user has, from the name of an avatar (first.last). */
	private static function freeLogin( string $name ): string {
		$base  = sanitize_user( strtolower( str_replace( ' ', '.', trim( $name ) ) ), true ) ?: 'avatar';
		$login = $base;
		for ( $n = 2; username_exists( $login ); $n++ ) {
			$login = "$base$n";
		}

		return $login;
	}

	/**
	 * A password chosen on the site is the one of the avatar too (one password, here and in-world).
	 *
	 * @param object $user
	 * @param string $password
	 */
	public static function passwordReset( $user, $password ): void {
		$uuid = Access::uuid( (int) $user->ID );
		// One password here and in-world only where each avatar is a user of the site
		if ( null === $uuid || Viewer::LINKED !== Viewer::mode() || ! Connection::get()->configured() ) {
			return;
		}
		try {
			Connection::get()->engine()->updateAvatar( $uuid, array( 'password' => (string) $password ) );
		} catch ( EngineException $e ) {
			error_log( 'w4os: the password of the avatar ' . $uuid . ' was not changed: ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		}
	}
}
