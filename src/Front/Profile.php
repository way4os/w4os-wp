<?php

namespace W4OS\WP\Front;

use W4OS\Engine\Client\EngineException;
use W4OS\WP\Access;
use W4OS\WP\Admin\ItemPage;
use W4OS\WP\Connection;
use W4OS\WP\Notices;
use W4OS\WP\Routes;
use W4OS\WP\Texts;
use W4OS\WP\Users\Links;
use W4OS\WP\Users\Viewer;

/**
 * The profile page, as w4os 2.x has it (its slug kept): `/profile/First.Last` shows the profile of an avatar; `/profile` the
 * visitor's own, the form that makes its avatar when it has none, or the login form. The profile is the page the engine gives
 * as data (its banner, its sections): the sections are tabs of the page, plain links that show one section at a time, and what
 * each holds is drawn by the shared ProfileHtml. The avatar is made, confirmed and given a new password by the engine.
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
		// The translations of the profile page, each at its own address
		$paths = array();
		$page  = get_page_by_path( $slug );
		foreach ( null === $page ? array() : \W4OS\WP\Languages::codes() as $code ) {
			$translation = \W4OS\WP\Languages::in( (int) $page->ID, $code );
			$path        = $translation > 0 && $translation !== (int) $page->ID ? trim( (string) wp_parse_url( (string) get_permalink( $translation ), PHP_URL_PATH ), '/' ) : '';
			if ( '' !== $path ) {
				$paths[] = $path;
				add_rewrite_rule( '^' . preg_quote( $path, '/' ) . '/([^/]+)/?$', 'index.php?page_id=' . $translation . '&' . self::QUERY_VAR . '=$matches[1]', 'top' );
			}
		}
		$signature = W4OS_VERSION . '|' . $slug . '|' . implode( ',', $paths );
		if ( get_option( 'w4os_rewrite_version' ) !== $signature ) {
			flush_rewrite_rules( false );
			update_option( 'w4os_rewrite_version', $signature );
		}
	}

	/** Whether the page shown is the profile page. */
	public static function is(): bool {
		if ( ! is_page() ) {
			return false;
		}
		$shown = (int) get_queried_object_id();
		if ( get_post_field( 'post_name', $shown ) === Routes::profileSlug() ) {
			return true;
		}
		// A translation of the profile page is the profile page too
		$page = get_page_by_path( Routes::profileSlug() );

		return null !== $page && \W4OS\WP\Languages::in( $shown, \W4OS\WP\Languages::of( (int) $page->ID ) ) === (int) $page->ID;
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
	 * What the profile page shows, one thing at a time: the profile asked; for a user signed in, the profile of its avatar, or
	 * the form that makes it when it has none; for a visitor, the form the address asks (a new password, a confirmation, the
	 * registration, with a link back to the login), else the login alone, with a link to the registration.
	 *
	 * @param array<string,mixed> $args the options of the block (title, level)
	 */
	public static function render( array $args = array() ): string {
		$name = (string) ( $args['name'] ?? '' ) ?: self::asked();
		$own = (string) ( Viewer::avatar()['name'] ?? '' );
		// Its own avatar, changed by who it is: the form of the item as the contract gives it to them
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a form is shown
		if ( '' === $name && '' !== $own && isset( $_GET[ self::EDIT ] ) && null !== Access::uuid() && ItemPage::changeable( 'avatars', null, ItemPage::MINE ) ) {
			return self::edit( (string) Access::uuid() );
		}
		// A form made for who has an avatar (another avatar), when the address asks it; the page of a link of a mail (a
		// confirmation, a new password) whoever follows it, signed in or not
		$asked = AccountForms::asked();
		if ( '' === $name && null !== $asked && ( AccountForms::linked( $asked ) || ( '' !== $own && AccountForms::offers( $asked ) ) ) ) {
			return AccountForms::render( $asked );
		}
		$name = '' === $name ? $own : $name;
		if ( '' !== $name ) {
			$mine = '' !== $own && 0 === strcasecmp( $own, $name ) && ItemPage::changeable( 'avatars', null, ItemPage::MINE ) && ItemPage::changeable( 'avatars', (string) Access::uuid() );

			$links = $mine ? '<a href="' . esc_url( add_query_arg( self::EDIT, 1, Routes::profileUrl() ) ) . '">' . esc_html( Texts::t( (string) ItemPage::page( 'avatars', ItemPage::MINE )['label'] ) ) . '</a>' : '';
			// An avatar signed in alone leaves from its own profile, in the words of WordPress
			if ( '' !== $own && 0 === strcasecmp( $own, $name ) && Viewer::alone() ) {
				$links .= ( '' === $links ? '' : ' · ' ) . '<a href="' . esc_url( add_query_arg( self::LEAVE, wp_create_nonce( self::LEAVE ), Routes::profileUrl() ) ) . '">' . esc_html__( 'Log out' ) . '</a>'; // phpcs:ignore WordPress.WP.I18n.MissingArgDomain -- the words of WordPress
			}

			$mine = '' !== $own && 0 === strcasecmp( $own, $name );

			return self::page( $name ) . ( '' === $links ? '' : '<p class="w4os-account-link">' . $links . '</p>' ) . ( $mine ? self::owned() : '' );
		}
		// Signed in without an avatar: the form that makes one
		if ( is_user_logged_in() ) {
			return AccountForms::render( 'register' );
		}
		$form = AccountForms::asked();
		// The registration, while the grid takes new avatars; else the login
		if ( 'register' === $form && ! AccountForms::open() ) {
			$form = null;
		}

		return null === $form ? AccountForms::login() : AccountForms::render( $form );
	}

	/** The parameter of the profile page that makes an avatar of the user its default. */
	public const PREFER = 'w4os_default';

	/**
	 * What a user of the site sees of its avatars under its own profile: their list when it owns several, its default marked,
	 * the others with the link that makes them so; and the link to the form of another avatar, when the grid offers it.
	 */
	private static function owned(): string {
		$html  = '';
		$uuids = is_user_logged_in() ? Links::of( get_current_user_id() ) : array();
		if ( count( $uuids ) > 1 ) {
			$html .= '<h3>' . esc_html__( 'Your avatars', 'w4os' ) . '</h3><ul class="w4os-own-avatars">';
			foreach ( $uuids as $at => $uuid ) {
				$avatar = Viewer::read( $uuid );
				if ( null === $avatar ) {
					continue;
				}
				$html .= '<li><a href="' . esc_url( Routes::profileUrl( (string) $avatar['name'] ) ) . '">' . esc_html( (string) $avatar['name'] ) . '</a> '
					. ( 0 === $at ? '<em>' . esc_html__( 'Default', 'w4os' ) . '</em>' : '<a href="' . esc_url( wp_nonce_url( add_query_arg( self::PREFER, $uuid, Routes::profileUrl() ), self::PREFER ) ) . '">' . esc_html__( 'Make default', 'w4os' ) . '</a>' ) . '</li>';
			}
			$html .= '</ul>';
		}
		if ( AccountForms::offers( 'another' ) ) {
			$html .= '<p class="w4os-account-link"><a href="' . esc_url( AccountForms::pageOf( 'another' ) ) . '">' . esc_html( Texts::t( (string) AccountForms::described( 'another' )['title'] ) ) . '</a></p>';
		}

		return $html;
	}

	/** The parameter of the profile page that closes the session of an avatar signed in alone. */
	public const LEAVE = 'w4os_leave';

	/** The parameter of the profile page that opens the form of one's own avatar. */
	public const EDIT = 'w4os_edit';

	/** The form of an avatar on the profile page, for who it is. */
	private static function edit( string $uuid ): string {
		wp_enqueue_style( 'w4os', plugins_url( 'assets/w4os.css', W4OS_PLUGIN_FILE ), array(), Routes::version( 'assets/w4os.css' ) );
		// Its groups one at a time, by their tabs
		wp_enqueue_script( 'w4os-groups', plugins_url( 'assets/groups.js', W4OS_PLUGIN_FILE ), array(), Routes::version( 'assets/groups.js' ), true );
		ob_start();
		ItemPage::render( 'avatars', $uuid, ItemPage::MINE );

		return '<div class="w4os-account w4os-account-edit">' . ob_get_clean() . '</div>';
	}

	/** The name of the section of a profile the address asks. */
	public const SECTION = 'section';

	/**
	 * The page of the profile of an avatar: its banner, the tabs of its sections, the section the address asks (else the one
	 * the engine opens on).
	 */
	public static function page( string $name ): string {
		$options = array(
			't'        => Texts::t( ... ),
			'language' => Texts::language(),
			'picture'  => static fn ( ?string $picture, ?string $none, string $of ): string => \W4OS\Views\Picture::tag( null === $picture ? null : Routes::picturesUrl() . '/' . rawurlencode( $picture ) . '.jpg', Routes::silhouetteUrl( $none ), 'profile-photo', 256 ),
			'profile'  => static fn ( string $other ): ?string => Routes::profileUrl( $other ),
		);
		Shortcodes::enqueue( 'profile', false );
		try {
			// The engine takes a name as First.Last
			$document = Connection::get()->engine()->call( 'GET', '/avatars/' . rawurlencode( str_replace( ' ', '.', trim( $name ) ) ) . '/profile' );
		} catch ( EngineException $e ) {
			// An avatar that has no page; any other failure says what it is
			return '<div class="w4os-block w4os-block-profile">' . ( 404 === $e->status ? \W4OS\Views\ProfileHtml::missing( $options ) : '<p class="profile-none">' . esc_html( Texts::error( $e ) ) . '</p>' ) . '</div>';
		}
		$page = (array) ( $document['data']['attributes'] ?? array() );
		if ( empty( $page['published'] ) ) {
			return '<div class="w4os-block w4os-block-profile">' . \W4OS\Views\ProfileHtml::banner( $page, $options ) . \W4OS\Views\ProfileHtml::unpublished( $options ) . '</div>';
		}
		$sections = array_column( (array) ( $page['sections'] ?? array() ), null, 'name' );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a section is read
		$open = \W4OS\Views\ProfileHtml::opened( $page, isset( $_GET[ self::SECTION ] ) ? sanitize_key( wp_unslash( $_GET[ self::SECTION ] ) ) : '' );
		// Its sections as tabs and the one open, drawn by the views as on every site
		$html = \W4OS\Views\ProfileHtml::banner( $page, $options ) . \W4OS\Views\ProfileHtml::tabs( $page, $open, Routes::profileUrl( (string) ( $page['name'] ?? $name ) ), $options );
		$html .= isset( $sections[ $open ] ) ? '<section class="profile-section profile-section-' . esc_attr( $open ) . '">' . \W4OS\Views\ProfileHtml::section( (array) $sections[ $open ], $options ) . '</section>' : '';

		return '<div class="w4os-block w4os-block-profile">' . $html . '</div>';
	}

	/** What a form of the profile page posted, or the link of a mail followed: done, then back to the page with what was said. */
	public static function act(): void {
		if ( ! Connection::get()->configured() ) {
			return;
		}
		// A visitor on the profile page, when the login or the registration is on a page of its own: sent there
		if ( 'GET' === ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) && self::is() && ! Viewer::signedIn() && '' === self::asked() ) {
			$form = AccountForms::asked() ?? 'signIn';
			if ( in_array( $form, array( 'signIn', 'register' ), true ) && AccountForms::elsewhere( $form ) ) {
				wp_safe_redirect( AccountForms::pageOf( $form ) );
				exit;
			}
		}
		// A user makes another of its avatars its default (asked with its nonce), then its profile
		if ( isset( $_GET[ self::PREFER ] ) && is_user_logged_in() && false !== wp_verify_nonce( sanitize_key( wp_unslash( $_GET['_wpnonce'] ?? '' ) ), self::PREFER ) ) {
			Links::prefer( get_current_user_id(), sanitize_text_field( wp_unslash( $_GET[ self::PREFER ] ) ) );
			Viewer::reset();
			wp_safe_redirect( Routes::profileUrl() );
			exit;
		}
		// An avatar signed in alone leaves: its session closed (asked with its nonce), then the page again
		if ( isset( $_GET[ self::LEAVE ] ) && Viewer::alone() && false !== wp_verify_nonce( sanitize_key( wp_unslash( $_GET[ self::LEAVE ] ) ), self::LEAVE ) ) {
			Viewer::end();
			wp_safe_redirect( Routes::profileUrl() );
			exit;
		}
		// A page made for one avatar is never kept by a cache
		Viewer::alone() && nocache_headers();
		// The form of one's own avatar posted: saved through the engine, then the profile again with what it said
		if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) && isset( $_POST['w4os_item'] ) && null !== Access::uuid() && self::is() ) {
			ItemPage::save( 'avatars', (string) Access::uuid(), ItemPage::MINE );
			Notices::keep();
			$after = (string) ( ItemPage::page( 'avatars', ItemPage::MINE )['after'] ?? '' );
			wp_safe_redirect( 'stay' === $after ? add_query_arg( self::EDIT, 1, Routes::profileUrl() ) : Routes::profileUrl() );
			exit;
		}
		if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) && isset( $_POST['w4os_account'] ) ) {
			AccountForms::post( sanitize_key( wp_unslash( $_POST['w4os_account'] ) ) );
		}
	}
}
