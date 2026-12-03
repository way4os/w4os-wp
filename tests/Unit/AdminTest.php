<?php

use W4OS\Views\Contract;
use W4OS\Views\FormView;
use W4OS\WP\Admin\Dashboard;
use W4OS\WP\Admin\Fields;
use W4OS\WP\Admin\ItemPage;
use W4OS\WP\Admin\HealthPage;
use W4OS\WP\Admin\ListTable;
use Brain\Monkey\Functions;
use W4OS\WP\Admin\Layout;
use W4OS\WP\Admin\OwnSettings;
use W4OS\WP\Admin\Pages;
use W4OS\WP\Admin\SettingsPage;
use W4OS\WP\Texts;

/** The contract of the engine the plugin bundles. */
function contract(): Contract
{
    return new Contract(W4OS\Engine\Api\Contract::document());
}

/** A site connected to a grid through the engine it bundles, seen by an administrator. */
function connected_site(array $connection = ['engine' => 'bundled', 'login' => 'yourgrid.org:8002']): void
{
    site_options(['w4os_connection' => $connection, 'w4os_secrets' => ['api_key' => 'secret-key', 'db_password' => 'secret-pass']]);
    Functions\when('current_user_can')->justReturn(true);
    Functions\when('is_user_logged_in')->justReturn(true);
    Functions\when('get_current_user_id')->justReturn(1);
    Functions\when('get_user_meta')->justReturn('');
    Functions\when('admin_url')->alias(fn ($path = '') => 'https://site.test/wp-admin/'.$path);
    Functions\when('add_query_arg')->alias(fn (array $args, string $url) => $url.'?'.http_build_query($args));
    W4OS\WP\Connection::reset();
}

describe('admin layout', function () {
    test('the menu is the pages of the contract, in their order', function () {
        connected_site();

        expect(array_keys(Layout::pages()))->toBe(array_map(fn ($page) => Layout::slug($page['name']), contract()->adminOf()['pages']))
            ->and(array_key_first(Layout::pages()))->toBe('w4os');
    });

    test('the children of a page are its tabs, after its own parts', function () {
        connected_site();
        foreach (contract()->adminOf()['pages'] as $page) {
            $slug = Layout::slug($page['name']);
            $children = array_column($page['children'] ?? [], 'name');
            expect(array_keys(Layout::tabs($slug)))->toBe($children === [] ? [] : [...(isset($page['parts']) ? [''] : []), ...$children])
                ->and(Layout::parts($slug))->toBe($page['parts'] ?? $page['children'][0]['parts']);
            foreach ($page['children'] ?? [] as $child) {
                expect(Layout::parts($slug, $child['name']))->toBe($child['parts']);
            }
        }
    });

    test('every part is one the engine describes, each page and tab at its own address', function () {
        connected_site();
        $addresses = Layout::addresses();
        foreach ($addresses as $address) {
            [$slug, $tab] = explode('&tab=', $address.'&tab=');
            expect(Layout::parts($slug, $tab))->not->toBeEmpty();
            foreach (Layout::parts($slug, $tab) as $part) {
                $part['kind'] !== 'list' || expect(contract()->listOf($part['type']))->not->toBeNull();
                $part['kind'] !== 'settings' || expect(contract()->settingsOf($part['group']))->not->toBeNull();
                $part['kind'] !== 'site' || expect(OwnSettings::described($part['section'])['fields'])->not->toBeEmpty();
            }
        }

        expect($addresses)->toBe(array_values(array_unique($addresses)));
    });

    test('a part is found at the address of the page or the tab that shows it', function () {
        connected_site();
        $path = W4OS\Views\AdminMenu::where(contract()->adminOf()['pages'], ['kind' => 'settings', 'group' => 'models']);
        [$page, $tab] = explode('/', $path);

        expect(Layout::url(['kind' => 'settings', 'group' => 'models']))->toBe('https://site.test/wp-admin/admin.php?'.http_build_query(['page' => Layout::slug($page), 'tab' => $tab]))
            ->and(Layout::url(['kind' => 'dashboard']))->toBe('https://site.test/wp-admin/admin.php?page=w4os');
    });

    test('a site without a grid has its dashboard and what connects it only', function () {
        connected_site(['engine' => 'bundled', 'login' => '']);
        $connection = ['kind' => 'site', 'section' => 'connection'];
        $slug = Layout::slug(explode('/', W4OS\Views\AdminMenu::where(contract()->adminOf()['pages'], $connection))[0]);

        expect(array_keys(Layout::pages()))->toBe(['w4os', $slug])->and(Layout::parts($slug))->toBe([$connection]);
    });

    test('the plugin names no page nor tab of its own', function () {
        expect(file_get_contents(dirname(__DIR__, 2).'/src/Admin/Layout.php').file_get_contents(dirname(__DIR__, 2).'/src/Admin/Pages.php'))
            ->not->toContain("'avatars'", "'regions'", "'grid'", "'robust'", "'models'", "'services'");
    });
});

describe('settings of the site', function () {
    test('the form is the one of the contract, its fields posted apart from the engine\'s', function () {
        connected_site();
        $view = OwnSettings::view('connection');
        $html = Fields::table($view, [], [], 'site');
        $engine = array_column(contract()->siteFormOf()['fields'], null, 'name')['engine'];

        expect($html)->toContain('name="w4os_site[engine]"', 'data-w4os-field="site:database"', 'name="w4os_site[database][host]"')
            ->toContain(Texts::t($engine['label']), Texts::t($engine['optionDescriptions']['bundled']))
            ->not->toContain('name="w4os[')
            ->and(Fields::conditions($view, 'site')['site:apiUrl'])->toBe(['site:engine' => ['remote']]);
    });

    test('a secret the site keeps is there, masked, with its Show button', function () {
        connected_site();

        expect(Fields::table(OwnSettings::view('connection'), [], [], 'site'))
            ->toMatch('/<input type="password"[^>]*value="secret-key"[^>]*name="w4os_site\[apiKey\]"[^>]*> <button type="button" class="button" data-w4os-reveal=/');
    });

    test('the address of the helpers shows the one the site uses without it', function () {
        connected_site();

        expect(Fields::table(OwnSettings::view('helpers'), [], [], 'site'))->toContain('placeholder="https://site.test/helpers/"')->not->toContain('yourgrid.org');
    });

    test('a choice among numbers shows the one the site has', function () {
        connected_site();

        expect(Fields::table(OwnSettings::view('avatars'), [], [], 'site'))->toContain('<option value="'.W4OS\WP\Connection::get()->adminLevel().'" selected>');
    });

    test('a list of the site never set shows the one its field has without it, and is kept a line each', function () {
        connected_site();
        Functions\when('sanitize_text_field')->alias(fn ($value) => trim(strip_tags((string) $value)));
        $view = OwnSettings::view('shortcodes');
        $default = array_column($view->fields, 'default', 'name')['hypergridExamples'];
        [$kept] = OwnSettings::taken($view->fields, ['hypergridExamples' => " Kitely \n\n<b>Cave Grid</b>\n", 'hypergridCount' => '2']);

        expect(Fields::table($view, [], [], 'site'))->toContain('name="w4os_site[hypergridExamples]"', $default[0]."\n".$default[1])
            ->and($kept)->toEqual(['hypergrid_examples' => ['Kitely', 'Cave Grid'], 'hypergrid_count' => 2]);
    });

    test('what is posted is kept by option, cleaned by the type of its field', function () {
        connected_site();
        Functions\when('sanitize_text_field')->alias(fn ($value) => trim(strip_tags((string) $value)));
        Functions\when('esc_url_raw')->returnArg();
        [$settings, $secrets] = OwnSettings::taken(OwnSettings::view('connection')->fields, ['engine' => 'remote', 'apiUrl' => ' https://yourgrid.org/api ', 'apiKey' => ' k ',
            'grid' => '<b>nick</b>', 'loginUri' => 'yourgrid.org:8002', 'database' => ['host' => 'db', 'port' => '33o6', 'database' => 'robust', 'user' => 'u', 'password' => 'p w']]);
        [$avatars] = OwnSettings::taken(OwnSettings::view('avatars')->fields, ['adminLevel' => '150', 'sendMail' => '', 'confirmEmail' => '1', 'loginPage' => ' https://site.test/login/ ']);
        [$between] = OwnSettings::taken(OwnSettings::view('avatars')->fields, ['adminLevel' => '120']);

        expect($settings)->toBe(['engine' => 'remote', 'login' => 'yourgrid.org:8002', 'db_host' => 'db', 'db_port' => '336', 'db_name' => 'robust', 'db_user' => 'u',
            'api_url' => 'https://yourgrid.org/api', 'grid' => 'nick'])
            ->and($secrets)->toBe(['db_password' => 'p w', 'api_key' => 'k'])
            ->and($avatars)->toEqual(['admin_level' => '150', 'send_mail' => false, 'login_page' => 'https://site.test/login/', 'confirm_email' => true])
            // A level that is none of OpenSimulator's is not taken: the one the site had stays
            ->and((int) $between['admin_level'])->toBe(W4OS\WP\Connection::get()->adminLevel());
    });
});

