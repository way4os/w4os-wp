<?php

namespace W4OS\WP\Users;

use W4OS\Engine\Client\EngineException;
use W4OS\WP\Access;
use W4OS\WP\Connection;

/**
 * The check of the links between the users of the site and the avatars of the grid: what does not match is listed, nothing is
 * changed until a manager asks (or the site is set to do it by itself). An avatar nobody owns is proposed to the user that has
 * its email; the email only fills that gap, the link itself is by UUID. A link to an avatar not found is never taken back by a
 * check: only by a manager, for that avatar.
 */
final class Scan {

	/** The option the last check is kept in, with when it was made. */
	public const OPTION = 'w4os_links_scan';

	/** The daily event of the site that does so. */
	public const HOOK = 'w4os_links_sync';

	public static function register(): void {
		add_action( self::HOOK, array( self::class, 'sync' ) );
		add_action( 'init', array( self::class, 'schedule' ), 4 );
	}

	/** Whether the site applies the check by itself. */
	public static function auto(): bool {
		return Viewer::AUTOMATIC === Viewer::sync();
	}

	/** Keeps the daily event as the option says. */
	public static function schedule(): void {
		$planned = wp_next_scheduled( self::HOOK );
		if ( self::auto() && false === $planned ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::HOOK );
		} elseif ( ! self::auto() && false !== $planned ) {
			wp_clear_scheduled_hook( self::HOOK );
		}
	}

	/**
	 * What does not match between the links and the grid.
	 *
	 * @param list<array<string,mixed>>                                        $avatars the avatars of the grid, as the engine lists them
	 * @param array<string,array{user: int, origin: string, default: bool}>    $links   the links, by UUID (Links::all())
	 * @param array<int,string>                                                $legacy  the UUID w4os 2.x kept for each user
	 * @param array<string,int>                                                $users   the users of the site by email, in lower case
	 * @return array{avatars: int, owned: int, free: int, missing: list<array{uuid: string, user: int}>, proposed: list<array<string,mixed>>, claimed: list<array{uuid: string, user: int, owner: int}>}
	 */
	public static function compare( array $avatars, array $links, array $legacy, array $users ): array {
		$known    = array();
		$proposed = array();
		$owned    = 0;
		foreach ( $avatars as $avatar ) {
			$uuid = Links::uuid( (string) ( $avatar['uuid'] ?? '' ) );
			if ( '' === $uuid ) {
				continue;
			}
			$known[ $uuid ] = true;
			if ( isset( $links[ $uuid ] ) ) {
				++$owned;
				continue;
			}
			// An avatar of a person, of this grid, nobody owns: proposed to the user that has its email
			$email = strtolower( trim( (string) ( $avatar['email'] ?? '' ) ) );
			if ( '' !== $email && isset( $users[ $email ] ) && 'user' === ( $avatar['type'] ?? 'user' ) && false !== ( $avatar['local'] ?? true ) ) {
				$proposed[] = array(
					'uuid'        => $uuid,
					'name'        => (string) ( $avatar['name'] ?? '' ),
					'email'       => $email,
					'user'        => $users[ $email ],
					'accessLevel' => Access::levelOf( $avatar ),
				);
			}
		}
		$missing = array();
		foreach ( $links as $uuid => $link ) {
			isset( $known[ $uuid ] ) || $missing[] = array(
				'uuid' => (string) $uuid,
				'user' => $link['user'],
			);
		}
		$claimed = array();
		foreach ( $legacy as $user => $uuid ) {
			$uuid = Links::uuid( $uuid );
			if ( '' !== $uuid && isset( $links[ $uuid ] ) && $links[ $uuid ]['user'] !== $user ) {
				$claimed[] = array(
					'uuid'  => $uuid,
					'user'  => $user,
					'owner' => $links[ $uuid ]['user'],
				);
			}
		}

		return array(
			'avatars'  => count( $known ),
			'owned'    => $owned,
			'free'     => count( $known ) - $owned,
			'missing'  => $missing,
			'proposed' => $proposed,
			'claimed'  => $claimed,
		);
	}

	/**
	 * Every avatar of the grid, read by pages.
	 *
	 * @return list<array<string,mixed>>
	 * @throws EngineException when the grid cannot be read to the end: nothing is concluded from a part of it
	 */
	public static function avatars(): array {
		$engine  = Connection::get()->engine();
		$avatars = array();
		$size    = 200;
		for ( $page = 1; $page <= 10000; $page++ ) {
			[ $items, $meta ] = $engine->items(
				'avatars',
				array(
					'page[size]'   => $size,
					'page[number]' => $page,
				)
			);
			$avatars          = array( ...$avatars, ...$items );
			if ( array() === $items || count( $avatars ) >= (int) ( $meta['total'] ?? 0 ) ) {
				break;
			}
		}

		return $avatars;
	}

	/**
	 * Checks the links against the grid and keeps what it found. A link whose avatar is not in the list of the grid is asked to
	 * the engine by itself before it is called missing.
	 *
	 * @return array<string,mixed> the result of compare(), with `at` (when, a timestamp)
	 * @throws EngineException
	 */
	public static function run(): array {
		global $wpdb;
		$avatars = self::avatars();
		$links   = Links::all();
		$legacy  = array();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the meta of w4os 2.x of every user
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT user_id, meta_value FROM {$wpdb->usermeta} WHERE meta_key = %s AND meta_value <> ''", Links::LEGACY ) ) as $row ) {
			$legacy[ (int) $row->user_id ] = (string) $row->meta_value;
		}
		$emails = array();
		foreach ( $avatars as $avatar ) {
			$email = strtolower( trim( (string) ( $avatar['email'] ?? '' ) ) );
			'' === $email || isset( $links[ Links::uuid( (string) ( $avatar['uuid'] ?? '' ) ) ] ) || $emails[ $email ] = true;
		}
		$users = array();
		foreach ( array_chunk( array_keys( $emails ), 500 ) as $chunk ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- as many placeholders as emails
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT ID, user_email FROM {$wpdb->users} WHERE user_email IN (" . implode( ',', array_fill( 0, count( $chunk ), '%s' ) ) . ')', $chunk ) ) as $row ) {
				$users[ strtolower( (string) $row->user_email ) ] = (int) $row->ID;
			}
		}
		$found            = self::compare( $avatars, $links, $legacy, $users );
		$found['missing'] = array_values( array_filter( $found['missing'], static fn ( array $link ): bool => self::gone( $link['uuid'] ) ) );
		$found['at']      = time();
		update_option( self::OPTION, $found, false );

		return $found;
	}

	/** Whether the engine says an avatar is not on the grid; false while it cannot say. */
	private static function gone( string $uuid ): bool {
		try {
			Connection::get()->engine()->avatar( $uuid );

			return false;
		} catch ( EngineException $e ) {
			return 404 === $e->status;
		}
	}

	/** @return ?array<string,mixed> the last check, null before the first */
	public static function last(): ?array {
		$found = get_option( self::OPTION, null );

		return is_array( $found ) ? $found : null;
	}

	/**
	 * Applies a check: each avatar proposed is given to its user. A link to an avatar the grid did not find is only told, never
	 * taken back: a grid that answers wrong (another grid, one being rebuilt) would otherwise wipe the links of the site. A
	 * manager takes one back by hand (release()).
	 *
	 * @param array<string,mixed> $found
	 * @return array{linked: int, missing: int}
	 */
	public static function apply( array $found ): array {
		$linked = 0;
		foreach ( (array) ( $found['proposed'] ?? array() ) as $avatar ) {
			$linked += (int) SignIn::link( (int) $avatar['user'], (array) $avatar, Links::BY_EMAIL );
		}

		return array(
			'linked'  => $linked,
			'missing' => count( (array) ( $found['missing'] ?? array() ) ),
		);
	}

	/**
	 * Takes back the link to one avatar, as a manager asks for that avatar: only once the grid says it has not got it.
	 *
	 * @return bool whether the link was taken back
	 */
	public static function release( string $uuid ): bool {
		if ( null === Links::owner( $uuid ) || ! self::gone( Links::uuid( $uuid ) ) ) {
			return false;
		}
		SignIn::unlink( $uuid );

		return true;
	}

	/** The check made and applied in one go (links added, none taken back): the daily event, and the button of a manager. */
	public static function sync(): array {
		try {
			$done = self::apply( self::run() );
			self::run();

			return $done;
		} catch ( EngineException $e ) {
			error_log( 'w4os: the links of the users to the avatars were not checked: ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log

			return array(
				'linked'  => 0,
				'missing' => 0,
			);
		}
	}
}
