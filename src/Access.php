<?php

namespace W4OS\WP;

use W4OS\WP\Users\Links;
use W4OS\WP\Users\Viewer;

/**
 * Who the visitor is to the grid: its avatar and its level. An administrator of the site manages the grid; an avatar manages it
 * from the admin level of the settings.
 */
final class Access {

	/** The level an administrator of the site has on the grid: every page and field. */
	private const SITE_ADMIN = 250;

	/** The UUID of the avatar of the visitor, or of the default avatar of a user; null when it has none. */
	public static function uuid( ?int $user = null ): ?string {
		return null === $user ? Viewer::uuid() : Links::default( $user );
	}

	/** The level of the visitor on the grid. */
	public static function level(): int {
		if ( is_user_logged_in() && current_user_can( 'manage_options' ) ) {
			return self::SITE_ADMIN;
		}
		$avatar = Viewer::avatar();

		return null === $avatar ? 0 : self::levelOf( $avatar );
	}

	/**
	 * The level an avatar has on the grid, as the engine says it (its owner manages it whatever its user level).
	 *
	 * @param array<string,mixed> $avatar
	 */
	public static function levelOf( array $avatar ): int {
		return (int) ( $avatar['accessLevel'] ?? $avatar['level'] ?? 0 );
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
