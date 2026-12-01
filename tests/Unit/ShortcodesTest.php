<?php

use Brain\Monkey\Functions;
use W4OS\Views\Blocks;
use W4OS\WP\Front\AccountForms;
use W4OS\WP\Front\BlockTypes;
use W4OS\WP\Front\Pictures;
use W4OS\WP\Front\Profile;
use W4OS\WP\Front\Shortcodes;

/** A site that reads its blocks at the helpers of its grid, which answer `$html` with `$status`. */
function helpers_answer(int $status, string $html, bool $manager = false): void
{
    site_options(['w4os_connection' => ['engine' => 'remote', 'api_url' => 'https://grid.test/api', 'helpers_url' => 'https://grid.test/helpers'],
        'w4os_secrets' => ['api_key' => 'key']]);
    Functions\when('wp_remote_get')->alias(fn (string $url) => ['url' => $url, 'status' => $status, 'body' => $html]);
    Functions\when('is_wp_error')->justReturn(false);
    Functions\when('wp_remote_retrieve_headers')->justReturn([]);
    Functions\when('wp_remote_retrieve_response_code')->alias(fn ($answer) => $answer['status']);
    Functions\when('wp_remote_retrieve_body')->alias(fn ($answer) => $answer['body']);
    Functions\when('is_user_logged_in')->justReturn($manager);
    Functions\when('current_user_can')->justReturn($manager);
}

/** The shortcodes of the contract of the engine the plugin bundles. */
function listed(): array
{
    return (new W4OS\Views\Contract(W4OS\Engine\Api\Contract::document()))->shortcodesOf();
}

