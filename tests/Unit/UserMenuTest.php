<?php

use Brain\Monkey\Functions;
use W4OS\WP\Front\UserMenu;
use W4OS\WP\Texts;

/** A site connected to its grid, whose registration is open, seen by a visitor. */
function menu_site(?object $user = null): void
{
    pages_site();
    Functions\when('is_user_logged_in')->justReturn(null !== $user);
    Functions\when('wp_get_current_user')->justReturn($user ?? (object) ['ID' => 0, 'display_name' => '']);
    Functions\when('get_current_user_id')->justReturn($user->ID ?? 0);
    Functions\when('user_can')->justReturn(false);
    Functions\when('current_user_can')->justReturn(false);
    Functions\when('wp_login_url')->alias(fn ($to = '') => 'https://site.test/profile/?redirect_to='.rawurlencode($to));
    Functions\when('wp_logout_url')->alias(fn ($to = '') => 'https://site.test/w/wp-login.php?action=logout&_wpnonce=n&redirect_to='.rawurlencode($to));
    Functions\when('wp_lostpassword_url')->justReturn('https://site.test/profile/?w4os_forgot=1');
    Functions\when('wp_create_nonce')->justReturn('n');
    Functions\when('esc_url_raw')->returnArg();
    Functions\when('sanitize_html_class')->returnArg();
    $_SERVER['REQUEST_URI'] = '/news/';
    W4OS\WP\Users\Viewer::reset();
}

