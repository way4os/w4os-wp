<?php

namespace W4OS\WP\Admin;

use W4OS\Engine\Client\EngineException;
use W4OS\Views\FormView;
use W4OS\WP\Access;
use W4OS\WP\Connection;
use W4OS\WP\Notices;
use W4OS\WP\Texts;

/**
 * An item of a list of the engine (an avatar, a region, a simulator) as its contract describes it (x-form of the operation
 * that reads it): its fields by group, the ones the viewer may change as inputs, the others shown, saved through the engine.
 * Who changes what is the contract's (`access` of each field: the avatar itself, a manager from a level); the same form in
 * the admin and on the profile page.
 */
final class ItemPage {

	/**
	 * The form of an item for the viewer and the item itself; null when the engine describes none for the type.
	 *
	 * @return ?array{described: array<string,mixed>, view: FormView, item: array<string,mixed>}
	 * @throws EngineException when the item cannot be read
	 */
	public static function form( string $type, string $id ): ?array {
		$described = Connection::get()->contract()->itemOf( $type );
		if ( null === $described ) {
			return null;
		}
		$item = Connection::get()->engine()->item( $type, $id, ! empty( $described['scoped'] ) );

		return array(
			'described' => $described,
			'view'      => FormView::of( $described, $item, Access::uuid(), Access::manager(), Access::level() ),
			'item'      => $item,
		);
	}

	/** Whether the viewer may change something of the items of a type, or of one of them when it is given. */
	public static function changeable( string $type, ?string $id = null ): bool {
		try {
			if ( null === $id ) {
				return null !== Connection::get()->contract()->itemOf( $type ) && Access::manager();
			}
			$form = self::form( $type, $id );

			return null !== $form && $form['view']->changeable;
		} catch ( EngineException ) {
			return false;
		}
	}

	/**
	 * Saves what the form of an item posted (its nonce checked) and says what the engine said. True when it was posted.
	 */
	public static function save( string $type, string $id ): bool {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! isset( $_POST['w4os_item'] ) ) {
			return false;
		}
		check_admin_referer( 'w4os-item-' . $type . '-' . $id );
		try {
			$form = self::form( $type, $id );
			if ( null === $form || ! $form['view']->changeable ) {
				Notices::add( 'error', Texts::t( 'error_invalid_request' ) );

				return true;
			}
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each value is checked by the engine
			$changes = $form['view']->changes( Fields::posted( $form['view'], (array) ( $_POST[ Fields::POSTED ] ?? array() ) ) );
			if ( array() !== $changes ) {
				Connection::get()->engine()->call(
					'PATCH',
					'/' . rawurlencode( $type ) . '/' . rawurlencode( $id ),
					array(
						'type'       => $type,
						'id'         => $id,
						'attributes' => $changes,
					),
					array(),
					! empty( $form['described']['scoped'] )
				);
			}
			Notices::add( 'success', Texts::t( 'settings_saved' ) );
		} catch ( EngineException $e ) {
			Notices::add( 'error', Texts::error( $e ) );
		}

		return true;
	}

	/**
	 * The name of the page of an item: the one its list gives the items (`texts.item`, a key of the catalog), else the name of
	 * the item itself.
	 */
	public static function title( string $type, string $id ): string {
		$key = (string) ( Connection::get()->contract()->listOf( $type )['texts']['item'] ?? '' );
		if ( '' !== $key ) {
			return Texts::t( $key );
		}
		try {
			return (string) ( self::form( $type, $id )['item']['name'] ?? $id );
		} catch ( EngineException ) {
			return $id;
		}
	}

	/** The form of an item: its fields by group, its button when the viewer may change something. */
	public static function render( string $type, string $id, string $back = '', string $list = '' ): void {
		try {
			$form = self::form( $type, $id );
		} catch ( EngineException $e ) {
			printf( '<div class="notice notice-error inline"><p>%s</p></div>', esc_html( Texts::error( $e ) ) );

			return;
		}
		if ( null === $form ) {
			return;
		}
		$view = $form['view'];
		printf( '<form method="post" class="w4os-settings w4os-item" data-w4os-conditions="%s">', esc_attr( (string) wp_json_encode( Fields::conditions( $view ) ) ) );
		wp_nonce_field( 'w4os-item-' . $type . '-' . $id );
		echo '<input type="hidden" name="w4os_item" value="1">';
		echo Fields::table( $view, array(), array(), '', true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by Fields and ListHtml
		echo '<p class="submit">';
		// A plain button: the form is shown on the site too, where the admin's button function is not
		$view->changeable && printf( '<button type="submit" class="button button-primary wp-element-button">%s</button>', esc_html( Texts::t( 'action_save_changes' ) ) );
		// Back to the list it is of, named as its page
		'' === $back || printf( ' <a class="button" href="%s">%s</a>', esc_url( $back ), esc_html( $list ) );
		echo '</p></form>';
	}
}