describe('shortcodes', function () {
    test('they are the ones of the contract: each registered once under its name and its aliases, the names of 2.x among them', function () {
        site_options(['w4os_connection' => ['engine' => 'bundled', 'login' => 'yourgrid.org:8002']]);
        $added = [];
        Functions\when('add_shortcode')->alias(function (string $tag) use (&$added) {
            $added[] = $tag;
        });
        Shortcodes::register();
        $expected = array_merge(...array_map(fn ($shortcode) => [$shortcode['name'], ...$shortcode['aliases']], array_filter(listed(), [Shortcodes::class, 'drawn'])));

        expect($added)->toBe($expected)->toHaveCount(count(array_unique($added)))
            ->toContain('grid-info', 'gridinfo', 'grid-status', 'gridstatus', 'avatar-profile', 'w4os_profile', 'gridprofile', 'popular-places', 'web-search', 'base_url', 'login-uri', 'grid-name');
    });

    test('each shows a block the helpers have, a value, or a part of the site', function () {
        foreach (listed() as $shortcode) {
            match (true) {
                isset($shortcode['block']) => expect(Blocks::asked($shortcode['block']))->not->toBeNull(),
                isset($shortcode['part']) => expect($shortcode['part'])->toBeIn(['start', 'teleport', 'hypergrid']),
                default => expect($shortcode['value'])->toBeIn(['loginUri', 'gridName', 'siteUrl']),
            };
        }
    });

    test('a part of the site is drawn by the views from what the engine gives: a teleport link, the visit from another grid', function () {
        site_options(['w4os_connection' => ['engine' => 'remote', 'api_url' => 'https://yourgrid.org/api'], 'w4os_secrets' => ['api_key' => 'key']]);
        Functions\when('get_transient')->justReturn(false);
        Functions\when('set_transient')->justReturn(true);
        Functions\when('update_option')->justReturn(true);
        Functions\when('is_wp_error')->justReturn(false);
        Functions\when('wp_date')->justReturn('2026-11-30');
        $place = ['tpUri' => 'yourgrid.org:8002/Welcome', 'browser' => [['action' => 'teleport', 'format' => 1, 'link' => 'hop://yourgrid.org:8002/Welcome', 'label' => 'tp_hop']], 'viewer' => []];
        Functions\when('wp_remote_request')->alias(fn (string $url) => ['body' => json_encode(match (true) {
            str_ends_with($url, '/openapi.json') => W4OS\Engine\Api\Contract::document(),
            str_contains($url, '/place') => ['data' => ['type' => 'places', 'id' => 'p', 'attributes' => $place]],
            default => ['data' => ['type' => 'grid-info', 'id' => 'g', 'attributes' => ['gatekeeper' => 'http://yourgrid.org:8002/']]],
        })]);
        Functions\when('wp_remote_retrieve_headers')->justReturn([]);
        Functions\when('wp_remote_retrieve_response_code')->justReturn(200);
        Functions\when('wp_remote_retrieve_body')->alias(fn ($answer) => $answer['body']);
        W4OS\WP\Connection::reset();
        $link = Shortcodes::part('teleport', ['destination' => 'yourgrid.org:8002/Welcome']);

        expect($link)->toContain('data-w4os-tp', 'hop://yourgrid.org:8002/Welcome', '>Welcome')
            ->and(Shortcodes::part('teleport', ['destination' => 'yourgrid.org:8002/Welcome', 'label' => 'Come in']))->toContain('Come in')
            ->and(Shortcodes::part('teleport', ['destination' => ' ']))->toBe('')
            ->and(Shortcodes::part('hypergrid', ['level' => 'h3']))->toBeString()
            ->and(Shortcodes::PARTS)->toBe(['start', 'teleport', 'hypergrid']);
    });

    test('a shortcode the plugin does not draw yet stays as its text: it is not registered', function () {
        expect(Shortcodes::drawn(['name' => 'tp-link', 'part' => 'teleport']))->toBe(in_array('teleport', Shortcodes::PARTS, true))
            ->and(Shortcodes::drawn(['name' => 'grid-info', 'block' => 'grid_info']))->toBeTrue()
            ->and(Shortcodes::drawn(['name' => 'grid-name', 'value' => 'gridName']))->toBeTrue();
    });

    test('the plugin lists no shortcode of its own', function () {
        expect(file_get_contents(dirname(__DIR__, 2).'/src/Front/Shortcodes.php').file_get_contents(dirname(__DIR__, 2).'/src/Admin/ShortcodesPage.php'))
            ->not->toContain("'popular-places'", "'grid-info'", "'gridinfo'", 'popular_places');
    });

    test('a block is the HTML of the helpers, in the wrapper of its name', function () {
        helpers_answer(200, '<p>Speculoos</p>');

        expect(Shortcodes::block('grid-info'))->toBe('<div class="w4os-block w4os-block-grid-info"><p>Speculoos</p></div>');
    });

    test('the buttons that send its form are buttons of WordPress, for the theme to style them; the other buttons as they are', function () {
        $form = '<form class="search-form"><input class="search-words" type="text" name="q"><button type="submit">Search</button><button type="button" class="more">More</button></form>';
        helpers_answer(200, $form);

        expect(Shortcodes::block('grid-info'))->toMatch('/<button[^>]*class="wp-element-button"[^>]*>Search<\/button>/')->toContain('<button type="button" class="more">More</button>')
            ->and(Shortcodes::themed('<button class="go">Go</button>'))->toBe('<button class="go wp-element-button">Go</button>')
            // Its fields in the font of the page
            ->and((string) file_get_contents(dirname(__DIR__, 2).'/assets/w4os.css'))->toContain('.w4os-block .search-form input[type="text"], .w4os-block .search-form select { font: inherit;');
    });

    test('what is written with a shortcode reaches the helpers by the rule of the engine', function () {
        helpers_answer(200, '<ul></ul>');
        $asked = null;
        Functions\when('wp_remote_get')->alias(function (string $url) use (&$asked) {
            $asked = $url;

            return ['status' => 200, 'body' => '<ul></ul>'];
        });
        Shortcodes::render(array_column(listed(), null, 'name')['popular-places'], ['max' => '5', 'include-hypergrid' => '']);
        parse_str((string) parse_url((string) $asked, PHP_URL_QUERY), $query);

        expect($asked)->toStartWith('https://grid.test/helpers/blocks/popular_places?')
            ->and($query)->toMatchArray(['count' => '5', 'include_hypergrid' => '1', 'client' => 'browser', 'assets' => 'https://site.test/assets']);
    });

    test('every page of the site has the style and the script of the teleport links and of a list with its detail, the ones the views declare', function () {
        helpers_answer(200, '<span class="w4os-tp" data-w4os-tp><a href="hop://yourgrid.org:8002/">yourgrid.org:8002</a></span>');
        $queued = ['css' => [], 'js' => []];
        Functions\when('wp_enqueue_style')->alias(function ($handle, $src = '') use (&$queued) {
            $queued['css'][] = $src;
        });
        Functions\when('wp_enqueue_script')->alias(function ($handle, $src = '', $deps = [], $ver = false, $footer = false) use (&$queued) {
            $queued['js'][] = $src;
        });
        Shortcodes::shared();

        expect([count($queued['css']), count($queued['js'])])->toBe([count(Shortcodes::viewFiles()['css']), count(Shortcodes::viewFiles()['js'])])
            ->and($queued['css'])->toContain('https://site.test/wp-content/plugins/w4os-wp/vendor/way4os/w4os-views/assets/css/list.css')
            ->and($queued['js'])->toContain('https://site.test/wp-content/plugins/w4os-wp/vendor/way4os/w4os-views/assets/js/list-detail.js')
            ->and(implode(' ', $queued['css']))->toContain('views.css', 'views.web.css')->not->toContain('viewer')
            ->and($queued['css'])->toContain('https://site.test/wp-content/plugins/w4os-wp/vendor/way4os/w4os-views/assets/css/tp-link.css')
            ->and($queued['js'])->toContain('https://site.test/wp-content/plugins/w4os-wp/vendor/way4os/w4os-views/assets/js/tp-link.js')
            ->and(dirname(__DIR__, 2).'/vendor/way4os/w4os-views/assets/js/tp-link.js')->toBeFile();
    });

    test('they are queued on every page, of the site and of its admin, whatever the page shows', function () {
        Shortcodes::everywhere();

        expect(has_action('wp_enqueue_scripts', [Shortcodes::class, 'shared']))->not->toBeFalse()
            ->and(has_action('admin_enqueue_scripts', [Shortcodes::class, 'shared']))->not->toBeFalse();
    });

    test('the search block is given the page it is on, the kind of search in its query, with plain addresses too', function () {
        Functions\when('get_permalink')->justReturn('https://site.test/search/');
        expect(Shortcodes::here('topic', '{topic}'))->toBe('https://site.test/search/?topic={topic}');
        Functions\when('get_permalink')->justReturn('https://site.test/?page_id=12');
        expect(Shortcodes::here('topic', '{topic}'))->toBe('https://site.test/?page_id=12&topic={topic}');
        Functions\when('get_permalink')->justReturn(false);
        Functions\when('wp_parse_url')->alias(fn ($url, $part = -1) => parse_url($url, $part));
        $_SERVER['REQUEST_URI'] = '/somewhere/?q=x';
        expect(Shortcodes::here('topic', '{topic}'))->toBe('https://site.test/somewhere/?topic={topic}');
    });

    test('a block that cannot be read shows nothing to a visitor', function () {
        helpers_answer(503, '');

        expect(Shortcodes::block('grid-status'))->toBe('');
    });

    test('and says why to who manages the grid', function () {
        helpers_answer(503, '', manager: true);

        expect(Shortcodes::block('grid-status'))->toBe('<p class="w4os-unavailable">grid-status: HTTP 503</p>');
    });
});

