<?php

namespace W4OS\WP\Front;

use W4OS\Engine\Client\EngineException;
use W4OS\Views\AccountForm;
use W4OS\Views\FormView;
use W4OS\WP\Access;
use W4OS\WP\Admin\Fields;
use W4OS\WP\Connection;
use W4OS\WP\Notices;
use W4OS\WP\Routes;
use W4OS\WP\Texts;
use W4OS\WP\Users\SignIn;

/**
 * The forms a visitor fills for their own account (make an avatar, ask for a new password, choose it, confirm an email), as the
 * contract of the engine describes them (`x-account`): drawn by the one form renderer, sent to the operation each names, the
 * visitor told what the form says for the outcome. The site's part only: the page each form is on, its terms page, the address
 * a mail links to, whether it mails, and the WordPress account of the avatar. The login form is WordPress's own.
 */
final class AccountForms {

	private const NONCE = 'w4os-account';

	/** The parameter of the profile page that shows each form a mail links to, or a link of the page opens. */
	private const PAGES = array(
		'confirm'  => 'w4os_confirm',
		'reset'    => 'w4os_reset',
		'forgot'   => 'w4os_forgot',
		'register' => 'w4os_register',
		'resend'   => 'w4os_resend',
		'another'  => 'w4os_another',
	);

	/** Whether a form is the page of a link of a mail: what it needs comes with its address (a token). */
	public static function linked( string $name ): bool {
		$form = self::described( $name );

		return null !== $form && array() !== AccountForm::fromQuery( $form );
	}

	/** Whether the visitor is offered a form made for who has an avatar (another avatar), as the contract and the grid say. */
	public static function offers( string $name ): bool {
		$form = self::described( $name );

		return null !== $form && 'avatar' === ( $form['for'] ?? '' ) && AccountForm::shows( $form, null !== Access::uuid(), self::avatars() );
	}

	/** The email the site answers for as the visitor's own: the one of its account, else the one of its avatar. */
	private static function email(): string {
		$user = wp_get_current_user();

		return $user->exists() ? (string) $user->user_email : (string) ( \W4OS\WP\Users\Viewer::avatar()['email'] ?? '' );
	}

	/** The address of the profile page with more in its query. */
	private static function url( array $query = array() ): string {
		return add_query_arg( $query, Routes::profileUrl() );
	}

	/** The address of the page of the site itself that shows a form (its profile page with the parameter of the form). */
	public static function own( string $name ): string {
		if ( 'forgot' === $name ) {
			$set = self::announced( 'passwordPage' );
			if ( '' !== $set ) {
				return \W4OS\WP\Languages::url( $set );
			}
		}

		return self::url( array( self::PAGES[ $name ] ?? $name => 1 ) );
	}

	/** An address the grid announces as its settings have it (a page a manager chose), '' when none is set; kept a short while. */
	public static function announced( string $field ): string {
		$known = get_transient( 'w4os_announced' );
		if ( ! is_array( $known ) ) {
			try {
				$known = array_filter( Connection::get()->engine()->settings( 'gridinfo' ), 'is_array' );
			} catch ( \Throwable ) {
				return '';
			}
			set_transient( 'w4os_announced', $known, 5 * MINUTE_IN_SECONDS );
		}
		$set = (array) ( $known[ $field ] ?? array() );

		return '' !== (string) ( $set['way'] ?? '' ) ? trim( (string) ( $set['url'] ?? '' ) ) : '';
	}

	/** The address a mail of the engine links to, `{token}` where it puts its token. */
	public static function tokenLink( string $form ): string {
		return self::url() . ( str_contains( self::url(), '?' ) ? '&' : '?' ) . self::PAGES[ $form ] . '={token}';
	}

	/** The page of the terms of the site, when it has a published one. */
	private static function terms(): ?\WP_Post {
		$page = (int) get_option( 'w4os_tos_page_id', 0 );
		$post = $page > 0 ? get_post( $page ) : null;

		return $post instanceof \WP_Post && 'publish' === $post->post_status ? $post : null;
	}

	/**
	 * A form of the contract (the shared AccountForm) with the site's part done: the link of the terms page in its label, the
	 * choices of a list of the grid read, the email of a user signed in not asked again.
	 *
	 * @return ?array<string,mixed>
	 */
	public static function described( string $name ): ?array {
		$terms = self::terms();
		$form  = AccountForm::of( Connection::get()->contract(), $name, null === $terms ? array() : array( 'terms' ) );
		if ( null === $form ) {
			return null;
		}
		$fields = array();
		foreach ( (array) $form['fields'] as $field ) {
			if ( 'terms' === ( $field['site'] ?? '' ) && null !== $terms ) {
				$field['labelHtml'] = sprintf( esc_html( Texts::t( (string) $field['label'] ) ), '<a href="' . esc_url( (string) get_permalink( $terms ) ) . '" target="_blank">' . esc_html( get_the_title( $terms ) ) . '</a>' );
			}
			if ( 'email' === $field['name'] && 'register' === $name && is_user_logged_in() ) {
				continue;
			}
			if ( isset( $field['source']['path'] ) ) {
				$field['choices'] = self::choices( (array) $field['source'] );
			}
			$fields[] = $field;
		}

		return array( 'fields' => $fields ) + $form;
	}

