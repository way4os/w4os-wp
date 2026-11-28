<?php

namespace W4OS\WP\Admin;

use W4OS\Bridge\EngineException;
use W4OS\Views\FormView;
use W4OS\WP\Access;
use W4OS\WP\Connection;
use W4OS\WP\Notices;
use W4OS\WP\Texts;

/**
 * A settings page: one form made of parts, each a group of settings of the engine as its contract describes it (x-form), whole or
 * some of its sections only, or a section of the settings of the plugin itself; read from and saved to the engine in one go.
 * A part is `array( 'settings' => group, 'only' => sections )` or `array( 'own' => section )`.
 */
final class SettingsPage {

	/**
	 * The form of a group for the visitor, some of its sections only when asked, and what the engine says of it (its meta); null
	 * when the engine describes none.
	 *
	 * @param ?list<string> $only the sections of the form kept
	 * @return ?array{described: array<string,mixed>, view: FormView, meta: array<string,mixed>}
	 * @throws EngineException when the settings cannot be read
	 */
	private static function form( string $group, ?array $only = null ): ?array {
		$described = Connection::get()->contract()->settingsOf( $group );
		if ( null === $described || ! Access::allows( $described['read'] ) ) {
			return null;
		}
		$described = self::sections( $described, $only );
		$page      = Connection::get()->engine()->settingsPage( $group );

		return array(
			'described' => $described,
			'view'      => FormView::of( $described, $page['values'], Access::uuid(), Access::manager(), Access::level() ),
			'meta'      => $page['meta'],
		);
	}

	/**
	 * A form with the fields of some of its sections only.
	 *
	 * @param array<string,mixed> $described
	 * @param ?list<string>       $only
	 * @return array<string,mixed>
	 */
	public static function sections( array $described, ?array $only ): array {
		if ( null === $only ) {
			return $described;
		}
		$kept = static fn ( array $rows, string $key ): array => array_values( array_filter( $rows, static fn ( $row ) => in_array( (string) ( $row[ $key ] ?? '' ), $only, true ) ) );

		return array(
			'fields' => $kept( (array) ( $described['fields'] ?? array() ), 'group' ),
			'groups' => $kept( (array) ( $described['groups'] ?? array() ), 'name' ),
		) + $described;
	}