describe('menu of the visitor', function () {
    test('signed out: the sign-in page, under it the registration and the forgotten password, as the contract orders them', function () {
        menu_site();
        $items = UserMenu::items();

        expect(array_column($items, 'name'))->toBe(['login'])
            ->and($items[0]['label'])->toBe(Texts::t('log_in'))
            ->and($items[0]['url'])->toBe('https://site.test/profile/?redirect_to='.rawurlencode('https://site.test/news/'))
            ->and(array_column($items[0]['children'], 'name'))->toBe(['register', 'forgot'])
            ->and($items[0]['children'][0]['url'])->toBe('https://site.test/profile/?w4os_register=1');
    });

    test('an account of WordPress without an avatar: its own name, the making of its avatar, and the way out by WordPress; nothing to edit', function () {
        menu_site((object) ['ID' => 7, 'display_name' => 'Ada Site']);
        $items = UserMenu::items();

        expect(UserMenu::visitor())->toBe(['signedIn' => true, 'name' => 'Ada Site', 'avatar' => false, 'level' => 0])
            ->and(array_column($items, 'name'))->toBe(['me'])
            ->and($items[0]['label'])->toBe('Ada Site')
            ->and(array_column($items[0]['children'], 'name'))->toBe(['create', 'logout'])
            ->and($items[0]['children'][0]['url'])->toBe('https://site.test/profile/?w4os_register=1')
            ->and($items[0]['children'][1]['url'])->toContain('action=logout', rawurlencode('https://site.test/news/'));
    });

    test('an item with items under it is a submenu of WordPress, one without is a link; each named for its theme', function () {
        Functions\when('sanitize_html_class')->returnArg();
        $parsed = UserMenu::parsed(['name' => 'me', 'label' => 'Ada <Love>', 'url' => 'https://site.test/profile/', 'children' => [['name' => 'logout', 'label' => 'Logout', 'url' => 'https://site.test/out', 'children' => []]]]);

        expect($parsed['blockName'])->toBe('core/navigation-submenu')
            ->and($parsed['attrs'])->toBe(['label' => 'Ada &lt;Love&gt;', 'url' => 'https://site.test/profile/', 'kind' => 'custom', 'className' => 'w4os-user-menu-me'])
            ->and($parsed['innerContent'])->toBe([null])
            ->and($parsed['innerBlocks'][0]['blockName'])->toBe('core/navigation-link')
            ->and($parsed['innerBlocks'][0]['attrs']['url'])->toBe('https://site.test/out');
    });

    test('in a classic menu the entry that stands for it becomes its items, the ones under it attached to it; the other entries stay', function () {
        menu_site();
        $entry = fn (int $id, string $url, string $title) => (object) ['ID' => $id, 'db_id' => $id, 'menu_item_parent' => '0', 'url' => $url, 'title' => $title, 'classes' => ['menu-item'], 'menu_order' => $id];
        $shown = UserMenu::classic([$entry(3, 'https://site.test/news/', 'News'), $entry(4, UserMenu::PLACE, 'User menu')]);

        expect(array_column($shown, 'title'))->toBe(['News', Texts::t('log_in'), Texts::t('register'), Texts::t('forgot_title')])
            ->and($shown[1]->menu_item_parent)->toBe('0')
            ->and($shown[1]->classes)->toContain('menu-item-has-children')
            ->and($shown[2]->menu_item_parent)->toBe((string) $shown[1]->ID)
            ->and($shown[3]->menu_item_parent)->toBe((string) $shown[1]->ID)
            ->and(array_unique(array_column($shown, 'ID')))->toHaveCount(4)
            ->and(array_column($shown, 'menu_order'))->toBe([1, 2, 3, 4]);
    });

    test('its name and the conditions a site may put on its own links are the ones of the contract, in the language of the site', function () {
        menu_site();
        $conditions = UserMenu::conditions();

        expect(UserMenu::title())->toBe(Texts::t('account_menu'))
            ->and(array_column($conditions, 'name'))->toBe(['signedIn', 'avatar', 'level'])
            ->and($conditions[0]['values'])->toBe([['value' => true, 'label' => Texts::t('menu_signed_in')], ['value' => false, 'label' => Texts::t('menu_signed_out')]])
            ->and($conditions[2]['values'][0]['value'])->toBe(0);
    });

    test('the links a site places in it go under the item shown, before its own, each to whom its conditions say', function () {
        Functions\when('wp_strip_all_tags')->alias('strip_tags');
        $link = fn (string $label, string $url, ?array $when = null) => ['blockName' => 'core/navigation-link', 'attrs' => ['label' => $label, 'url' => $url] + (null === $when ? [] : [UserMenu::WHEN => $when])];
        $placed = [$link('<strong>My land</strong>', 'https://site.test/land/', ['signedIn' => true, 'avatar' => true, 'unknown' => 1]), $link('Why join?', 'https://site.test/why/', ['signedIn' => false]),
            $link('Help', 'https://site.test/help/'), ['blockName' => 'core/search', 'attrs' => []], $link('', 'https://site.test/nothing/')];

        menu_site();
        $own = UserMenu::own($placed);
        expect(array_column($own, 'text'))->toBe(['My land', 'Why join?', 'Help'])
            ->and($own[0]['when'])->toBe(['signedIn' => true, 'avatar' => true])
            ->and(array_column(UserMenu::items($own)[0]['children'], 'label'))->toBe(['Why join?', 'Help', Texts::t('register'), Texts::t('forgot_title')]);

        // An account without an avatar: not the link for who has one, nor the one for who is signed out
        menu_site((object) ['ID' => 7, 'display_name' => 'Ada Site']);
        expect(array_column(UserMenu::items(UserMenu::own($placed))[0]['children'], 'label'))->toBe(['Help', Texts::t('register_title'), Texts::t('logout')]);
    });

    test('in a classic menu the entries a site placed under it follow the item shown', function () {
        menu_site();
        $entry = fn (int $id, string $url, string $title, int $parent = 0) => (object) ['ID' => $id, 'db_id' => $id, 'menu_item_parent' => (string) $parent, 'url' => $url, 'title' => $title, 'classes' => ['menu-item'], 'menu_order' => $id];
        $shown = UserMenu::classic([$entry(4, UserMenu::PLACE, 'Account menu'), $entry(5, 'https://site.test/help/', 'Help', 4)]);

        expect($shown[0]->title)->toBe(Texts::t('log_in'))
            ->and(end($shown)->title)->toBe('Help')
            ->and(end($shown)->menu_item_parent)->toBe((string) $shown[0]->ID);
    });

    test('the script of the blocks lets the menu into the Navigation block of WordPress', function () {
        expect(file_get_contents(dirname(__DIR__, 2).'/assets/blocks.js'))->toContain("'blocks.registerBlockType'", "name === 'core/navigation'", 'allowedBlocks.concat( [ menu.name ] )')
            ->toContain("'editor.BlockEdit'", "allowedBlocks: [ 'core/navigation-link' ]", 'editor.InnerBlocks.Content', 'menu.conditions.map');
    });
});