describe('address shown on a page and set on another', function () {
    test('it links to its field on the page where it is set, named as the engine names that page', function () {
        connected_site();
        Functions\when('admin_url')->alias(fn ($path = '') => 'https://site.test/wp-admin/'.$path);
        $form = ['fields' => [['name' => 'webSearchUrl', 'type' => 'url', 'label' => 'setting_web_search_url', 'readOnly' => true, 'group' => '', 'access' => ['level' => 200],
            'place' => ['part' => ['kind' => 'settings', 'group' => 'search'], 'field' => 'webSearchUrl', 'title' => 'settings_search']]]];
        $html = Fields::table(FormView::of($form, ['webSearchUrl' => 'https://site.test/search/'], null, true, 250));

        expect($html)->toContain('class="description w4os-place"', '#w4os-field-webSearchUrl', '>'.Texts::t('settings_search').'</a>')
            ->toMatch('/href="[^"]*page=w4os-services[^"]*tab=search[^"]*#w4os-field-webSearchUrl"/');
    });
});

describe('address chosen on a page whose service has more settings', function () {
    test('its empty choice is named as the field says, and the page of its service is a link under its label, named by its title', function () {
        connected_site();
        Functions\when('get_pages')->justReturn([]);
        Functions\when('admin_url')->alias(fn ($path = '') => 'https://site.test/wp-admin/'.$path);
        $form = ['fields' => [['name' => 'welcomePage', 'type' => 'web-address', 'label' => 'settings_splash', 'ways' => ['page' => 'web_address_page', 'url' => 'web_address_url'], 'empty' => 'admin_health_none',
            'settings' => ['part' => ['kind' => 'settings', 'group' => 'splash'], 'title' => 'settings_splash'], 'group' => '', 'access' => ['level' => 200]]]];
        $html = Fields::table(FormView::of($form, ['welcomePage' => ['way' => 'page', 'url' => '', 'path' => '', 'base' => '']], null, true, 250));

        expect($html)->toContain('data-w4os-placeholder="'.Texts::t('admin_health_none').'"')
            ->toMatch('/<th scope="row">.*<p class="description w4os-place"><a href="[^"]*page=w4os-services[^"]*tab=splash[^"]*">'.preg_quote(Texts::t('settings_splash'), '/').'<\/a><\/p><\/th>/s');
    });
});

describe('pages of the grid the site serves', function () {
    test('one is declared to the engine when its address is not the one declared last', function () {
        $served = ['register' => 'https://site.test/profile/?w4os_register=1'];

        expect(W4OS\WP\Admin\DeclaredPages::pending($served, []))->toBe($served)
            ->and(W4OS\WP\Admin\DeclaredPages::pending($served, $served))->toBe([])
            ->and(W4OS\WP\Admin\DeclaredPages::pending($served, ['register' => 'https://site.test/old/']))->toBe($served)
            ->and(W4OS\WP\Admin\DeclaredPages::pending(['register' => ''], []))->toBe([]);
    });
});

describe('address of a page for people', function () {
    test('the whole address shows under its field, the path of the helpers with no prefix before it, the pages chosen by typing', function () {
        Functions\when('get_pages')->justReturn([]);
        $form = ['fields' => [['name' => 'page', 'type' => 'web-address', 'label' => 'settings_splash', 'ways' => ['helpers' => 'web_address_helpers', 'page' => 'web_address_page', 'url' => 'web_address_url'], 'helpersPath' => 'splash', 'group' => '', 'access' => ['level' => 200]]]];
        $html = Fields::table(FormView::of($form, ['page' => ['way' => 'helpers', 'path' => 'welcome', 'url' => '', 'base' => 'https://example.org/helpers/']], null, true, 250));

        expect($html)->toContain('<span class="description w4os-final-url">https://example.org/helpers/welcome</span>', 'data-w4os-base="https://example.org/helpers/"', 'data-w4os-default="splash"', 'data-w4os-searchable')
            ->not->toContain('<code>https://example.org/helpers/</code>')
            ->and(file_get_contents(dirname(__DIR__, 2).'/assets/admin.js'))->toContain('w4os-final-url', 'data-w4os-searchable', 'TomSelect')
            ->and(dirname(__DIR__, 2).'/vendor/npm-asset/tom-select/dist/js/tom-select.complete.min.js')->toBeFile();
    });
});

describe('settings WordPress has of its own', function () {
    test('they are a part of the page of the site, described as a form of the engine: one section, three fields', function () {
        $site = array_values(array_filter(contract()->adminOf()['pages'], fn ($page) => $page['name'] === 'site'))[0];
        site_options([]);
        $form = W4OS\WP\Admin\BridgeSettings::form();

        $platform = array_values(array_filter($site['children'], fn ($page) => array_column($page['parts'], 'kind') === ['bridge']));

        // A page of its own beside the settings of the site, named after the platform
        expect($platform)->toHaveCount(1)
            ->and(W4OS\WP\Admin\Pages::named($platform[0]))->toBe('WordPress')
            ->and(W4OS\WP\Admin\Pages::named($site['children'][1]))->toBe(Texts::t($site['children'][1]['label']))
            ->and(array_column($form['groups'], 'name'))->toBe(['wordpress'])
            ->and(array_column($form['fields'], 'type', 'name'))->toBe(['sync' => 'select', 'overridePriority' => 'integer'])
            ->and(array_keys($form['fields'][0]['options']))->toBe(['none', 'automatic', 'manual'])
            ->and($form['fields'][0]['label'])->toBe('Avatars synchronization')
            ->and($form['fields'][1]['label'])->toBe('Override priority')
            ->and(array_unique(array_column($form['fields'], 'group')))->toBe(['wordpress']);
    });

    test('they are drawn with the fields of the page, posted under a name of their own', function () {
        site_options([W4OS\WP\Users\Viewer::OPTION => 'manual', W4OS\WP\Front\SitePages::PRIORITY => 15]);
        Functions\when('is_user_logged_in')->justReturn(true);
        Functions\when('current_user_can')->justReturn(true);
        Functions\when('get_current_user_id')->justReturn(1);
        [, $sections] = Fields::sections(W4OS\WP\Admin\BridgeSettings::view(), [], [], W4OS\WP\Admin\BridgeSettings::SCOPE);

        expect(array_keys($sections))->toBe(['wordpress'])
            ->and($sections['wordpress']['label'])->toBe('WordPress')
            ->and($sections['wordpress']['html'])->toContain('<span class="button-group w4os-buttons">', 'name="w4os_bridge[overridePriority]"', 'value="15"')
            // One choice among three, the one the site has marked, and only what it does said under them
            ->toMatch('/<label class="button active"><input type="radio"[^>]*name="w4os_bridge\[sync\]" value="manual" checked>Manual<\/label>/')
            ->toMatch('/<p class="description" data-w4os-choice="manual">[^<]*Diagnostics page only\.<\/p>/')
            ->toMatch('/<p class="description" data-w4os-choice="none" hidden>/')
            ->toMatch('/<p class="description" data-w4os-choice="automatic" hidden>[^<]*once a day\.<\/p>/')
            ->toContain('Applies only to the pages where “Override WordPress defaults” is ticked')
            ->and(W4OS\WP\Users\Viewer::mode())->toBe('linked')
            ->and(W4OS\WP\Users\Scan::auto())->toBeFalse();
    });

    test('no synchronization keeps avatars and accounts apart; automatic is the daily one; the priority says when no page overrides', function () {
        site_options([]);
        expect(W4OS\WP\Users\Viewer::sync())->toBe('none')->and(W4OS\WP\Users\Viewer::mode())->toBe('separate')->and(W4OS\WP\Users\Scan::auto())->toBeFalse();
        site_options([W4OS\WP\Users\Viewer::OPTION => 'automatic']);
        expect(W4OS\WP\Users\Viewer::mode())->toBe('linked')->and(W4OS\WP\Users\Scan::auto())->toBeTrue();
        site_options([W4OS\WP\Users\Viewer::OPTION => 'linked']);
        expect(W4OS\WP\Users\Viewer::sync())->toBe('none');

        site_options([W4OS\WP\Front\SitePages::OVERRIDES => ['login' => false, 'register' => false, 'password' => false, 'profile' => false]]);
        expect(W4OS\WP\Admin\BridgeSettings::priorityHelp())->toContain('No page overrides them now');
        site_options([W4OS\WP\Front\SitePages::OVERRIDES => ['login' => false]]);
        expect(W4OS\WP\Admin\BridgeSettings::priorityHelp())->not->toContain('No page overrides them now');
    });

    test('what is posted is kept within its bounds', function () {
        expect(W4OS\WP\Admin\BridgeSettings::taken(['sync' => 'automatic', 'overridePriority' => '20']))->toBe(['sync' => 'automatic', 'overridePriority' => 20])
            ->and(W4OS\WP\Admin\BridgeSettings::taken(['sync' => 'anything', 'overridePriority' => '0']))->toBe(['sync' => 'none', 'overridePriority' => 10])
            ->and(W4OS\WP\Admin\BridgeSettings::taken(['overridePriority' => '123456'])['overridePriority'])->toBe(9999);
    });

    test('the sections of a form are its groups, each with its title, for a page to show under titles, or as links where its layout asks', function () {
        connected_site();
        [, $sections] = Fields::sections(OwnSettings::view('avatars'), [], [], 'site');

        Functions\when('is_admin')->justReturn(true);
        expect($sections)->not->toBe([])
            ->and(Fields::tabs(['s0-avatars' => 'Avatars', 's1-wordpress' => 'WordPress']))->toContain('<ul class="subsubsub w4os-groups">', 'data-w4os-group-link="s0-avatars"', '>Avatars</a>', 'href="#w4os-group-s1-wordpress"');
    });
});

