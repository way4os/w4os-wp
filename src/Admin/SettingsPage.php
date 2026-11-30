<?php

namespace W4OS\WP\Admin;

use W4OS\Engine\Client\EngineException;
use W4OS\Views\FormView;
use W4OS\WP\Access;
use W4OS\WP\Connection;
use W4OS\WP\Notices;
use W4OS\WP\Texts;

/**
 * A settings page: one form made of parts, each a group of settings of the engine as its contract describes it (x-form), whole or
 * some of its sections only, or a section of the settings of the plugin itself; read from and saved to the engine in one go.
 * The parts are the ones of the contract (`x-admin`): `settings` (its `group`, some `sections` of it only) or `site` (a `section`
 * of the form of the site's own settings, which the plugin keeps).
 */
final class SettingsPage {

	/**
	 * The form of a group for the visitor, some of its sections only when asked, and what the engine says of it (its meta); null
	 * when the engine describes none.
	 *
	 * @param array<string,mixed> $part the part of the page that shows it: its sections, the name the page gives its section
	 * @return ?array{described: array<string,mixed>, view: FormView, meta: array<string,mixed>}
	 * @throws EngineException when the settings cannot be read
	 */
	private static function form( string $group, array $part = array() ): ?array {
		$described = Connection::get()->contract()->settingsOf( $group );
		if ( null === $described || ! Access::allows( $described['read'] ) ) {
			return null;
		}
		$described = \W4OS\Views\Contract::partForm( $described, $part );
		$page      = Connection::get()->engine()->settingsPage( $group );

		return array(
			'described' => $described,
			'view'      => FormView::of( $described, $page['values'], Access::uuid(), Access::manager(), Access::level() ),
			'meta'      => $page['meta'],
		);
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
		$saved = Texts::t( 'settings_saved' );
		$mixed = count( $parts ) > 1;
		$wrong = false;
		// What each save leaves to do, as the engine says it (a restart), told after its message
		$reminders = array();
		foreach ( $parts as $part ) {
			if ( 'site' === $part['kind'] ) {
				OwnSettings::save( (string) $part['section'] );
				continue;
			}
			try {
				$form = self::form( (string) $part['group'], $part );
				if ( null === $form ) {
					continue;
				}
				// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each value is checked by the engine
				$posted  = Fields::posted( $form['view'], (array) ( $_POST[ Fields::POSTED ] ?? array() ) );
				$changes = array_diff_key( $form['view']->changes( $posted ), (array) ( $form['meta']['fixed'] ?? array() ) );
				if ( array() !== $changes ) {
					$group     = (string) $part['group'];
					$reminders = array( ...$reminders, ...array_values( (array) ( Connection::get()->engine()->call( 'PATCH', '/settings/' . rawurlencode( $group ), array( 'type' => 'settings', 'id' => $group, 'attributes' => $changes ) )['meta']['reminders'] ?? array() ) ) );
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
		Pages::remind( $reminders );
		Notices::keep();
		wp_safe_redirect( remove_query_arg( 'settings-updated' ) );
		exit;
	}

	/**
	 * The page: one form of all its parts, then the lines of the files of the grid they need.
	 *
	 * @param list<array<string,mixed>> $parts
	 * @param string                    $title the title the page has already
	 */
	public static function render( string $page, array $parts, string $title = '' ): void {
		$mixed      = count( $parts ) > 1;
		$body       = '';
		$after      = '';
		$side       = '';
		$conditions = array();
		$changeable = false;
		$submit     = Texts::t( 'action_save_changes' );
		foreach ( $parts as $part ) {
			if ( 'site' === $part['kind'] ) {
				$view = OwnSettings::view( (string) $part['section'] );
				if ( null !== $view ) {
					'connection' === $part['section'] && OwnSettings::check();
					isset( $part['label'] ) && $body .= '<h2 class="title">' . esc_html( Texts::t( (string) $part['label'] ) ) . '</h2>';
					$body       .= Fields::table( $view, array(), array( 'profile' => \W4OS\WP\Routes::profileUrl() ), 'site' );
					$conditions += Fields::conditions( $view, 'site' );
					$changeable  = $changeable || $view->changeable;
				}
				continue;
			}
			try {
				$form = self::form( (string) $part['group'], $part );
			} catch ( EngineException $e ) {
				if ( 'bundled' === Connection::get()->channel() && $e->answered() ) {
					// The engine in the plugin has no file of the grid: these settings are read and changed through the API of its engine
					$mixed || $body .= sprintf(
						'<div class="notice notice-info inline"><p>%s</p><p><a href="%s">%s</a></p></div>',
						\W4OS\Views\Notice::html( Texts::t( 'settings_need_api' ) ),
						esc_url( OwnSettings::url() ),
						esc_html( Texts::t( 'admin_connection_settings' ) )
					);
					continue;
				}
				$body .= sprintf( '<div class="notice notice-error inline"><p>%s</p></div>', esc_html( Texts::error( $e ) ) );
				continue;
			}
			if ( null === $form ) {
				$mixed || $body .= sprintf( '<div class="notice notice-warning inline"><p>%s</p></div>', esc_html( Texts::t( 'settings_not_described' ) ) );
				continue;
			}
			[ 'described' => $described, 'view' => $view, 'meta' => $meta ] = $form;
			if ( ! isset( $part['sections'] ) ) {
				// What the page is about, in a sentence; its detailed help beside the form, a point a line
				isset( $described['intro'] ) && '' !== (string) $described['intro'] && $body .= '<p class="w4os-intro">' . esc_html( Texts::t( (string) $described['intro'] ) ) . '</p>';
				foreach ( (array) $described['description'] as $key ) {
					$side .= '<li>' . esc_html( Texts::t( $key ) ) . '</li>';
				}
			}
			$service = (array) ( $meta['service'] ?? array() );
			$bases   = array(
				'site'    => home_url( '/' ),
				'helpers' => (string) ( $service['prefix'] ?? home_url( '/helpers/' ) ),
			);
			// A part the page names, or a section shown after other parts, has its title
			$heading = isset( $part['label'] ) || ( 1 === count( (array) ( $part['sections'] ?? array() ) ) && '' !== $body ) ? Texts::t( (string) ( $described['groups'][0]['label'] ?? '' ) ) : '';
			'' === $heading || ( $heading === $title && ! isset( $part['label'] ) ) || $body .= '<h2 class="title">' . esc_html( $heading ) . '</h2>';
			$body       .= Fields::table( $view, (array) ( $meta['fixed'] ?? array() ), $bases );
			$conditions += Fields::conditions( $view );
			$changeable  = $changeable || $view->changeable;
			$mixed || $submit = Texts::t( (string) $described['submit'] );
			if ( ! isset( $part['sections'] ) ) {
				foreach ( (array) ( $meta['examples'] ?? array() ) as $example ) {
					// What the example shows, a point a line, then the example
					$said = implode( '', array_map( static fn ( $key ): string => '<li>' . esc_html( Texts::t( (string) $key ) ) . '</li>', (array) ( $example['description'] ?? array() ) ) );
					$after .= sprintf( '<h2>%s</h2>%s<pre class="w4os-example">%s</pre>', esc_html( Texts::t( (string) ( $example['label'] ?? '' ) ) ), '' === $said ? '' : '<ul class="w4os-example-help">' . $said . '</ul>', esc_html( (string) ( $example['text'] ?? '' ) ) );
				}
				foreach ( (array) ( $meta['snippets'] ?? array() ) as $snippet ) {
					$after .= Fields::snippet( (string) ( $snippet['file'] ?? '' ), (string) ( $snippet['text'] ?? '' ) );
				}
			}
		}
		echo '<div class="w4os-columns"><div class="w4os-main">';
		printf( '<form method="post" class="w4os-settings" data-w4os-conditions="%s">', esc_attr( (string) wp_json_encode( $conditions ) ) );
		wp_nonce_field( 'w4os-settings-' . $page );
		echo '<input type="hidden" name="w4os_settings" value="1">';
		echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by Fields and OwnSettings
		$changeable && submit_button( $submit );
		echo '</form>' . $after . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by Fields
		'' === $side || print( '<aside class="postbox w4os-side"><ul>' . $side . '</ul></aside>' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above
		echo '</div>';
	}
}
