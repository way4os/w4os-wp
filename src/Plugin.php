<?php

namespace W4OS\WP;

/**
 * The plugin: what it hooks in WordPress. Each part is a thin bridge between WordPress and the engine.
 */
final class Plugin {

	public static function boot( string $file ): void {
		add_action( 'init', static fn () => load_plugin_textdomain( 'w4os', false, dirname( plugin_basename( $file ) ) . '/languages' ), 1 );
		add_action( 'init', array( Upgrade::class, 'run' ), 2 );
		add_action( 'init', array( Front\Shortcodes::class, 'register' ) );
		add_action( 'init', array( Front\BlockTypes::class, 'register' ) );
		Front\Shortcodes::everywhere();
		add_action( 'shutdown', array( Connection::class, 'finish' ), 100 );
		Front\Helpers::register();
		Front\Pictures::register();
		Front\Profile::register();
		Front\SitePages::register();
		Front\UserMenu::register();
		Users\Links::register();
		Users\Viewer::register();
		Users\Scan::register();
		Users\SignIn::register();
		if ( is_admin() ) {
			Admin\Pages::register();
		}
	}
}
