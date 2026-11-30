<?php

namespace W4OS\WP\Front;

use W4OS\WP\Access;
use W4OS\WP\Connection;
use W4OS\WP\Routes;
use W4OS\WP\Texts;
use W4OS\WP\Users\Viewer;

/**
 * The menu of the visitor (their name and what they may do, or how to sign in), as the contract of the engine says it (`x-menu`)
 * and the views work it out (UserMenu::of): a block of the navigation of a block theme, drawn with the submenu and the links of
 * WordPress itself, and the same entry in a classic menu. Nothing here says which items there are.
 */
final class UserMenu {

	/** The block, inside the Navigation block of WordPress. */
	public const BLOCK = 'w4os/user-menu';

	/** The address of the entry that stands for the menu in a classic menu. */
	public const PLACE = '#w4os-user-menu';

	public static function register(): void {
		add_action( 'init', array( self::class, 'block' ) );
		add_filter( 'wp_nav_menu_objects', array( self::class, 'classic' ), 10 );
		add_action( 'admin_head-nav-menus.php', array( self::class, 'offered' ) );
	}

	/**
	 * Who looks at the page: signed in (an account of WordPress, or an avatar alone), their name (their avatar's, else their
	 * account's), whether they have an avatar, their user level.
	 *
	 * @return array{signedIn: bool, name: ?string, avatar: bool, level: int}
	 */
	public static function visitor(): array {
		$avatar = Viewer::avatar();
		$user   = is_user_logged_in() ? wp_get_current_user() : null;
		$name   = null === $avatar ? ( null === $user ? null : (string) $user->display_name ) : (string) ( $avatar['name'] ?? '' );

		return array(
			'signedIn' => null !== $avatar || null !== $user,
			'name'     => $name,
			'avatar'   => null !== $avatar,
			'level'    => Access::level(),
		);
	}

	/**
	 * The address of each page the contract names, on this site, for this request: null for one the site has none of.
	 *
	 * @param list<string> $names the pages of the contract
	 * @return array<string,?string>
	 */
	public static function pages( array $names ): array {
		$here  = self::here();
		$pages = array();
		foreach ( $names as $name ) {
			$pages[ $name ] = match ( $name ) {
				'profile'  => Routes::profileUrl(),
				'edit'     => add_query_arg( Profile::EDIT, 1, Routes::profileUrl() ),
				// An avatar signed in alone leaves by the profile page, an account of WordPress by WordPress
				'logout'   => Viewer::alone() ? add_query_arg( Profile::LEAVE, wp_create_nonce( Profile::LEAVE ), Routes::profileUrl() ) : wp_logout_url( $here ),
				'login'    => wp_login_url( $here ),
				'register' => AccountForms::open() ? AccountForms::pageOf( 'register' ) : null,
				'forgot'   => wp_lostpassword_url(),
				default    => null,
			};
		}

		return $pages;
	}

	/** The address of the page being shown, where a visitor comes back after signing in or out. */
	private static function here(): string {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- an address of this site, cleaned by esc_url_raw
		return esc_url_raw( home_url( (string) wp_unslash( $_SERVER['REQUEST_URI'] ?? '/' ) ) );
	}

	/**
	 * The items of the menu for who looks at the page; none while the site is not connected to its grid.
	 *
	 * @return list<array{name: string, label: string, url: ?string, children: list<array<string,mixed>>}>
	 */
	public static function items(): array {
		if ( ! Connection::get()->configured() ) {
			return array();
		}
		try {
			$menu = Connection::get()->contract()->menuOf();

			return \W4OS\Views\UserMenu::of( $menu['items'], self::visitor(), self::pages( array_keys( $menu['pages'] ) ), static fn ( string $key ): string => Texts::t( $key ) );
		} catch ( \Throwable ) {
			return array();
		}
	}

	/** The block of the navigation: drawn by the site, its place in the editor by the script of the blocks. */
	public static function block(): void {
		register_block_type(
			self::BLOCK,
			array(
				'api_version'     => 3,
				'title'           => Texts::t( 'user_menu' ),
				'category'        => 'theme',
				'icon'            => 'admin-users',
				'parent'          => array( 'core/navigation' ),
				// What the navigation gives its own items, passed on to the ones drawn here
				'uses_context'    => \WP_Block_Type_Registry::get_instance()->get_registered( 'core/navigation-submenu' )?->uses_context ?? array(),
				'supports'        => array(
					'html'     => false,
					'reusable' => false,
				),
				'editor_script'   => 'w4os-blocks',
				'render_callback' => array( self::class, 'render' ),
			)
		);
	}

