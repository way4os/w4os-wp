<?php

use Brain\Monkey\Functions;
use W4OS\WP\Front\SitePages;
use W4OS\WP\Notices;
use W4OS\WP\Users\Links;

/** A site connected to its grid, whose registration is open and whose pages are the profile page. */
function pages_site(array $options = []): void
{
    site_options($options + ['w4os_connection' => ['engine' => 'remote', 'api_url' => 'https://yourgrid.org/api'], 'w4os_secrets' => ['api_key' => 'key']]);
    Functions\when('get_transient')->justReturn(false);
    Functions\when('set_transient')->justReturn(true);
    Functions\when('update_option')->justReturn(true);
    Functions\when('is_wp_error')->justReturn(false);
    Functions\when('wp_remote_request')->alias(fn (string $url) => ['body' => json_encode(str_ends_with($url, '/openapi.json') ? W4OS\Engine\Api\Contract::document()
        : ['data' => ['type' => 'settings', 'id' => 'avatars', 'attributes' => ['registration' => 'open']]])]);
    Functions\when('wp_remote_retrieve_headers')->justReturn([]);
    Functions\when('wp_remote_retrieve_response_code')->justReturn(200);
    Functions\when('wp_remote_retrieve_body')->alias(fn ($answer) => $answer['body']);
    W4OS\WP\Connection::reset();
}

describe('pages WordPress sends people to', function () {
    test('its login is the login page of the site, where it was going kept; its own to sign in again', function () {
        pages_site();

        expect(SitePages::login('https://site.test/wp-login.php'))->toBe('https://site.test/profile/')
            ->and(SitePages::login('https://site.test/wp-login.php', 'https://site.test/wp-admin/'))->toBe('https://site.test/profile/?redirect_to='.rawurlencode('https://site.test/wp-admin/'))
            ->and(SitePages::login('https://site.test/wp-login.php?reauth=1', '', true))->toBe('https://site.test/wp-login.php?reauth=1');
    });

    test('the login page the site is set with is used when it has one', function () {
        pages_site(['w4os_connection' => ['engine' => 'remote', 'api_url' => 'https://yourgrid.org/api', 'login_page' => 'https://site.test/login/']]);

        expect(SitePages::login('https://site.test/wp-login.php'))->toBe('https://site.test/login/')
            ->and(SitePages::signedOut('https://site.test/wp-login.php?loggedout=true'))->toBe('https://site.test/login/');
    });

    test('its registration is the one of the site', function () {
        pages_site();

        expect(SitePages::registration('https://site.test/wp-login.php?action=register'))->toBe('https://site.test/profile/?w4os_register=1');
    });

    test('signing out leads to the login page of the site, unless somewhere else was asked', function () {
        pages_site();

        expect(SitePages::signedOut('https://site.test/wp-login.php?loggedout=true'))->toBe('https://site.test/profile/')
            ->and(SitePages::signedOut('https://site.test/shop/', 'https://site.test/shop/'))->toBe('https://site.test/shop/');
    });

    test('the profile of a user that has an avatar is its profile on the site; one who writes on the site keeps the one of WordPress', function () {
        pages_site();
        Links::add(7, 'aaaaaaaa-0000-4000-8000-000000000001', Links::MANUAL);
        Links::add(8, 'bbbbbbbb-0000-4000-8000-000000000002', Links::MANUAL);
        Functions\when('user_can')->alias(fn ($user, $capability) => 8 === (is_object($user) ? $user->ID : $user));
        $admin = 'https://site.test/wp-admin/profile.php';

        expect(SitePages::profile($admin, 7))->toBe('https://site.test/profile/')
            ->and(SitePages::profile($admin, 8))->toBe($admin)
            ->and(SitePages::profile($admin, 9))->toBe($admin);
    });

    test('after signing in, a user with an avatar lands on its profile unless somewhere else was asked', function () {
        pages_site();
        class_exists('WP_User') || eval('class WP_User { public $ID = 0; public $roles = []; public function add_role($role) { $this->roles[] = $role; } public function set_role($role) { $this->roles = [$role]; } }');
        Links::add(7, 'aaaaaaaa-0000-4000-8000-000000000001', Links::MANUAL);
        $user = new WP_User;
        $user->ID = 7;
        $other = new WP_User;
        $other->ID = 9;
        $admin = 'https://site.test/wp-admin/';

        expect(SitePages::signedIn($admin, '', $user))->toBe('https://site.test/profile/')
            ->and(SitePages::signedIn('https://site.test/shop/', 'https://site.test/shop/', $user))->toBe('https://site.test/shop/')
            ->and(SitePages::signedIn($admin, '', $other))->toBe($admin);
    });

    test('the login form leads where WordPress was going, else to the page itself: never nowhere', function () {
        pages_site();
        $_GET = [];
        expect(W4OS\WP\Front\AccountForms::after())->toBe('https://site.test/profile/');
        $_GET = ['redirect_to' => 'https://site.test/wp-admin/'];
        expect(W4OS\WP\Front\AccountForms::after())->toBe('https://site.test/wp-admin/');
        $_GET = ['redirect_to' => 'https://elsewhere.example.org/'];
        expect(W4OS\WP\Front\AccountForms::after())->toBe('https://site.test/profile/');
        $_GET = [];
    });

    test('a site with no grid keeps the pages of WordPress', function () {
        site_options([]);
        W4OS\WP\Connection::reset();

        expect(SitePages::login('https://site.test/wp-login.php'))->toBe('https://site.test/wp-login.php')
            ->and(SitePages::registration('https://site.test/wp-login.php?action=register'))->toBe('https://site.test/wp-login.php?action=register');
    });

    test('the filters run at the priority the site is set with: another plugin after them wins', function () {
        site_options([SitePages::PRIORITY => 5]);
        SitePages::register();

        expect(has_filter('login_url', [SitePages::class, 'login']))->toBe(5)
            ->and(has_filter('register_url', [SitePages::class, 'registration']))->toBe(5)
            ->and(has_filter('edit_profile_url', [SitePages::class, 'profile']))->toBe(5)
            ->and(has_filter('login_redirect', [SitePages::class, 'signedIn']))->toBe(5)
            ->and(has_filter('logout_redirect', [SitePages::class, 'signedOut']))->toBe(5);
    });
});