describe('ways of a restart', function () {
    test('the button of a notice offers the ways its action has, the default chosen, and the way chosen is what is sent', function () {
        Functions\when('is_user_logged_in')->justReturn(true);
        Functions\when('current_user_can')->justReturn(true);
        Functions\when('wp_nonce_field')->justReturn('');
        $action = ['label' => 'action_restart_now', 'method' => 'POST', 'path' => '/instances/{name}/restart', 'name' => 'yourgrid', 'attributes' => ['simulators' => true, 'robust' => false],
            'access' => ['level' => 200, 'self' => false], 'choices' => [['name' => 'wait', 'label' => 'restart_choice_wait', 'attributes' => ['now' => false], 'default' => true], ['name' => 'now', 'label' => 'restart_choice_now', 'attributes' => ['now' => true]]]];
        $html = Pages::noticeButton(['code' => 'restart-simulators', 'action' => $action]);

        expect($html)->toContain('name="w4os_choice" value="wait" checked', 'name="w4os_choice" value="now">', Texts::t('restart_choice_wait'), Texts::t('restart_choice_now'))
            ->and(W4OS\Views\Notice::request($action, 'now')['data']['attributes'])->toBe(['simulators' => true, 'robust' => false, 'now' => true])
            ->and(W4OS\Views\Notice::request($action, 'anything')['data']['attributes']['now'])->toBeFalse()
            ->and(Pages::noticeButton(['code' => 'restart-robust', 'action' => ['choices' => []] + $action]))->not->toContain('w4os_choice');
    });

    test('one line above the ways says what they do; the button names what restarts (its labelParams)', function () {
        Functions\when('is_user_logged_in')->justReturn(true);
        Functions\when('current_user_can')->justReturn(true);
        Functions\when('wp_nonce_field')->justReturn('');
        $action = ['label' => 'action_restart_named', 'labelParams' => ['Alpha <1>'], 'method' => 'POST', 'path' => '/instances/{name}/restart', 'name' => 'alpha', 'attributes' => [],
            'access' => ['level' => 200, 'self' => false], 'choicesHelp' => 'restart_choices_help',
            'choices' => [['name' => 'wait', 'label' => 'restart_choice_wait', 'attributes' => ['now' => false], 'default' => true], ['name' => 'now', 'label' => 'restart_choice_now', 'attributes' => ['now' => true]]]];
        $html = Pages::noticeButton(['code' => 'restart-simulator', 'action' => $action]);

        expect($html)->toContain('<p class="w4os-choices-help">'.esc_html(Texts::t('restart_choices_help')).'</p>', '>'.esc_html(Texts::t('action_restart_named', ['Alpha <1>'])).'</button>')
            ->and(Texts::t('action_restart_named', ['Alpha']))->toContain('Alpha')
            ->and(strpos($html, 'w4os-choices-help'))->toBeLessThan(strpos($html, 'w4os_choice'))
            // No ways, no line for them
            ->and(Pages::noticeButton(['code' => 'restart-simulator', 'action' => ['choices' => []] + $action]))->not->toContain('w4os-choices-help');
    });
});

describe('own avatar form', function () {
    test('a new email of one\'s own waits for its link where the site confirms emails, a manager changes it at once', function () {
        $pages = contract()->listOf('avatars')['pages'];
        $site = ['link' => fn (string $form) => "https://site.test/profile/?w4os_$form={token}", 'sends' => false, 'confirm' => true];

        expect(W4OS\Views\AccountForm::itemSends($pages['mine'], ['email' => 'charm-tests+new@speculoos.world'], $site))
            ->toBe(['email' => 'charm-tests+new@speculoos.world', 'confirmEmail' => true, 'link' => 'https://site.test/profile/?w4os_confirm={token}', 'send' => false])
            ->and(W4OS\Views\AccountForm::itemSends($pages['mine'], ['about' => 'x'], $site))->toBe(['about' => 'x'])
            ->and(W4OS\Views\AccountForm::itemSends($pages['mine'], ['email' => 'a@b.c'], ['confirm' => false] + $site))->toBe(['email' => 'a@b.c'])
            ->and(W4OS\Views\AccountForm::itemSends($pages['edit'], ['email' => 'a@b.c'], $site))->toBe(['email' => 'a@b.c'])
            ->and(W4OS\WP\Connection::DEFAULTS['confirm_email'])->toBeTrue();
    });
});

describe('dashboard', function () {
    test('the contract says its notices and its cards', function () {
        connected_site();
        $part = Layout::parts('w4os')[0];

        expect($part['kind'])->toBe('dashboard')->and($part['cards'])->not->toBeEmpty()->and(array_column($part['notices'], 'kind'))->toContain('health');
    });

    test('a card of a block is the block of the helpers under the title the contract gives it', function () {
        $asked = [];
        site_options(['w4os_connection' => ['engine' => 'remote', 'api_url' => 'https://yourgrid.org/api', 'helpers_url' => 'https://yourgrid.org/helpers'], 'w4os_secrets' => ['api_key' => 'key']]);
        Functions\when('wp_remote_get')->alias(function (string $url) use (&$asked) {
            $asked[] = $url;

            return ['body' => '<table><tr><th>Grid Name</th><td>Test Grid</td></tr></table>'];
        });
        Functions\when('is_wp_error')->justReturn(false);
        Functions\when('wp_remote_retrieve_headers')->justReturn([]);
        Functions\when('wp_remote_retrieve_response_code')->justReturn(200);
        Functions\when('wp_remote_retrieve_body')->alias(fn ($answer) => $answer['body']);
        Functions\when('is_user_logged_in')->justReturn(true);
        Functions\when('current_user_can')->justReturn(true);
        W4OS\WP\Connection::reset();
        $html = Dashboard::card(['kind' => 'block', 'block' => 'grid-info', 'title' => 'dashboard_grid_info']);

        expect($html)->toContain('<div class="w4os-card w4os-card-block">', '<td>Test Grid</td>')->not->toContain('<h2', 'postbox')
            ->and($asked[0])->toContain('/blocks/grid-info', 'title=')
            ->and(Dashboard::card(['kind' => 'unknown']))->toBe('');
    });
});

describe('item of a list', function () {
    test('the form of an avatar is the one of the contract: who it is changes its own fields, not its role', function () {
        $form = contract()->itemOf('avatars');
        $item = ['uuid' => 'aaaaaaaa-0000-4000-8000-000000000001', 'name' => 'Ada Lovelace', 'about' => 'First programmer.', 'email' => 'ada@example.org', 'role' => 'user', 'status' => 'active'];
        $own = Fields::table(FormView::of($form, $item, $item['uuid'], false, 0));
        $manager = Fields::table(FormView::of($form, $item, null, true, 250));

        expect($own)->toContain('name="w4os[about]"', 'First programmer.', 'name="w4os[email]"')->not->toContain('name="w4os[role]"')
            ->and($manager)->toContain('name="w4os[about]"', 'name="w4os[role]"', 'name="w4os[status]"');
    });

    test('what the viewer does not change shows as its list shows it: no input, a date as a date', function () {
        $form = contract()->itemOf('avatars');
        $item = ['uuid' => 'aaaaaaaa-0000-4000-8000-000000000001', 'name' => 'Ada Lovelace', 'created' => 1795000000, 'about' => 'First programmer.'];
        $html = Fields::table(FormView::of($form, $item, null, true, 250), [], [], '', true);

        expect($html)->toContain('data-w4os-field="name"', 'Ada Lovelace', 'aaaaaaaa-0000-4000-8000-000000000001', 'name="w4os[about]"')
            ->not->toContain('name="w4os[name]"', 'name="w4os[uuid]"', 'name="w4os[created]"', '>1795000000<', 'value="1795000000"');
    });

    test('the groups of an item are sub-tabs, each a panel of the one form', function () {
        Functions\when('is_admin')->justReturn(true);
        $form = contract()->itemOf('avatars');
        $html = Fields::table(FormView::of($form, ['uuid' => 'aaaaaaaa-0000-4000-8000-000000000001', 'name' => 'Ada Lovelace'], null, true, 250), [], [], '', true);

        expect($html)->toContain('<ul class="subsubsub w4os-groups">', 'data-w4os-group-link="account"', 'id="w4os-group-account" data-w4os-group="account"')
            ->and(substr_count($html, 'data-w4os-group="'))->toBe(count($form['groups']));
    });

    test('someone else changes nothing of it'
, function () {
        $view = FormView::of(contract()->itemOf('avatars'), ['uuid' => 'aaaaaaaa-0000-4000-8000-000000000001', 'name' => 'Ada Lovelace'], 'bbbbbbbb-0000-4000-8000-000000000002', false, 0);

        expect($view->changeable)->toBeFalse();
    });

    test('its pages are the ones its list describes: entry, title, who reaches them, the way back', function () {
        connected_site();
        Functions\when('is_user_logged_in')->justReturn(true);
        Functions\when('current_user_can')->justReturn(true);
        Functions\when('remove_query_arg')->justReturn('https://example.org/wp-admin/admin.php?page=w4os-avatars');
        $pages = contract()->listOf('avatars')['pages'];

        expect(ItemPage::page('avatars', ItemPage::EDIT))->toMatchArray(['label' => $pages['edit']['label'], 'after' => 'back'])
            ->and(ItemPage::title('avatars', 'any'))->toBe(Texts::t($pages['edit']['title']))
            ->and(ItemPage::changeable('avatars'))->toBeTrue()
            ->and(ItemPage::page('avatars', ItemPage::MINE)['own'])->toBeTrue()
            ->and(ItemPage::address($pages['edit']['back']['to']))->toContain('page=w4os-avatars')
            ->and(ItemPage::address($pages['edit']['after']))->toContain('page=w4os-avatars')
            ->and(ItemPage::page('avatars', 'none'))->toBeNull();
    });

    test('its page is titled after the item edited: what it is, then its own name', function () {
        connected_site();
        $key = contract()->listOf('avatars')['pages']['edit']['title'];

        expect(ItemPage::heading('avatars', 'Ada Lovelace'))->toBe(Texts::t('edit_title', [Texts::t($key)]).' Ada Lovelace')
            ->and(ItemPage::heading('avatars', 'Ada Lovelace'))->toStartWith('Edit ');
    });

    test('its page keeps the tab line of its section, its list among them, even where the section has no other tab', function () {
        connected_site();
        $simulators = Layout::slug('simulators');

        expect(Layout::tabs($simulators))->toBe([])
            ->and(array_keys(Layout::tabs($simulators, true)))->toBe([''])
            ->and(Layout::tabs($simulators, true)['']['parts'])->toBe(Layout::parts($simulators))
            ->and(array_keys(Layout::tabs(Layout::slug('avatars'), true)))->toBe(array_keys(Layout::tabs(Layout::slug('avatars'))));
    });

    test('its way back says where it leads, a group link chosen with the pointer shows no focus ring', function () {
        connected_site();

        expect(Texts::t(ItemPage::page('simulators', ItemPage::EDIT)['back']['label']))->toBe('Back to simulators')
            ->and(Texts::t(ItemPage::page('regions', ItemPage::EDIT)['back']['label']))->toBe('Back to regions')
            ->and(Texts::t(ItemPage::page('avatars', ItemPage::EDIT)['back']['label']))->toBe('Back to avatars')
            ->and(file_get_contents(dirname(__DIR__, 2).'/assets/admin.css'))->toContain('.w4os-groups a:focus:not(:focus-visible)');
    });
});

