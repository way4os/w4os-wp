<?php

namespace W4OS\WP\Admin;

use W4OS\Bridge\EngineException;
use W4OS\Views\FormView;
use W4OS\WP\Access;
use W4OS\WP\Connection;
use W4OS\WP\Notices;
use W4OS\WP\Texts;

/**
 * A settings page of the engine (grid, avatars, models, economy, search, guide, offline messages, web assets): the form its contract
 * describes (x-form), read from and saved to the engine. One page for every group of settings.
 */
final class SettingsPage {

	/**
	 * The form of a group for the visitor, and what the engine says of it (its meta); null when the engine describes none.
	 *
	 * @return ?array{described: array<string,mixed>, view: FormView, meta: array<string,mixed>}
	 * @throws EngineException when the settings cannot be read
	 */
	private static function form( string $group ): ?array {
		$described = Connection::get()->contract()->settingsOf( $group );
		if ( null === $described || ! Access::allows( $described['read'] ) ) {
			return null;
		}
		$page = Connection::get()->engine()->settingsPage( $group );

		return array(
			'described' => $described,
			'view'      => FormView::of( $described, $page['values'], Access::uuid(), Access::manager(), Access::level() ),
			'meta'      => $page['meta'],
		);
	}

	/** Saves the form posted (its nonce checked), then comes back to the page with what the engine said. */
	public static function save( string $group ): void {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! isset( $_POST['w4os_settings'] ) ) {
			return;
		}
		check_admin_referer( 'w4os-settings-' . $group );
		try {
			$form = self::form( $group );
			if ( null === $form ) {
				Notices::add( 'error', Texts::t( 'error_invalid_request' ) );
			} else {
				// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each value is checked by the engine
				$posted  = Fields::posted( $form['view'], (array) ( $_POST[ Fields::POSTED ] ?? array() ) );
				$changes = array_diff_key( $form['view']->changes( $posted ), (array) ( $form['meta']['fixed'] ?? array() ) );
				if ( array() !== $changes ) {
					Connection::get()->engine()->updateSettings( $group, $changes );
					Connection::get()->forgetDescription();
				}
				Notices::add( 'success', Texts::t( (string) $form['described']['saved'] ) );
			}
		} catch ( EngineException $e ) {
			Notices::add( 'error', Texts::error( $e ) );
		}
		Notices::keep();
		wp_safe_redirect( remove_query_arg( 'settings-updated' ) );
		exit;
	}

	/** The page: its help, its form, then the lines of the files of the grid it needs. */
	public static function render( string $group ): void {
		try {
			$form = self::form( $group );
		} catch ( EngineException $e ) {
			// The engine in the plugin has no file of the grid: these settings are read and changed through the API of its engine
			if ( 'bundled' === Connection::get()->channel() && $e->answered() ) {
				printf(
					'<div class="notice notice-info inline"><p>%s <a href="%s">%s</a></p></div>',
					esc_html__( 'Not available with a database connection: these settings are in the grid\'s .ini files. Switch to an Engine API connection to edit them here.', 'w4os' ),
					esc_url( \W4OS\WP\Routes::admin( 'w4os-settings' ) ),
					esc_html__( 'Connection settings', 'w4os' )
				);

				return;
			}
			printf( '<div class="notice notice-error inline"><p>%s</p></div>', esc_html( Texts::error( $e ) ) );

			return;
		}
		if ( null === $form ) {
			printf( '<div class="notice notice-warning inline"><p>%s</p></div>', esc_html__( 'The engine does not describe these settings.', 'w4os' ) );

			return;
		}
		[ 'described' => $described, 'view' => $view, 'meta' => $meta ] = $form;
		if ( array() !== $described['description'] ) {
			echo '<div class="w4os-help">';
			foreach ( $described['description'] as $key ) {
				echo '<p>' . esc_html( Texts::t( $key ) ) . '</p>';
			}
			echo '</div>';
		}
		$service = (array) ( $meta['service'] ?? array() );
		$bases   = array(
			'site'    => home_url( '/' ),
			'helpers' => (string) ( $service['prefix'] ?? home_url( '/helpers/' ) ),
		);
		printf( '<form method="post" class="w4os-settings" data-w4os-conditions="%s">', esc_attr( (string) wp_json_encode( Fields::conditions( $view ) ) ) );
		wp_nonce_field( 'w4os-settings-' . $group );
		echo '<input type="hidden" name="w4os_settings" value="' . esc_attr( $group ) . '">';
		echo Fields::table( $view, (array) ( $meta['fixed'] ?? array() ), $bases ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by Fields
		$view->changeable && submit_button( Texts::t( (string) $described['submit'] ) );
		echo '</form>';
		foreach ( (array) ( $meta['examples'] ?? array() ) as $example ) {
			printf( '<h2>%s</h2><pre class="w4os-example">%s</pre>', esc_html( Texts::t( (string) ( $example['label'] ?? '' ) ) ), esc_html( (string) ( $example['text'] ?? '' ) ) );
		}
		foreach ( (array) ( $meta['snippets'] ?? array() ) as $snippet ) {
			echo Fields::snippet( (string) ( $snippet['file'] ?? '' ), (string) ( $snippet['text'] ?? '' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by Fields
		}
	}
}