describe('profile page', function () {
    /** A site whose engine gives this page for a profile. */
    $gives = function (array $page): void {
        site_options(['w4os_connection' => ['engine' => 'remote', 'api_url' => 'https://yourgrid.org/api'], 'w4os_secrets' => ['api_key' => 'key']]);
        Functions\when('update_option')->justReturn(true);
        Functions\when('is_wp_error')->justReturn(false);
        Functions\when('wp_remote_request')->alias(fn (string $url) => ['url' => $url, 'body' => json_encode(['data' => ['type' => 'profiles', 'id' => 'x', 'attributes' => $page]])]);
        Functions\when('wp_remote_retrieve_headers')->justReturn([]);
        Functions\when('wp_remote_retrieve_response_code')->justReturn(200);
        Functions\when('wp_remote_retrieve_body')->alias(fn ($answer) => $answer['body']);
        Functions\when('add_query_arg')->alias(fn ($key, $value, string $url) => $url.'?'.$key.'='.$value);
        Functions\when('sanitize_key')->returnArg();
        W4OS\WP\Connection::reset();
    };
    $page = ['name' => 'Ada Lovelace', 'published' => true, 'open' => 'about', 'banner' => ['picture' => null, 'title' => 'Countess', 'fields' => []], 'sections' => [
        ['name' => 'posts', 'label' => 'profile_tab_feed', 'items' => 'posts', 'rows' => [], 'empty' => true],
        ['name' => 'about', 'label' => 'profile_tab_about', 'fields' => [['name' => 'about', 'label' => 'profile_tab_about', 'type' => 'text', 'value' => 'First programmer.']], 'empty' => false],
        ['name' => 'web', 'label' => 'profile_tab_web', 'fields' => [['name' => 'profileUrl', 'label' => 'profile_url', 'type' => 'url', 'value' => 'https://example.org/ada']], 'empty' => false],
    ]];

    test('its sections are links of the page, the one the engine opens on shown, an empty one no tab', function () use ($gives, $page) {
        $gives($page);
        $_GET = [];
        $html = Profile::page('Ada Lovelace');
        $options = ['t' => W4OS\WP\Texts::t(...), 'language' => 'en'];

        expect($html)->toContain('<h1 class="block-title">Ada Lovelace</h1>', 'Countess')
            ->toContain('<a href="https://site.test/profile/Ada.Lovelace/?section=about" aria-current="page">'.W4OS\WP\Texts::t('profile_tab_about').'</a>')
            ->toContain('<a href="https://site.test/profile/Ada.Lovelace/?section=web">'.W4OS\WP\Texts::t('profile_tab_web').'</a>')
            ->toContain('<section class="profile-section profile-section-about">', 'First programmer.')
            ->not->toContain('section=posts', 'https://example.org/ada', '<script');
    });

    test('a profile that is not public says so, in the words of the engine, and shows no section', function () use ($gives) {
        $gives(['name' => 'Mona Hidden', 'published' => false, 'open' => null, 'banner' => ['picture' => null, 'title' => '', 'fields' => []], 'sections' => []]);
        $html = Profile::page('Mona Hidden');

        expect($html)->toContain('Mona Hidden', W4OS\WP\Texts::t('profile_private'))->not->toContain('w4os-profile-tabs', 'profile-section');
    });

    test('the section the address asks is the one shown', function () use ($gives, $page) {
        $gives($page);
        $_GET = ['section' => 'web'];
        $html = Profile::page('Ada Lovelace');
        $_GET = [];

        expect($html)->toContain('<section class="profile-section profile-section-web">', 'https://example.org/ada')->not->toContain('First programmer.');
    });
});

