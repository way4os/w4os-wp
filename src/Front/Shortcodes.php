<?php

namespace W4OS\WP\Front;

use W4OS\Bridge\BlockUnavailable;
use W4OS\Bridge\Blocks;
use W4OS\Bridge\EngineException;
use W4OS\Helpers\View\View;
use W4OS\WP\Access;
use W4OS\WP\Connection;
use W4OS\WP\Routes;

/**
 * The shortcodes of the plugin, by the names of w4os 2.x (a page written with them keeps working): one shortcode by block of the
 * helpers, its options as attributes ([popular-places max=5]).
 */
final class Shortcodes {

	/** Each shortcode and the block of the helpers it shows; the names 2.x also took for some of them. */
	public const BLOCKS = array(
		'grid-info'         => 'grid-info',
		'gridinfo'          => 'grid-info',
		'grid-status'       => 'grid-status',
		'gridstatus'        => 'grid-status',
		'avatar-profile'    => 'profile',
		'w4os_profile'      => 'profile',
		'gridprofile'       => 'profile',
		'popular-places'    => 'popular_places',
		'web-search'        => 'search',
		'destination-guide' => 'destination_guide',
		'new-avatars'       => 'new_users',
		'directory-info'    => 'directory_info',
		'motd'              => 'motd',
		'grid-map'          => 'map',
	);

	/** The shortcodes shown on the Shortcodes page: the first name of each block. */
	public const LISTED = array( 'grid-info', 'grid-status', 'avatar-profile', 'popular-places', 'web-search', 'destination-guide', 'new-avatars', 'directory-info', 'motd', 'grid-map' );

	public static function register(): void {
		foreach ( self::BLOCKS as $tag => $block ) {
			// A profile without a name is the profile page: the visitor's own, or the forms that sign it in or make its avatar
			add_shortcode( $tag, static fn ( $attributes ) => 'profile' === $block ? Profile::render( Blocks::shortcodeArgs( self::named( (array) $attributes ) ) ) : self::block( $block, Blocks::shortcodeArgs( self::named( (array) $attributes ) ) ) );
		}
		add_shortcode( 'base_url', static fn () => esc_url( home_url() ) );
		add_shortcode( 'login-uri', array( self::class, 'loginUri' ) );
		add_shortcode( 'grid-name', static fn () => esc_html( self::asked( static fn () => Connection::get()->engine()->gridName() ) ) );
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
	 * The login URI of the grid; with `add-grid`, the links that add the grid to a viewer.
	 *
	 * @param array<int|string,mixed>|string $attributes
	 */
	public static function loginUri( $attributes ): string {
		$uri = self::asked( static fn () => Connection::get()->engine()->loginUri() );
		if ( '' === $uri ) {
			return '';
		}
		$html = '<code class="w4os-login-uri">' . esc_html( $uri ) . '</code>';
		if ( isset( self::named( (array) $attributes )['add-grid'] ) ) {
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

	/** Queues the styles and scripts a block needs (the helpers say which), from the vendor folder of the plugin. */
	public static function enqueue( string $name ): void {
		if ( ! class_exists( View::class ) ) {
			return;
		}
		$files = View::blockFiles( $name, 'browser' );
		foreach ( array( 'css/blocks.css', ...$files['css'] ) as $file ) {
			wp_enqueue_style( 'w4os-' . sanitize_title( $file ), self::asset( $file ), array(), W4OS_VERSION );
		}
		foreach ( $files['js'] as $file ) {
			wp_enqueue_script( 'w4os-' . sanitize_title( $file ), self::asset( $file ), array(), W4OS_VERSION, true );
		}
		wp_enqueue_style( 'w4os', plugins_url( 'assets/w4os.css', W4OS_PLUGIN_FILE ), array(), W4OS_VERSION );
		'profile' === $name && wp_enqueue_script( 'w4os-profile', plugins_url( 'assets/profile.js', W4OS_PLUGIN_FILE ), array(), W4OS_VERSION, true );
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
