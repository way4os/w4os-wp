<?php

namespace W4OS\WP;

/**
 * The updates of the plugin from its own update server (lib/package-updater.php, updatepulse.json): started without ever
 * stopping the site, and said where an administrator looks, a row of the Diagnostics, and a notice on the plugin's pages while
 * they cannot be checked.
 */
final class Updates {

	/** @var array{status: string, message: string, server: string, slug: string} */
	private static array $state = array(
		'status'  => 'off',
		'message' => '',
		'server'  => '',
		'slug'    => 'w4os',
	);

	/**
	 * Starts the updater of the plugin, null when it cannot start. It reads its settings through WordPress' file access, which
	 * another plugin may have set up before it with a method that cannot read here (FTP without credentials, for wp-cli run by
	 * another user): it then reads them directly, as WordPress does on this server.
	 *
	 * @param string         $file the main file of the plugin
	 * @param callable|null  $wire what wires the updater (the one of lib/package-updater.php when not given)
	 */
	public static function start( string $file, ?callable $wire = null ): ?object {
		$dir         = dirname( $file );
		$settings    = is_readable( $dir . '/updatepulse.json' ) ? (array) json_decode( (string) file_get_contents( $dir . '/updatepulse.json' ), true ) : array();
		self::$state = array(
			'status'  => 'missing',
			'message' => '',
			'server'  => (string) ( $settings['server'] ?? '' ),
			'slug'    => basename( $file, '.php' ),
		);
		if ( ! file_exists( $dir . '/lib/package-updater.php' ) ) {
			return null;
		}
		require_once $dir . '/lib/package-updater.php';
		$wire ??= 'updatepulse_package_updater';
		try {
			$updater = $wire( $file );
		} catch ( \Throwable $e ) {
			$updater = self::direct( $wire, $file, $e );
		}
		null === $updater || self::$state['status'] = 'ok';

		return $updater;
	}

	/** The updater started again with WordPress' direct file access; null, its failure kept, when it cannot start either. */
	private static function direct( callable $wire, string $file, \Throwable $first ): ?object {
		self::$state = array_merge( self::$state, array( 'status' => 'failed', 'message' => $first->getMessage() ) );
		if ( ! defined( 'ABSPATH' ) || ! is_readable( ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php' ) ) {
			return null;
		}
		global $wp_filesystem;
		$kept = $wp_filesystem;
		require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';
		$wp_filesystem = new \WP_Filesystem_Direct( null ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- given back below
		try {
			return $wire( $file );
		} catch ( \Throwable $e ) {
			self::$state['message'] = $e->getMessage();

			return null;
		} finally {
			$wp_filesystem = $kept; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- given back
		}
	}

	/** Why updates are not checked, empty when they are. */
	private static function reason(): string {
		return match ( self::$state['status'] ) {
			'ok'     => '',
			'failed' => sprintf( /* translators: %s: the error message of the updater */ __( 'updater failed: %s', 'w4os' ), self::$state['message'] ),
			default  => __( 'updater missing from the plugin files: no updates', 'w4os' ),
		};
	}

	/**
	 * The row of the Diagnostics: ok with the server and the last check, or why updates are not checked.
	 *
	 * @return array{level: string, cells: array<string,list<array<string,string>>>}
	 */
	public static function row(): array {
		$reason = self::reason();
		$server = self::$state['server'];
		if ( '' === $reason ) {
			$state  = get_site_option( 'external_updates-' . self::$state['slug'] );
			$last   = is_object( $state ) && ! empty( $state->lastCheck ) ? (int) $state->lastCheck : 0; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- the updater's
			$answer = 0 === $last ? __( 'not checked yet', 'w4os' ) : sprintf( /* translators: %s: date and time */ __( 'last check %s', 'w4os' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $last ) );
		}

		return array(
			'level' => '' === $reason ? 'ok' : 'error',
			'cells' => array(
				'what'   => array( array( 'text' => __( 'Updates', 'w4os' ) ) ),
				'value'  => '' === $server ? array() : array( array( 'text' => $server, 'url' => $server ) ),
				'answer' => array( array( 'text' => '' === $reason ? $answer : $reason ) ),
			),
		);
	}

	/** The notice of the plugin's pages while updates are not checked; nothing when they are. */
	public static function notice(): string {
		$reason = self::reason();

		return '' === $reason ? '' : sprintf(
			'<div class="notice notice-error w4os-updates-notice"><p><strong>w4os:</strong> %s <a href="%s">%s</a></p></div>',
			esc_html( sprintf( /* translators: %s: why updates are not checked */ __( 'Updates are not checked: %s', 'w4os' ), $reason ) ),
			esc_url( admin_url( 'admin.php?page=w4os-health' ) ),
			esc_html( Texts::t( 'admin_health_link' ) )
		);
	}
}