describe('account forms', function () {
    /** A site on the engine it bundles, for a visitor who is not signed in. */
    $visitor = function (): void {
        site_options(['w4os_connection' => ['engine' => 'remote', 'api_url' => 'https://yourgrid.org/api'], 'w4os_secrets' => ['api_key' => 'key'], 'users_can_register' => 1]);
        Functions\when('is_user_logged_in')->justReturn(false);
        Functions\when('get_query_var')->justReturn('');
        Functions\when('wp_login_form')->justReturn('<form id="loginform"></form>');
        Functions\when('get_transient')->justReturn(false);
        Functions\when('set_transient')->justReturn(true);
        Functions\when('update_option')->justReturn(true);
        Functions\when('is_wp_error')->justReturn(false);
        // The engine answers its contract, and a grid without avatar models
        Functions\when('wp_remote_request')->alias(fn (string $url) => ['body' => json_encode(str_ends_with($url, '/openapi.json') ? W4OS\Engine\Api\Contract::document() : ['data' => []])]);
        Functions\when('wp_remote_retrieve_headers')->justReturn([]);
        Functions\when('wp_remote_retrieve_response_code')->justReturn(200);
        Functions\when('wp_remote_retrieve_body')->alias(fn ($answer) => $answer['body']);
        Functions\when('wp_nonce_field')->justReturn('<input type="hidden" name="_wpnonce" value="n">');
        Functions\when('add_query_arg')->alias(fn (array $query, string $url) => $url.($query === [] ? '' : '?'.http_build_query($query)));
        Functions\when('sanitize_text_field')->alias(fn ($value) => trim(strip_tags((string) $value)));
        Functions\when('get_post')->justReturn(null);
        W4OS\WP\Connection::reset();
    };

    test('the registration is the form of the contract, drawn for a visitor, the terms left out without a terms page', function () use ($visitor) {
        $visitor();
        $form = W4OS\Views\AccountForm::of(new W4OS\Views\Contract(W4OS\Engine\Api\Contract::document()), 'register');
        $html = AccountForms::render('register');

        expect($html)->toContain('<form method="post"', 'class="w4os-account w4os-account-register"', '<h2>'.W4OS\WP\Texts::t($form['title']).'</h2>',
            'name="w4os[firstName]"', 'name="w4os[lastName]"', 'name="w4os[email]"', 'name="w4os[password]"', 'name="w4os[passwordConfirm]"',
            'pattern="[A-Za-z][A-Za-z0-9]*"', 'autocomplete="family-name"', W4OS\WP\Texts::t($form['submit']))
            ->not->toContain('name="w4os[terms]"');
    });

    test('another avatar is the form of the contract, its email never asked, and is not offered to who has no avatar', function () use ($visitor) {
        $visitor();
        $form = W4OS\Views\AccountForm::of(new W4OS\Views\Contract(W4OS\Engine\Api\Contract::document()), 'another');
        $html = AccountForms::render('another');

        expect($form['for'])->toBe('avatar')
            ->and($html)->toContain('class="w4os-account w4os-account-another"', '<h2>'.W4OS\WP\Texts::t($form['title']).'</h2>', 'name="w4os[firstName]"', 'name="w4os[password]"', W4OS\WP\Texts::t($form['submit']))
            ->not->toContain('type="email"', 'type="text" name="w4os[email]"')
            ->and(AccountForms::offers('another'))->toBeFalse()
            ->and(AccountForms::offers('register'))->toBeFalse();
    });

    test('a page opened without the token of its link says so, and shows no form', function () use ($visitor) {
        $visitor();
        $_GET = [];

        expect(AccountForms::render('reset'))->toContain(W4OS\WP\Texts::t('reset_no_token'))->not->toContain('<form');
    });

    test('with its token, the form carries it and asks the new password twice', function () use ($visitor) {
        $visitor();
        $_GET = ['w4os_reset' => 'tok123'];
        $html = AccountForms::render('reset');
        $_GET = [];

        expect($html)->toContain('<input type="hidden" name="w4os[token]" value="tok123">', 'name="w4os[password]"', 'name="w4os[passwordConfirm]"');
    });

    test('the profile page shows a visitor the login alone, with a link to the registration', function () use ($visitor) {
        $visitor();
        $_GET = [];
        $html = Profile::render();

        expect($html)->toContain('w4os-account-login', '<form id="loginform">', 'href="https://site.test/profile/?w4os_register=1"')
            ->not->toContain('w4os-account-register', 'name="w4os[firstName]"');
    });

    test('and the registration alone when its link is followed, with a link back to the login', function () use ($visitor) {
        $visitor();
        $_GET = ['w4os_register' => '1'];
        $html = Profile::render();
        $_GET = [];

        expect($html)->toContain('class="w4os-account w4os-account-register"', 'name="w4os[firstName]"', '<a href="https://site.test/profile/">')
            ->not->toContain('loginform');
    });

    test('the links of a form lead to the pages the site and the grid are set with', function () use ($visitor) {
        $visitor();
        site_options(['w4os_connection' => ['engine' => 'remote', 'api_url' => 'https://yourgrid.org/api', 'login_page' => 'https://site.test/login/'], 'w4os_secrets' => ['api_key' => 'key'], 'users_can_register' => 0]);
        W4OS\WP\Connection::reset();
        $_GET = ['w4os_register' => '1'];
        $html = Profile::render();
        $_GET = [];

        expect(AccountForms::pageOf('signIn'))->toBe('https://site.test/login/')
            ->and(AccountForms::elsewhere('signIn'))->toBeTrue()
            ->and(AccountForms::elsewhere('forgot'))->toBeFalse()
            ->and($html)->toContain('w4os-account-register', '<a href="https://site.test/login/">'.W4OS\WP\Texts::t('log_in').'</a>');
    });

    test('the plugin writes no field of these forms itself'

, function () {
        expect(file_get_contents(dirname(__DIR__, 2).'/src/Front/AccountForms.php'))->not->toContain('firstName', 'lastName', 'passwordConfirm', 'first_name');
    });
});

