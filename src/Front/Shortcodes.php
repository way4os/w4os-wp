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
	 * Whether the plugin draws a shortcode of the contract: a block of the helpers, a value, or a part of the site it knows.
	 *
	 * @param array<string,mixed> $shortcode
	 */
	public static function drawn( array $shortcode ): bool {
		return isset( $shortcode['block'] ) || isset( $shortcode['value'] ) || in_array( $shortcode['part'] ?? null, self::PARTS, true );
	}

	/** The parts of the site (`part` of a shortcode) the plugin draws. */
	public const PARTS = array();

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

		return match ( (string) ( $shortcode['value'] ?? '' ) ) {
			'loginUri' => self::loginUri( $args ),
			'gridName' => esc_html( self::asked( static fn () => Connection::get()->engine()->gridName() ) ),
			'siteUrl'  => esc_url( home_url() ),
			default    => '',
		};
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
		}
		try {
			$html = Connection::get()->block( $name, $args );
		} catch ( BlockUnavailable $e ) {
			return Access::manager() ? '<p class="w4os-unavailable">' . esc_html( "$name: " . $e->getMessage() ) . '</p>' : '';
		} catch ( \Throwable $e ) {
			return Access::manager() ? '<p class="w4os-unavailable">' . esc_html( "$name: " . $e->getMessage() ) . '</p>' : '';
		}
		self::enqueue( $name );

		return '' === $html ? '' : '<div class="w4os-block w4os-block-' . esc_attr( str_replace( '_', '-', $name ) ) . '">' . $html . '</div>';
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
		foreach ( array( 'css/blocks.css', ...$files['css'] ) as $file ) {
			wp_enqueue_style( 'w4os-' . sanitize_title( $file ), self::asset( $file ), array(), W4OS_VERSION );
		}
		foreach ( $scripts ? $files['js'] : array() as $file ) {
			wp_enqueue_script( 'w4os-' . sanitize_title( $file ), self::asset( $file ), array(), W4OS_VERSION, true );
		}
		wp_enqueue_style( 'w4os', plugins_url( 'assets/w4os.css', W4OS_PLUGIN_FILE ), array(), Routes::version( 'assets/w4os.css' ) );
	}

	/**
	 * What every page has, of the site and of its admin, whatever it shows: a teleport link may be anywhere (a menu, a text, a
	 * block, a shortcode, a widget of the theme).
	 */
	public static function everywhere(): void {
		add_action( 'wp_enqueue_scripts', array( self::class, 'teleportLinks' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'teleportLinks' ) );
	}

	/**
	 * Queues the style and the script of the teleport links (TeleportLink::ASSETS of the views): common to the site, on each of
	 * its pages, since a link shows wherever a block, a shortcode or a text kept in a cache puts one.
	 */
	public static function teleportLinks(): void {
		foreach ( \W4OS\Views\TeleportLink::ASSETS['css'] as $file ) {
			wp_enqueue_style( 'w4os-views-' . sanitize_title( $file ), self::asset( View::VIEWS . $file ), array(), W4OS_VERSION );
		}
		foreach ( \W4OS\Views\TeleportLink::ASSETS['js'] as $file ) {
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
