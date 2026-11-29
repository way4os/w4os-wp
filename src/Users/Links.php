<?php

namespace W4OS\WP\Users;

/**
 * The objects of the grid that belong to the users of the site, in a table of the plugin: an object (an avatar) has one owner, a
 * user may own several; one of them is its default. The link is by UUID; where it came from is kept with it.
 */
final class Links {

	/** The kind of object an avatar is. */
	public const AVATAR = 'avatar';

	/** Where a link came from: the user meta of w4os 2.x, the email shared by the avatar and the account, a manager, the site itself. */
	public const IMPORTED = 'import';
	public const BY_EMAIL = 'email';
	public const MANUAL   = 'manual';
	public const SITE     = 'site';

	/** The version of the table, kept in this option. */
	public const OPTION = 'w4os_links_version';

	public const VERSION = 1;

	/** The user meta of w4os 2.x that held the UUID of the avatar of a user: read, never removed. */
	public const LEGACY = 'w4os_uuid';

	public static function register(): void {
		add_action( 'init', array( self::class, 'install' ), 3 );
		add_action( 'deleted_user', array( self::class, 'forget' ) );
	}

	public static function table(): string {
		global $wpdb;

		return $wpdb->prefix . 'w4os_links';
	}

	/** Makes the table on a site that has not got this version of it, then takes the links of w4os 2.x in. */
	public static function install(): void {
		if ( (int) get_option( self::OPTION, 0 ) >= self::VERSION ) {
			return;
		}
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta(
			'CREATE TABLE ' . self::table() . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			user_id bigint(20) unsigned NOT NULL,
			object_type varchar(20) NOT NULL DEFAULT 'avatar',
			uuid char(36) NOT NULL,
			origin varchar(20) NOT NULL DEFAULT '',
			is_default tinyint(1) NOT NULL DEFAULT 0,
			linked_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY object (object_type,uuid),
			KEY owner (user_id,object_type)
			) " . $wpdb->get_charset_collate() . ';'
		);
		$taken = self::import();
		// A site that had avatars as users (w4os 2.x) keeps them so; a new one keeps avatars and users apart
		false !== get_option( Viewer::OPTION, false ) || update_option( Viewer::OPTION, $taken > 0 ? Viewer::LINKED : Viewer::SEPARATE );
		update_option( self::OPTION, self::VERSION );
	}

	/**
	 * Takes in the links of w4os 2.x (the UUID in the meta of each user) that the table has not got. An avatar two users claim
	 * stays to the first.
	 *
	 * @return int the links taken in
	 */
	public static function import(): int {
		global $wpdb;
		$taken = 0;
		$after = 0;
		do {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the meta of every user, by pages
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT umeta_id, user_id, meta_value FROM {$wpdb->usermeta} WHERE meta_key = %s AND umeta_id > %d ORDER BY umeta_id LIMIT 1000", self::LEGACY, $after ) );
			foreach ( $rows as $row ) {
				$after  = (int) $row->umeta_id;
				$taken += (int) self::add( (int) $row->user_id, (string) $row->meta_value, self::IMPORTED );
			}
		} while ( 1000 === count( $rows ) );

		return $taken;
	}

	/** A UUID as the table keeps it, empty when it is none. */
	public static function uuid( string $uuid ): string {
		$uuid = strtolower( trim( $uuid ) );

		return 1 === preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $uuid ) && '00000000-0000-0000-0000-000000000000' !== $uuid ? $uuid : '';
	}

	/**
	 * Gives an object to a user: false when it has an owner already (that user or another) or is no UUID. The first object of a
	 * kind a user owns is its default.
	 */
	public static function add( int $user, string $uuid, string $origin, string $type = self::AVATAR ): bool {
		global $wpdb;
		$uuid = self::uuid( $uuid );
		if ( $user <= 0 || '' === $uuid || null !== self::owner( $uuid, $type ) ) {
			return false;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the table of the plugin; its unique key refuses a second owner
		return (bool) $wpdb->insert(
			self::table(),
			array(
				'user_id'     => $user,
				'object_type' => $type,
				'uuid'        => $uuid,
				'origin'      => $origin,
				'is_default'  => array() === self::of( $user, $type ) ? 1 : 0,
				'linked_at'   => gmdate( 'Y-m-d H:i:s' ),
			)
		);
	}

	/** The user an object belongs to, null when it belongs to nobody. */
	public static function owner( string $uuid, string $type = self::AVATAR ): ?int {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the table of the plugin
		$owner = $wpdb->get_var( $wpdb->prepare( 'SELECT user_id FROM ' . self::table() . ' WHERE object_type = %s AND uuid = %s', $type, self::uuid( $uuid ) ) );

		return null === $owner ? null : (int) $owner;
	}

	/**
	 * The objects of a kind a user owns, its default first, then the oldest link first.
	 *
	 * @return list<string> their UUIDs
	 */
	public static function of( int $user, string $type = self::AVATAR ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the table of the plugin
		return $user <= 0 ? array() : array_map( 'strval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT uuid FROM ' . self::table() . ' WHERE user_id = %d AND object_type = %s ORDER BY is_default DESC, id', $user, $type ) ) );
	}

	/** The default object of a kind of a user, null when it owns none. */
	public static function default( int $user, string $type = self::AVATAR ): ?string {
		return self::of( $user, $type )[0] ?? null;
	}

	/** Makes an object a user owns its default. False when it is not theirs. */
	public static function prefer( int $user, string $uuid, string $type = self::AVATAR ): bool {
		global $wpdb;
		$uuid = self::uuid( $uuid );
		if ( $user !== self::owner( $uuid, $type ) ) {
			return false;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the table of the plugin
		$wpdb->query( $wpdb->prepare( 'UPDATE ' . self::table() . ' SET is_default = CASE WHEN uuid = %s THEN 1 ELSE 0 END WHERE user_id = %d AND object_type = %s', $uuid, $user, $type ) );

		return true;
	}

	/** Takes an object back from its owner; another of theirs becomes their default when it was. */
	public static function remove( string $uuid, string $type = self::AVATAR ): void {
		global $wpdb;
		$uuid  = self::uuid( $uuid );
		$owner = self::owner( $uuid, $type );
		if ( null === $owner ) {
			return;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the table of the plugin
		$wpdb->delete(
			self::table(),
			array(
				'object_type' => $type,
				'uuid'        => $uuid,
			)
		);
		$left = self::of( $owner, $type );
		array() === $left || self::prefer( $owner, $left[0], $type );
	}

	/** A user removed from the site owns nothing any more. */
	public static function forget( int $user ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the table of the plugin
		$wpdb->delete( self::table(), array( 'user_id' => $user ) );
	}

	/**
	 * Every link of a kind, for a check of them all against the grid.
	 *
	 * @return array<string,array{user: int, origin: string, default: bool}> by UUID
	 */
	public static function all( string $type = self::AVATAR ): array {
		global $wpdb;
		$links = array();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the table of the plugin
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT user_id, uuid, origin, is_default FROM ' . self::table() . ' WHERE object_type = %s ORDER BY id', $type ) ) as $row ) {
			$links[ (string) $row->uuid ] = array(
				'user'    => (int) $row->user_id,
				'origin'  => (string) $row->origin,
				'default' => (bool) $row->is_default,
			);
		}

		return $links;
	}
}
