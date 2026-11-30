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

	/** The attribute a link of the navigation keeps its conditions in, when it is placed in the menu. */
	public const WHEN = 'w4osWhen';

	public static function register(): void {
		add_action( 'init', array( self::class, 'block' ) );
		add_filter( 'block_type_metadata', array( self::class, 'conditional' ) );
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
	public static function items( array $own = array() ): array {
		if ( ! Connection::get()->configured() ) {
			return array();
		}
		try {
			$menu  = Connection::get()->contract()->menuOf();
			$items = $menu['items'];
			// The site's own go under each item of the engine, before the ones it has (the way out stays last); their
			// conditions say to whom
			foreach ( array() === $own ? array() : array_keys( $items ) as $position ) {
				$items[ $position ]['children'] = array( ...$own, ...(array) ( $items[ $position ]['children'] ?? array() ) );
			}

			return \W4OS\Views\UserMenu::of( $items, self::visitor(), self::pages( array_keys( $menu['pages'] ) ), static fn ( string $key ): string => Texts::t( $key ) );
		} catch ( \Throwable ) {
			return array();
		}
	}

	/** The name of the menu, as the contract says it. */
	public static function title(): string {
		try {
			return Texts::t( Connection::get()->contract()->menuOf()['title'] );
		} catch ( \Throwable ) {
			return '';
		}
	}

	/**
	 * The conditions an item of a site may have, as the contract lists them, in the language of the site: each its name, its
	 * label and its values.
	 *
	 * @return list<array{name: string, label: string, values: list<array{value: mixed, label: string}>}>
	 */
	public static function conditions(): array {
		try {
			$said = Connection::get()->contract()->menuOf()['conditions'];
		} catch ( \Throwable ) {
			return array();
		}

		return array_map(
			static fn ( array $condition ): array => array(
				'name'   => (string) $condition['name'],
				'label'  => Texts::t( (string) $condition['label'] ),
				'values' => array_map(
					static fn ( array $value ): array => array(
						'value' => $value['value'],
						'label' => Texts::t( (string) $value['label'] ),
					),
					array_values( (array) ( $condition['values'] ?? array() ) )
				),
			),
			$said
		);
	}

	/**
	 * A link of the navigation of WordPress may keep conditions (when it is placed in the menu).
	 *
	 * @param array<string,mixed> $metadata the definition of a block type
	 * @return array<string,mixed>
	 */
	public static function conditional( $metadata ) {
		if ( 'core/navigation-link' === ( $metadata['name'] ?? '' ) ) {
			$metadata['attributes'][ self::WHEN ] = array( 'type' => 'object' );
		}

		return $metadata;
	}

	/**
	 * The links a site placed in the menu, as items of its own: their text as typed, their address, their conditions (the ones
	 * the contract knows only).
	 *
	 * @param list<array<string,mixed>> $blocks the blocks placed in the menu
	 * @return list<array{name: string, text: string, url: string, when: array<string,mixed>}>
	 */
	public static function own( array $blocks ): array {
		$known = array_column( self::conditions(), 'name' );
		$own   = array();
		foreach ( $blocks as $position => $block ) {
			$text = trim( wp_strip_all_tags( (string) ( $block['attrs']['label'] ?? '' ) ) );
			if ( 'core/navigation-link' !== ( $block['blockName'] ?? '' ) || '' === $text ) {
				continue;
			}
			$own[] = array(
				'name' => 'own-' . ( $position + 1 ),
				'text' => $text,
				'url'  => (string) ( $block['attrs']['url'] ?? '' ),
				'when' => array_intersect_key( (array) ( $block['attrs'][ self::WHEN ] ?? array() ), array_flip( $known ) ),
			);
		}

		return $own;
	}

	/** The block of the navigation: drawn by the site, its place in the editor by the script of the blocks. */
	public static function block(): void {
		register_block_type(
			self::BLOCK,
			array(
				'api_version'     => 3,
				'title'           => self::title(),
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
		foreach ( self::items( self::own( (array) ( $block->parsed_block['innerBlocks'] ?? array() ) ) ) as $item ) {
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
		$under = array();
		foreach ( (array) $entries as $entry ) {
			if ( self::PLACE !== ( $entry->url ?? '' ) ) {
				$shown[] = $entry;
				continue;
			}
			foreach ( self::items() as $position => $item ) {
				$made  = self::entries( $item, $entry, (int) $entry->menu_item_parent, (int) $entry->ID * 1000 + $position * 100 );
				$shown = array( ...$shown, ...$made );
				// The entries a site placed under it follow the item shown
				$under[ (string) $entry->ID ] ??= (string) $made[0]->ID;
			}
		}
		foreach ( $shown as $entry ) {
			isset( $under[ (string) ( $entry->menu_item_parent ?? '' ) ] ) && $entry->menu_item_parent = $under[ (string) $entry->menu_item_parent ];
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
		$title = self::title();
		printf(
			'<div id="posttype-w4os-user-menu" class="posttypediv"><div id="tabs-panel-w4os-user-menu" class="tabs-panel tabs-panel-active"><ul id="w4os-user-menu-checklist" class="categorychecklist form-no-clear"><li><label class="menu-item-title"><input type="checkbox" class="menu-item-checkbox" name="menu-item[-1][menu-item-object-id]" value="-1"> %1$s</label><input type="hidden" class="menu-item-type" name="menu-item[-1][menu-item-type]" value="custom"><input type="hidden" class="menu-item-title" name="menu-item[-1][menu-item-title]" value="%1$s"><input type="hidden" class="menu-item-url" name="menu-item[-1][menu-item-url]" value="%2$s"><input type="hidden" class="menu-item-classes" name="menu-item[-1][menu-item-classes]" value="w4os-user-menu"></li></ul></div><p class="button-controls"><span class="add-to-menu"><button type="submit" class="button-secondary submit-add-to-menu right" value="%3$s" name="add-post-type-menu-item" id="submit-posttype-w4os-user-menu">%3$s</button><span class="spinner"></span></span></p></div>',
			esc_attr( $title ),
			esc_attr( self::PLACE ),
			esc_attr__( 'Add to Menu' )
		);
	}
}