describe('health notice', function () {
    /** A site whose engine reports rows of these levels. */
    $reports = function (array $levels): void {
        site_options(['w4os_connection' => ['engine' => 'remote', 'api_url' => 'https://yourgrid.org/api'], 'w4os_secrets' => ['api_key' => 'key']]);
        Functions\when('get_transient')->justReturn(false);
        Functions\when('set_transient')->justReturn(true);
        Functions\when('update_option')->justReturn(true);
        Functions\when('is_wp_error')->justReturn(false);
        Functions\when('wp_remote_request')->alias(fn (string $url) => ['body' => str_contains($url, '/health')
            ? json_encode(['data' => ['type' => 'health', 'id' => 'g', 'attributes' => ['groups' => [['rows' => array_map(fn ($level) => ['level' => $level], $levels)]]]]])
            : json_encode(['openapi' => '3.1.0', 'paths' => []])]);
        Functions\when('wp_remote_retrieve_headers')->justReturn([]);
        Functions\when('wp_remote_retrieve_response_code')->justReturn(200);
        Functions\when('wp_remote_retrieve_body')->alias(fn ($answer) => $answer['body']);
        Functions\when('admin_url')->alias(fn ($path = '') => 'https://site.test/wp-admin/'.$path);
        Functions\when('add_query_arg')->alias(fn (array $args, string $url) => $url.'?'.http_build_query($args));
        W4OS\WP\Connection::reset();
    };

    test('it is one line under the name of the plugin: how many issues, and the link to the diagnostics page', function () use ($reports) {
        $reports(['error', 'ok', 'warning', 'error']);
        $html = Dashboard::health(['kind' => 'health', 'link' => 'admin_health_link']);

        expect($html)->toStartWith('<div class="notice notice-error w4os-health-notice"><p><strong>w4os:</strong> 3 ')
            ->toContain('<a href="https://site.test/wp-admin/admin.php?page=w4os-health">'.Texts::t('admin_health_link').'</a>')
            ->not->toContain('<ul', '<li')
            ->and(substr_count($html, '<p>'))->toBe(1);
    });

    test('warnings alone make it a warning, no problem no notice', function () use ($reports) {
        $reports(['warning', 'ok']);
        expect(Dashboard::health([]))->toContain('notice-warning', '<strong>w4os:</strong> 1 ');
        $reports(['ok']);
        expect(Dashboard::health([]))->toBe('');
    });
});

describe('notices of the engine', function () {
    test('each is a notice of WordPress under the name of the plugin, its command as code, for who manages the grid', function () {
        site_options(['w4os_connection' => ['engine' => 'remote', 'api_url' => 'https://yourgrid.org/api'], 'w4os_secrets' => ['api_key' => 'key']]);
        Functions\when('get_transient')->justReturn(false);
        Functions\when('set_transient')->justReturn(true);
        Functions\when('update_option')->justReturn(true);
        Functions\when('is_wp_error')->justReturn(false);
        Functions\when('is_user_logged_in')->justReturn(true);
        Functions\when('current_user_can')->justReturn(true);
        Functions\when('wp_remote_request')->alias(fn (string $url) => ['body' => json_encode(str_ends_with($url, '/openapi.json') ? W4OS\Engine\Api\Contract::document()
            : ['data' => [['type' => 'notices', 'id' => 'n', 'attributes' => ['level' => 'warning', 'kind' => 'restart', 'code' => 'restart-robust', 'params' => ['settings' => 'welcome', 'restart' => 'opensim restart yourgrid --robust'], 'detail' => 'x',
                'action' => ['label' => 'action_restart_now', 'method' => 'POST', 'path' => '/instances/{name}/restart', 'operation' => 'restartInstance', 'name' => 'yourgrid', 'attributes' => ['simulators' => false], 'ask' => 'ask_restart_robust', 'access' => ['level' => 200, 'self' => false]]]]]])]);
        Functions\when('wp_nonce_field')->justReturn('<input type="hidden" name="_wpnonce" value="n">');
        Functions\when('wp_remote_retrieve_headers')->justReturn([]);
        Functions\when('wp_remote_retrieve_response_code')->justReturn(200);
        Functions\when('wp_remote_retrieve_body')->alias(fn ($answer) => $answer['body']);
        W4OS\WP\Connection::reset();
        $html = Pages::engineNotices();

        expect($html)->toStartWith('<div class="notice notice-warning w4os-engine-notice"><p><strong>w4os:</strong> ')
            ->toContain('<code class="w4os-command">opensim restart yourgrid --robust</code>', '(welcome)')
            ->toContain('name="w4os_notice" value="restart-robust"', 'data-w4os-ask="'.Texts::t('ask_restart_robust').'"', '>'.Texts::t('action_restart_now').'</button>')
            ->and(substr_count($html, '<div class="notice'))->toBe(1);

        Functions\when('current_user_can')->justReturn(false);
        Functions\when('get_current_user_id')->justReturn(5);
        Functions\when('get_user_meta')->justReturn('');
        expect(Pages::engineNotices())->toBe('');
    });
});

describe('health', function () {
    $columns = [['name' => 'what', 'label' => 'admin_health_setting'], ['name' => 'value', 'label' => 'admin_health_value'],
        ['name' => 'expected', 'label' => 'admin_health_expected'], ['name' => 'answer', 'label' => 'admin_health_answer']];

    test('a row shows the cells the engine gives it, column by column, and nothing else of it', function () use ($columns) {
        connected_site();
        $row = ['level' => 'error', 'label' => 'NEVER SHOWN', 'status' => 'NEVER SHOWN EITHER', 'url' => 'https://never.shown/', 'ms' => 12, 'cells' => [
            'what' => [['text' => 'login', 'code' => true], ['key' => 'setting_login', 'text' => 'Login URI', 'secondary' => true]],
            'value' => [['text' => 'http://yourgrid.org:8002/', 'url' => 'http://yourgrid.org:8002/']],
            'answer' => [['key' => 'health_matches_grid_info', 'params' => ['login'], 'text' => 'matches login of get_grid_info']],
        ]];
        $html = HealthPage::row($row, $columns);
        $said = fn (array $lines) => W4OS\Views\HealthReport::cellHtml($lines, Texts::t(...));

        expect($html)->toContain('<td class="w4os-health-what">'.$said($row['cells']['what']).'</td>', '<td class="w4os-health-value">'.$said($row['cells']['value']).'</td>',
            '<td class="w4os-health-expected"></td>', '<td class="w4os-health-answer">'.$said($row['cells']['answer']).'</td>', 'ti ti-circle-x', '12 ms')
            ->not->toContain('NEVER SHOWN', 'never.shown', 'w4os-health-where');
    });

    test('only the link to where its setting is changed is the site\'s', function () use ($columns) {
        connected_site();
        $html = HealthPage::row(['level' => 'ok', 'cells' => ['what' => [['text' => 'gridServerUri']]], 'part' => ['kind' => 'settings', 'group' => 'grid', 'sections' => ['robust']], 'field' => 'gridServerUri'], $columns);

        expect($html)->toMatch('/class="w4os-health-where" href="https:\/\/site\.test\/wp-admin\/admin\.php\?page=w4os-grid[^"#]*#w4os-field-gridServerUri"/');
    });
});