describe('editor blocks', function () {
    test('there is one for each shortcode that shows a block, under its name, with its parameters', function () {
        site_options(['w4os_connection' => ['engine' => 'bundled', 'login' => 'yourgrid.org:8002']]);
        $registered = [];
        Functions\when('wp_register_script')->justReturn(true);
        Functions\when('wp_add_inline_script')->justReturn(true);
        Functions\when('register_block_type')->alias(function (string $name, array $args) use (&$registered) {
            $registered[$name] = $args;
        });
        BlockTypes::register();
        $blocks = array_values(array_filter(listed(), fn ($shortcode) => isset($shortcode['block'])));

        expect(array_keys($registered))->toBe(array_map(fn ($shortcode) => 'w4os/'.$shortcode['name'], $blocks))
            ->toContain('w4os/grid-info', 'w4os/grid-status', 'w4os/avatar-profile', 'w4os/popular-places', 'w4os/web-search')
            ->and(array_keys($registered['w4os/popular-places']['attributes']))->toBe(['title', 'level', 'max', 'include_hypergrid', 'include_landsales'])
            ->and($registered['w4os/popular-places']['attributes']['max']['type'])->toBe('number')
            ->and($registered['w4os/popular-places']['title'])->toBe(W4OS\WP\Texts::t('block_popular_places'));
    });

    test('a block is as wide as the editor says: the alignment of WordPress on its wrapper', function () {
        $html = '<div class="w4os-block w4os-block-search"><p>x</p></div>';

        expect(W4OS\WP\Front\BlockTypes::aligned($html, 'wide'))->toBe('<div class="alignwide w4os-block w4os-block-search"><p>x</p></div>')
            ->and(W4OS\WP\Front\BlockTypes::aligned($html, 'full'))->toStartWith('<div class="alignfull w4os-block')
            ->and(W4OS\WP\Front\BlockTypes::aligned($html, ''))->toBe($html)
            ->and(W4OS\WP\Front\BlockTypes::aligned($html, 'left'))->toBe($html)
            ->and(file_get_contents(dirname(__DIR__, 2).'/assets/blocks.js'))->toContain("align: [ 'wide', 'full' ]");
    });

    test('a block is drawn in the editor as on the page: its styles are the ones of the views, of its block and of the plugin, in that order', function () {
        $registered = [];
        Functions\when('wp_register_style')->alias(function ($handle, $source) use (&$registered) {
            $registered[$handle] = $source;

            return true;
        });
        $handles = W4OS\WP\Front\Shortcodes::styles('search');

        expect($handles)->toBe(array_keys($registered))
            ->and($handles[0])->toStartWith('w4os-views-')
            ->and(end($handles))->toBe('w4os')
            ->and(array_values(array_filter($handles, fn ($handle) => str_contains($handle, 'search'))))->not->toBe([])
            ->and($registered[$handles[0]])->toContain('/vendor/way4os/w4os-views/assets/');
    });

    test('a box left unchecked is no option', function () {
        expect(BlockTypes::given(['title' => 'Places', 'max' => 5, 'include_hypergrid' => true, 'include_landsales' => false, 'level' => '']))
            ->toBe(['title' => 'Places', 'max' => 5, 'include_hypergrid' => '1']);
    });

    test('a block is inserted with what the contract gives as default: a choice, a number, a box, a text in the language of the site; nothing where it gives none', function () {
        expect(BlockTypes::preset(['name' => 'level', 'type' => 'select', 'default' => 'h3'], 'string'))->toBe(['default' => 'h3'])
            ->and(BlockTypes::preset(['name' => 'max', 'type' => 'integer', 'default' => 5], 'number'))->toBe(['default' => 5])
            ->and(BlockTypes::preset(['name' => 'include-hypergrid', 'type' => 'boolean', 'default' => true], 'boolean'))->toBe(['default' => true])
            ->and(BlockTypes::preset(['name' => 'other', 'type' => 'boolean'], 'boolean'))->toBe(['default' => false])
            ->and(BlockTypes::preset(['name' => 'title', 'type' => 'string', 'default' => 'dashboard_grid_info'], 'string'))->toBe(['default' => W4OS\WP\Texts::t('dashboard_grid_info')])
            ->and(BlockTypes::preset(['name' => 'title', 'type' => 'string'], 'string'))->toBe([])
            // A title erased is kept empty by the editor and sent as no title: the default never comes back from the plugin
            ->and(BlockTypes::given(['title' => '', 'level' => 'h3']))->toBe(['level' => 'h3'])
            ->and(file_get_contents(dirname(__DIR__, 2).'/assets/blocks.js'))->toContain('option.preset ? []');
    });

    test('a box that is on by default says no when it is unchecked, nothing when it is left on', function () {
        $guide = ['parameters' => [['name' => 'title', 'type' => 'string'], ['name' => 'include-hypergrid', 'type' => 'boolean', 'default' => true], ['name' => 'other', 'type' => 'boolean']]];

        expect(BlockTypes::given(['title' => 'Guide', 'include_hypergrid' => false, 'other' => false], $guide))->toBe(['include_hypergrid' => '0', 'title' => 'Guide'])
            ->and(BlockTypes::given(['include_hypergrid' => true], $guide))->toBe(['include_hypergrid' => '1'])
            ->and(W4OS\Engine\Api\Shortcodes::argumentsOf(['parameters' => [['name' => 'include-hypergrid', 'type' => 'boolean', 'default' => true, 'argument' => 'include_hypergrid']]], ['include_hypergrid' => '0'])['include_hypergrid'] ?? null)->toBe('0');
    });
});

