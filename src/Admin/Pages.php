<?php

namespace W4OS\WP\Admin;

use W4OS\WP\Access;
use W4OS\WP\Connection;
use W4OS\WP\Notices;
use W4OS\WP\Routes;
use W4OS\WP\Texts;

/**
 * The admin pages of the plugin, under the menu OpenSimulator: the pages, tabs and parts the contract of the engine lays out
 * (Layout), each part drawn by its kind through one renderer (a list, a form of settings, the dashboard, the health, the
 * shortcodes). Nothing here knows a page, a field or a column.
 */
final class Pages {

	public const CAPABILITY = 'manage_options';

	/** @var array<string,ListTable> the table of a list page, made before the page is sent */
	private static array $tables = array();

	/** @var array<string,ListTable> the lists of its own the page of an item shows, by type */
	private static array $owned = array();

	/**
	 * On the Plugins page, first of its links: its settings, in the words of WordPress. The grid's own settings (Grid Info),
	 * or where the site is connected to its grid while it is not.
	 *
	 * @param array<string,string> $links
	 * @return array<string,string>
	 */
	public static function settingsLink( $links ) {
		$to = Connection::get()->configured() ? Routes::admin( 'w4os-grid' ) : OwnSettings::url();

		return array( 'settings' => '<a href="' . esc_url( $to ) . '">' . esc_html__( 'Settings' ) . '</a>' ) + (array) $links; // phpcs:ignore WordPress.WP.I18n.MissingArgDomain -- the words of WordPress
	}

	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );
		add_action( 'admin_notices', array( self::class, 'notices' ) );
		add_action( 'wp_dashboard_setup', array( Dashboard::class, 'widgets' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( W4OS_PLUGIN_FILE ), array( self::class, 'settingsLink' ) );
		add_filter( 'set-screen-option', static fn ( $keep, $option, $value ) => 'w4os_per_page' === $option ? (int) $value : $keep, 10, 3 );
	}

	public static function menu(): void {
		add_menu_page( 'OpenSimulator', 'OpenSimulator', self::CAPABILITY, 'w4os', array( self::class, 'render' ), plugins_url( 'images/opensimulator-logo-24x14.png', W4OS_PLUGIN_FILE ), 2 );
		foreach ( Layout::pages() as $slug => $page ) {
			$label = Texts::t( (string) $page['label'] );
			$hook  = add_submenu_page( 'w4os', $label . ' ‹ OpenSimulator', Icons::label( (string) ( $page['icon'] ?? '' ), $label ), self::CAPABILITY, $slug, array( self::class, 'render' ) );
			false === $hook || add_action( "load-$hook", static fn () => self::load( $slug ) );
		}
	}

	/** The item of a list the address asks to open, empty for the list itself. */
	public static function item(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- an item is read
		return isset( $_GET['item'] ) ? sanitize_text_field( wp_unslash( $_GET['item'] ) ) : '';
	}

	/** The tab of a page the address asks, else its first one; empty for a page without tabs. */
	public static function tab( string $slug ): string {
		$tabs = Layout::tabs( $slug );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a tab is read
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';

		return isset( $tabs[ $tab ] ) ? $tab : (string) array_key_first( $tabs );
	}

	/**
	 * The kind of what a page shows: the one of its parts (`list`, `dashboard`, `health`, `shortcodes`), `form` for parts of
	 * settings.
	 *
	 * @param list<array<string,mixed>> $parts
	 */
	private static function kind( array $parts ): string {
		$kind = (string) ( $parts[0]['kind'] ?? '' );

		return in_array( $kind, array( 'settings', 'site', 'bridge' ), true ) ? 'form' : $kind;
	}

	/** What a page does before it is sent: a form saved, an action of a row done, its table prepared. */
	private static function load( string $slug ): void {
		$tab   = self::tab( $slug );
		$parts = Layout::parts( $slug, $tab );
		Notices::restore();
		self::noticeAct();
		// The pages of the grid the site serves, declared to the engine when their address changed
		Access::manager() && DeclaredPages::sync();
		switch ( self::kind( $parts ) ) {
			case 'list':
				$type = (string) $parts[0]['type'];
				$item = self::item();
				// An item of the list opened: its form saved, then shown again with what the engine said
				if ( '' !== $item ) {
					// The lists of its own its page shows, as its list says (the parcels of a region), each filtered on it
					foreach ( (array) ( ItemPage::page( $type, ItemPage::EDIT )['lists'] ?? array() ) as $own ) {
						$table = new ListTable( (string) $own['type'], $slug, array( (string) $own['filter'] => $item ) );
						$table->prepare_items();
						self::$owned[ (string) $own['type'] ] = $table;
					}
					if ( ItemPage::save( $type, $item ) ) {
						Notices::keep();
						wp_safe_redirect( ItemPage::address( (string) ( ItemPage::page( $type, ItemPage::EDIT )['after'] ?? '' ) ) );
						exit;
					}
					break;
				}
				ListTable::act( $type, $slug );
				add_screen_option(
					'per_page',
					array(
						'default' => 50,
						'option'  => 'w4os_per_page',
					)
				);
				self::$tables[ $slug ] = new ListTable( $type, $slug );
				self::$tables[ $slug ]->prepare_items();
				break;
			case 'form':
				SettingsPage::save( "$slug-$tab", self::forms( $parts ) );
				break;
			case 'dashboard':
				UpgradePanel::act();
				Connection::get()->configured() && Dashboard::boxes( (array) ( $parts[0] ?? array() ) );
				break;
			case 'health':
				AccountsPanel::act();
				HealthPage::load();
				break;
		}
	}

	/**
	 * The name of the tab of a page shown beside its children: List for a list, the title of its section for settings of one
	 * section, else the name of the page.
	 *
	 * @param array<string,mixed> $page
	 */
	private static function own( array $page ): string {
		// The name the layout gives the page's own entry among its children
		if ( isset( $page['own'] ) ) {
			return Texts::t( (string) $page['own'] );
		}
		$part = (array) ( $page['parts'][0] ?? array() );
		if ( 'list' === ( $part['kind'] ?? '' ) ) {
			return Texts::t( 'admin_menu_list' );
		}
		$sections = (array) ( $part['sections'] ?? array() );
		if ( 'settings' === ( $part['kind'] ?? '' ) && 1 === count( $sections ) && 1 === count( (array) $page['parts'] ) ) {
			$groups = array_column( (array) ( Connection::get()->contract()->settingsOf( (string) $part['group'] )['groups'] ?? array() ), 'label', 'name' );
			if ( isset( $groups[ $sections[0] ] ) ) {
				return Texts::t( (string) $groups[ $sections[0] ] );
			}
		}

		return Texts::t( (string) $page['label'] );
	}

	/** The tabs of a page, the first one at the address of the page. */
	/**
	 * The name of a page of the layout: its label; the page of the settings of the platform alone is named after it.
	 *
	 * @param array<string,mixed> $page
	 */
	public static function named( array $page ): string {
		$kinds = array_column( (array) ( $page['parts'] ?? array() ), 'kind' );

		return array( 'bridge' ) === $kinds ? 'WordPress' : Texts::t( (string) ( $page['label'] ?? '' ) );
	}

	private static function tabs( string $slug, string $current ): void {
		// An item of the list opened is a tab of its own, the only one that shows it: beside its list where the page has no other tab
		$item = 'list' === self::kind( Layout::parts( $slug, $current ) ) ? self::item() : '';
		$tabs = Layout::tabs( $slug, '' !== $item );
		if ( array() === $tabs ) {
			return;
		}
		echo '<nav class="nav-tab-wrapper">';
		foreach ( $tabs as $name => $tab ) {
			$label = '' === $name ? self::own( $tab ) : self::named( $tab );
			printf( '<a class="nav-tab%s" href="%s">%s</a>', $name === $current && '' === $item ? ' nav-tab-active' : '', esc_url( Routes::admin( $slug, array_key_first( $tabs ) === $name ? array() : array( 'tab' => $name ) ) ), Icons::label( (string) ( $tab['icon'] ?? '' ), $label ) );
		}
		'' === $item || printf( '<a class="nav-tab nav-tab-active" href="%s">%s</a>', esc_url( add_query_arg( array() ) ), esc_html( ItemPage::title( (string) Layout::parts( $slug, $current )[0]['type'], $item ) ) );
		echo '</nav>';
	}

	public static function render(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a page is read
		$slug  = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : 'w4os';
		$pages = Layout::pages();
		$slug  = isset( $pages[ $slug ] ) ? $slug : 'w4os';
		$tab   = self::tab( $slug );
		$parts = Layout::parts( $slug, $tab );
		// An item open is the title of its page, else the page's label
		$item  = 'list' === self::kind( $parts ) ? self::item() : '';
		$title = '' !== $item ? ItemPage::heading( (string) $parts[0]['type'], ItemPage::name( (string) $parts[0]['type'], $item ) ) : ( 'w4os' === $slug ? 'OpenSimulator' : Texts::t( (string) ( $pages[ $slug ]['label'] ?? '' ) ) );
		echo '<div class="wrap w4os-admin"><h1>' . esc_html( $title ) . '</h1>';
		self::tabs( $slug, $tab );
		switch ( self::kind( $parts ) ) {
			case 'list':
				'' === self::item()
					? self::list( $slug, (string) $parts[0]['type'] )
					: ItemPage::render( (string) $parts[0]['type'], self::item() );
				foreach ( '' === self::item() ? array() : self::$owned as $type => $table ) {
					echo '<h2 class="title">' . esc_html( Texts::t( (string) ( $table->view()?->list['texts']['title'] ?? $type ) ) ) . '</h2>';
					null === $table->error() ? $table->display() : printf( '<div class="notice notice-error inline"><p>%s</p></div>', esc_html( (string) $table->error() ) );
				}
				break;
			case 'form':
				$shown = (array) ( Layout::tabs( $slug )[ $tab ] ?? $pages[ $slug ] ?? array() );
				// The names the tab goes by (its label, the one of its own entry): a group named so has no title of its own
				SettingsPage::render( "$slug-$tab", self::forms( $parts ), self::named( $shown ), Layout::headings( $shown ), array_values( array_unique( array_filter( array( self::named( $shown ), isset( $shown['own'] ) ? Texts::t( (string) $shown['own'] ) : '' ) ) ) ) );
				// What the page shows after its settings (the shortcodes they are for)
				in_array( 'shortcodes', array_column( $parts, 'kind' ), true ) && ShortcodesPage::render();
				break;
			case 'shortcodes':
				ShortcodesPage::render();
				break;
			case 'health':
				HealthPage::render();
				AccountsPanel::report();
				break;
			default:
				StatusPage::render( (array) ( $parts[0] ?? array() ) );
		}
		echo '</div>';
	}

	/**
	 * The parts of a page that are forms of settings (of the grid, of the site), in their order.
	 *
	 * @param list<array<string,mixed>> $parts
	 * @return list<array<string,mixed>>
	 */
	private static function forms( array $parts ): array {
		return array_values( array_filter( $parts, static fn ( array $part ): bool => in_array( $part['kind'] ?? '', array( 'settings', 'site', 'bridge' ), true ) ) );
	}

	/** A list page: its views, search, table. */
	private static function list( string $slug, string $type ): void {
		$table = self::$tables[ $slug ] ?? null;
		if ( null === $table || null !== $table->error() ) {
			printf( '<div class="notice notice-error inline"><p>%s</p></div>', esc_html( (string) ( $table?->error() ?? '' ) ) );

			return;
		}
		$table->views();
		echo '<form method="get"><input type="hidden" name="page" value="' . esc_attr( $slug ) . '">';
		$tab = self::tab( $slug );
		array_key_first( Layout::tabs( $slug ) ) === $tab || print( '<input type="hidden" name="tab" value="' . esc_attr( $tab ) . '">' );
		$placeholder = (string) ( $table->view()->list['texts']['placeholder'] ?? '' );
		null === $table->view()->list['search'] || $table->search_box( '' === $placeholder ? Texts::t( 'search' ) : Texts::t( $placeholder ), 'w4os-' . $type );
		$table->display();
		echo '</form>';
	}

	public static function assets( string $hook ): void {
		// On the Dashboard of WordPress: the style of the cards its boxes hold, nothing else
		// The icons of the menu of the plugin, on every page that shows it
		if ( current_user_can( self::CAPABILITY ) ) {
			wp_enqueue_style( 'w4os-tabler-icons', \W4OS\WP\Assets::iconsUrl(), array(), W4OS_VERSION );
			wp_add_inline_style( 'w4os-tabler-icons', '#adminmenu .toplevel_page_w4os .wp-submenu .ti { font-size: 16px; width: 1.2em; margin-right: .2em; vertical-align: -2px; opacity: .8; }' );
		}
		if ( 'index.php' === $hook && current_user_can( self::CAPABILITY ) ) {
			wp_enqueue_style( 'w4os-admin', plugins_url( 'assets/admin.css', W4OS_PLUGIN_FILE ), array(), Routes::version( 'assets/admin.css' ) );
		}
		if ( ! str_contains( $hook, 'w4os' ) ) {
			return;
		}
		wp_enqueue_style( 'w4os-admin', plugins_url( 'assets/admin.css', W4OS_PLUGIN_FILE ), array(), Routes::version( 'assets/admin.css' ) );
		// The chooser of a page of the site, filtered as one types (Tom Select, as the Grav plugin)
		wp_enqueue_style( 'w4os-tom-select', plugins_url( 'vendor/npm-asset/tom-select/dist/css/tom-select.min.css', W4OS_PLUGIN_FILE ), array(), W4OS_VERSION );
		wp_enqueue_script( 'w4os-tom-select', plugins_url( 'vendor/npm-asset/tom-select/dist/js/tom-select.complete.min.js', W4OS_PLUGIN_FILE ), array(), W4OS_VERSION, true );
		wp_enqueue_script( 'w4os-groups', plugins_url( 'assets/groups.js', W4OS_PLUGIN_FILE ), array(), Routes::version( 'assets/groups.js' ), true );
		wp_enqueue_script( 'w4os-admin', plugins_url( 'assets/admin.js', W4OS_PLUGIN_FILE ), array( 'w4os-tom-select', 'w4os-groups' ), Routes::version( 'assets/admin.js' ), true );
	}

	/**
	 * The notices the engine has for every page of the admin now, for who manages the grid; none when it cannot tell.
	 *
	 * @return list<array<string,mixed>>
	 */
	public static function standing(): array {
		$connection = Connection::get();
		if ( ! $connection->configured() || ! Access::manager() ) {
			return array();
		}
		try {
			$listed = $connection->contract()->adminOf()['notices'] ?? null;

			return is_array( $listed ) && isset( $listed['path'] ) ? \W4OS\Views\Notice::listed( $connection->engine()->call( (string) ( $listed['method'] ?? 'GET' ), (string) $listed['path'] ) ) : array();
		} catch ( \W4OS\Engine\Client\EngineException ) {
			// An engine that cannot tell has no notice; what is wrong with it is told elsewhere
			return array();
		}
	}

	/**
	 * The notices the engine has for every page of the admin (`x-admin.notices`: a restart that is needed...), for who manages
	 * the grid: each a notice of WordPress under the name of the plugin, in the words of the catalog, a command shown as code.
	 */
	public static function engineNotices(): string {
		$notices = self::standing();
		$html = '';
		foreach ( $notices as $notice ) {
			$html .= sprintf( '<div class="notice notice-%s w4os-engine-notice"><p><strong>w4os:</strong> %s</p>%s</div>', esc_attr( $notice['level'] ), \W4OS\Views\Notice::html( Texts::notice( $notice ) ), self::noticeButton( $notice ) );
		}

		return $html;
	}

	private const NOTICE_NONCE = 'w4os-notice';

	/** Where the actions of the reminders shown to a manager are kept, until it does one. */
	private static function kept(): string {
		return 'w4os_reminders_u' . get_current_user_id();
	}

	/**
	 * The button that does what a notice asks (its `action`: Restart now), the question of the engine asked first; empty for a
	 * notice with nothing to do, or for who may not (the access of the action).
	 *
	 * @param array<string,mixed> $notice
	 */
	public static function noticeButton( array $notice ): string {
		$action = $notice['action'] ?? null;
		if ( ! is_array( $action ) || null === \W4OS\Views\Notice::request( $action ) || ! \W4OS\Views\Notice::allows( $action, Access::level() ) ) {
			return '';
		}

		// The ways it may be done (a restart of simulators: when the avatars have left, or now), the default chosen
		$ways = '';
		foreach ( array_filter( (array) ( $action['choices'] ?? array() ), 'is_array' ) as $choice ) {
			$ways .= sprintf( '<label><input type="radio" name="w4os_choice" value="%s"%s> %s</label> ', esc_attr( (string) $choice['name'] ), empty( $choice['default'] ) ? '' : ' checked', esc_html( Texts::t( (string) ( $choice['label'] ?? $choice['name'] ) ) ) );
		}

		// One line above the ways says what they do; the button names what restarts (a simulator by its name: its labelParams)
		return sprintf(
			'<form method="post" class="w4os-notice-action"><input type="hidden" name="w4os_notice" value="%s">%s%s<p>%s<button type="submit" class="button"%s>%s</button></p></form>',
			esc_attr( (string) ( $notice['code'] ?? '' ) ),
			wp_nonce_field( self::NOTICE_NONCE, '_wpnonce', true, false ),
			'' === $ways || ! isset( $action['choicesHelp'] ) ? '' : '<p class="w4os-choices-help">' . esc_html( Texts::t( (string) $action['choicesHelp'] ) ) . '</p>',
			$ways,
			isset( $action['ask'] ) ? ' data-w4os-ask="' . esc_attr( Texts::t( (string) $action['ask'] ) ) . '"' : '',
			esc_html( Texts::t( (string) ( $action['label'] ?? 'action_restart' ), array_map( 'strval', (array) ( $action['labelParams'] ?? array() ) ) ) )
		);
	}

	/**
	 * What the engine leaves to do after a save (its reminders), told as notices, each with its button; their actions are kept
	 * for the manager: its button does what the engine said, never what is posted.
	 *
	 * @param list<mixed> $reminders
	 */
	public static function remind( array $reminders ): void {
		$actions = array();
		foreach ( $reminders as $reminder ) {
			if ( is_array( $reminder ) && isset( $reminder['code'] ) && is_array( $reminder['action'] ?? null ) ) {
				$actions[ (string) $reminder['code'] ] = $reminder['action'];
			}
			Notices::add( 'warning', \W4OS\Views\Notice::html( Texts::notice( is_array( $reminder ) ? $reminder : (string) $reminder ) ), true, is_array( $reminder ) ? self::noticeButton( $reminder ) : '', is_array( $reminder ) ? (string) ( $reminder['code'] ?? '' ) : '' );
		}
		array() === $actions || set_transient( self::kept(), $actions + (array) get_transient( self::kept() ), HOUR_IN_SECONDS );
	}

	/**
	 * Does what a notice asks (its nonce checked): the notice as the engine gives it now, found by its code, else a reminder
	 * shown to this manager; then the page again with what was said.
	 */
	private static function noticeAct(): void {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! isset( $_POST['w4os_notice'] ) ) {
			return;
		}
		check_admin_referer( self::NOTICE_NONCE );
		$code = sanitize_text_field( wp_unslash( $_POST['w4os_notice'] ) );
		try {
			$connection = Connection::get();
			$listed     = (array) ( $connection->contract()->adminOf()['notices'] ?? array() );
			$notices    = isset( $listed['path'] ) ? array_column( \W4OS\Views\Notice::listed( $connection->engine()->call( (string) ( $listed['method'] ?? 'GET' ), (string) $listed['path'] ) ), null, 'code' ) : array();
			$kept       = (array) get_transient( self::kept() );
			$action     = $notices[ $code ]['action'] ?? $kept[ $code ] ?? null;
			unset( $kept[ $code ] );
			set_transient( self::kept(), $kept, HOUR_IN_SECONDS );
			$request = is_array( $action ) && Access::manager() && \W4OS\Views\Notice::allows( $action, Access::level() ) ? \W4OS\Views\Notice::request( $action, isset( $_POST['w4os_choice'] ) ? sanitize_key( wp_unslash( $_POST['w4os_choice'] ) ) : null ) : null;
			if ( null === $request ) {
				Notices::add( 'error', Texts::t( 'error_invalid_request' ) );
			} else {
				$connection->engine()->call( $request['method'], $request['path'], $request['data'], array(), false );
				Notices::add( 'success', Texts::t( \W4OS\Views\Done::key( 'restart' ), array( (string) ( $action['name'] ?? '' ) ) ) );
			}
		} catch ( \W4OS\Engine\Client\EngineException $e ) {
			Notices::add( 'error', Texts::error( $e ) );
		}
		Notices::keep();
		wp_safe_redirect( remove_query_arg( 'settings-updated' ) );
		exit;
	}

	/** The notices of the plugin on its pages; everywhere in the admin, that the grid is not connected yet. */
	public static function notices(): void {
		$screen = get_current_screen();
		$ours   = null !== $screen && str_contains( (string) $screen->id, 'w4os' );
		if ( $ours ) {
			// What a save left to do is told once: by the notice the engine keeps for every page, when it has it
			Notices::without( array_column( self::standing(), 'code' ) );
			echo Notices::take(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by Notices
			echo self::engineNotices(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by engineNotices()
			// The notices the contract gives its dashboard, on that page
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a page is read
			$slug  = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
			$parts = Connection::get()->configured() ? Layout::parts( $slug, self::tab( $slug ) ) : array();
			'dashboard' === self::kind( $parts ) && print( Dashboard::notices( (array) $parts[0] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by Dashboard
		} elseif ( current_user_can( self::CAPABILITY ) && ! Connection::get()->configured() ) {
			printf( '<div class="notice notice-warning"><p><strong>w4os</strong>: %s <a href="%s">%s</a></p></div>', esc_html( Texts::t( 'site_not_connected' ) ), esc_url( OwnSettings::url() ), esc_html( Texts::t( 'site_connect' ) ) );
		}
	}
}