describe('form of the engine', function () {
    // A field may link to the page of the admin that holds its service: the site is connected
    beforeEach(fn () => connected_site());

    test('the lines of a file are one block, its name a plain line with the icon of a file', function () {
        expect(Fields::snippet('Robust.ini', "[Search]\nProvide = true"))
            ->toContain('<p class="w4os-file"><i class="ti ti-file-text" aria-hidden="true"></i> Robust.ini</p>')->toContain("<pre>[Search]\nProvide = true</pre>")->not->toContain('<code>');
    });

    test('a settings form is a form table, one row by field, named as the engine names them', function () {
        $form = contract()->settingsOf('search');
        $view = FormView::of($form, ['provide' => true, 'include2do' => false, 'registers' => ['https://a.test/register.php']], null, true, 250);
        $html = Fields::table($view);

        expect($html)->toContain('<table class="form-table w4os-form"')
            ->toContain('name="w4os[provide]"')
            ->toContain('data-w4os-field="include2do"')
            ->toContain(Texts::t((string) array_column($form['fields'], 'label', 'name')['provide']));
        foreach ($view->fields as $field) {
            expect($html)->toContain('data-w4os-field="'.$field['name'].'"');
        }
    });

    test('a setting the site cannot write is shown disabled, its reason and its lines said once for the page, never under it', function () {
        $view = FormView::of(contract()->settingsOf('search'), ['provide' => true], null, true, 250);
        $html = Fields::table($view, ['provide' => ['reason' => 'Set in the files of the grid.', 'file' => 'Robust.ini', 'text' => "[Search]\nProvide = true"]]);

        expect($html)->not->toContain('Set in the files of the grid.')->not->toContain('Robust.ini')->not->toContain('w4os-snippet')
            ->toMatch('/name="w4os\[provide\]"[^>]* disabled/');
    });

    test('the address of a page is set three ways: a page of the site, the helpers and a path, or another address', function () {
        Functions\when('get_pages')->justReturn([(object) ['ID' => 7, 'post_title' => 'People'], (object) ['ID' => 9, 'post_title' => 'Search']]);
        $titles = [7 => 'People', 9 => 'Search'];
        Functions\when('get_permalink')->alias(fn ($page) => 'https://site.test/'.strtolower($titles[is_object($page) ? $page->ID : $page]).'/');
        Functions\when('get_the_title')->alias(fn ($page) => $titles[is_object($page) ? $page->ID : $page]);
        Functions\when('get_post_ancestors')->justReturn([]);
        Functions\when('untrailingslashit')->alias(fn ($text) => rtrim($text, '/'));
        $form = contract()->settingsOf('gridinfo');
        $field = array_column($form['fields'], null, 'name')['webSearchUrl'];
        $html = Fields::table(FormView::of($form, ['webSearchUrl' => ['way' => 'page', 'url' => 'https://site.test/search', 'path' => 'search', 'base' => 'https://site.test/helpers/']], null, true, 250));

        expect($html)->toContain('<span class="button-group w4os-ways">', 'name="w4os[webSearchUrl][way]" value="page" checked', 'name="w4os[webSearchUrl][way]" value="helpers"', 'name="w4os[webSearchUrl][way]" value="url"')
            ->toContain('<option value="https://site.test/search/" selected>Search</option>', '<option value="https://site.test/people/">People</option>')
            ->toContain('data-w4os-base="https://site.test/helpers/"', '<span class="description w4os-final-url">https://site.test/search</span>', 'name="w4os[webSearchUrl][path]"', 'placeholder="'.$field['helpersPath'].'"', 'name="w4os[webSearchUrl][url]"')
            ->toContain(Texts::t($field['ways']['page']), Texts::t($field['ways']['url']));
    });

    test('a grid without helpers is not offered their way, an address typed is kept', function () {
        Functions\when('get_pages')->justReturn([]);
        Functions\when('untrailingslashit')->alias(fn ($text) => rtrim($text, '/'));
        $html = Fields::table(FormView::of(contract()->settingsOf('gridinfo'), ['webSearchUrl' => ['way' => 'url', 'url' => 'https://2do.directory/charm/search', 'path' => '', 'base' => '']], null, true, 250));

        expect($html)->toContain('name="w4os[webSearchUrl][way]" value="url" checked', 'value="https://2do.directory/charm/search"')
            ->not->toContain('name="w4os[webSearchUrl][way]" value="helpers"', 'name="w4os[webSearchUrl][path]"');
    });

    test('a field shown by the way of an address follows that part, hidden while another way is chosen', function () {
        Functions\when('get_pages')->justReturn([]);
        Functions\when('untrailingslashit')->alias(fn ($text) => rtrim($text, '/'));
        $form = ['fields' => [
            ['name' => 'page', 'type' => 'web-address', 'label' => 'settings_splash', 'ways' => ['helpers', 'url'], 'group' => '', 'access' => ['level' => 200]],
            ['name' => 'blocks', 'type' => 'string', 'label' => 'settings_splash', 'condition' => ['page.way' => ['helpers']], 'group' => '', 'access' => ['level' => 200]],
        ]];
        $view = FormView::of($form, ['page' => ['way' => 'url', 'url' => 'https://yourgrid.org/splash', 'path' => '', 'base' => 'https://example.org/helpers/'], 'blocks' => ''], null, true, 250);

        expect(Fields::conditions($view)['blocks'])->toBe(['page.way' => ['helpers']])
            ->and(Fields::table($view))->toContain('name="w4os[page][way]"')->toMatch('/data-w4os-field="blocks" hidden/')
            ->and(file_get_contents(dirname(__DIR__, 2) . '/assets/admin.js'))->toContain("split( '.' ).join( '][' )");
    });

    test('what each choice of a menu means is a list, a choice a line'
, function () {
        $form = contract()->settingsOf('models');
        $at = array_search('match', array_column($form['fields'], 'name'), true);
        $options = $form['fields'][$at]['options'];
        $form['fields'][$at]['optionDescriptions'] = array_fill_keys(array_keys($options), 'see_all');
        unset($form['fields'][$at]['widget']);
        $html = Fields::table(FormView::of($form, ['match' => array_key_first($options)], null, true, 250));

        expect($html)->toContain('<ul class="w4os-options"><li><strong>'.Texts::t(reset($options)).'</strong>: '.Texts::t('see_all').'</li>')
            ->and(substr_count($html, '<li><strong>'))->toBe(count($options));
    });

    test('a list typed one by line is posted as a list', function () {
        $view = FormView::of(contract()->settingsOf('search'), ['provide' => true, 'registers' => []], null, true, 250);
        $posted = Fields::posted($view, ['registers' => "https://a.test/register.php\n\n https://b.test/register.php \n"]);

        expect($posted['registers'])->toBe(['https://a.test/register.php', 'https://b.test/register.php']);
    });
});

describe('list of the engine', function () {
    test('the search, the sort and the page of WordPress are asked under the names of the engine', function () {
        expect(ListTable::asked(['page' => 'w4os-avatars', 's' => 'gudule', 'orderby' => 'name', 'order' => 'desc', 'paged' => '3', 'type' => 'user', '_wpnonce' => 'x']))
            ->toBe(['type' => 'user', 'search' => 'gudule', 'sort' => '-name', 'page' => 3]);
    });

    test('without them, the first page as the list sorts it', function () {
        expect(ListTable::asked(['page' => 'w4os-regions']))->toBe(['search' => '', 'sort' => '', 'page' => 1]);
    });
});

describe('icons', function () {
    test('an icon is the one of Tabler Icons the engine names, none for no name', function () {
        expect(W4OS\WP\Admin\Icons::tag('server'))->toBe('<i class="ti ti-server" aria-hidden="true"></i>')
            ->and(W4OS\WP\Admin\Icons::tag(''))->toBe('');
    });

    test('a label goes after its icon, escaped', function () {
        expect(W4OS\WP\Admin\Icons::label('map', 'Regions & map'))->toBe('<i class="ti ti-map" aria-hidden="true"></i> Regions &amp; map')
            ->and(W4OS\WP\Admin\Icons::label('', 'Health'))->toBe('Health');
    });

    test('each page of the admin has its icon in the set the plugin serves', function () {
        $tree = static function (array $pages) use (&$tree): array {
            return array_merge(...array_map(static fn (array $page): array => [$page, ...$tree($page['children'] ?? [])], $pages));
        };
        foreach ($tree(W4OS\Engine\Api\Admin::document()['pages']) as $page) {
            isset($page['icon']) && expect(W4OS\WP\Admin\Icons::drawn($page['icon']))->toBeTrue();
        }
        foreach (W4OS\Engine\Api\Admin::ICONS as $icons) {
            foreach ($icons as $icon) {
                expect(W4OS\WP\Admin\Icons::drawn($icon))->toBeTrue();
            }
        }
    });
});

