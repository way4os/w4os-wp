<?php

namespace W4OS\WP;

/**
 * Who the visitor is to the grid: its avatar (user meta of w4os 2.x, kept) and its level. An administrator of the site manages
 * the grid; an avatar manages the site from the admin level of the settings.
 */
final class Access {

	public const UUID  = 'w4os_uuid';
	public const LEVEL = 'w4os_level';

	/** The level an administrator of the site has on the grid: every page and field. */
	private const SITE_ADMIN = 250;

	/** The UUID of the avatar of a user (the visitor's without one), null when it has none. */
	public static function uuid( ?int $user = null ): ?string {
		$user ??= get_current_user_id();
		$uuid   = $user > 0 ? (string) get_user_meta( $user, self::UUID, true ) : '';

		return '' === $uuid ? null : $uuid;
	}

	/** The level of the visitor on the grid. */
	public static function level(): int {
		if ( ! is_user_logged_in() ) {
			return 0;
		}

		return current_user_can( 'manage_options' ) ? self::SITE_ADMIN : (int) get_user_meta( get_current_user_id(), self::LEVEL, true );
	}

	/** Whether the visitor manages the grid. */
	public static function manager(): bool {
		return self::level() >= Connection::get()->adminLevel();
	}

	/**
	 * Whether the visitor may do an operation of the engine, as the contract says (its `x-access`).
	 *
	 * @param array{level: ?int, self: bool} $access
	 */
	public static function allows( array $access, bool $own = false ): bool {
		return \W4OS\Views\Access::allows( $access, self::level(), $own );
	}
}