	/**
	 * The choices of a field among a list of the grid: the value, the text and the picture of each.
	 *
	 * @param array<string,mixed> $source
	 * @return list<array{value: string, label: string, picture: string}>
	 */
	private static function choices( array $source ): array {
		try {
			$document = Connection::get()->engine()->call( 'GET', self::path( (string) $source['path'] ) );
		} catch ( EngineException ) {
			return array();
		}
		$choices = array();
		foreach ( (array) ( $document['data'] ?? array() ) as $item ) {
			$read      = (array) ( $item['attributes'] ?? array() ) + array( 'id' => $item['id'] ?? '' );
			$picture   = (string) ( $read[ (string) ( $source['picture'] ?? '' ) ] ?? '' );
			$choices[] = array(
				'value'   => (string) ( $read[ (string) ( $source['value'] ?? 'id' ) ] ?? '' ),
				'label'   => (string) ( $read[ (string) ( $source['label'] ?? 'name' ) ] ?? '' ),
				'picture' => '' === $picture ? '' : Connection::get()->engine()->assetUrl( $picture ),
			);
		}

		return $choices;
	}

	/** The path of an operation as the client of the engine takes it: without the grid it adds itself. */
	private static function path( string $path ): string {
		return (string) preg_replace( '#^/grids/\{grid\}#', '', $path );
	}

	/**
	 * What comes with the address of the page for the fields that say so (the token of a link).
	 *
	 * @param array<string,mixed> $form
	 * @return array<string,string>
	 */
	private static function given( string $name, array $form ): array {
		$values = array();
		foreach ( AccountForm::fromQuery( $form ) as $field ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the token of a mail is its own proof
			$values[ $field ] = isset( $_GET[ self::PAGES[ $name ] ?? '' ] ) ? sanitize_text_field( wp_unslash( $_GET[ self::PAGES[ $name ] ] ) ) : '';
		}

		return $values;
	}

	/** A form of the page: its title, what it is for, its fields, its button. Empty for a form the contract does not have. */
	public static function render( string $name ): string {
		$form = self::described( $name );
		if ( null === $form ) {
			return '';
		}
		wp_enqueue_style( 'w4os', plugins_url( 'assets/w4os.css', W4OS_PLUGIN_FILE ), array(), Routes::version( 'assets/w4os.css' ) );
		$given   = self::given( $name, $form );
		$missing = AccountForm::missing( $form, $given );
		// A page opened without what its link gives says so, and shows no form
		if ( null !== $missing ) {
			return '<div class="w4os-account w4os-account-' . esc_attr( $name ) . '"><h2>' . esc_html( Texts::t( (string) $form['title'] ) ) . '</h2><p>' . esc_html( Texts::t( $missing ) ) . '</p>' . self::links( $form ) . '</div>';
		}
		$text = '';
		foreach ( (array) ( $form['description'] ?? array() ) as $key ) {
			$text .= '<p>' . esc_html( Texts::t( (string) $key ) ) . '</p>';
		}

		return sprintf(
			'<form method="post" action="%s" class="w4os-account w4os-account-%s"><h2>%s</h2>%s%s<input type="hidden" name="w4os_account" value="%s">%s<p><button type="submit" class="wp-element-button">%s</button></p></form>' . self::links( $form ),
			esc_url( self::url() ),
			esc_attr( $name ),
			esc_html( Texts::t( (string) $form['title'] ) ),
			$text,
			wp_nonce_field( self::NONCE, '_wpnonce', true, false ),
			esc_attr( $name ),
			Fields::table( FormView::filled( $form, $given ) ),
			esc_html( Texts::t( (string) $form['submit'] ) )
		);
	}

	/** The login form of WordPress (an avatar name or email works in it), with the words of the sign-in form of the contract. */
	public static function login(): string {
		wp_enqueue_style( 'w4os', plugins_url( 'assets/w4os.css', W4OS_PLUGIN_FILE ), array(), Routes::version( 'assets/w4os.css' ) );
		$form   = (array) ( self::described( 'signIn' ) ?? array() );
		$labels = array_column( (array) ( $form['fields'] ?? array() ), 'label', 'name' );

		return '<div class="w4os-account w4os-account-login"><h2>' . esc_html( Texts::t( (string) ( $form['title'] ?? 'login_title' ) ) ) . '</h2>'
			. wp_login_form(
				array(
					'echo'           => false,
					// Where WordPress was sending the visitor when it asked to sign in, else the page itself
					// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validated as a redirect
					'redirect'       => self::after(),
					'label_username' => Texts::t( (string) ( $labels['name'] ?? 'login' ) ),
					'label_password' => Texts::t( (string) ( $labels['password'] ?? 'password' ) ),
					'label_log_in'   => Texts::t( (string) ( $form['submit'] ?? 'log_in' ) ),
				)
			)
			. self::links( $form ) . '</div>';
	}