describe('actions of a row', function () {
    test('a link of a row is the icon the engine names for it, its words as its title', function () {
        expect(ListTable::iconLink('https://site.test/x', 'edit', 'Edit'))
            ->toBe('<a class="w4os-action-icon" href="https://site.test/x" title="Edit"><i class="ti ti-pencil" aria-hidden="true"></i><span class="screen-reader-text">Edit</span></a>');
    });

    test('its other actions are in a menu behind the dots, the ones that ask before last', function () {
        $html = ListTable::more(['w4os-stop' => '<a href="#s">Stop</a>', 'delete w4os-ban' => '<a href="#b">Ban</a>']);
        expect($html)->toStartWith('<details class="w4os-more"><summary class="w4os-action-icon" title="Actions"><i class="ti ti-dots-vertical"')
            ->toContain('<li class="w4os-stop"><a href="#s">Stop</a></li><li class="delete w4os-ban"><a href="#b">Ban</a></li>')
            ->and(ListTable::more([]))->toBe('');
    });
});

describe('status column of a list', function () {
    test('an indicator is the icon the engine names, in Tabler Icons, its label as its title', function () {
        $html = ListTable::indicator(new \W4OS\Views\IndicatorView('ban', 'world-cancel', 'warning', 'state_estate_banned', null));
        expect($html)->toContain('<i class="ti ti-world-cancel"')
            ->toContain('w4os-tone-warning')
            ->toContain('title="Banned from estates"')
            ->toContain('<span class="screen-reader-text">Banned from estates</span>');
    });

    test('each icon the engine names is in the set the plugin serves', function () {
        foreach (W4OS\Engine\Data\Listing::ICONS as $icon) {
            expect(ListTable::indicator(new \W4OS\Views\IndicatorView('x', $icon, 'off', 'state_running', null)))->toContain('<i class="ti ti-'.$icon.'"');
        }
    });

    test('an engine of 3.0.0-beta.16 names its icons by what they mean, drawn the same', function () {
        expect(ListTable::indicator(new \W4OS\Views\IndicatorView('state', 'play', 'ok', 'state_running', null)))->toContain('ti ti-player-play')
            ->and(ListTable::indicator(new \W4OS\Views\IndicatorView('accountState', 'account-banned', 'failed', 'status_banned', null)))->toContain('ti ti-user-cancel');
    });

    test('an icon the set has not shows its label as a word', function () {
        expect(ListTable::indicator(new \W4OS\Views\IndicatorView('x', 'no-such-icon', 'off', 'state_stopped', null)))
            ->not->toContain('ti ti-')->toContain('>Stopped<');
    });

    test('the plugin serves only what it draws of Tabler Icons', function () {
        $root = dirname(__DIR__, 2).'/vendor/npm-asset/tabler-icons-webfont';
        expect(is_file("$root/dist/tabler-icons.min.css"))->toBeTrue()
            ->and(glob("$root/dist/fonts/*.ttf"))->toBe([])
            ->and(is_file("$root/dist/tabler-icons.css"))->toBeFalse();
    });

    test('the column stays as narrow as its icons', function () {
        expect((string) file_get_contents(dirname(__DIR__, 2).'/assets/admin.css'))
            ->toContain('.w4os-admin .wp-list-table td:has(> .w4os-indicators)');
    });
});

describe('texts', function () {
    test('a key of the catalog in English, its values put in', function () {
        expect(Texts::t('registered', ['Ada Lovelace']))->toBe('Avatar Ada Lovelace created successfully. Log in with its name or your email.');
    });

    test('an unknown key is itself', function () {
        expect(Texts::t('no_such_key'))->toBe('no_such_key');
    });

    test('a notice of the engine without a text of the catalog says its own words', function () {
        expect(Texts::notice(['code' => 'never-heard-of', 'detail' => 'Something was done.']))->toBe('Something was done.');
    });
});

describe('address that says what it is for', function () {
    /** A registration address as the engine describes it, with what the grid has of it. */
    function purpose_html(array $value, array $options = []): string
    {
        connected_site();
        Functions\when('get_option')->alias(fn (string $name, $default = false) => $options[$name] ?? $default);
        Functions\when('get_pages')->justReturn([]);
        $form = ['fields' => [['name' => 'registerPage', 'type' => 'web-address', 'label' => 'setting_register', 'purpose' => 'register', 'empty' => 'value_none',
            'override' => ['label' => 'web_address_override', 'default' => true], 'ways' => ['page' => 'web_address_page', 'url' => 'web_address_url'], 'group' => '', 'access' => ['level' => 200]],
            ['name' => 'helpPage', 'type' => 'web-address', 'label' => 'setting_help', 'purpose' => 'help', 'empty' => 'value_none', 'ways' => ['page' => 'web_address_page', 'url' => 'web_address_url'], 'group' => '', 'access' => ['level' => 200]]]];

        return Fields::table(FormView::of($form, ['registerPage' => $value, 'helpPage' => ['way' => '', 'url' => '']], null, true, 250));
    }

    test('the page WordPress has of its own is a choice, named as the catalog says; none where it has no such page', function () {
        $html = purpose_html(['way' => 'page', 'url' => 'https://site.test/wp-login.php?action=register']);

        expect($html)->toContain('<option value="https://site.test/wp-login.php?action=register" selected>WordPress page</option>')
            ->and(substr_count($html, 'WordPress page</option>'))->toBe(1);
    });

    test('its box to override WordPress is checked without a word of the site, unchecked when the site says no; a page WordPress has none of has no box', function () {
        $box = '<input type="checkbox" name="w4os_override[register]" value="1"';

        expect(purpose_html(['way' => '', 'url' => '']))->toContain($box.' checked> Override WordPress defaults')
            ->and(purpose_html(['way' => '', 'url' => ''], ['w4os_override' => ['register' => false]]))->toContain($box.'> Override WordPress defaults')
            ->and(substr_count(purpose_html(['way' => '', 'url' => '']), 'w4os-override'))->toBe(1);
    });

    test('not set, what is used all the same is shown in place of nothing; set, only what is set', function () {
        $default = 'https://site.test/profile?register=1';

        expect(purpose_html(['way' => '', 'url' => '', 'default' => $default]))->toContain('data-w4os-placeholder="'.$default.'"', 'data-w4os-default="'.$default.'">'.$default.'</span>')
            ->and(purpose_html(['way' => 'url', 'url' => 'https://other.test/join', 'default' => $default]))->toContain('<span class="description w4os-final-url">https://other.test/join</span>');
    });

    test('the feed of the status of the grid offers the feeds of the site, its own category first, any address still taken', function () {
        connected_site();
        Functions\when('get_option')->alias(fn (string $name, $default = false) => ['w4os_grid_status_category' => 5][$name] ?? $default);
        Functions\when('term_exists')->justReturn(['term_id' => 5]);
        Functions\when('get_cat_name')->justReturn('Grid Status');
        Functions\when('get_category_feed_link')->alias(fn (int $id) => "https://site.test/category/$id/feed/");
        Functions\when('get_feed_link')->justReturn('https://site.test/feed/');
        Functions\when('get_bloginfo')->justReturn('Site');
        Functions\when('get_categories')->justReturn([(object) ['term_id' => 5, 'name' => 'Grid Status'], (object) ['term_id' => 6, 'name' => 'News']]);
        $form = ['fields' => [['name' => 'gridStatusRss', 'type' => 'url', 'label' => 'setting_grid_status_rss', 'purpose' => 'status_feed', 'group' => '', 'access' => ['level' => 200]]]];
        $html = Fields::table(FormView::of($form, ['gridStatusRss' => 'https://other.test/feed'], null, true, 250));

        expect(array_keys(W4OS\WP\Feeds::offered()))->toBe(['https://site.test/category/5/feed/', 'https://site.test/feed/', 'https://site.test/category/6/feed/'])
            ->and($html)->toContain('type="url"', 'value="https://other.test/feed"', 'list="w4os-field-gridStatusRss-feeds"', '<option value="https://site.test/category/5/feed/" label="Grid Status">');
    });
});

describe('a section of the settings of the grid', function () {
    test('says once above its fields what they are (the description of its group), none on each field', function () {
        connected_site();
        $form = Contract::partForm((array) contract()->settingsOf('grid'), ['kind' => 'settings', 'group' => 'grid', 'sections' => ['login']]);
        [, $sections] = Fields::sections(FormView::of($form, [], null, true, 250));
        $html = $sections['login']['html'];

        expect(array_keys($sections))->toBe(['login'])
            ->and($sections['login']['label'])->toBe(Texts::t('group_login_service'))
            ->and($html)->toStartWith('<p class="description w4os-group-help">'.esc_html(Texts::t('login_service_help')).'</p>')
            ->and(substr_count($html, 'w4os-group-help'))->toBe(1)
            ->and($html)->toContain('name="w4os[srvHomeUri]"', 'name="w4os[srvGroupsServerUri]"');

        return $form;
    });

    test('shows in a field left empty what it is then, as the engine says it (meta.placeholders: the login URI)', function (array $form) {
        connected_site();
        [, $sections] = Fields::sections(FormView::of(Fields::withPlaceholders($form, ['srvHomeUri' => 'http://grid.example.org:8002']), [], null, true, 250));

        expect($sections['login']['html'])->toMatch('/<input[^>]*name="w4os\[srvHomeUri\]"[^>]*placeholder="http:\/\/grid.example.org:8002"|placeholder="http:\/\/grid.example.org:8002"[^>]*name="w4os\[srvHomeUri\]"/')
            ->and(substr_count($sections['login']['html'], 'grid.example.org'))->toBe(1);
    })->depends('says once above its fields what they are (the description of its group), none on each field');

    test('offers the grid\'s own choices by name (meta.choices: the regions), what none means first', function () {
        connected_site();
        $form = Fields::withChoices((array) contract()->settingsOf('webmap'), ['mapCenter' => [['value' => 'b0b0', 'label' => 'Grand Place'], ['value' => 'c0c0', 'label' => 'Welcome']]]);
        $html = Fields::table(FormView::of($form, ['mapCenter' => 'b0b0'], null, true, 250));

        expect($html)->toMatch('/<select[^>]*name="w4os\[mapCenter\]"/')
            ->and($html)->toContain('<option value="">'.esc_html(Texts::t('map_center_default')).'</option>', '<option value="b0b0" selected>Grand Place</option>', '<option value="c0c0">Welcome</option>');
    });
});