	/**
	 * The menu as items of the navigation it is in: each a link of WordPress, or its submenu when it has items under it.
	 *
	 * @param array<string,mixed> $attributes
	 */
	public static function render( array $attributes, string $content, \WP_Block $block ): string {
		$html = '';
		foreach ( self::items() as $item ) {
			$html .= ( new \WP_Block( self::parsed( $item ), $block->context ) )->render();
		}

		return $html;
	}

	/**
	 * An item as a block of the navigation of WordPress: a link, or a submenu of links.
	 *
	 * @param array{name: string, label: string, url: ?string, children: list<array<string,mixed>>} $item
	 * @return array<string,mixed>
	 */
	public static function parsed( array $item ): array {
		$children = array_map( array( self::class, 'parsed' ), (array) $item['children'] );

		return array(
			'blockName'    => array() === $children ? 'core/navigation-link' : 'core/navigation-submenu',
			'attrs'        => array(
				'label'     => esc_html( $item['label'] ),
				'url'       => (string) ( $item['url'] ?? '#' ),
				'kind'      => 'custom',
				'className' => 'w4os-user-menu-' . sanitize_html_class( $item['name'] ),
			),
			'innerBlocks'  => $children,
			'innerHTML'    => '',
			'innerContent' => array_fill( 0, count( $children ), null ),
		);
	}

	/**
	 * In a classic menu: the entry that stands for the menu is replaced by its items for who looks at the page.
	 *
	 * @param array<int,object> $entries the entries of the menu, sorted
	 * @return array<int,object>
	 */
	public static function classic( $entries ) {
		$shown = array();
		foreach ( (array) $entries as $entry ) {
			if ( self::PLACE !== ( $entry->url ?? '' ) ) {
				$shown[] = $entry;
				continue;
			}
			foreach ( self::items() as $position => $item ) {
				$shown = array( ...$shown, ...self::entries( $item, $entry, (int) $entry->menu_item_parent, (int) $entry->ID * 1000 + $position * 100 ) );
			}
		}
		// Their place in the menu, in order
		foreach ( $shown as $position => $entry ) {
			$entry->menu_order = $position + 1;
		}

		return $shown;
	}

	/**
	 * An item and the ones under it as entries of a classic menu, made from the entry they stand for.
	 *
	 * @param array{name: string, label: string, url: ?string, children: list<array<string,mixed>>} $item
	 * @return list<object>
	 */
	private static function entries( array $item, object $from, int $parent, int $id ): array {
		$entry                   = clone $from;
		$entry->ID               = $id;
		$entry->db_id            = $id;
		$entry->menu_item_parent = (string) $parent;
		$entry->title            = esc_html( $item['label'] );
		$entry->url              = (string) ( $item['url'] ?? '#' );
		$entry->current          = false;
		$entry->classes          = array( 'menu-item', 'w4os-user-menu-' . sanitize_html_class( $item['name'] ), ...( array() === $item['children'] ? array() : array( 'menu-item-has-children' ) ) );
		$entries                 = array( $entry );
		foreach ( (array) $item['children'] as $position => $child ) {
			$entries = array( ...$entries, ...self::entries( $child, $from, $id, $id + $position + 1 ) );
		}

		return $entries;
	}

	/** In the editor of the classic menus: a box that adds the entry of the menu, as WordPress adds a custom link. */
	public static function offered(): void {
		add_meta_box( 'w4os-user-menu', 'OpenSimulator', array( self::class, 'offer' ), 'nav-menus', 'side', 'low' );
	}

	/** The box: one entry to tick and add, in the markup the menu editor of WordPress reads. */
	public static function offer(): void {
		$title = Texts::t( 'user_menu' );
		printf(
			'<div id="posttype-w4os-user-menu" class="posttypediv"><div id="tabs-panel-w4os-user-menu" class="tabs-panel tabs-panel-active"><ul id="w4os-user-menu-checklist" class="categorychecklist form-no-clear"><li><label class="menu-item-title"><input type="checkbox" class="menu-item-checkbox" name="menu-item[-1][menu-item-object-id]" value="-1"> %1$s</label><input type="hidden" class="menu-item-type" name="menu-item[-1][menu-item-type]" value="custom"><input type="hidden" class="menu-item-title" name="menu-item[-1][menu-item-title]" value="%1$s"><input type="hidden" class="menu-item-url" name="menu-item[-1][menu-item-url]" value="%2$s"><input type="hidden" class="menu-item-classes" name="menu-item[-1][menu-item-classes]" value="w4os-user-menu"></li></ul></div><p class="button-controls"><span class="add-to-menu"><button type="submit" class="button-secondary submit-add-to-menu right" value="%3$s" name="add-post-type-menu-item" id="submit-posttype-w4os-user-menu">%3$s</button><span class="spinner"></span></span></p></div>',
			esc_attr( $title ),
			esc_attr( self::PLACE ),
			esc_attr__( 'Add to Menu' )
		);
	}
}