describe('what a save leaves to do', function () {
    test('is told once: not again when the page has it from the engine', function () {
        Notices::add('success', 'Settings saved.');
        Notices::add('warning', 'robust needs a restart', true, '<form></form>', 'restart-robust');
        Notices::add('warning', 'simulators need a restart', true, '', 'restart-simulators');
        Notices::without(['restart-robust']);
        $html = Notices::take();

        expect($html)->toContain('Settings saved.', 'simulators need a restart')->not->toContain('robust needs a restart');
    });
});

describe('notice of the connection of the site', function () {
    test('a connection that works is said once it has just been saved, never each time its page is shown', function () {
        pages_site();
        Functions\when('current_user_can')->justReturn(true);
        ob_start();
        W4OS\WP\Admin\OwnSettings::check();
        $shown = (string) ob_get_clean();
        W4OS\WP\Admin\OwnSettings::connected();

        expect($shown)->toBe('')
            ->and(Notices::take())->toContain('notice-success');
    });

    test('a connection that fails is said each time its page is shown', function () {
        pages_site();
        Functions\when('wp_remote_retrieve_response_code')->justReturn(503);
        Functions\when('wp_remote_retrieve_body')->justReturn('');
        W4OS\WP\Connection::reset();
        ob_start();
        W4OS\WP\Admin\OwnSettings::check();

        expect((string) ob_get_clean())->toContain('notice-error');
    });

});

describe('pages of WordPress the site may keep', function () {
    test('each page of WordPress stays its own when the site says not to override it', function (string $purpose, string $kept, callable $asked) {
        pages_site([SitePages::OVERRIDES => [$purpose => false]]);
        Links::add(7, 'aaaaaaaa-0000-4000-8000-000000000001', Links::MANUAL);
        Functions\when('user_can')->justReturn(false);

        expect($asked())->toBe($kept)
            ->and(SitePages::overrides($purpose))->toBeFalse();
    })->with([
        'login' => ['login', 'https://site.test/wp-login.php', fn () => SitePages::login('https://site.test/wp-login.php')],
        'register' => ['register', 'https://site.test/wp-login.php?action=register', fn () => SitePages::registration('https://site.test/wp-login.php?action=register')],
        'password' => ['password', 'https://site.test/wp-login.php?action=lostpassword', fn () => SitePages::password('https://site.test/wp-login.php?action=lostpassword')],
        'profile' => ['profile', 'https://site.test/wp-admin/profile.php', fn () => SitePages::profile('https://site.test/wp-admin/profile.php', 7)],
    ]);

    test('each page is overridden without a word of the site, and when it says so', function (array $said) {
        pages_site($said);
        Links::add(7, 'aaaaaaaa-0000-4000-8000-000000000001', Links::MANUAL);
        Functions\when('user_can')->justReturn(false);

        expect(SitePages::login('https://site.test/wp-login.php'))->toBe('https://site.test/profile/')
            ->and(SitePages::registration('https://site.test/wp-login.php?action=register'))->toBe('https://site.test/profile/?w4os_register=1')
            ->and(SitePages::password('https://site.test/wp-login.php?action=lostpassword'))->toBe('https://site.test/profile/?w4os_forgot=1')
            ->and(SitePages::profile('https://site.test/wp-admin/profile.php', 7))->toBe('https://site.test/profile/');
    })->with([
        'nothing said' => [[]],
        'all said' => [[SitePages::OVERRIDES => ['login' => true, 'register' => true, 'password' => true, 'profile' => true]]],
    ]);

    test('the page of WordPress chosen as the login page keeps the address of WordPress', function () {
        pages_site(['w4os_connection' => ['engine' => 'remote', 'api_url' => 'https://yourgrid.org/api', 'login_page' => 'https://site.test/wp-login.php']]);

        expect(SitePages::native('login'))->toBe('https://site.test/wp-login.php')
            ->and(SitePages::native('register'))->toBe('https://site.test/wp-login.php?action=register')
            ->and(SitePages::native('password'))->toBe('https://site.test/wp-login.php?action=lostpassword')
            ->and(SitePages::native('help'))->toBeNull()
            ->and(SitePages::login('https://site.test/wp-login.php?x=1', 'https://site.test/wp-admin/'))->toBe('https://site.test/wp-login.php?x=1');
    });

    test('what the boxes of a form say is kept by purpose, the rest left as it was', function () {
        $options = [SitePages::OVERRIDES => ['login' => false]];
        Functions\when('get_option')->alias(function (string $name, $default = false) use (&$options) {
            return $options[$name] ?? $default;
        });
        Functions\when('update_option')->alias(function (string $name, $value) use (&$options) {
            $options[$name] = $value;

            return true;
        });
        SitePages::keep(['register' => '', 'profile' => '1', 'unknown' => '1']);

        expect($options[SitePages::OVERRIDES])->toBe(['login' => false, 'register' => false, 'profile' => true])
            ->and(SitePages::overrides('register'))->toBeFalse()
            ->and(SitePages::overrides('profile'))->toBeTrue()
            ->and(SitePages::overrides('password'))->toBeTrue();
    });
});
