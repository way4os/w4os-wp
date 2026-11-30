<?php

namespace W4OS\WP\Front;

use W4OS\Helpers\Embedded;
use W4OS\WP\Connection;

/**
 * What the viewers and the simulators of the grid call on the site (search, currency, offline messages, guide): answered by the
 * helpers the plugin bundles, under the slug w4os 2.x served its own (`helpers`), for the addresses the grid sets there and the
 * helpers have a route for; any other address stays WordPress's, its 404 too.
 */
final class Helpers {

	/** The event of WordPress that runs the due tasks of the grid (its search, its events, its guide, its health). */
	public const TASKS = 'w4os_tasks';

	/** How often it comes: the helpers decide what is due, and throttle themselves. */
	public const EVERY = 'w4os_five_minutes';

	public static function register(): void {
		add_action( 'init', array( self::class, 'serve' ), 4 );
		add_filter( 'cron_schedules', array( self::class, 'every' ) );
		add_action( self::TASKS, array( self::class, 'tasks' ) );
		add_action( 'init', array( self::class, 'schedule' ), 5 );
	}

	/**
	 * The interval of the tasks, among the ones WordPress knows.
	 *
	 * @param array<string,array{interval: int, display: string}> $schedules
	 * @return array<string,array{interval: int, display: string}>
	 */
	public static function every( $schedules ) {
		$schedules[ self::EVERY ] = array(
			'interval' => 5 * MINUTE_IN_SECONDS,
			'display'  => 'w4os: every five minutes',
		);

		return $schedules;
	}

	/** The grid the site serves the helpers of, null when it serves none (not connected, or without the helpers). */
	private static function grid(): ?\W4OS\Engine\Models\Grid {
		$connection = Connection::get();
		if ( ! class_exists( Embedded::class ) || ! $connection->configured() ) {
			return null;
		}
		try {
			return $connection->bundled()?->grid();
		} catch ( \Throwable ) {
			return null;
		}
	}

	/** Keeps the event of the tasks while the site serves a grid, removes it otherwise. */
	public static function schedule(): void {
		$planned = wp_next_scheduled( self::TASKS );
		if ( false === $planned && null !== self::grid() ) {
			wp_schedule_event( time(), self::EVERY, self::TASKS );
		} elseif ( false !== $planned && ! Connection::get()->configured() ) {
			wp_clear_scheduled_hook( self::TASKS );
		}
	}

	/** Runs the tasks of the grid that are due, as the helpers say. */
	public static function tasks(): void {
		$grid = self::grid();
		null === $grid || Embedded::tasks( $grid );
	}

	/** The plugin turned off: no task of its own left in WordPress. */
	public static function unschedule(): void {
		wp_clear_scheduled_hook( self::TASKS );
		wp_clear_scheduled_hook( \W4OS\WP\Users\Scan::HOOK );
	}

	/** The slug the helpers are under (option `w4os_helpers_slug` of 2.x). */
	public static function slug(): string {
		return trim( (string) get_option( 'w4os_helpers_slug', 'helpers' ), '/' ) ?: 'helpers';
	}

	public static function serve(): void {
		$path   = (string) wp_parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH );
		$prefix = home_url( '/' . self::slug() );
		$under  = '/' . trim( (string) wp_parse_url( $prefix, PHP_URL_PATH ), '/' );
		if ( $path !== $under && ! str_starts_with( $path, "$under/" ) ) {
			return;
		}
		$connection = Connection::get();
		try {
			$grid = $connection->configured() ? $connection->bundled()?->grid() : null;
			if ( null === $grid || ! Embedded::serves( $grid, $path, $prefix ) ) {
				return;
			}
		} catch ( \Throwable ) {
			return;
		}
		// The helpers read the request as it came, not as WordPress escapes it
		$escaped = array( $_GET, $_POST, $_COOKIE, $_REQUEST ); // phpcs:ignore WordPress.Security.NonceVerification -- kept to give them back
		// phpcs:disable WordPress.Security.NonceVerification -- a request of a viewer or a simulator, checked by the helpers
		$_GET     = wp_unslash( $_GET );
		$_POST    = wp_unslash( $_POST );
		$_COOKIE  = wp_unslash( $_COOKIE );
		$_REQUEST = wp_unslash( $_REQUEST );
		// phpcs:enable
		if ( Embedded::serve( static fn ( string $nick ) => $grid ) ) {
			exit;
		}
		// An address the helpers have no route for is the site's: WordPress answers it its own way
		[ $_GET, $_POST, $_COOKIE, $_REQUEST ] = $escaped;
	}
}
