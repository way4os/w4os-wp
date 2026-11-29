<?php

namespace W4OS\WP\Front;

use W4OS\Engine\Client\EngineException;
use W4OS\WP\Access;
use W4OS\WP\Connection;
use W4OS\WP\Notices;
use W4OS\WP\Routes;
use W4OS\WP\Texts;
use W4OS\WP\Users\SignIn;

/**
 * The forms of the profile page: log in, make an avatar (with its first outfit), ask for a new password and choose it. Their words
 * are the engine's, which also does what they ask; the login form is WordPress's own.
 */
final class AccountForms {

	private const NONCE = 'w4os-account';

	/** The address of the profile page with more in its query. */
	private static function url( array $query = array() ): string {
		return add_query_arg( $query, Routes::profileUrl() );
	}

	/** The address a mail of the engine links to, `{token}` where it puts its token. */
	private static function tokenLink( string $parameter ): string {
		return self::url() . ( str_contains( self::url(), '?' ) ? '&' : '?' ) . $parameter . '={token}';
	}

	/**
	 * A row of a form: its label and its help beside its input.
	 *
	 * @param array<string,string> $attributes
	 */
	private static function row( string $name, string $label, string $type = 'text', array $attributes = array(), string $help = '', string $value = '' ): string {
		$more = '';
		foreach ( $attributes as $attribute => $given ) {
			$more .= ' ' . $attribute . '="' . esc_attr( $given ) . '"';
		}

		return sprintf(
			'<p class="w4os-field"><label for="w4os-%1$s">%2$s</label><span class="w4os-input"><input type="%3$s" id="w4os-%1$s" name="w4os[%1$s]" value="%4$s" required%5$s>%6$s</span></p>',
			esc_attr( $name ),
			esc_html( $label ),
			esc_attr( $type ),
			esc_attr( $value ),
			$more,
			'' === $help ? '' : '<small class="w4os-help">' . esc_html( $help ) . '</small>'
		);
	}

	/** A form of the page: its title, its text, its rows, its button. */
	private static function form( string $action, string $title, string $text, string $rows, string $button ): string {
		wp_enqueue_style( 'w4os', plugins_url( 'assets/w4os.css', W4OS_PLUGIN_FILE ), array(), W4OS_VERSION );

		return sprintf(
			'<form method="post" action="%s" class="w4os-account w4os-account-%s"><h2>%s</h2>%s%s<input type="hidden" name="w4os_account" value="%s">%s<p><button type="submit" class="wp-element-button">%s</button></p></form>',
			esc_url( self::url() ),
			esc_attr( $action ),
			esc_html( $title ),
			'' === $text ? '' : '<p>' . esc_html( $text ) . '</p>',
			wp_nonce_field( self::NONCE, '_wpnonce', true, false ),
			esc_attr( $action ),
			$rows,
			esc_html( $button )
		);
	}

	/** The login form of WordPress (an avatar name or email works in it), and the link to a new password. */
	public static function login(): string {
		wp_enqueue_style( 'w4os', plugins_url( 'assets/w4os.css', W4OS_PLUGIN_FILE ), array(), W4OS_VERSION );

		return '<div class="w4os-account w4os-account-login"><h2>' . esc_html( Texts::t( 'login_title' ) ) . '</h2>'
			. wp_login_form(
				array(
					'echo'           => false,
					'redirect'       => self::url(),
					'label_username' => Texts::t( 'login' ),
					'label_password' => Texts::t( 'password' ),
					'label_log_in'   => Texts::t( 'log_in' ),
				)
			)
			. '<p><a href="' . esc_url( self::url( array( 'w4os_forgot' => 1 ) ) ) . '">' . esc_html( Texts::t( 'forgot_title' ) ) . '</a></p></div>';
	}

