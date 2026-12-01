<?php

namespace W4OS\WP\Front;

use W4OS\Views\BlockUnavailable;
use W4OS\Views\Blocks;
use W4OS\Engine\Client\EngineException;
use W4OS\Helpers\View\View;
use W4OS\WP\Access;
use W4OS\WP\Connection;
use W4OS\WP\Routes;

/**
 * The shortcodes the contract of the engine lists (`x-shortcodes`): each registered under its name and its aliases, showing the
 * block of the helpers it names or the value it names, its attributes read by the rule of the engine ([popular-places max=5]).
 * Nothing here says which shortcodes there are.
 */
final class Shortcodes {

	/**
	 * The shortcodes of the contract.
	 *
	 * @return list<array<string,mixed>>
	 */
	public static function all(): array {
		try {
			return Connection::get()->contract()->shortcodesOf();
		} catch ( \Throwable ) {
			return array();
		}
	}

	public static function register(): void {
		foreach ( self::all() as $shortcode ) {
			// A shortcode the plugin cannot draw yet is left as its text, never replaced by nothing
			if ( ! self::drawn( $shortcode ) ) {
				continue;
			}
			foreach ( array( (string) $shortcode['name'], ...array_map( 'strval', (array) ( $shortcode['aliases'] ?? array() ) ) ) as $tag ) {
				add_shortcode( $tag, static fn ( $attributes ): string => self::render( $shortcode, self::named( (array) $attributes ) ) );
			}
		}
	}

