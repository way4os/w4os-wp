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
		$page      = Connection::get()->engine()->settingsPage( $group );
		$described = Fields::withPlaceholders( \W4OS\Views\Contract::partForm( $described, $part ), (array) ( $page['meta']['placeholders'] ?? array() ) );
		$described = Fields::withChoices( $described, (array) ( $page['meta']['choices'] ?? array() ) );

		return array(
			'described' => $described,
			// A page of this site is one whatever site the grid knows
			'view'      => FormView::of( $described, FormView::onSite( $described, (array) $page['values'], home_url( '/' ) ), Access::uuid(), Access::manager(), Access::level() ),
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
		// The pages put in place of the ones of WordPress, as the boxes of the form say
		if ( is_array( $_POST[ \W4OS\WP\Front\SitePages::OVERRIDES ] ?? null ) ) {
			\W4OS\WP\Front\SitePages::keep( array_map( 'sanitize_text_field', wp_unslash( $_POST[ \W4OS\WP\Front\SitePages::OVERRIDES ] ) ) );
		}
		$saved = Texts::t( 'settings_saved' );
		$mixed = count( $parts ) > 1;
		$wrong = false;
		// What each save leaves to do, as the engine says it (a restart), told after its message
		$reminders = array();
		foreach ( $parts as $part ) {
			if ( 'bridge' === $part['kind'] ) {
				BridgeSettings::save();
				continue;
			}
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
				// A locked setting is a change only when its padlock opened it: sent with its unlock
				$changes = array_diff_key( $form['view']->changes( $posted, (array) ( $form['meta']['locked'] ?? array() ) ), (array) ( $form['meta']['fixed'] ?? array() ) );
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
	 * The page: one form of all its parts with one button, each section of them (the groups of their forms) a tab under the title
	 * where the layout says so (`sections: tabs`), else one under another; then the lines of the files of the grid they need.
	 *
	 * @param list<array<string,mixed>> $parts
	 * @param string                    $title the title the page has already
	 */
	public static function render( string $page, array $parts, string $title = '', string $headings = '', array $names = array() ): void {
		$mixed      = count( $parts ) > 1;
		$top        = '';
		$hidden     = '';
		$panels     = array();
		$after      = '';
		$side       = '';
		$model      = '';
		$byHand     = false;
		$reasons    = array();
		$files      = array();
		$conditions = array();
		$changeable = false;
		$submit     = Texts::t( 'action_save_changes' );
		// The sections of a form, each a panel of the page under a key of its own
		$add = static function ( int $at, array $drawn, string $named ) use ( &$panels, &$hidden ): void {
			[ $more, $sections ] = $drawn;
			$hidden             .= $more;
			foreach ( $sections as $group => $section ) {
				$panels[ "s$at" . ( '' === (string) $group ? '' : '-' . sanitize_key( (string) $group ) ) ] = array(
					'label' => '' !== $section['label'] ? $section['label'] : $named,
					'html'  => $section['html'],
				);
			}
		};
		foreach ( array_values( $parts ) as $at => $part ) {
			if ( 'bridge' === $part['kind'] ) {
				$view = BridgeSettings::view();
				$add( $at, Fields::sections( $view, array(), array(), BridgeSettings::SCOPE ), '' );
				$conditions += Fields::conditions( $view, BridgeSettings::SCOPE );
				$changeable  = $changeable || $view->changeable;
				continue;
			}
			if ( 'site' === $part['kind'] ) {
				$view = OwnSettings::view( (string) $part['section'] );
				if ( null !== $view ) {
					if ( 'connection' === $part['section'] ) {
						ob_start();
						OwnSettings::check();
						$top .= (string) ob_get_clean();
					}
					$add( $at, Fields::sections( $view, array(), array( 'profile' => \W4OS\WP\Routes::profileUrl() ), 'site' ), isset( $part['label'] ) ? Texts::t( (string) $part['label'] ) : $title );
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
					$mixed || $top .= sprintf(
						'<div class="notice notice-info inline"><p>%s</p><p><a href="%s">%s</a></p></div>',
						\W4OS\Views\Notice::html( Texts::t( 'settings_need_api' ) ),
						esc_url( OwnSettings::url() ),
						esc_html( Texts::t( 'admin_connection_settings' ) )
					);
					continue;
				}
				$top .= sprintf( '<div class="notice notice-error inline"><p>%s</p></div>', esc_html( Texts::error( $e ) ) );
				continue;
			}
			if ( null === $form ) {
				$mixed || $top .= sprintf( '<div class="notice notice-warning inline"><p>%s</p></div>', esc_html( Texts::t( 'settings_not_described' ) ) );
				continue;
			}
			[ 'described' => $described, 'view' => $view, 'meta' => $meta ] = $form;
			if ( ! isset( $part['sections'] ) ) {
				// What the page is about, in a sentence; its detailed help beside the form, a point a line
				isset( $described['intro'] ) && '' !== (string) $described['intro'] && $top .= '<p class="w4os-intro">' . esc_html( Texts::t( (string) $described['intro'] ) ) . '</p>';
				foreach ( (array) $described['description'] as $key ) {
					$side .= '<li>' . esc_html( Texts::t( $key ) ) . '</li>';
				}
			}
			$service = (array) ( $meta['service'] ?? array() );
			$bases   = array(
				'site'    => home_url( '/' ),
				'helpers' => (string) ( $service['prefix'] ?? home_url( '/helpers/' ) ),
			);
			// A form with no groups of its own is one section, named as the part says, else by its own title
			$add( $at, Fields::sections( $view, (array) ( $meta['fixed'] ?? array() ), $bases, '', false, (array) ( $meta['locked'] ?? array() ) ), isset( $part['label'] ) ? Texts::t( (string) $part['label'] ) : ( '' !== (string) ( $described['title'] ?? '' ) ? Texts::t( (string) $described['title'] ) : $title ) );
			// What is set by hand in the files of the grid: the lines of the page's own example when it has one, else each file once
			$hand   = $view->byHand( (array) ( $meta['fixed'] ?? array() ) );
			$byHand = $byHand || array() !== $hand['files'];
			foreach ( $hand['reasons'] as $reason ) {
				$reasons[ md5( (string) wp_json_encode( $reason ) ) ] = $reason;
			}
			if ( array() === (array) ( $meta['snippets'] ?? array() ) ) {
				foreach ( $hand['files'] as $block ) {
					$files[ $block['file'] ] = ( isset( $files[ $block['file'] ] ) ? $files[ $block['file'] ] . "\n" : '' ) . $block['text'];
				}
			}
			$conditions += Fields::conditions( $view );
			$changeable  = $changeable || $view->changeable;
			$mixed || $submit = Texts::t( (string) $described['submit'] );
			if ( ! isset( $part['sections'] ) ) {
				foreach ( (array) ( $meta['examples'] ?? array() ) as $example ) {
					// What the example shows, a point a line, then the example
					$said   = implode( '', array_map( static fn ( $key ): string => '<li>' . esc_html( Texts::t( (string) $key ) ) . '</li>', (array) ( $example['description'] ?? array() ) ) );
					$after .= sprintf( '<h2>%s</h2>%s<pre class="w4os-example">%s</pre>', esc_html( Texts::t( (string) ( $example['label'] ?? '' ) ) ), '' === $said ? '' : '<ul class="w4os-example-help">' . $said . '</ul>', esc_html( (string) ( $example['text'] ?? '' ) ) );
				}
				foreach ( (array) ( $meta['snippets'] ?? array() ) as $snippet ) {
					$model .= Fields::snippet( (string) ( $snippet['file'] ?? '' ), (string) ( $snippet['text'] ?? '' ) );
				}
			}
		}
		foreach ( $files as $file => $text ) {
			$model .= Fields::snippet( (string) $file, $text );
		}
		// What the site cannot change here, said once beside the form, then the model of the config: without the engine API, where
		// to enable it; with it, why the engine cannot write them
		$byHand && $model = sprintf(
			'<p class="w4os-by-hand">%s</p>',
			'bundled' === Connection::get()->channel()
				? strtr( esc_html( Texts::t( 'settings_set_by_hand' ) ), array( '{link}' => sprintf( '<a href="%s">%s</a>', esc_url( OwnSettings::url() ), esc_html( Texts::t( 'admin_connection_settings' ) ) ) ) )
				: implode( '<br>', array_map( static fn ( $reason ): string => \W4OS\Views\Notice::html( Texts::notice( $reason ) ), array_values( $reasons ) ) )
		) . $model;
		$body = self::body( $panels, $headings, $names );
		echo '<div class="w4os-columns"><div class="w4os-main">';
		echo $top; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above
		printf( '<form method="post" class="w4os-settings" data-w4os-conditions="%s">', esc_attr( (string) wp_json_encode( $conditions ) ) );
		wp_nonce_field( 'w4os-settings-' . $page );
		echo '<input type="hidden" name="w4os_settings" value="1">';
		echo $hidden . $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by Fields and OwnSettings
		$changeable && submit_button( $submit );
		echo '</form>' . $after . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by Fields
		'' === $side . $model || print( '<aside class="w4os-side">' . ( '' === $side ? '' : '<ul>' . $side . '</ul>' ) . $model . '</aside>' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above
		echo '</div>';
	}

	/**
	 * The sections of a page in its one form: each under its title; as links under the tabs of the page, one section shown at
	 * a time, only where the layout of the engine asks for them (`links`); one alone has neither.
	 *
	 * @param array<string,array{label: string, html: string}> $panels by key
	 * @param string                                           $layout how the engine says the groups of a tab show
	 * @param list<string>                                     $names  the names the tab goes by: a group named so has no title
	 */
	public static function body( array $panels, string $layout, array $names = array() ): string {
		$several = count( $panels ) > 1;
		$linked  = $several && 'links' === $layout;
		$body    = $linked ? Fields::tabs( array_map( static fn ( array $panel ): string => $panel['label'], $panels ) ) : '';
		foreach ( $panels as $key => $panel ) {
			$body .= $linked ? '<div class="w4os-group" id="w4os-group-' . esc_attr( $key ) . '" data-w4os-group="' . esc_attr( $key ) . '">' : '';
			$several && ! $linked && '' !== $panel['label'] && ! in_array( $panel['label'], $names, true ) && $body .= '<h2 class="title">' . esc_html( $panel['label'] ) . '</h2>';
			$body .= $panel['html'] . ( $linked ? '</div>' : '' );
		}

		return $body;
	}
}
