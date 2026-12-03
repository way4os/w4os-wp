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

	/** The page of the managers of an item, opened from its row. */
	public const EDIT = 'edit';

	/** The page of one's own item, opened from its profile. */
	public const MINE = 'mine';

	/**
	 * A page of the items of a type as their list describes it (`pages` of the list): the label of its entry, its title, who
	 * reaches it, where a save leads (`after`) and its way back (`back`). Null when the list has none of that name.
	 *
	 * @return ?array<string,mixed>
	 */
	public static function page( string $type, string $name ): ?array {
		$page = Connection::get()->contract()->listOf( $type )['pages'][ $name ] ?? null;

		return is_array( $page ) ? $page : null;
	}

	/**
	 * The address a word of a page of an item names: the list of the item (where one came from: its filters are in the address
	 * of the item), its profile, else the page itself.
	 */
	public static function address( string $to ): string {
		return match ( $to ) {
			'list', 'back' => remove_query_arg( array( 'item', 'settings-updated' ) ),
			'profile' => \W4OS\WP\Routes::profileUrl(),
			default   => remove_query_arg( 'settings-updated' ),
		};
	}

	/** Whether the viewer reaches a page of the items of a type, or may change something of one of them when it is given. */
	public static function changeable( string $type, ?string $id = null, string $name = self::EDIT ): bool {
		try {
			if ( null === $id ) {
				$page = self::page( $type, $name );

				return null !== $page && null !== Connection::get()->contract()->itemOf( $type ) && Access::allows( (array) $page['access'], ! empty( $page['own'] ) );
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
	public static function save( string $type, string $id, string $name = self::EDIT ): bool {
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
			$said = array();
			if ( array() !== $changes ) {
				// What the page adds to its changes: a new email of one's own waits for its confirmation, where the site confirms emails
				$changes = \W4OS\Views\AccountForm::itemSends(
					(array) self::page( $type, $name ),
					$changes,
					array(
						'link'    => static fn ( string $form ): string => \W4OS\WP\Front\AccountForms::tokenLink( $form ),
						'sends'   => Connection::get()->sendsMail(),
						'confirm' => Connection::get()->confirmsEmail(),
					)
				);
				$said    = Connection::get()->engine()->call(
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
			// A new email waits for its link to be followed (shown on a site that mails nothing)
			if ( isset( $changes['confirmEmail'] ) ) {
				$link = (string) ( $said['meta']['confirmation']['link'] ?? '' );
				$mail = esc_html( (string) ( $changes['email'] ?? '' ) );
				'' === $link
					? Notices::add( 'success', sprintf( esc_html( Texts::t( 'email_pending' ) ), $mail ), true )
					: Notices::add( 'success', sprintf( esc_html( Texts::t( 'email_pending_test' ) ), $mail, '<a href="' . esc_url( $link ) . '">' . esc_html( $link ) . '</a>' ), true );

				return true;
			}
			Notices::add( 'success', Texts::t( 'settings_saved' ) );
		} catch ( EngineException $e ) {
			Notices::add( 'error', Texts::error( $e ) );
		}

		return true;
	}

	/** The name of the page of an item: the title its list gives that page (a key of the catalog), else the name of the item itself. */
	public static function title( string $type, string $id, string $name = self::EDIT ): string {
		$key = (string) ( self::page( $type, $name )['title'] ?? '' );
		if ( '' !== $key ) {
			return Texts::t( $key );
		}
		return self::name( $type, $id );
	}

	/** The title of the page of an item: what it is edited as (the title its list gives that page), then its own name. */
	public static function heading( string $type, string $item, string $name = self::EDIT ): string {
		$key = (string) ( self::page( $type, $name )['title'] ?? '' );

		return '' === $key ? Texts::t( 'edit_title', array( $item ) ) : Texts::t( 'edit_title', array( Texts::t( $key ) ) ) . ' ' . $item;
	}

	/** The own name of an item, else its id. */
	public static function name( string $type, string $id ): string {
		static $names = array();
		try {
			return $names[ "$type/$id" ] ??= (string) ( self::form( $type, $id )['item']['name'] ?? $id );
		} catch ( EngineException ) {
			return $id;
		}
	}

	/** The form of an item: its fields by group, its button when the viewer may change something. */
	public static function render( string $type, string $id, string $name = self::EDIT ): void {
		$way = (array) ( self::page( $type, $name )['back'] ?? array() );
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
		// The way back the page has, named as it says
		isset( $way['to'] ) && printf( ' <a class="button w4os-back" href="%s">%s</a>', esc_url( self::address( (string) $way['to'] ) ), Icons::label( 'chevron-left', Texts::t( (string) ( $way['label'] ?? '' ) ) ) );
		echo '</p></form>';
	}
}
