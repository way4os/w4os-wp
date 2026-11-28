<?php

namespace W4OS\WP\Admin;

use W4OS\Bridge\EngineException;
use W4OS\Views\FormView;
use W4OS\WP\Access;
use W4OS\WP\Connection;
use W4OS\WP\Notices;
use W4OS\WP\Routes;
use W4OS\WP\Texts;

/**
 * The admin pages of the plugin, under the menu OpenSimulator (the slugs of w4os 2.x): each shows a list, a settings form or the
 * health of the engine, through one renderer by kind. Nothing here knows a field or a column: the contract of the engine does.
 */
final class Pages {

	public const CAPABILITY = 'manage_options';

	/**
	 * The pages, in the order of the menu: a list of the engine (`list`: its type), a settings form (`settings`: its group), or a
	 * page of the plugin; its label a key of the catalog of the engine.
	 */
	public const PAGES = array(
		'w4os'            => array(
			'kind'  => 'status',
			'label' => 'dashboard_title',
		),
		'w4os-avatars'    => array(
			'list'  => 'avatars',
			'label' => 'manage_title',
		),
		'w4os-models'     => array(
			'settings' => 'models',
			'label'    => 'settings_models',
		),
		'w4os-regions'    => array(
			'list'  => 'regions',
			'label' => 'regions_title',
		),
		'w4os-simulators' => array(
			'list'  => 'simulators',
			'label' => 'simulators_title',
		),
		'w4os-search'     => array(
			'settings' => 'search',
			'label'    => 'settings_menu_search',
		),
		'w4os-guide'      => array(
			'settings' => 'guide',
			'label'    => 'settings_menu_guide',
		),
		'w4os-economy'    => array(
			'settings' => 'economy',
			'label'    => 'settings_menu_economy',
		),
		'w4os-offline'    => array(
			'settings' => 'offline',
			'label'    => 'settings_menu_offline',
		),
		'w4os-assets'     => array(
			'settings' => 'assets',
			'label'    => 'settings_menu_assets',
		),
		'w4os-shortcodes' => array( 'kind' => 'shortcodes' ),
		'w4os-settings'   => array( 'kind' => 'settings' ),
	);

	/** The tabs of the Settings page after its Connection: groups of settings of the engine. */
	public const SETTINGS_TABS = array(
		'grid'    => 'settings_menu_grid',
		'avatars' => 'settings_avatars',
		'map'     => 'settings_menu_map',
	);

