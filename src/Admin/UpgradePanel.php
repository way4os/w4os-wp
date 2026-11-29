<?php

namespace W4OS\WP\Admin;

use W4OS\Engine\Client\EngineException;
use W4OS\WP\Connection;
use W4OS\WP\Notices;
use W4OS\WP\Texts;
use W4OS\WP\Upgrade;

/**
 * For a site that comes from w4os 2.x: the settings its options had that the grid has otherwise now, each with its two values and
 * a button under each: keep the previous one (written to the grid through the engine) or take the new one. Nothing is written
 * without that choice.
 */
final class UpgradePanel {

	/** Whether the site comes from w4os 2.x. */
	private static function pending(): bool {
		return false !== get_option( 'w4os_login_uri', false );
	}

	/** @return list<string> the settings set aside (`group.field`) */
	private static function settled(): array {
		$settled = get_option( Upgrade::SETTLED, array() );

		return is_array( $settled ) ? array_values( array_map( 'strval', $settled ) ) : array();
	}

	/**
	 * The differences, by group, and the form of each group as the contract describes it (the labels of its fields).
	 *
	 * @return array{array<string,array<string,array{was: mixed, is: mixed}>>, array<string,array<string,mixed>>}
	 */
	private static function differences(): array {
		$had      = Upgrade::services( static fn ( string $name ) => get_option( $name, null ) );
		$current  = array();
		$forms    = array();
		$contract = Connection::get()->contract();
		foreach ( array_keys( $had ) as $group ) {
			try {
				$current[ $group ] = Connection::get()->engine()->settings( $group );
				$forms[ $group ]   = (array) $contract->settingsOf( $group );
			} catch ( EngineException ) {
				// A group the engine cannot read here is left as it is
				continue;
			}
		}

		return array( Upgrade::differences( $had, $current, self::settled() ), $forms );
	}

	/** Does the choice of a setting (its nonce checked): `previous:group.field` or `new:group.field`, then comes back to the page. */
	public static function act(): void {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! isset( $_POST['w4os_upgrade'] ) ) {
			return;
		}
		check_admin_referer( 'w4os-upgrade' );
		[ $choice, $setting ] = explode( ':', sanitize_text_field( wp_unslash( $_POST['w4os_upgrade'] ) ), 2 ) + array( '', '' );
		[ $group, $field ]    = explode( '.', $setting, 2 ) + array( '', '' );
		[ $differences ]      = self::differences();
		if ( isset( $differences[ $group ][ $field ] ) ) {
			if ( 'previous' === $choice ) {
				try {
					Connection::get()->engine()->updateSettings( $group, array( $field => $differences[ $group ][ $field ]['was'] ) );
					Connection::get()->forgetDescription();
					Notices::add( 'success', Texts::t( 'settings_saved' ) );
				} catch ( EngineException $e ) {
					Notices::add( 'error', Texts::error( $e ) );
				}
			} elseif ( 'new' === $choice ) {
				update_option( Upgrade::SETTLED, array( ...self::settled(), $setting ), false );
			}
		}
		Notices::keep();
		wp_safe_redirect( remove_query_arg( 'settings-updated' ) );
		exit;
	}

	/**
	 * A value as the panel shows it.
	 *
	 * @param array<string,mixed> $field the field it is of, as the contract describes it
	 */
	private static function shown( mixed $value, array $field = array() ): string {
		// An address: the way it is given in, as its field names it, and the address typed
		if ( is_array( $value ) && array_key_exists( 'way', $value ) ) {
			$way = (string) $value['way'];

			return 'url' === $way ? (string) ( $value['url'] ?? '' ) : ( isset( $field['ways'][ $way ] ) ? Texts::t( (string) $field['ways'][ $way ] ) : $way );
		}

		return match ( true ) {
			is_bool( $value )  => $value ? Texts::t( 'yes' ) : Texts::t( 'no' ),
			is_array( $value ) => implode( ', ', array_map( 'strval', $value ) ),
			default            => (string) $value,
		};
	}

	public static function render(): void {
		if ( ! self::pending() ) {
			return;
		}
		[ $differences, $forms ] = self::differences();
		if ( array() === $differences ) {
			return;
		}
		echo '<div class="postbox w4os-upgrade"><div class="inside"><h2>' . esc_html__( 'Settings changed since w4os 2.x', 'w4os' ) . '</h2>';
		echo '<form method="post">';
		wp_nonce_field( 'w4os-upgrade' );
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Setting', 'w4os' ) . '</th><th>' . esc_html__( 'Previous value', 'w4os' ) . '</th><th>' . esc_html__( 'New value', 'w4os' ) . '</th></tr></thead><tbody>';
		foreach ( $differences as $group => $fields ) {
			$described = array_column( (array) ( $forms[ $group ]['fields'] ?? array() ), null, 'name' );
			$labels    = array_column( $described, 'label', 'name' );
			foreach ( $fields as $field => $values ) {
				printf(
					'<tr><th scope="row">%1$s: %2$s</th><td><p>%3$s</p><button class="button" name="w4os_upgrade" value="previous:%5$s">%6$s</button></td><td><p>%4$s</p><button class="button" name="w4os_upgrade" value="new:%5$s">%7$s</button></td></tr>',
					esc_html( Texts::t( (string) ( $forms[ $group ]['menu'] ?? $group ) ) ),
					esc_html( isset( $labels[ $field ] ) ? Texts::t( (string) $labels[ $field ] ) : $field ),
					esc_html( self::shown( $values['was'], (array) ( $described[ $field ] ?? array() ) ) ),
					esc_html( self::shown( $values['is'], (array) ( $described[ $field ] ?? array() ) ) ),
					esc_attr( "$group.$field" ),
					esc_html__( 'Keep previous value', 'w4os' ),
					esc_html__( 'Apply new value', 'w4os' )
				);
			}
		}
		echo '</tbody></table></form></div></div>';
	}
}