describe('locked setting', function () {
    test('is disabled with a padlock beside it, why it is locked kept hidden until it is opened; the others are as ever', function () {
        connected_site();
        $form = ['fields' => [['name' => 'gridName', 'type' => 'string', 'label' => 'setting_grid_name', 'group' => '', 'access' => ['level' => 200]],
            ['name' => 'welcome', 'type' => 'string', 'label' => 'setting_welcome', 'group' => '', 'access' => ['level' => 200]]]];
        [, $sections] = Fields::sections(FormView::of($form, ['gridName' => 'Speculoos', 'welcome' => 'Hi'], null, true, 250), [], [], '', false, ['gridName' => ['reason' => ['code' => 'locked', 'text' => 'notice_locked']]]);
        $html = $sections['']['html'];

        expect($html)->toMatch('/<span class="w4os-locked"><input type="text"[^>]*value="Speculoos"[^>]*name="w4os\[gridName\]"[^>]* disabled[^>]*> <button type="button" class="button w4os-unlock"/')
            ->toContain('<p class="description w4os-locked-reason" hidden>')
            ->toMatch('/<input type="text"[^>]*value="Hi"[^>]*name="w4os\[welcome\]">/')
            ->and(substr_count($html, 'w4os-unlock'))->toBe(1);
    });

    test('one not posted is no change; one posted was opened and is named; one posted as it was is no change', function () {
        $form = ['fields' => [['name' => 'gridName', 'type' => 'string', 'label' => 'setting_grid_name', 'group' => '', 'access' => ['level' => 200]],
            ['name' => 'welcome', 'type' => 'string', 'label' => 'setting_welcome', 'group' => '', 'access' => ['level' => 200]]]];
        $view = FormView::of($form, ['gridName' => 'Speculoos', 'welcome' => 'Hi'], null, true, 250);
        $locked = ['gridName' => ['reason' => []]];

        expect($view->changes(Fields::posted($view, ['welcome' => 'Hello']), $locked))->toBe(['welcome' => 'Hello'])
            ->and($view->changes(Fields::posted($view, ['gridName' => 'New', 'welcome' => 'Hi']), $locked))->toBe(['gridName' => 'New', 'unlock' => ['gridName']])
            ->and($view->changes(Fields::posted($view, ['gridName' => 'Speculoos', 'welcome' => 'Hello']), $locked))->toBe(['welcome' => 'Hello']);
    });
});

describe('address set on Grid Info, on the page of its service', function () {
    test('shows as its value only: its whole address as text, where it is set said and linked, nothing to fill', function () {
        connected_site();
        Functions\when('admin_url')->alias(fn ($path = '') => 'https://site.test/wp-admin/'.$path);
        $form = contract()->settingsOf('search');
        $field = array_column($form['fields'], null, 'name')['webSearchUrl'];
        $html = Fields::table(FormView::of($form, ['provide' => true, 'webSearchUrl' => ['way' => 'helpers', 'url' => '', 'path' => '', 'base' => 'https://site.test/helpers/']], null, true, 250));
        preg_match('/<tr[^>]*data-w4os-field="webSearchUrl".*?<\/tr>/s', $html, $row);

        expect($field['type'])->toBe('value')
            ->and($row[0])->toContain('<a class="w4os-value" href="https://site.test/helpers/search">https://site.test/helpers/search</a>')
            ->toContain(sprintf(Texts::t('value_set_on'), '<a class="w4os-place-link" href="https://site.test/wp-admin/admin.php?page=w4os-grid#w4os-field-webSearchUrl">'.Texts::t($field['place']['title']).'</a>'))
            ->not->toContain('<input', '<select', 'w4os-ways', '%s', 'w4os-place"');

        // A value with no text for where it is set (the economy on Grid Info): its page linked under its label; nothing set, nothing shown
        $economy = array_column(contract()->settingsOf('gridinfo')['fields'], null, 'name')['economyUrl'];
        preg_match('/<tr[^>]*data-w4os-field="economyUrl".*?<\/tr>/s', Fields::table(FormView::of(contract()->settingsOf('gridinfo'), ['economyUrl' => null], null, true, 250)), $row);

        expect($economy['type'])->toBe('value')
            ->and($row[0])->toContain('<p class="description w4os-place"><a href="', Texts::t($economy['place']['title']).'</a>', '<span class="w4os-value w4os-placeholder">'.Texts::t('value_none').'</span>')->not->toContain('<a class="w4os-value"');
    });

    test('the search engine stays on while the helpers serve the web search page: shown on and disabled, why said; free otherwise', function () {
        connected_site();
        Functions\when('admin_url')->alias(fn ($path = '') => 'https://site.test/wp-admin/'.$path);
        $form = contract()->settingsOf('search');
        $row = function (array $address) use ($form): string {
            $view = FormView::of($form, ['provide' => false, 'webSearchUrl' => $address], null, true, 250);
            preg_match('/<tr[^>]*data-w4os-field="provide".*?<\/tr>/s', Fields::table($view), $found);

            return $found[0];
        };

        expect($row(['way' => 'helpers', 'url' => '', 'path' => '', 'base' => 'https://site.test/helpers/']))->toMatch('/<input type="checkbox"[^>]* disabled[^>]* checked>/')->toContain(Texts::t('search_engine_required'))
            ->and($row(['way' => 'url', 'url' => 'https://2do.directory/charm/search', 'path' => '', 'base' => '']))->not->toContain(' disabled', Texts::t('search_engine_required'));
    });
});

describe('address not set, its form saved untouched', function () {
    test('writes nothing: an address not set stays not set, with a way offered or not; a page kept without its last slash is no change', function () {
        Functions\when('untrailingslashit')->alias(fn ($text) => rtrim($text, '/'));
        $form = contract()->settingsOf('gridinfo');
        $item = ['welcomePage' => ['way' => '', 'url' => '', 'path' => 'splash', 'base' => 'https://site.test/helpers/'],
            'registerPage' => ['way' => '', 'url' => '', 'path' => '', 'base' => '', 'default' => 'https://site.test/profile/?w4os_register=1'],
            'destinationGuide' => ['way' => 'page', 'url' => 'https://site.test/guide', 'path' => 'guide', 'base' => 'https://site.test/helpers/'],
            'webSearchUrl' => ['way' => 'helpers', 'url' => 'https://site.test/helpers/search', 'path' => 'search', 'base' => 'https://site.test/helpers/']];
        $view = FormView::of($form, $item, null, true, 250);
        // What the form shows, posted back: the way offered comes filled with its path, a page chosen with its permalink
        expect($view->values['welcomePage']['way'])->toBe('helpers');
        $shown = ['welcomePage' => ['way' => 'helpers', 'path' => (string) $view->values['welcomePage']['path'], 'page' => '', 'url' => ''], 'registerPage' => ['way' => 'page', 'page' => '', 'url' => ''],
            'destinationGuide' => ['way' => 'page', 'path' => '', 'page' => 'https://site.test/guide/', 'url' => ''],
            'webSearchUrl' => ['way' => 'helpers', 'path' => 'search', 'page' => '', 'url' => '']];
        $changes = fn (array $posted) => array_keys(array_intersect_key($view->changes(Fields::posted($view, $posted)), $shown));

        expect($changes($shown))->toBe([])
            ->and($changes(['welcomePage' => ['way' => 'helpers', 'path' => 'hello', 'page' => '', 'url' => '']] + $shown))->toContain('welcomePage')
            ->and($changes(['registerPage' => ['way' => 'page', 'page' => 'https://site.test/join/', 'url' => '']] + $shown))->toContain('registerPage')
            ->and($changes(['webSearchUrl' => ['way' => 'page', 'path' => '', 'page' => '', 'url' => '']] + $shown))->toContain('webSearchUrl');
    });
});