	/** @var array<string,ListTable> the table of a list page, made before the page is sent */
	private static array $tables = array();

	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );
		add_action( 'admin_notices', array( self::class, 'notices' ) );
		add_filter( 'set-screen-option', static fn ( $keep, $option, $value ) => 'w4os_per_page' === $option ? (int) $value : $keep, 10, 3 );
	}

	/** The label of a page in the menu. */
	public static function label( string $slug ): string {
		return match ( self::PAGES[ $slug ]['kind'] ?? '' ) {
			'shortcodes' => __( 'Shortcodes', 'w4os' ),
			'settings'   => __( 'Settings', 'w4os' ),
			default      => Texts::t( (string) ( self::PAGES[ $slug ]['label'] ?? $slug ) ),
		};
	}

	public static function menu(): void {
		$connected = Connection::get()->configured();
		add_menu_page( 'OpenSimulator', 'OpenSimulator', self::CAPABILITY, 'w4os', array( self::class, 'render' ), plugins_url( 'images/opensimulator-logo-24x14.png', W4OS_PLUGIN_FILE ), 2 );
		foreach ( self::PAGES as $slug => $page ) {
			// Without a grid, the pages that tell so and connect it
			if ( ! $connected && ! isset( $page['kind'] ) ) {
				continue;
			}
			$hook = add_submenu_page( 'w4os', self::label( $slug ) . ' ‹ OpenSimulator', self::label( $slug ), self::CAPABILITY, $slug, array( self::class, 'render' ) );
			false === $hook || add_action( "load-$hook", static fn () => self::load( $slug ) );
		}
	}

	/** What a page does before it is sent: a form saved, an action of a row done, its table prepared. */
	private static function load( string $slug ): void {
		$page = self::PAGES[ $slug ];
		Notices::restore();
		if ( isset( $page['list'] ) ) {
			ListTable::act( $page['list'], $slug );
			add_screen_option(
				'per_page',
				array(
					'default' => 50,
					'option'  => 'w4os_per_page',
				)
			);
			self::$tables[ $slug ] = new ListTable( $page['list'], $slug );
			self::$tables[ $slug ]->prepare_items();
		} elseif ( isset( $page['settings'] ) ) {
			SettingsPage::save( $page['settings'] );
		} elseif ( 'settings' === $page['kind'] ) {
			$tab = self::tab();
			'connection' === $tab ? ConnectionPage::save() : SettingsPage::save( $tab );
		} elseif ( 'status' === $page['kind'] ) {
			StatusPage::load();
		}
	}

	/** The tab of the Settings page the address asks. */
	public static function tab(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a tab is read
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'connection';

		return isset( self::SETTINGS_TABS[ $tab ] ) && Connection::get()->configured() ? $tab : 'connection';
	}

	public static function render(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a page is read
		$slug = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : 'w4os';
		$page = self::PAGES[ $slug ] ?? self::PAGES['w4os'];
		echo '<div class="wrap w4os-admin">';
		if ( isset( $page['list'] ) ) {
			self::list( $slug, $page['list'] );
		} elseif ( isset( $page['settings'] ) ) {
			SettingsPage::render( $page['settings'] );
		} elseif ( 'settings' === $page['kind'] ) {
			$tab = self::tab();
			echo '<h1>' . esc_html( sprintf( '%s ‹ OpenSimulator', __( 'Settings', 'w4os' ) ) ) . '</h1><nav class="nav-tab-wrapper">';
			foreach ( array( 'connection' => null ) + ( Connection::get()->configured() ? self::SETTINGS_TABS : array() ) as $name => $label ) {
				printf( '<a class="nav-tab%s" href="%s">%s</a>', $name === $tab ? ' nav-tab-active' : '', esc_url( Routes::admin( 'w4os-settings', 'connection' === $name ? array() : array( 'tab' => $name ) ) ), esc_html( null === $label ? __( 'Connection', 'w4os' ) : Texts::t( $label ) ) );
			}
			echo '</nav>';
			'connection' === $tab ? ConnectionPage::render() : SettingsPage::render( $tab, false );
		} elseif ( 'shortcodes' === $page['kind'] ) {
			ShortcodesPage::render();
		} else {
			StatusPage::render();
		}
		echo '</div>';
	}

	/** A list page: its title, the button that makes an item, its views, search, table. */
	private static function list( string $slug, string $type ): void {
		$table = self::$tables[ $slug ] ?? null;
		echo '<h1 class="wp-heading-inline">' . esc_html( self::label( $slug ) ) . '</h1><hr class="wp-header-end">';
		if ( null === $table || null !== $table->error() ) {
			printf( '<div class="notice notice-error inline"><p>%s</p></div>', esc_html( (string) ( $table?->error() ?? '' ) ) );

			return;
		}
		$table->views();
		echo '<form method="get"><input type="hidden" name="page" value="' . esc_attr( $slug ) . '">';
		$placeholder = (string) ( $table->view()->list['texts']['placeholder'] ?? '' );
		null === $table->view()->list['search'] || $table->search_box( '' === $placeholder ? __( 'Search', 'w4os' ) : Texts::t( $placeholder ), 'w4os-' . $type );
		$table->display();
		echo '</form>';
	}

	public static function assets( string $hook ): void {
		if ( ! str_contains( $hook, 'w4os' ) ) {
			return;
		}
		wp_enqueue_style( 'w4os-admin', plugins_url( 'assets/admin.css', W4OS_PLUGIN_FILE ), array(), W4OS_VERSION );
		wp_enqueue_script( 'w4os-admin', plugins_url( 'assets/admin.js', W4OS_PLUGIN_FILE ), array(), W4OS_VERSION, true );
	}

	/** The notices of the plugin on its pages; everywhere in the admin, that the grid is not connected yet. */
	public static function notices(): void {
		$screen = get_current_screen();
		$ours   = null !== $screen && str_contains( (string) $screen->id, 'w4os' );
		if ( $ours ) {
			echo Notices::take(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by Notices
		} elseif ( current_user_can( self::CAPABILITY ) && ! Connection::get()->configured() ) {
			printf( '<div class="notice notice-warning"><p><strong>w4os</strong>: %s <a href="%s">%s</a></p></div>', esc_html__( 'The site is not connected to a grid yet.', 'w4os' ), esc_url( Routes::admin( 'w4os-settings' ) ), esc_html__( 'Connect it', 'w4os' ) );
		}
	}
}
