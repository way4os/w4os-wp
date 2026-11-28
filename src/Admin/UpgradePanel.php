<?php

namespace W4OS\WP\Admin;

use W4OS\Bridge\EngineException;
use W4OS\WP\Connection;
use W4OS\WP\Notices;
use W4OS\WP\Texts;
use W4OS\WP\Upgrade;

/**
 * For a site that comes from w4os 2.x: what its options had that the grid has otherwise now, by service, with the choice to apply
 * it to the grid (through the engine) or to keep what the grid has. Nothing is written without that choice.
 */
final class UpgradePanel {

	/** Whether the site has options of w4os 2.x that were never settled. */
	private static function pending(): bool {
		return false !== get_option( 'w4os_login_uri', false ) && ! get_option( Upgrade::SETTLED );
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

		return array( Upgrade::differences( $had, $current ), $forms );
	}

	/** Applies a group to the grid, or settles them all (its nonce checked), then comes back to the page. */
	public static function act(): void {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! isset( $_POST['w4os_upgrade'] ) ) {
			return;
		}
		check_admin_referer( 'w4os-upgrade' );
		$group = sanitize_key( wp_unslash( $_POST['w4os_upgrade'] ) );
		if ( 'settle' === $group ) {
			update_option( Upgrade::SETTLED, time(), false );
		} else {
			[ $differences ] = self::differences();
			try {
				if ( isset( $differences[ $group ] ) ) {
					Connection::get()->engine()->updateSettings( $group, array_map( static fn ( array $field ) => $field['was'], $differences[ $group ] ) );
					Connection::get()->forgetDescription();
					Notices::add( 'success', Texts::t( 'settings_saved' ) );
				}
			} catch ( EngineException $e ) {
				Notices::add( 'error', Texts::error( $e ) );
			}
		}
		Notices::keep();
		wp_safe_redirect( remove_query_arg( 'settings-updated' ) );
		exit;
	}

	/** A value as the panel shows it. */
	private static function shown( mixed $value ): string {
		return match ( true ) {
			is_bool( $value )  => $value ? __( 'Yes', 'w4os' ) : __( 'No', 'w4os' ),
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
		echo '<div class="postbox w4os-upgrade"><div class="inside"><h2>' . esc_html__( 'Settings of w4os 2.x', 'w4os' ) . '</h2>';
		echo '<p>' . esc_html__( 'These settings of the previous version differ from what the grid has now. Apply them to the grid, or keep what the grid has.', 'w4os' ) . '</p>';
		echo '<form method="post">';
		wp_nonce_field( 'w4os-upgrade' );
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Setting', 'w4os' ) . '</th><th>' . esc_html__( 'In w4os 2.x', 'w4os' ) . '</th><th>' . esc_html__( 'In the grid', 'w4os' ) . '</th><td></td></tr></thead><tbody>';
		foreach ( $differences as $group => $fields ) {
			$labels = array_column( (array) ( $forms[ $group ]['fields'] ?? array() ), 'label', 'name' );
			$first  = true;
			foreach ( $fields as $field => $values ) {
				printf(
					'<tr><th scope="row">%s: %s</th><td>%s</td><td>%s</td>%s</tr>',
					esc_html( Texts::t( (string) ( $forms[ $group ]['menu'] ?? $group ) ) ),
					esc_html( isset( $labels[ $field ] ) ? Texts::t( (string) $labels[ $field ] ) : $field ),
					esc_html( self::shown( $values['was'] ) ),
					esc_html( self::shown( $values['is'] ) ),
					$first ? sprintf( '<td rowspan="%d"><button class="button" name="w4os_upgrade" value="%s">%s</button></td>', count( $fields ), esc_attr( $group ), esc_html__( 'Apply to the grid', 'w4os' ) ) : '' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped parts
				);
				$first = false;
			}
		}
		echo '</tbody></table><p><button class="button-link" name="w4os_upgrade" value="settle">' . esc_html__( 'Keep what the grid has, and hide this', 'w4os' ) . '</button></p></form></div></div>';
	}
}
