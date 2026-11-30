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
		// What a first installation makes, once: a site with settings of the plugin or options of w4os 2.x had it before
		Feeds::install( (int) get_option( self::OPTION, 0 ) > 0 || false !== get_option( Connection::OPTION, false ) || false !== get_option( 'w4os_login_uri', false ) );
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

	/** The settings of 2.x the administrator set aside for what the grid has (`group.field`): not proposed again. */
	public const SETTLED = 'w4os_upgrade_settled';

	/**
	 * The settings of the services as a 2.x site had them in its options, in the groups and fields of the engine: whether the site
	 * provides each service, the rate of the currency, the sender of the offline messages, the source of the guide, the rule of
	 * the avatar models. Only what 2.x had a value for; the addresses are the engine's own.
	 *
	 * @param \Closure(string): mixed $option the value of an option, null without it
	 * @return array<string,array<string,mixed>> group => field => value
	 */
	public static function services( \Closure $option ): array {
		$on     = static fn ( $value ): bool => in_array( $value, array( true, 1, '1', 'on', 'yes' ), true );
		$had    = static fn ( string $name ): bool => ! in_array( $option( $name ), array( null, false, '' ), true );
		$guide  = (array) ( $option( 'w4os-guide' ) ?? array() );
		$models = (array) ( $option( 'w4os-models' ) ?? array() );
		$groups = array(
			'search'  => $had( 'w4os_provide_search' ) ? array( 'provide' => $on( $option( 'w4os_provide_search' ) ) ) : array(),
			'economy' => ( $had( 'w4os_provide_economy_helpers' ) ? array( 'provide' => $on( $option( 'w4os_provide_economy_helpers' ) ) ) : array() )
				+ ( $had( 'w4os_currency_rate' ) ? array( 'currencyRate' => (int) $option( 'w4os_currency_rate' ) ) : array() ),
			'offline' => ( $had( 'w4os_provide_offline_messages' ) ? array( 'provide' => $on( $option( 'w4os_provide_offline_messages' ) ) ) : array() )
				+ ( $had( 'w4os_offline_sender' ) ? array( 'mailSender' => trim( (string) $option( 'w4os_offline_sender' ) ) ) : array() ),
			// A service the site provided is one its helpers serve; 2.x kept no address for one it did not provide
			'assets'  => $on( $option( 'w4os_provide_asset_server' ) ) ? array( 'assetsUrl' => array( 'way' => 'helpers' ) ) : array(),
			'guide'   => ( $on( $guide['provide'] ?? null ) ? array( 'destinationGuide' => array( 'way' => 'helpers' ) ) : array() )
				+ ( '' !== trim( (string) ( $guide['source'] ?? '' ) ) ? array( 'guideSource' => trim( (string) $guide['source'] ) ) : array() ),
			'models'  => ( isset( $models['match'] ) && in_array( $models['match'], array( 'first', 'last', 'any', 'uuid' ), true ) ? array( 'match' => (string) $models['match'] ) : array() )
				+ ( '' !== trim( (string) ( $models['name'] ?? '' ) ) ? array( 'pattern' => trim( (string) $models['name'] ) ) : array() )
				+ ( array() !== array_filter( (array) ( $models['uuids'] ?? array() ) ) ? array( 'list' => array_values( array_filter( array_map( 'strval', (array) $models['uuids'] ) ) ) ) : array() ),
		);

		return array_filter( $groups );
	}

	/** The ways of an address by which the site itself serves it, by field: the grid having one of them is no difference. */
	private const SERVED = array(
		'assetsUrl'        => array( 'helpers' ),
		'destinationGuide' => array( 'helpers', 'page' ),
	);

	/**
	 * What 2.x had that the grid has otherwise now, by group: each field with its value in 2.x and in the grid.
	 *
	 * @param array<string,array<string,mixed>> $had     the settings of 2.x (services())
	 * @param array<string,array<string,mixed>> $current the settings of the grid, by group, as the engine gives them
	 * @param list<string>                      $settled the fields set aside (`group.field`)
	 * @return array<string,array<string,array{was: mixed, is: mixed}>>
	 */
	public static function differences( array $had, array $current, array $settled = array() ): array {
		$differences = array();
		foreach ( $had as $group => $fields ) {
			foreach ( $fields as $field => $was ) {
				if ( ! array_key_exists( $field, $current[ $group ] ?? array() ) || in_array( "$group.$field", $settled, true ) ) {
					continue;
				}
				$is   = $current[ $group ][ $field ];
				// An address the site served: the same while the grid has it by a way of the site
				if ( is_array( $was ) && isset( $was['way'] ) ) {
					in_array( (string) ( ( (array) $is )['way'] ?? '' ), self::SERVED[ $field ] ?? array( $was['way'] ), true ) || $differences[ $group ][ $field ] = array(
						'was' => $was,
						'is'  => $is,
					);
					continue;
				}
				$same = is_bool( $was ) ? $was === (bool) $is : ( is_array( $was ) ? array_values( (array) $is ) == $was : (string) $was === (string) ( $is ?? '' ) ); // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- lists compared by value
				$same || $differences[ $group ][ $field ] = array(
					'was' => $was,
					'is'  => $is,
				);
			}
		}

		return $differences;
	}
}