	/** Where the login form leads: where WordPress was sending the visitor when it asked to sign in, else the page itself. */
	public static function after(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validated as a redirect
		$asked = isset( $_GET['redirect_to'] ) ? trim( (string) wp_unslash( $_GET['redirect_to'] ) ) : '';

		return '' === $asked ? self::url() : wp_validate_redirect( $asked, self::url() );
	}

	/** Whether the grid takes new avatars, as its settings say (open without an answer). */
	public static function open(): bool {
		return 'closed' !== ( self::avatars()['registration'] ?? 'open' );
	}

	/**
	 * The settings of the avatars of the grid, read once a page: whether the registration is open, the page it is on.
	 *
	 * @return array<string,mixed>
	 */
	private static function avatars(): array {
		static $settings = null;
		if ( null === $settings ) {
			try {
				$settings = Connection::get()->engine()->settings( 'avatars' );
			} catch ( EngineException ) {
				$settings = array();
			}
		}

		return $settings;
	}

	/**
	 * The address of the page that shows a form: the login page the site is set with and the registration page the grid is
	 * set with, when they are; else the profile page, which shows one form at a time.
	 */
	public static function pageOf( string $name ): string {
		if ( 'signIn' === $name ) {
			$set = trim( (string) ( Connection::get()->settings()['login_page'] ?? '' ) );

			return '' === $set ? self::url() : \W4OS\WP\Languages::url( $set );
		}
		if ( 'register' === $name ) {
			$set = self::avatars()['registerPage'] ?? null;
			$url = is_array( $set ) && '' !== (string) ( $set['way'] ?? '' ) ? trim( (string) ( $set['url'] ?? '' ) ) : '';
			if ( '' !== $url ) {
				return \W4OS\WP\Languages::url( $url );
			}
		}

		return self::url( array( self::PAGES[ $name ] ?? $name => 1 ) );
	}

	/** Whether a form is shown on another address than the profile page (a page the admin chose, another site). */
	public static function elsewhere( string $name ): bool {
		return untrailingslashit( strtok( self::pageOf( $name ), '?' ) ) !== untrailingslashit( strtok( self::url(), '?' ) );
	}

	/**
	 * The other forms the page of a form leads to, as the contract says them: each a link to the page that shows it, with what
	 * is said before it.
	 *
	 * @param array<string,mixed> $form
	 */
	private static function links( array $form ): string {
		$html = '';
		foreach ( AccountForm::links(
			$form,
			array(
				'guest' => ! \W4OS\WP\Users\Viewer::signedIn(),
				'open'  => self::open(),
			)
		) as $link ) {
			$html .= sprintf( '<p class="w4os-account-link">%s<a href="%s">%s</a></p>', null === $link['intro'] ? '' : esc_html( Texts::t( $link['intro'] ) ) . ' ', esc_url( self::pageOf( $link['form'] ) ), esc_html( Texts::t( $link['label'] ) ) );
		}

		return $html;
	}

	/** The form the address of the profile page asks, when it asks one: the one a mail links to, or a link of the page opens. */
	public static function asked(): ?string {
		foreach ( self::PAGES as $name => $parameter ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which form to show
			if ( isset( $_GET[ $parameter ] ) ) {
				return $name;
			}
		}

		return null;
	}

	/** Comes back to the profile page with what was said. */
	private static function back( array $query = array() ): never {
		Notices::keep();
		wp_safe_redirect( self::url( $query ) );
		exit;
	}

