<?php

namespace W4OS\WP\Admin;

use W4OS\Bridge\Bundled;
use W4OS\Bridge\EngineException;
use W4OS\WP\Connection;
use W4OS\WP\Notices;
use W4OS\WP\Texts;

/**
 * The settings of the plugin itself, each in the tab of what it is about: how the site reaches its grid (connection), where the
 * helpers are (helpers), who administers and whether mails are sent (avatars). Everything else is a setting of the engine.
 */
final class OwnSettings {

	/** The settings of each section. */
	private const SECTIONS = array(
		'connection' => array( 'engine', 'api_url', 'grid', 'login', 'db_host', 'db_port', 'db_name', 'db_user', 'api_key', 'db_password' ),
		'helpers'    => array( 'helpers_url' ),
		'avatars'    => array( 'admin_level', 'send_mail' ),
	);

	/** Saves the settings of a section from what is posted, the others kept. */
	public static function save( string $section ): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- checked by the page, each value cleaned below
		$posted = array_map( static fn ( $value ) => is_string( $value ) ? trim( $value ) : '', (array) wp_unslash( $_POST['w4os_connection'] ?? array() ) );
		$clean  = array(
			'engine'      => 'remote' === ( $posted['engine'] ?? '' ) ? 'remote' : 'bundled',
			'api_url'     => esc_url_raw( $posted['api_url'] ?? '' ),
			'grid'        => sanitize_text_field( $posted['grid'] ?? '' ),
			'helpers_url' => esc_url_raw( $posted['helpers_url'] ?? '' ),
			'login'       => sanitize_text_field( $posted['login'] ?? '' ),
			'db_host'     => sanitize_text_field( $posted['db_host'] ?? '' ),
			'db_port'     => preg_replace( '/\D/', '', $posted['db_port'] ?? '' ),
			'db_name'     => sanitize_text_field( $posted['db_name'] ?? '' ),
			'db_user'     => sanitize_text_field( $posted['db_user'] ?? '' ),
			'admin_level' => max( 1, min( 250, (int) ( $posted['admin_level'] ?? 100 ) ) ),
			'send_mail'   => '1' === ( $posted['send_mail'] ?? '' ),
		);
		$names    = array_flip( self::SECTIONS[ $section ] ?? array() );
		$settings = array_intersect_key( $clean, $names ) + Connection::get()->settings();
		$secrets  = array_intersect_key( $posted, $names, array_flip( array( 'api_key', 'db_password' ) ) ) + (array) get_option( Connection::SECRETS, array() );
		update_option( Connection::OPTION, $settings );
		update_option( Connection::SECRETS, $secrets, false );
		Connection::reset();
	}

	/** What the engine answers with the connection saved: the name and the login address of the grid, or why it does not. */
	public static function check(): void {
		$connection = Connection::get();
		if ( ! $connection->configured() ) {
			return;
		}
		try {
			$engine = $connection->engine();
			printf(
				'<div class="notice notice-success inline"><p>%s</p></div>',
				/* translators: 1: the name of the grid, 2: its login address */
				esc_html( sprintf( __( 'Connected to %1$s (%2$s).', 'w4os' ), $engine->gridName(), $engine->loginUri() ) )
			);
		} catch ( EngineException $e ) {
			printf( '<div class="notice notice-error inline"><p>%s</p></div>', esc_html( Texts::error( $e ) ) );
		} catch ( \Throwable $e ) {
			printf( '<div class="notice notice-error inline"><p>%s</p></div>', esc_html( $e->getMessage() ) );
		}
	}

	/** The rows of a section, as a form table. */
	public static function render( string $section ): void {
		$settings = Connection::get()->settings();
		$secrets  = (array) get_option( Connection::SECRETS, array() );
		$name     = static fn ( string $key ): string => 'w4os_connection[' . $key . ']';
		$text     = static fn ( string $key, string $class = 'regular-text', string $type = 'text', string $placeholder = '' ): string => sprintf( '<input type="%s" class="%s" id="w4os-%s" name="%s" value="%s" placeholder="%s">', esc_attr( $type ), esc_attr( $class ), esc_attr( $key ), esc_attr( $name( $key ) ), esc_attr( (string) ( $settings[ $key ] ?? '' ) ), esc_attr( $placeholder ) );
		$secret   = static fn ( string $key ): string => sprintf(
			'<span class="w4os-secret"><input type="password" class="regular-text code" id="w4os-%1$s" name="%2$s" value="%3$s" autocomplete="off" spellcheck="false"> <button type="button" class="button" data-w4os-reveal="w4os-%1$s" data-show="%4$s" data-hide="%5$s">%4$s</button></span>',
			esc_attr( $key ),
			esc_attr( $name( $key ) ),
			esc_attr( (string) ( $secrets[ $key ] ?? '' ) ),
			esc_attr__( 'Show', 'w4os' ),
			esc_attr__( 'Hide', 'w4os' )
		);
		$row      = static function ( string $key, string $label, string $input, string $tip = '', string $help = '', string $mode = '' ): void {
			printf(
				'<tr%s><th scope="row"><label for="w4os-%s">%s</label>%s</th><td>%s%s</td></tr>',
				'' === $mode ? '' : ' data-w4os-mode="' . esc_attr( $mode ) . '"',
				esc_attr( $key ),
				esc_html( $label ),
				'' === $tip ? '' : '<p class="description w4os-tip">' . esc_html( $tip ) . '</p>',
				$input, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts
				'' === $help ? '' : '<p class="description">' . wp_kses( $help, array( 'code' => array() ) ) . '</p>'
			);
		};
		echo '<table class="form-table w4os-form" role="presentation"><tbody>';
		if ( 'helpers' === $section ) {
			$row( 'helpers_url', __( 'Helpers URL', 'w4os' ), $text( 'helpers_url', 'regular-text code', 'url', home_url( '/' . \W4OS\WP\Front\Helpers::slug() . '/' ) ), '', __( 'Only if another server provides the helpers.', 'w4os' ) );
		} elseif ( 'avatars' === $section ) {
			$row( 'admin_level', __( 'Admin level', 'w4os' ), $text( 'admin_level', 'small-text', 'number' ), '', __( 'Avatars from this user level manage the grid and this site.', 'w4os' ) );
			$row( 'send_mail', __( 'Emails', 'w4os' ), sprintf( '<label><input type="checkbox" id="w4os-send_mail" name="%s" value="1"%s> %s</label>', esc_attr( $name( 'send_mail' ) ), checked( ! empty( $settings['send_mail'] ), true, false ), esc_html__( 'Send confirmation and password reset emails', 'w4os' ) ), '', __( 'When off, the links are shown on screen instead (test sites).', 'w4os' ) );
		} else {
			self::connection( $settings, $name, $text, $secret, $row );
		}
		echo '</tbody></table>';
	}

	/** The rows of the connection: its type, then what each type needs. */
	private static function connection( array $settings, \Closure $name, \Closure $text, \Closure $secret, \Closure $row ): void {
		if ( 'bundled' === $settings['engine'] && ! Bundled::available() ) {
			printf( '<tr><td colspan="2"><div class="notice notice-error inline"><p>%s</p></div></td></tr>', esc_html__( 'The built-in engine is missing. Install the plugin from its release zip.', 'w4os' ) );
		}
		if ( 'bundled' === $settings['engine'] && ! extension_loaded( 'pdo_mysql' ) ) {
			printf( '<tr><td colspan="2"><div class="notice notice-error inline"><p>%s</p></div></td></tr>', esc_html__( 'A database connection requires the PHP extension pdo_mysql, missing on this server.', 'w4os' ) );
		}
		$modes = '';
		foreach ( array(
			'bundled' => array( __( 'Database', 'w4os' ), __( 'The site reads the Robust database. Nothing to install on the grid server. Grid settings (.ini files) cannot be edited from here.', 'w4os' ) ),
			'remote'  => array( __( 'Engine API', 'w4os' ), __( 'The site uses the w4os engine installed on the grid server. All features, including grid settings.', 'w4os' ) ),
		) as $mode => [ $label, $help ] ) {
			$modes .= sprintf( '<p><label><input type="radio" name="%s" value="%s"%s> %s</label><br><span class="description">%s</span></p>', esc_attr( $name( 'engine' ) ), esc_attr( $mode ), checked( $settings['engine'], $mode, false ), esc_html( $label ), esc_html( $help ) );
		}
		$row( 'engine', __( 'Connection type', 'w4os' ), '<fieldset id="w4os-engine">' . $modes . '</fieldset>' );
		$row( 'login', __( 'Login URI', 'w4os' ), $text( 'login', 'regular-text code', 'text', 'yourgrid.org:8002' ), '', '', 'bundled' );
		$row( 'db_host', __( 'Database host', 'w4os' ), $text( 'db_host', 'regular-text code', 'text', 'localhost' ), '', '', 'bundled' );
		$row( 'db_port', __( 'Database port', 'w4os' ), $text( 'db_port', 'small-text', 'number', '3306' ), '', '', 'bundled' );
		$row( 'db_name', __( 'Database name', 'w4os' ), $text( 'db_name' ), '', '', 'bundled' );
		$row( 'db_user', __( 'Database user', 'w4os' ), $text( 'db_user' ), '', '', 'bundled' );
		$row( 'db_password', __( 'Database password', 'w4os' ), $secret( 'db_password' ), '', '', 'bundled' );
		$row( 'api_url', __( 'API URL', 'w4os' ), $text( 'api_url', 'regular-text code', 'url', 'https://yourgrid.org/api' ), '', __( 'To enable it, on the grid server: <code>opensim web api</code>', 'w4os' ), 'remote' );
		$row( 'api_key', __( 'API key', 'w4os' ), $secret( 'api_key' ), '', __( 'To create one, on the grid server: <code>opensim api-key create LABEL</code>', 'w4os' ), 'remote' );
		$row( 'grid', __( 'Grid ID', 'w4os' ), $text( 'grid' ), '', __( 'Only if the engine manages several grids.', 'w4os' ) );
	}
}
