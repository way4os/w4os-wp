<?php

namespace W4OS\WP\Front;

use W4OS\Bridge\EngineException;
use W4OS\WP\Access;
use W4OS\WP\Connection;
use W4OS\WP\Notices;
use W4OS\WP\Routes;
use W4OS\WP\Texts;
use W4OS\WP\Users\SignIn;

/**
 * The profile page, as w4os 2.x has it (its slug kept): `/profile/First.Last` shows the profile of an avatar; `/profile` the
 * visitor's own, the form that makes its avatar when it has none, or the login form. The profile is the block of the helpers; the
 * avatar is made, confirmed and given a new password by the engine.
 */
final class Profile {

	public const QUERY_VAR = 'w4os_profile';

	public static function register(): void {
		add_action( 'init', array( self::class, 'rewrite' ), 20 );
		add_filter( 'query_vars', static fn ( array $vars ) => array( ...$vars, self::QUERY_VAR ) );
		add_action( 'template_redirect', array( self::class, 'act' ) );
		add_filter( 'the_content', array( self::class, 'content' ), 20 );
		add_filter( 'the_content', array( self::class, 'notices' ), 5 );
		add_filter( 'body_class', static fn ( array $classes ) => self::is() ? array( ...$classes, 'w4os-profile-page' ) : $classes );
	}

	/** The rule of the address of a profile under the profile page; the rules written again when it changes. */
	public static function rewrite(): void {
		$slug = Routes::profileSlug();
		add_rewrite_rule( '^(?:[a-z]{2}/)?' . preg_quote( $slug, '/' ) . '/([^/]+)/?$', 'index.php?pagename=' . $slug . '&' . self::QUERY_VAR . '=$matches[1]', 'top' );
		$signature = W4OS_VERSION . '|' . $slug;
		if ( get_option( 'w4os_rewrite_version' ) !== $signature ) {
			flush_rewrite_rules( false );
			update_option( 'w4os_rewrite_version', $signature );
		}
	}

	/** Whether the page shown is the profile page. */
	public static function is(): bool {
		return is_page() && get_post_field( 'post_name', get_queried_object_id() ) === Routes::profileSlug();
	}

	/** The name of the avatar the address asks (First Last), empty for none. */
	public static function asked(): string {
		return trim( str_replace( array( '.', '+', '_' ), ' ', sanitize_text_field( rawurldecode( (string) get_query_var( self::QUERY_VAR ) ) ) ) );
	}

	/** The notices of the plugin above the content of the page, whatever the theme. */
	public static function notices( string $content ): string {
		if ( ! is_singular() || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}
		Notices::restore();

		return Notices::html() . $content;
	}

	/** The profile in the profile page, when its content does not place it itself (the shortcode or the block). */
	public static function content( string $content ): string {
		if ( ! self::is() || ! in_the_loop() || ! is_main_query() || has_shortcode( $content, 'avatar-profile' ) || str_contains( $content, 'w4os-block-profile' ) || str_contains( $content, 'w4os-account' ) ) {
			return $content;
		}

		return $content . self::render();
	}

	/**
	 * What the profile page shows: the profile asked; else the visitor's own, the form that makes its avatar, or the login form.
	 *
	 * @param array<string,mixed> $args the options of the block (title, level)
	 */
	public static function render( array $args = array() ): string {
		$name = (string) ( $args['name'] ?? '' ) ?: self::asked();
		if ( '' === $name && is_user_logged_in() ) {
			$name = (string) get_user_meta( get_current_user_id(), 'w4os_avatarname', true );
		}
		if ( '' !== $name ) {
			// The helpers take a name as First.Last
			return Shortcodes::block( 'profile', array( 'name' => str_replace( ' ', '.', trim( $name ) ) ) + $args );
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- which form to show
		if ( isset( $_GET['w4os_reset'] ) ) {
			return AccountForms::reset( sanitize_text_field( wp_unslash( $_GET['w4os_reset'] ) ) );
		}
		if ( isset( $_GET['w4os_forgot'] ) ) {
			return AccountForms::forgot();
		}
		// phpcs:enable
		if ( is_user_logged_in() ) {
			return AccountForms::register();
		}

		return AccountForms::login() . ( get_option( 'users_can_register' ) ? AccountForms::register() : '' );
	}

	/** What a form of the profile page posted, or the link of a mail followed: done, then back to the page with what was said. */
	public static function act(): void {
		if ( ! Connection::get()->configured() ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the token of a mail is its own proof
		$confirm = isset( $_GET['w4os_confirm'] ) ? sanitize_text_field( wp_unslash( $_GET['w4os_confirm'] ) ) : '';
		if ( '' !== $confirm ) {
			AccountForms::confirm( $confirm );
		}
		if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) && isset( $_POST['w4os_account'] ) ) {
			AccountForms::post( sanitize_key( wp_unslash( $_POST['w4os_account'] ) ) );
		}
	}
}
