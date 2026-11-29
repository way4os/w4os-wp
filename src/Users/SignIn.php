<?php

namespace W4OS\WP\Users;

use W4OS\Engine\Client\EngineException;
use W4OS\WP\Access;
use W4OS\WP\Connection;
use W4OS\WP\Texts;

/**
 * The avatars as users of the site, as w4os 2.x: an avatar signs in on the WordPress login form with its name or email and its
 * password of the grid; the engine checks them, and the WordPress user of the avatar is found or made. Same user meta as 2.x.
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
		try {
			$avatar = Connection::get()->engine()->signIn( (string) $login, (string) $password );
		} catch ( EngineException $e ) {
			// Refused for a reason the person can act on (disabled, banned, email not confirmed): said; else WordPress's own answer
			return $e->answered() && 'sign-in-refused' !== $e->problemCode
				? new \WP_Error( 'w4os_' . str_replace( '-', '_', $e->problemCode ), '<strong>' . esc_html( Texts::t( 'sign_in_failed' ) ) . '</strong>: ' . esc_html( Texts::error( $e ) ) )
				: $user;
		}
		$id = self::user( $avatar );

		return is_wp_error( $id ) ? $id : get_user_by( 'id', $id );
	}

	/**
	 * The WordPress user of an avatar: the one linked to it (its UUID), else the one with its email, else a new one; its meta and
	 * its role brought up to date.
	 *
	 * @param array<string,mixed> $avatar the avatar as the engine gives it
	 * @return int|\WP_Error the id of the user
	 */
	public static function user( array $avatar ) {
		$uuid  = (string) ( $avatar['uuid'] ?? '' );
		$email = (string) ( $avatar['email'] ?? '' );
		$found = '' === $uuid ? array() : get_users(
			array(
				'meta_key'   => Access::UUID, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one user by its avatar
				'meta_value' => $uuid, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				'number'     => 1,
				'fields'     => 'ID',
			)
		);
		$id    = (int) ( $found[0] ?? 0 );
		if ( 0 === $id && '' !== $email ) {
			$id = (int) ( get_user_by( 'email', $email )->ID ?? 0 );
		}
		if ( 0 === $id ) {
			$name = (string) ( $avatar['name'] ?? '' );
			$id   = wp_insert_user(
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
			if ( is_wp_error( $id ) ) {
				return $id;
			}
		}
		self::link( (int) $id, $avatar );

		return (int) $id;
	}

	/**
	 * What the site keeps of the avatar of a user (the user meta of w4os 2.x, and its level), and the role its level gives: an
	 * avatar that manages the grid administers the site, until its level says otherwise.
	 *
	 * @param array<string,mixed> $avatar
	 */
	public static function link( int $id, array $avatar ): void {
		$level = (int) ( $avatar['accessLevel'] ?? $avatar['level'] ?? 0 );
		foreach ( array(
			Access::UUID      => (string) ( $avatar['uuid'] ?? '' ),
			'w4os_firstname'  => (string) ( $avatar['firstName'] ?? '' ),
			'w4os_lastname'   => (string) ( $avatar['lastName'] ?? '' ),
			'w4os_avatarname' => (string) ( $avatar['name'] ?? '' ),
			Access::LEVEL     => $level,
		) as $key => $value ) {
			update_user_meta( $id, $key, $value );
		}
		$user = get_user_by( 'id', $id );
		if ( ! $user instanceof \WP_User || ( is_multisite() && is_super_admin( $id ) ) ) {
			return;
		}
		// Who has an avatar on the grid has the role that tells so, beside its own
		self::role();
		$user->add_role( self::ROLE );
		$manages = $level >= Connection::get()->adminLevel();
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
	 * A user that has no avatar on the grid any more: what the site kept of it is forgotten, and the role that told so taken
	 * back; the role it was given to manage the grid too.
	 */
	public static function unlink( int $id ): void {
		foreach ( array( Access::UUID, 'w4os_firstname', 'w4os_lastname', 'w4os_avatarname', Access::LEVEL ) as $key ) {
			delete_user_meta( $id, $key );
		}
		$user = get_user_by( 'id', $id );
		if ( ! $user instanceof \WP_User ) {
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
		if ( null === $uuid || ! Connection::get()->configured() ) {
			return;
		}
		try {
			Connection::get()->engine()->updateAvatar( $uuid, array( 'password' => (string) $password ) );
		} catch ( EngineException $e ) {
			error_log( 'w4os: the password of the avatar ' . $uuid . ' was not changed: ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		}
	}

	/**
	 * The name of the avatar of a user: the one it is linked to; else the avatar of the grid that has the email of its account,
	 * linked from then on. Empty when it has none.
	 */
	public static function avatarOf( int $id ): string {
		$name = (string) get_user_meta( $id, 'w4os_avatarname', true );
		$user = get_user_by( 'id', $id );
		if ( '' !== $name || ! $user instanceof \WP_User || '' === (string) $user->user_email ) {
			return $name;
		}
		try {
			[ $avatars ] = Connection::get()->engine()->items( 'avatars', array( 'search' => (string) $user->user_email ) );
		} catch ( EngineException ) {
			return '';
		}
		$own = array_values( array_filter( $avatars, static fn ( array $avatar ): bool => 0 === strcasecmp( (string) ( $avatar['email'] ?? '' ), (string) $user->user_email ) ) );
		// One avatar and one only has that email: it is theirs
		if ( 1 !== count( $own ) ) {
			return '';
		}
		self::link( $id, $own[0] );

		return (string) ( $own[0]['name'] ?? '' );
	}
}