	/**
	 * The address of the page being shown, with one more parameter in its query: the page of the post in the loop, else the
	 * address asked without its query.
	 */
	public static function here( string $parameter, string $value ): string {
		$page = (string) ( get_permalink() ?: '' );
		if ( '' === $page ) {
			$page = home_url( (string) wp_parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '/' ), PHP_URL_PATH ) );
		}

		return $page . ( str_contains( $page, '?' ) ? '&' : '?' ) . $parameter . '=' . $value;
	}

	/**
	 * Whether the plugin draws a shortcode of the contract: a block of the helpers, a value, or a part of the site it knows.
	 *
	 * @param array<string,mixed> $shortcode
	 */
	public static function drawn( array $shortcode ): bool {
		return isset( $shortcode['block'] ) || isset( $shortcode['value'] ) || in_array( $shortcode['part'] ?? null, self::PARTS, true );
	}

	/** The classes WordPress gives a button, by kind: added to the ones of the views, so the theme of the site styles them. */
	public const BUTTONS = array(
		'primary' => 'wp-element-button',
		'button'  => 'wp-element-button is-style-outline',
	);

	/** The parameter of the address that says the page of the results of a search. */
	public const RESULTS = 'results';

	/** The parts of the site (`part` of a shortcode) the plugin draws. */
	public const PARTS = array( 'start', 'teleport', 'hypergrid' );

	/**
	 * What a shortcode shows for what is written with it: its block of the helpers, or its value.
	 *
	 * @param array<string,mixed> $shortcode a shortcode of the contract
	 * @param array<string,mixed> $written   its attributes as written
	 */
	public static function render( array $shortcode, array $written = array() ): string {
		$args = \W4OS\Engine\Api\Shortcodes::argumentsOf( $shortcode, $written );
		if ( isset( $shortcode['block'] ) ) {
			// A profile without a name is the profile page: the visitor's own, or the forms that sign it in or make its avatar
			return 'profile' === $shortcode['block'] ? Profile::render( $args ) : self::block( (string) $shortcode['block'], $args );
		}

		if ( isset( $shortcode['part'] ) ) {
			return self::part( (string) $shortcode['part'], $args );
		}

		return match ( (string) ( $shortcode['value'] ?? '' ) ) {
			'loginUri' => self::loginUri( $args ),
			'gridName' => esc_html( self::asked( static fn () => Connection::get()->engine()->gridName() ) ),
			'siteUrl'  => esc_url( home_url() ),
			default    => '',
		};
	}

	/**
	 * A part of the site a shortcode shows, drawn by the views, the same on every site: the plugin gives what it knows (the place
	 * the engine gives for an address, the avatar of the visitor, the pages of the site, its settings) and prints. Empty when the
	 * engine cannot answer.
	 *
	 * @param array<string,mixed> $args the arguments of the shortcode
	 */
	public static function part( string $part, array $args ): string {
		$t = static fn ( string $key, array $vars = array() ): string => \W4OS\WP\Texts::t( $key, $vars );
		try {
			$engine = Connection::get()->engine();
			switch ( $part ) {
				case 'teleport':
					$destination = trim( (string) ( $args['destination'] ?? '' ) );

					return '' === $destination ? '' : \W4OS\Views\TeleportLink::of( self::place( $destination ), $destination, isset( $args['label'] ) ? (string) $args['label'] : null, 'browser', $t );
				case 'hypergrid':
					$settings = Connection::get()->settings();
					$defaults = array_column( (array) ( Connection::get()->contract()->siteFormOf()['fields'] ?? array() ), 'default', 'name' );
					$visit    = \W4OS\Views\HypergridVisit::of(
						$engine->gatekeeper(),
						array_map( 'strval', (array) ( $settings['hypergrid_examples'] ?? $defaults['hypergridExamples'] ?? array() ) ),
						(int) ( $settings['hypergrid_count'] ?? $defaults['hypergridCount'] ?? 0 ),
						wp_date( 'Y-m-d' ),
						\W4OS\WP\Texts::t( 'list_or' )
					);

					return \W4OS\Views\HypergridVisit::html( $visit, null === $visit ? array() : self::place( $visit['address'] ), 'browser', $t, (string) ( $args['title'] ?? '' ), (string) ( $args['level'] ?? 'h2' ) );
				case 'start':
					$avatar = \W4OS\WP\Users\Viewer::avatar();
					$uri    = $engine->loginUri();

					return \W4OS\Views\StartSteps::html(
						\W4OS\Views\StartSteps::of( null !== $avatar, null !== $avatar && array_key_exists( 'lastSeen', $avatar ) ? null !== $avatar['lastSeen'] : null, AccountForms::open() ),
						array(
							'avatar'   => null === $avatar ? null : (string) ( $avatar['name'] ?? '' ),
							'profile'  => Routes::profileUrl(),
							'register' => AccountForms::open() ? AccountForms::pageOf( 'register' ) : null,
							'signIn'   => AccountForms::pageOf( 'signIn' ),
							'uri'      => $uri,
							'place'    => self::place( $uri ),
							'addGrid'  => $engine->addGrid()['hop'] ?? null,
							'client'   => 'browser',
							'title'    => (string) ( $args['title'] ?? '' ),
							'level'    => (string) ( $args['level'] ?? 'h2' ),
							'content'  => wp_kses_post( (string) ( $args['content'] ?? '' ) ),
							'footer'   => wp_kses_post( (string) ( $args['footer'] ?? '' ) ),
							'buttons'  => self::BUTTONS,
						),
						$t
					);
			}
		} catch ( EngineException ) {
			return '';
		}

		return '';
	}

	/**
	 * The place the engine gives for a destination (its links for a browser and for a viewer), kept a short while; empty when it
	 * cannot say.
	 *
	 * @return array<string,mixed>
	 */
	public static function place( string $destination ): array {
		$key   = 'w4os_place_' . md5( $destination );
		$place = get_transient( $key );
		if ( ! is_array( $place ) ) {
			try {
				$place = Connection::get()->engine()->place( $destination );
			} catch ( EngineException ) {
				return array();
			}
			set_transient( $key, $place, 5 * MINUTE_IN_SECONDS );
		}

		return $place;
	}

	/**
	 * The attributes of a shortcode by name: one written alone ([popular-places include-hypergrid]) is a flag.
	 *
	 * @param array<int|string,mixed> $attributes
	 * @return array<string,mixed>
	 */
	private static function named( array $attributes ): array {
		$named = array();
		foreach ( $attributes as $name => $value ) {
			is_int( $name ) ? $named[ (string) $value ] = '' : $named[ $name ] = $value;
		}

		return $named;
	}

	/** What the engine answers, empty when it cannot. */
	private static function asked( \Closure $ask ): string {
		try {
			return (string) $ask();
		} catch ( EngineException ) {
			return '';
		}
	}

	/**
	 * The login URI of the grid; with `add_grid`, the link that adds the grid to a viewer.
	 *
	 * @param array<string,mixed> $args the arguments of the shortcode
	 */
	private static function loginUri( array $args ): string {
		$uri = self::asked( static fn () => Connection::get()->engine()->loginUri() );
		if ( '' === $uri ) {
			return '';
		}
		$html = '<code class="w4os-login-uri">' . esc_html( $uri ) . '</code>';
		if ( ! empty( $args['add_grid'] ) ) {
			try {
				$links = Connection::get()->engine()->addGrid();
			} catch ( EngineException ) {
				$links = null;
			}
			null === $links || $html .= ' <a class="w4os-add-grid" href="' . esc_url( $links['hop'], array( 'hop', 'secondlife' ) ) . '">' . esc_html( \W4OS\WP\Texts::t( 'grid_add_to_viewer' ) ) . '</a>';
		}

		return $html;
	}

	/**
	 * A block of the helpers in a page of the site: its HTML, its styles and scripts queued. A block that cannot be shown says why to
	 * who manages the grid, nothing to a visitor.
	 *
	 * @param array<string,mixed> $args
	 */
	public static function block( string $name, array $args = array() ): string {
		$name  = Blocks::name( $name );
		$args += array(
			'assets'          => Routes::picturesUrl(),
			'client'          => 'browser',
			'web_profile_url' => Routes::profilePattern(),
		);
		if ( 'search' === $name ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a search is read
			$args += array_intersect_key( wp_unslash( $_GET ), array_flip( Blocks::searchParameters() ) );
			// The block links to the page it is on, the kind of search in its query: WordPress routes no path under a page
			$args += array( 'search_url' => self::here( 'topic', '{topic}' ) );
			// The pages of its results under a name of its own: WordPress keeps `page` for the pages of a post
			$args['page_parameter'] = self::RESULTS;
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a page of results is read
			isset( $_GET[ self::RESULTS ] ) && $args[ self::RESULTS ] = absint( wp_unslash( $_GET[ self::RESULTS ] ) );
		}
		try {
			$html = Connection::get()->block( $name, $args );
		} catch ( BlockUnavailable $e ) {
			return Access::manager() ? '<p class="w4os-unavailable">' . esc_html( "$name: " . $e->getMessage() ) . '</p>' : '';
		} catch ( \Throwable $e ) {
			return Access::manager() ? '<p class="w4os-unavailable">' . esc_html( "$name: " . $e->getMessage() ) . '</p>' : '';
		}
		self::enqueue( $name );

		return '' === $html ? '' : '<div class="w4os-block w4os-block-' . esc_attr( str_replace( '_', '-', $name ) ) . '">' . self::themed( $html ) . '</div>';
	}

	/** A block of the helpers with the classes WordPress gives a button on its buttons that send a form, for the theme to style them. */
	public static function themed( string $html ): string {
		$tags = new \WP_HTML_Tag_Processor( $html );
		while ( $tags->next_tag( array( 'tag_name' => 'BUTTON' ) ) ) {
			in_array( strtolower( (string) $tags->get_attribute( 'type' ) ), array( '', 'submit' ), true ) && $tags->add_class( self::BUTTONS['primary'] );
		}

		return $tags->get_updated_html();
	}

	/**
	 * Queues the styles and scripts a block needs (the helpers say which), from the vendor folder of the plugin; its styles alone
	 * for what the site draws itself with the classes of the block.
	 */
	public static function enqueue( string $name, bool $scripts = true ): void {
		if ( ! class_exists( View::class ) ) {
			return;
		}
		$files = View::blockFiles( $name, 'browser' );
		array_map( 'wp_enqueue_style', self::styles( $name ) );
		foreach ( $scripts ? $files['js'] : array() as $file ) {
			wp_enqueue_script( 'w4os-' . sanitize_title( $file ), self::asset( $file ), array(), W4OS_VERSION, true );
		}
	}

	/**
	 * The styles a block is drawn with, registered under their names: the ones of what the views draw anywhere, the ones the
	 * helpers say for the block, then the plugin's own. The same on a page and in the editor (the `style` of its block type).
	 *
	 * @return list<string> their handles, in the order they load
	 */
	public static function styles( string $name ): array {
		if ( ! class_exists( View::class ) ) {
			return array();
		}
		$handles = array();
		foreach ( self::viewFiles()['css'] as $file ) {
			$handles[] = 'w4os-views-' . sanitize_title( $file );
			wp_register_style( end( $handles ), self::asset( View::VIEWS . $file ), array(), W4OS_VERSION );
		}
		foreach ( array( 'css/blocks.css', ...View::blockFiles( $name, 'browser' )['css'] ) as $file ) {
			$handles[] = 'w4os-' . sanitize_title( $file );
			wp_register_style( end( $handles ), self::asset( $file ), array(), W4OS_VERSION );
		}
		$handles[] = 'w4os';
		wp_register_style( 'w4os', plugins_url( 'assets/w4os.css', W4OS_PLUGIN_FILE ), array(), Routes::version( 'assets/w4os.css' ) );

		return array_values( array_unique( $handles ) );
	}

	/**
	 * What every page has, of the site and of its admin, whatever it shows: the styles and the script of what the views draw (a
	 * teleport link may be anywhere: a menu, a text, a block, a shortcode, a widget of the theme), before the plugin's own styles.
	 */
	public static function everywhere(): void {
		add_action( 'wp_enqueue_scripts', array( self::class, 'shared' ), 5 );
		add_action( 'admin_enqueue_scripts', array( self::class, 'shared' ), 5 );
	}

	/**
	 * The files of what the views draw, on every page, as they say them (Assets::page()): the teleport links', a list with its
	 * detail, their styles.
	 *
	 * @return array{css: list<string>, js: list<string>}
	 */
	public static function viewFiles(): array {
		return \W4OS\Views\Assets::page( 'browser' );
	}

	/** Queues the files of what the views draw (viewFiles()). */
	public static function shared(): void {
		$files = self::viewFiles();
		foreach ( $files['css'] as $file ) {
			wp_enqueue_style( 'w4os-views-' . sanitize_title( $file ), self::asset( View::VIEWS . $file ), array(), W4OS_VERSION );
		}
		foreach ( $files['js'] as $file ) {
			wp_enqueue_script( 'w4os-views-' . sanitize_title( $file ), self::asset( View::VIEWS . $file ), array(), W4OS_VERSION, true );
		}
	}

	/** The address of a file of the assets of the helpers: theirs, w4os-views', or the one of a library they name by its prefix. */
	public static function asset( string $file ): string {
		foreach ( View::LIBRARIES as $prefix => $library ) {
			if ( str_starts_with( $file, $prefix ) ) {
				return plugins_url( 'vendor/' . $library['package'] . '/' . $library['folder'] . substr( $file, strlen( $prefix ) ), W4OS_PLUGIN_FILE );
			}
		}
		if ( str_starts_with( $file, View::VIEWS ) ) {
			return plugins_url( 'vendor/way4os/w4os-views/assets/' . substr( $file, strlen( View::VIEWS ) ), W4OS_PLUGIN_FILE );
		}

		return plugins_url( 'vendor/way4os/w4os-helpers/assets/' . $file, W4OS_PLUGIN_FILE );
	}
}