	/** The form that makes an avatar: its name, its email (the user's own when signed in), its password, its first outfit. */
	public static function register(): string {
		$user  = wp_get_current_user();
		$rows  = self::row(
			'first_name',
			Texts::t( 'first_name' ),
			'text',
			array(
				'maxlength'    => '32',
				'pattern'      => '[A-Za-z][A-Za-z0-9]*',
				'autocomplete' => 'given-name',
			),
			Texts::t( 'first_name_help' )
		);
		$rows .= self::row(
			'last_name',
			Texts::t( 'last_name' ),
			'text',
			array(
				'maxlength'    => '32',
				'pattern'      => '[A-Za-z][A-Za-z0-9]*',
				'autocomplete' => 'family-name',
			),
			Texts::t( 'last_name_help' )
		);
		$rows .= $user->exists() ? '' : self::row( 'email', Texts::t( 'email' ), 'email', array( 'autocomplete' => 'email' ) );
		$rows .= self::row( 'password', Texts::t( 'password' ), 'password', array( 'autocomplete' => 'new-password' ), Texts::t( 'password_help' ) );
		$rows .= self::row( 'password_confirm', Texts::t( 'password_confirm' ), 'password', array( 'autocomplete' => 'new-password' ) );
		$rows .= self::models();
		$terms = (int) get_option( 'w4os_tos_page_id', 0 );
		if ( $terms > 0 && 'publish' === get_post_status( $terms ) ) {
			$link  = '<a href="' . esc_url( (string) get_permalink( $terms ) ) . '" target="_blank">' . esc_html( get_the_title( $terms ) ) . '</a>';
			$rows .= '<p class="w4os-field w4os-terms"><label><input type="checkbox" name="w4os[terms]" value="1" required> ' . sprintf( esc_html( Texts::t( 'terms_agree' ) ), $link ) . '</label></p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}

		return self::form( 'register', Texts::t( 'register_title' ), Texts::t( 'register_text' ), $rows, Texts::t( 'register_button' ) );
	}

	/** The avatar models of the grid to pick the first outfit from, as pictures; nothing when it has none. */
	private static function models(): string {
		try {
			$models = Connection::get()->engine()->models();
		} catch ( EngineException ) {
			return '';
		}
		if ( array() === $models ) {
			return '';
		}
		$chosen = (string) ( $models[ array_rand( $models ) ]['name'] ?? '' );
		$html   = '<fieldset class="w4os-field w4os-models-field"><legend>' . esc_html( Texts::t( 'model' ) ) . '</legend><small class="w4os-help">' . esc_html( Texts::t( 'model_help' ) ) . '</small><ul class="w4os-models">';
		foreach ( $models as $model ) {
			$name    = (string) ( $model['name'] ?? '' );
			$picture = (string) ( $model['image'] ?? '' ) ?: ( isset( $model['picture'] ) && '' !== (string) $model['picture'] ? Connection::get()->engine()->assetUrl( (string) $model['picture'] ) : '' );
			$html   .= sprintf(
				'<li><label class="w4os-model"><input type="radio" name="w4os[model]" value="%s"%s><figure>%s<figcaption>%s</figcaption></figure></label></li>',
				esc_attr( $name ),
				checked( $name, $chosen, false ),
				'' === $picture ? '' : '<img class="w4os-model-picture" src="' . esc_url( $picture ) . '" alt="" loading="lazy" width="256" height="256">',
				esc_html( (string) ( $model['label'] ?? $name ) )
			);
		}

		return $html . '</ul></fieldset>';
	}

	/** The form that asks for a link to a new password. */
	public static function forgot(): string {
		return self::form( 'forgot', Texts::t( 'forgot_title' ), Texts::t( 'forgot_text' ), self::row( 'login', Texts::t( 'login' ) ), Texts::t( 'forgot_button' ) );
	}

	/** The form that chooses a new password, from the link of the mail. */
	public static function reset( string $token ): string {
		$rows  = '<input type="hidden" name="w4os[token]" value="' . esc_attr( $token ) . '">';
		$rows .= self::row( 'password', Texts::t( 'new_password' ), 'password', array( 'autocomplete' => 'new-password' ), Texts::t( 'password_help' ) );
		$rows .= self::row( 'password_confirm', Texts::t( 'password_confirm' ), 'password', array( 'autocomplete' => 'new-password' ) );

		return self::form( 'reset', Texts::t( 'reset_title' ), Texts::t( 'reset_text' ), $rows, Texts::t( 'reset_button' ) );
	}

	/** The link of a confirmation mail followed: the avatar is made, the visitor told so. */
	public static function confirm( string $token ): void {
		try {
			$avatar = Connection::get()->engine()->confirmEmail( $token );
			Notices::add( 'success', Texts::t( 'confirmed', array( (string) ( $avatar['name'] ?? '' ) ) ) );
		} catch ( EngineException $e ) {
			Notices::add( 'error', Texts::error( $e ) );
		}
		self::back();
	}

	/** Comes back to the profile page with what was said. */
	private static function back( array $query = array() ): never {
		Notices::keep();
		wp_safe_redirect( self::url( $query ) );
		exit;
	}

	/** A form of the page posted (its nonce checked). */
	public static function post( string $action ): void {
		if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['_wpnonce'] ) ), self::NONCE ) ) {
			Notices::add( 'error', Texts::t( 'error_invalid_request' ) );
			self::back();
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- a password is taken as typed, the rest is cleaned below
		$posted = (array) wp_unslash( $_POST['w4os'] ?? array() );
		$text   = static fn ( string $name ): string => sanitize_text_field( (string) ( $posted[ $name ] ?? '' ) );
		$engine = Connection::get()->engine();
		try {
			if ( 'register' === $action ) {
				self::made( $posted, $text );
			} elseif ( 'forgot' === $action ) {
				$sends  = Connection::get()->sendsMail();
				$notice = $engine->requestPasswordReset( $text( 'login' ), self::tokenLink( 'w4os_reset' ), $sends );
				Notices::add( 'info', ! $sends ? Texts::t( 'forgot_test' ) : ( null === $notice ? Texts::t( 'forgot_sent' ) : Texts::notice( $notice ) ) );
			} elseif ( 'reset' === $action ) {
				self::samePassword( $posted );
				$engine->resetPassword( $text( 'token' ), (string) $posted['password'] );
				Notices::add( 'success', Texts::t( 'reset_done' ) );
			}
		} catch ( EngineException $e ) {
			Notices::add( 'error', Texts::error( $e ) );
			'reset' === $action && self::back( array( 'w4os_reset' => $text( 'token' ) ) );
		} catch ( \InvalidArgumentException $e ) {
			Notices::add( 'error', $e->getMessage() );
			'reset' === $action && self::back( array( 'w4os_reset' => $text( 'token' ) ) );
		}
		self::back();
	}

	/**
	 * Makes the avatar of the form: a user signed in gets it at once, with the email of its account; a visitor confirms its email
	 * by the link the engine mails, where registration is open.
	 *
	 * @param array<string,mixed>      $posted
	 * @param \Closure(string): string $text
	 */
	private static function made( array $posted, \Closure $text ): void {
		$user = wp_get_current_user();
		if ( ! $user->exists() && ! get_option( 'users_can_register' ) ) {
			throw new \InvalidArgumentException( esc_html( Texts::t( 'error_invalid_request' ) ) );
		}
		if ( $user->exists() && null !== Access::uuid() ) {
			throw new \InvalidArgumentException( esc_html( Texts::t( 'error_invalid_request' ) ) );
		}
		self::samePassword( $posted );
		$attributes = array(
			'firstName' => $text( 'first_name' ),
			'lastName'  => $text( 'last_name' ),
			'email'     => $user->exists() ? (string) $user->user_email : sanitize_email( (string) ( $posted['email'] ?? '' ) ),
			'password'  => (string) $posted['password'],
			'model'     => $text( 'model' ),
		);
		if ( '' === $attributes['firstName'] || '' === $attributes['lastName'] || '' === $attributes['email'] ) {
			throw new \InvalidArgumentException( esc_html( Texts::t( 'error_required' ) ) );
		}
		$sends              = Connection::get()->sendsMail();
		$attributes        += $user->exists() ? array( 'active' => true ) : array(
			'confirmEmail' => true,
			'link'         => self::tokenLink( 'w4os_confirm' ),
		) + ( $sends ? array() : array( 'send' => false ) );
		[ $avatar, $meta ]  = Connection::get()->engine()->createAvatar( $attributes );
		$name               = (string) ( $avatar['name'] ?? trim( $attributes['firstName'] . ' ' . $attributes['lastName'] ) );
		if ( $user->exists() ) {
			SignIn::link( (int) $user->ID, $avatar );
			Notices::add( 'success', Texts::t( 'registered', array( $name ) ) );
		} elseif ( ! $sends && isset( $meta['confirmation']['link'] ) ) {
			// A test site: no mail, the link of the confirmation shown
			Notices::add( 'info', sprintf( esc_html( Texts::t( 'registered_test' ) ), esc_html( $name ), '<a href="' . esc_url( (string) $meta['confirmation']['link'] ) . '">' . esc_html( (string) $meta['confirmation']['link'] ) . '</a>' ), true );
		} elseif ( is_array( $meta['notice'] ?? null ) && isset( $meta['notice']['code'] ) ) {
			Notices::add( 'info', Texts::notice( $meta['notice'] ) );
		} else {
			Notices::add( 'sent' === ( $meta['emailConfirmation'] ?? '' ) ? 'info' : 'warning', Texts::t( 'sent' === ( $meta['emailConfirmation'] ?? '' ) ? 'registered_confirm' : 'registered_not_sent', array( $name ) ) );
		}
	}

	/** @param array<string,mixed> $posted */
	private static function samePassword( array $posted ): void {
		if ( '' === (string) ( $posted['password'] ?? '' ) ) {
			throw new \InvalidArgumentException( esc_html( Texts::t( 'error_required' ) ) );
		}
		if ( (string) $posted['password'] !== (string) ( $posted['password_confirm'] ?? '' ) ) {
			throw new \InvalidArgumentException( esc_html( Texts::t( 'error_password_match' ) ) );
		}
	}
}