	/**
	 * Saves the parts posted (the nonce of the page checked), then comes back to the page with what the engine said.
	 *
	 * @param list<array<string,mixed>> $parts
	 */
	public static function save( string $page, array $parts ): void {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! isset( $_POST['w4os_settings'] ) ) {
			return;
		}
		check_admin_referer( 'w4os-settings-' . $page );
		$saved = __( 'Settings saved.', 'w4os' );
		$mixed = count( $parts ) > 1;
		$wrong = false;
		foreach ( $parts as $part ) {
			if ( isset( $part['own'] ) ) {
				OwnSettings::save( (string) $part['own'] );
				continue;
			}
			try {
				$form = self::form( (string) $part['settings'], $part['only'] ?? null );
				if ( null === $form ) {
					continue;
				}
				// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each value is checked by the engine
				$posted  = Fields::posted( $form['view'], (array) ( $_POST[ Fields::POSTED ] ?? array() ) );
				$changes = array_diff_key( $form['view']->changes( $posted ), (array) ( $form['meta']['fixed'] ?? array() ) );
				if ( array() !== $changes ) {
					Connection::get()->engine()->updateSettings( (string) $part['settings'], $changes );
					Connection::get()->forgetDescription();
				}
				$mixed || $saved = Texts::t( (string) $form['described']['saved'] );
			} catch ( EngineException $e ) {
				// Settings the engine in the plugin cannot read are not on the page either
				if ( $mixed && 'bundled' === Connection::get()->channel() && $e->answered() ) {
					continue;
				}
				$wrong = true;
				Notices::add( 'error', Texts::error( $e ) );
			}
		}
		$wrong || Notices::add( 'success', $saved );
		Notices::keep();
		wp_safe_redirect( remove_query_arg( 'settings-updated' ) );
		exit;
	}

	/**
	 * The page: one form of all its parts, then the lines of the files of the grid they need.
	 *
	 * @param list<array<string,mixed>> $parts
	 */
	public static function render( string $page, array $parts ): void {
		$mixed      = count( $parts ) > 1;
		$body       = '';
		$after      = '';
		$conditions = array();
		$changeable = false;
		$submit     = __( 'Save Changes', 'w4os' );
		foreach ( $parts as $part ) {
			if ( isset( $part['own'] ) ) {
				ob_start();
				OwnSettings::render( (string) $part['own'] );
				$body      .= ob_get_clean();
				$changeable = true;
				continue;
			}
			try {
				$form = self::form( (string) $part['settings'], $part['only'] ?? null );
			} catch ( EngineException $e ) {
				if ( 'bundled' === Connection::get()->channel() && $e->answered() ) {
					// The engine in the plugin has no file of the grid: these settings are read and changed through the API of its engine
					$mixed || $body .= sprintf(
						'<div class="notice notice-info inline"><p>%s <a href="%s">%s</a></p></div>',
						esc_html__( 'Not available with a database connection: these settings are in the grid\'s .ini files. Switch to an Engine API connection to edit them here.', 'w4os' ),
						esc_url( \W4OS\WP\Routes::admin( 'w4os-settings', array( 'tab' => 'connection' ) ) ),
						esc_html__( 'Connection settings', 'w4os' )
					);
					continue;
				}
				$body .= sprintf( '<div class="notice notice-error inline"><p>%s</p></div>', esc_html( Texts::error( $e ) ) );
				continue;
			}
			if ( null === $form ) {
				$mixed || $body .= sprintf( '<div class="notice notice-warning inline"><p>%s</p></div>', esc_html__( 'The engine does not describe these settings.', 'w4os' ) );
				continue;
			}
			[ 'described' => $described, 'view' => $view, 'meta' => $meta ] = $form;
			if ( ! isset( $part['only'] ) && array() !== $described['description'] ) {
				$body .= '<div class="w4os-help">';
				foreach ( $described['description'] as $key ) {
					$body .= '<p>' . esc_html( Texts::t( $key ) ) . '</p>';
				}
				$body .= '</div>';
			}
			$service = (array) ( $meta['service'] ?? array() );
			$bases   = array(
				'site'    => home_url( '/' ),
				'helpers' => (string) ( $service['prefix'] ?? home_url( '/helpers/' ) ),
			);
			isset( $part['title'] ) && $body .= '<h2 class="title">' . esc_html( Texts::t( (string) $part['title'] ) ) . '</h2>';
			$body       .= Fields::table( $view, (array) ( $meta['fixed'] ?? array() ), $bases );
			$conditions += Fields::conditions( $view );
			$changeable  = $changeable || $view->changeable;
			$mixed || $submit = Texts::t( (string) $described['submit'] );
			if ( ! isset( $part['only'] ) ) {
				foreach ( (array) ( $meta['examples'] ?? array() ) as $example ) {
					$after .= sprintf( '<h2>%s</h2><pre class="w4os-example">%s</pre>', esc_html( Texts::t( (string) ( $example['label'] ?? '' ) ) ), esc_html( (string) ( $example['text'] ?? '' ) ) );
				}
				foreach ( (array) ( $meta['snippets'] ?? array() ) as $snippet ) {
					$after .= Fields::snippet( (string) ( $snippet['file'] ?? '' ), (string) ( $snippet['text'] ?? '' ) );
				}
			}
		}
		printf( '<form method="post" class="w4os-settings" data-w4os-conditions="%s">', esc_attr( (string) wp_json_encode( $conditions ) ) );
		wp_nonce_field( 'w4os-settings-' . $page );
		echo '<input type="hidden" name="w4os_settings" value="1">';
		echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by Fields and OwnSettings
		$changeable && submit_button( $submit );
		echo '</form>' . $after; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by Fields
	}
}