describe('dashboard in the boxes of WordPress', function () {
    /** The dashboard part of the contract. */
    function dashboard_part(): array
    {
        foreach (contract()->adminOf()['pages'] as $page) {
            foreach ((array) ($page['parts'] ?? []) as $part) {
                if ('dashboard' === ($part['kind'] ?? '')) {
                    return $part;
                }
            }
        }

        return [];
    }

    test('each card of the contract is a box: an id of its own, its title, its card', function () {
        Functions\when('sanitize_key')->alias(fn ($key) => strtolower(preg_replace('/[^a-zA-Z0-9_\-]/', '', $key)));
        $part = dashboard_part();
        $boxes = Dashboard::cards($part);

        expect(count($boxes))->toBe(count($part['cards']))
            ->and(array_unique(array_column($boxes, 'id')))->toHaveCount(count($boxes))
            ->and($boxes[0])->toBe(['id' => 'w4os_block_grid_info', 'title' => Texts::t('dashboard_grid_info'), 'card' => $part['cards'][0]]);
    });

    test('the page of the plugin registers them on its screen, the first two columns in turn, with the script of the boxes', function () {
        Functions\when('sanitize_key')->alias(fn ($key) => strtolower(preg_replace('/[^a-zA-Z0-9_\-]/', '', $key)));
        $added = [];
        $scripts = [];
        Functions\when('get_current_screen')->justReturn((object) ['id' => 'toplevel_page_w4os']);
        Functions\when('add_meta_box')->alias(function ($id, $title, $callback, $screen, $context, $priority, $args) use (&$added) {
            $added[] = [$id, $screen->id, $context, is_callable($callback), $args['kind']];
        });
        Functions\when('wp_enqueue_script')->alias(function ($handle) use (&$scripts) {
            $scripts[] = $handle;
        });
        Functions\when('wp_add_inline_script')->alias(function ($handle, $script) use (&$scripts) {
            $scripts[] = $script;
        });
        Dashboard::boxes(dashboard_part());

        expect(array_column($added, 2))->toBe(array_map(fn ($position) => 0 === $position % 2 ? 'normal' : 'side', array_keys($added)))
            ->and($added[0])->toBe(['w4os_block_grid_info', 'toplevel_page_w4os', 'normal', true, 'block'])
            ->and($scripts[0])->toBe('postbox')
            ->and($scripts[1])->toContain('postboxes.add_postbox_toggles( pagenow )');
    });

    test('the Dashboard of WordPress gets the same boxes for who manages the grid, none for anyone else', function () {
        connected_site();
        Functions\when('sanitize_key')->alias(fn ($key) => strtolower(preg_replace('/[^a-zA-Z0-9_\-]/', '', $key)));
        $added = [];
        $columns = [];
        Functions\when('wp_add_dashboard_widget')->alias(function ($id, $title, $callback, $control, $args, $context) use (&$added, &$columns) {
            $added[] = $id;
            $columns[] = $context;
        });
        Functions\when('current_user_can')->justReturn(false);
        Dashboard::widgets();
        expect($added)->toBe([]);

        Functions\when('current_user_can')->justReturn(true);
        Dashboard::widgets();
        expect($added)->toBe(array_column(Dashboard::cards(dashboard_part()), 'id'))
            ->and(array_slice($columns, 0, 2))->toBe(['normal', 'side']);
    });

    test('a box holds its card, with no title of its own', function () {
        connected_site();
        ob_start();
        Dashboard::box(null, ['args' => ['kind' => 'unknown']]);

        expect(ob_get_clean())->toBe('');
    });
});

describe('address not set, in its form', function () {
    test('shows no final address though a way is offered and looks chosen; its default when one is used all the same; the script leaves it until something is chosen', function () {
        connected_site();
        Functions\when('get_pages')->justReturn([]);
        Functions\when('admin_url')->alias(fn ($path = '') => 'https://site.test/wp-admin/'.$path);
        $form = contract()->settingsOf('gridinfo');
        $html = Fields::table(FormView::of($form, [
            'welcomePage' => ['way' => '', 'url' => '', 'path' => 'splash', 'base' => 'https://site.test/helpers/'],
            'registerPage' => ['way' => '', 'url' => '', 'path' => '', 'base' => '', 'default' => 'https://site.test/profile/?w4os_register=1'],
            'webSearchUrl' => ['way' => 'helpers', 'url' => 'https://site.test/helpers/search', 'path' => 'search', 'base' => 'https://site.test/helpers/'],
        ], null, true, 250));
        $final = function (string $name) use ($html): string {
            preg_match('/<tr[^>]*data-w4os-field="'.$name.'".*?<\/tr>/s', $html, $row);
            preg_match('/<span class="description w4os-final-url"[^>]*>([^<]*)<\/span>/', $row[0], $found);

            return (preg_match('/w4os-final-url"[^>]* hidden>/', $row[0]) ? 'hidden:' : '').html_entity_decode($found[1]);
        };

        expect($final('welcomePage'))->toBe('hidden:')
            ->and($final('registerPage'))->toBe('https://site.test/profile/?w4os_register=1')
            ->and($final('webSearchUrl'))->toBe('https://site.test/helpers/search')
            ->and(file_get_contents(dirname(__DIR__, 2).'/assets/admin.js'))->not->toMatch("/addEventListener\( 'input', update \);\s*update\(\);/");
    });
});

describe('sections of a settings page', function () {
    test('are titles in the one form, whatever an engine of before says; links only where the layout asks; one alone has neither', function () {
        $panels = ['s0-connection' => ['label' => 'Connection', 'html' => '<table id="a"></table>'], 's1-robust' => ['label' => 'Robust', 'html' => '<table id="b"></table>']];
        $titled = '<h2 class="title">Connection</h2><table id="a"></table><h2 class="title">Robust</h2><table id="b"></table>';

        Functions\when('is_admin')->justReturn(true);
        expect(W4OS\WP\Admin\SettingsPage::body($panels, ''))->toBe($titled)
            ->and(W4OS\WP\Admin\SettingsPage::body($panels, 'tabs'))->toBe($titled)
            ->and(W4OS\WP\Admin\SettingsPage::body($panels, 'links'))->toContain('<ul class="subsubsub w4os-groups">', 'data-w4os-group-link="s1-robust"', '<div class="w4os-group" id="w4os-group-s1-robust" data-w4os-group="s1-robust"><table id="b">')->not->toContain('<h2', 'nav-tab')
            ->and(W4OS\WP\Admin\SettingsPage::body(array_slice($panels, 0, 1, true), 'links'))->toBe('<table id="a"></table>')
            // Its links are a plain list: no text between them, what parts them is the style's
            ->and(trim(strip_tags(Fields::tabs(['a' => 'One', 'b' => 'Two', 'c' => 'Three']))))->toBe('OneTwoThree')
            ->and(file_get_contents(dirname(__DIR__, 2).'/assets/admin.css'))->toContain('.w4os-groups li + li::before')
            // The group named as its tab has no title of its own: its fields, then the other groups under theirs
            ->and(W4OS\WP\Admin\SettingsPage::body($panels, 'titles', ['Connection']))->toBe('<table id="a"></table><h2 class="title">Robust</h2><table id="b"></table>')
            ->and(file_get_contents(dirname(__DIR__, 2).'/src/Admin/Fields.php').file_get_contents(dirname(__DIR__, 2).'/assets/admin.css'))->not->toContain('nav-tab-wrapper w4os-groups', '.w4os-groups .nav-tab');
    });
});

describe('groups of a form on the site', function () {
    test('are a Tabs block of WordPress: a button for each group, a panel for each, no tab script of the plugin', function () {
        Functions\when('sanitize_html_class')->returnArg();
        $block = Fields::tabsBlock(['inworld' => ['label' => 'In-world', 'html' => '<table id="a"></table>'], 'web' => ['label' => 'Web', 'html' => '<table id="b"></table>']]);

        expect($block)->toStartWith('<!-- wp:tabs --><div class="wp-block-tabs"><!-- wp:tab-list --><div class="wp-block-tab-list" role="tablist"><button type="button" role="tab">In-world</button><button type="button" role="tab">Web</button></div><!-- /wp:tab-list -->')
            ->toContain('<!-- wp:tab-panel {"label":"Web","anchor":"w4os-group-web"} --><div class="wp-block-tab-panel" id="w4os-group-web" role="tabpanel"><table id="b"></table></div><!-- /wp:tab-panel -->')
            ->toEndWith('</div><!-- /wp:tab-panels --></div><!-- /wp:tabs -->')
            ->and(file_get_contents(dirname(__DIR__, 2).'/src/Front/Profile.php'))->not->toContain('w4os-groups')
            ->and(file_get_contents(dirname(__DIR__, 2).'/assets/admin.js'))->not->toContain('data-w4os-group-link');
    });

    test('where WordPress has no Tabs block, each group shows under its title, with no link list and nothing written between them', function () {
        Functions\when('is_admin')->justReturn(false);
        $form = contract()->itemOf('avatars');
        $html = Fields::table(FormView::of($form, ['uuid' => 'aaaaaaaa-0000-4000-8000-000000000001', 'name' => 'Ada Lovelace'], null, true, 250), [], [], '', true);

        expect(Fields::siteTabs(['a' => ['label' => 'A', 'html' => '']]))->toBeNull()
            ->and($html)->toContain('<h2 class="title">')->not->toContain('w4os-groups', 'subsubsub', ' |</li>', 'data-w4os-group-link');
    });
});

describe('plugin on the Plugins page', function () {
    test('its first link is its settings: the grid settings once connected, where it connects otherwise', function () {
        Functions\when('admin_url')->alias(fn ($path = '') => 'https://site.test/wp-admin/'.$path);
        connected_site();
        $links = W4OS\WP\Admin\Pages::settingsLink(['deactivate' => '<a href="#">Deactivate</a>']);

        expect(array_keys($links))->toBe(['settings', 'deactivate'])
            ->and($links['settings'])->toContain('page=w4os-grid', '>Settings</a>')->not->toContain('tab=');

        site_options([]);
        W4OS\WP\Connection::reset();
        W4OS\WP\Admin\Layout::reset();
        expect(W4OS\WP\Admin\Pages::settingsLink([])['settings'])->toContain('href="'.W4OS\WP\Admin\OwnSettings::url().'"');
    });
});
