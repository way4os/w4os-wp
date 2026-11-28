<?php

namespace W4OS\WP;

/**
 * What a site coming from w4os 2.x keeps: its connection to the grid (the Robust database and the login URI of its options), read
 * once into the settings of the plugin. The old options are left as they are.
 */
final class Upgrade {

	/** The version of the settings of the plugin, kept in this option. */
	public const OPTION = 'w4os_settings_version';

	public const VERSION = 1;

	public static function run(): void {
		if ( (int) get_option( self::OPTION, 0 ) >= self::VERSION ) {
			return;
		}
		if ( false === get_option( Connection::OPTION, false ) ) {
			[ $settings, $secrets ] = self::connection( static fn ( string $name ) => get_option( $name, null ), array( DB_HOST, DB_NAME, DB_USER, DB_PASSWORD ) );
			if ( null !== $settings ) {
				update_option( Connection::OPTION, $settings );
				update_option( Connection::SECRETS, $secrets + (array) get_option( Connection::SECRETS, array() ), false );
				Connection::reset();
			}
		}
		update_option( self::OPTION, self::VERSION );
	}

	/**
	 * The connection of a 2.x site, from its options: the bundled engine on its Robust database, described by its login URI; null
	 * when it has no login URI (not a 2.x site, or one never set up).
	 *
	 * @param \Closure(string): mixed $option the value of an option, null without it
	 * @param array{string, string, string, string} $wordpress the database of WordPress (host, name, user, password), which 2.x used
	 *     for Robust when asked (`w4os_db_use_default`)
	 * @return array{?array<string,mixed>, array<string,string>} the settings and the secrets
	 */
	public static function connection( \Closure $option, array $wordpress ): array {
		$login = trim( (string) ( $option( 'w4os_login_uri' ) ?? '' ) );
		if ( '' === $login ) {
			return array( null, array() );
		}
		$own      = ! in_array( $option( 'w4os_db_use_default' ), array( true, 1, '1', 'on', 'yes' ), true );
		$host     = $own ? trim( (string) ( $option( 'w4os_db_host' ) ?? '' ) ) : $wordpress[0];
		$port     = $own ? trim( (string) ( $option( 'w4os_db_port' ) ?? '' ) ) : '';
		// A host written with its port, as WordPress takes it
		if ( 1 === preg_match( '/^(.+):(\d+)$/', $host, $m ) ) {
			[ $host, $port ] = array( $m[1], $m[2] );
		}
		$settings = array(
			'engine'  => 'bundled',
			'login'   => (string) preg_replace( '#^https?://#', '', rtrim( $login, '/' ) ),
			'db_host' => $host,
			'db_port' => '3306' === $port ? '' : $port,
			'db_name' => $own ? trim( (string) ( $option( 'w4os_db_database' ) ?? '' ) ) : $wordpress[1],
			'db_user' => $own ? trim( (string) ( $option( 'w4os_db_user' ) ?? '' ) ) : $wordpress[2],
		) + Connection::DEFAULTS;

		return array( $settings, array( 'db_password' => $own ? (string) ( $option( 'w4os_db_pass' ) ?? '' ) : $wordpress[3] ) );
	}
}