describe('pictures of the grid', function () {
    test('an address under the assets slug asks a picture', function () {
        expect(Pictures::asked('/assets/7670C6D0-c6e6-43bc-9c20-d92ff0f45d68.jpg', 'assets'))->toBe(['7670c6d0-c6e6-43bc-9c20-d92ff0f45d68', 'jpg']);
    });

    test('another address asks none', function (string $path) {
        expect(Pictures::asked($path, 'assets'))->toBeNull();
    })->with(['/assets/', '/assets/not-a-uuid.jpg', '/other/7670c6d0-c6e6-43bc-9c20-d92ff0f45d68.jpg', '/assets/7670c6d0-c6e6-43bc-9c20-d92ff0f45d68.php']);
});

describe('files of what the views draw', function () {
    test('every page gets the ones of a page and the ones of a list with its detail, each once', function () {
        $files = W4OS\WP\Front\Shortcodes::viewFiles();

        expect($files['css'])->toContain(...W4OS\Views\Assets::page('browser')['css'], ...W4OS\Views\ListDetailView::ASSETS['css'])
            ->and($files['js'])->toContain(...W4OS\Views\Assets::page('browser')['js'], ...W4OS\Views\ListDetailView::ASSETS['js'])
            ->and($files['css'])->toBe(array_values(array_unique($files['css'])));
    });
});