	/** A form of the page posted (its nonce checked): sent to its operation, the visitor told its outcome. */
	public static function post( string $name ): void {
		$form = self::described( $name );
		if ( null === $form || ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['_wpnonce'] ) ), self::NONCE ) ) {
			Notices::add( 'error', Texts::t( 'error_invalid_request' ) );
			self::back();
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- a password is taken as typed, the rest is cleaned by sent()
		$posted = (array) wp_unslash( $_POST[ Fields::POSTED ] ?? array() );
		$again  = array();
		foreach ( AccountForm::fromQuery( $form ) as $field ) {
			// The page of a link is shown again with what it came with when its form fails
			$again[ self::PAGES[ $name ] ] = sanitize_text_field( (string) ( $posted[ $field ] ?? '' ) );
		}
		try {
			[ $level, $text, $html ] = self::sent( $name, $form, $posted );
			Notices::add( $level, $text, $html );
		} catch ( EngineException $e ) {
			Notices::add( 'error', Texts::error( $e ) );
			// A link that no longer confirms: the form that asks for a new one
			self::back( 'confirm' === $name && isset( $form['resend'] ) ? array( self::PAGES['resend'] => 1 ) : $again );
		} catch ( \InvalidArgumentException $e ) {
			Notices::add( 'error', $e->getMessage() );
			self::back( $again );
		}
		self::back();
	}

	/**
	 * Sends a form to its operation, as the shared AccountForm says what goes: the site cleans what was posted, gives the address
	 * its mails link to and whether it mails, and adds what is its own (the email and the account of a user signed in). What to
	 * tell the visitor: the level of the notice, its text, whether it is HTML.
	 *
	 * @param array<string,mixed> $form
	 * @param array<string,mixed> $posted
	 * @return array{string, string, bool}
	 * @throws EngineException what the engine refused
	 * @throws \InvalidArgumentException what the site refused
	 */
	private static function sent( string $name, array $form, array $posted ): array {
		$user = wp_get_current_user();
		if ( ( 'register' === $name && ! AccountForm::shows( $form, null !== Access::uuid() ) ) || ( 'avatar' === ( $form['for'] ?? '' ) && ! self::offers( $name ) ) ) {
			throw new \InvalidArgumentException( esc_html( Texts::t( 'error_invalid_request' ) ) );
		}
		$types = array_column( (array) $form['fields'], 'type', 'name' );
		$clean = array();
		foreach ( $posted as $key => $value ) {
			$value         = is_scalar( $value ) ? (string) $value : '';
			$clean[ $key ] = match ( (string) ( $types[ $key ] ?? '' ) ) {
				'secret' => $value,
				'email'  => sanitize_email( $value ),
				default  => sanitize_text_field( $value ),
			};
		}
		$sends = Connection::get()->sendsMail();
		// The avatar of a user signed in: the email of its account, already its own, nothing to confirm
		$own  = 'register' === $name && $user->exists();
		$sent = AccountForm::sent(
			$form,
			$clean,
			array(
				'link'    => static fn ( string $page ): string => self::tokenLink( $page ),
				'sends'   => $sends,
				'confirm' => Connection::get()->confirmsEmail() && ! $own && 'avatar' !== ( $form['for'] ?? '' ),
				'account' => array( 'email' => self::email() ),
				// The account of the site that holds the name asked: the engine refuses it to another email
				'held'    => static fn ( string $asked ): ?string => SignIn::holder( $asked ),
			)
		);
		if ( null !== $sent['refused'] ) {
			$terms = self::terms();
			throw new \InvalidArgumentException( esc_html( Texts::t( (string) $sent['refused']['key'], isset( $sent['refused']['site'] ) && null !== $terms ? array( get_the_title( $terms ) ) : array() ) ) );
		}
		$request = AccountForm::request( $form );
		try {
			$document = Connection::get()->engine()->call(
				(string) $request['method'],
				(string) $request['path'],
				array(
					'type'       => (string) $request['type'],
					'attributes' => $sent['attributes'] + ( $own ? array( 'email' => (string) $user->user_email ) : array() ),
				)
			);
		} catch ( EngineException $e ) {
			// A problem the visitor is never told (a name nobody has): the same answer as when it is done
			if ( ! AccountForm::quiet( $form, (string) $e->problemCode ) ) {
				throw $e;
			}
			$document = array();
		}
		$said     = AccountForm::outcome( $form, $document, $sends );
		// An email confirmed by its link: the avatar goes to the user of the site that has that email, where each avatar has one
		'confirm' === $name && is_array( $said['avatar'] ?? null ) && SignIn::confirmed( (array) $said['avatar'] );
		// The avatar a user of the site makes is its own from then on
		( $own || ( 'avatar' === ( $form['for'] ?? '' ) && $user->exists() ) ) && is_array( $said['avatar'] ?? null ) && SignIn::link( (int) $user->ID, (array) $said['avatar'] );
		if ( null !== $said['notice'] ) {
			return array( (string) $said['level'], Texts::notice( $said['notice'] ), false );
		}
		$params = array_map( 'strval', (array) $said['params'] );
		if ( null === $said['link'] || '' === ( $params[ $said['link'] ] ?? '' ) ) {
			return array( (string) $said['level'], Texts::t( (string) $said['key'], $params ), false );
		}
		// The link of a test site, shown as one in the text
		$shown                   = array_map( 'esc_html', $params );
		$shown[ $said['link'] ] = '<a href="' . esc_url( $params[ $said['link'] ] ) . '">' . esc_html( $params[ $said['link'] ] ) . '</a>';

		return array( (string) $said['level'], vsprintf( esc_html( Texts::t( (string) $said['key'] ) ), $shown ), true );
	}
}
