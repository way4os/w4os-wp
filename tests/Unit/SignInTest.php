<?php

use Brain\Monkey\Functions;
use W4OS\WP\Users\Links;
use W4OS\WP\Users\SignIn;
use W4OS\WP\Users\Viewer;

const EVE = 'eeeeeeee-0000-4000-8000-000000000005';

beforeEach(function () {
    $GLOBALS['wpdb'] = new FakeDatabase;
    Viewer::reset();
    Functions\when('wp_salt')->justReturn('salt of the site');
    Functions\when('is_multisite')->justReturn(false);
    Functions\when('get_user_meta')->justReturn('');
    Functions\when('get_role')->justReturn(new stdClass);
    $this->user = new class
    {
        public array $roles = ['subscriber'];

        public function add_role($role)
        {
            $this->roles[] = $role;
        }
    };
    class_exists('WP_User') || eval('class WP_User { public $ID = 0; public $roles = []; public function add_role($role) { $this->roles[] = $role; } public function set_role($role) { $this->roles = [$role]; } }');
});

/** The options of a site and the users it has by email; the users it makes are numbered from 50. */
function accounts(string $mode, array $emails = []): void
{
    site_options([Viewer::OPTION => Viewer::LINKED === $mode ? Viewer::MANUAL : Viewer::NONE]);
    Functions\when('get_user_by')->alias(fn ($by, $value) => $by === 'email' ? ($emails[$value] ?? false) : false);
    Functions\when('username_exists')->justReturn(false);
    Functions\when('sanitize_user')->returnArg();
    Functions\when('wp_generate_password')->justReturn('x');
    Functions\when('is_wp_error')->justReturn(false);
    Functions\when('wp_insert_user')->justReturn(50);
}

describe('session of an avatar signed in alone', function () {
    test('a token of the site names its avatar until it is over, another names none', function () {
        $token = Viewer::token(EVE, 2000);

        expect(Viewer::named($token, 1000))->toBe(EVE)
            ->and(Viewer::named($token, 2001))->toBeNull()
            ->and(Viewer::named(str_replace(EVE, 'aaaaaaaa-0000-4000-8000-000000000001', $token), 1000))->toBeNull()
            ->and(Viewer::named(EVE.'|9999999999|'.hash_hmac('sha256', EVE.'|9999999999', 'another salt'), 1000))->toBeNull()
            ->and(Viewer::named('nothing', 1000))->toBeNull();
    });
});

describe('password of an avatar on the login form of WordPress', function () {
    test('it is tried as typed, without the slashes WordPress adds to a quote or a backslash, then as given', function () {
        Functions\when('wp_unslash')->alias(fn ($value) => stripslashes($value));

        expect(SignIn::passwords("Expec\\'ted"))->toBe(["Expec'ted", "Expec\\'ted"])
            ->and(SignIn::passwords('Expec\\"ted'))->toBe(['Expec"ted', 'Expec\\"ted'])
            ->and(SignIn::passwords('plain-one'))->toBe(['plain-one']);
    });
});

describe('user of the site an avatar comes in as', function () {
    $avatar = ['uuid' => EVE, 'name' => 'Eve Example', 'email' => 'charm-tests+eve@speculoos.world', 'accessLevel' => 0];

    test('its owner, whatever the mode', function () use ($avatar) {
        accounts(Viewer::SEPARATE);
        Links::add(7, EVE, Links::IMPORTED);

        expect(SignIn::account($avatar))->toBe(7);
    });

    test('nobody where avatars and users are apart: it comes in alone, no user is made', function () use ($avatar) {
        accounts(Viewer::SEPARATE);
        Functions\expect('wp_insert_user')->never();

        expect(SignIn::account($avatar))->toBe(0)->and(Links::owner(EVE))->toBeNull();
    });

    test('a new user where each avatar has one, the avatar its own from then on', function () use ($avatar) {
        accounts(Viewer::LINKED);

        expect(SignIn::account($avatar))->toBe(50)->and(Links::all()[EVE])->toBe(['user' => 50, 'origin' => Links::SITE, 'default' => true]);
    });

    test('a new user for an avatar that manages the grid, even where they are apart', function () use ($avatar) {
        accounts(Viewer::SEPARATE);

        expect(SignIn::account(['accessLevel' => 200] + $avatar))->toBe(50);
    });

    test('never the user that has its email: the avatar comes in alone until a manager links them', function () use ($avatar) {
        accounts(Viewer::LINKED, [$avatar['email'] => new stdClass]);
        Functions\expect('wp_insert_user')->never();

        expect(SignIn::account(['accessLevel' => 250] + $avatar))->toBe(0)->and(Links::owner(EVE))->toBeNull();
    });
});

describe('avatar whose email was confirmed by its link', function () {
    $avatar = ['uuid' => EVE, 'name' => 'Eve Example', 'email' => 'charm-tests+eve@speculoos.world', 'accessLevel' => 0];
    $holder = function (int $id) {
        $user = new WP_User;
        $user->ID = $id;
        $user->roles = ['subscriber'];

        return $user;
    };

    test('it is given to the user of the site that has that email, where each avatar has a user: no second account', function () use ($avatar, $holder) {
        accounts(Viewer::LINKED, [$avatar['email'] => $holder(31)]);
        Functions\expect('wp_insert_user')->never();

        expect(SignIn::confirmed($avatar))->toBe(31)
            ->and(Links::all()[EVE])->toBe(['user' => 31, 'origin' => Links::BY_EMAIL, 'default' => true])
            // Signing in afterwards, it comes in as that user
            ->and(SignIn::account($avatar))->toBe(31);
    });

    test('a second avatar with the same email goes to the same user', function () use ($avatar, $holder) {
        accounts(Viewer::LINKED, [$avatar['email'] => $holder(31)]);
        SignIn::confirmed($avatar);

        expect(SignIn::confirmed(['uuid' => 'aaaaaaaa-0000-4000-8000-000000000001', 'name' => 'Eve Second'] + $avatar))->toBe(31)
            ->and(Links::of(31))->toBe([EVE, 'aaaaaaaa-0000-4000-8000-000000000001']);
    });

    test('nothing where no user has its email: its user is made when it signs in', function () use ($avatar) {
        accounts(Viewer::LINKED);

        expect(SignIn::confirmed($avatar))->toBe(0)->and(Links::owner(EVE))->toBeNull()
            ->and(SignIn::account($avatar))->toBe(50);
    });

    test('nothing where avatars and users are apart, whoever has its email', function () use ($avatar, $holder) {
        accounts(Viewer::SEPARATE, [$avatar['email'] => $holder(31)]);

        expect(SignIn::confirmed($avatar))->toBe(0)->and(Links::owner(EVE))->toBeNull();
    });

    test('an avatar that has an owner keeps it', function () use ($avatar, $holder) {
        accounts(Viewer::LINKED, [$avatar['email'] => $holder(31)]);
        Links::add(7, EVE, Links::MANUAL);

        expect(SignIn::confirmed($avatar))->toBe(0)->and(Links::owner(EVE))->toBe(7);
    });
});

describe('name of avatar an account of the site holds', function () {
    beforeEach(function () {
        global $wpdb;
        $wpdb->insert('wp_users', ['user_login' => 'MarieJeanne Pointe', 'user_email' => 'mariejeanne@example.org', 'display_name' => 'MarieJeanne Pointe']);
        $wpdb->insert('wp_users', ['user_login' => 'ada.lovelace', 'user_email' => 'ada@example.org', 'display_name' => 'Countess of Lovelace']);
        $wpdb->insert('wp_users', ['user_login' => 'marie', 'user_email' => 'marie@example.org', 'display_name' => 'Marie']);
    });

    test('its email, by its display name or its login, whatever the case and the spacing', function (string $asked, ?string $email) {
        site_options([Viewer::OPTION => Viewer::MANUAL]);

        expect(SignIn::holder($asked))->toBe($email);
    })->with([
        ['MarieJeanne Pointe', 'mariejeanne@example.org'],
        ['mariejeanne pointe', 'mariejeanne@example.org'],
        ['  MARIEJEANNE   Pointe ', 'mariejeanne@example.org'],
        ['Ada Lovelace', 'ada@example.org'],
        ['Countess Of  Lovelace', 'ada@example.org'],
        ['Marie Jeanne Pointe', null],
        ['MarieJeanne Point', null],
        ['Nobody Here', null],
        ['', null],
    ]);

    test('nothing where avatars and accounts are apart', function () {
        site_options([Viewer::OPTION => Viewer::NONE]);

        expect(SignIn::holder('MarieJeanne Pointe'))->toBeNull();
    });

    test('the registration and the form of another avatar give it to the engine, which refuses the name to another email', function () {
        $contract = new W4OS\Views\Contract(W4OS\Engine\Api\Contract::document());
        $form = W4OS\Views\AccountForm::of($contract, 'register');
        $posted = ['firstName' => 'MarieJeanne', 'lastName' => 'Pointe', 'email' => 'other@example.org', 'password' => 'Expected-refused-1', 'passwordConfirm' => 'Expected-refused-1'];
        site_options([Viewer::OPTION => Viewer::MANUAL]);
        $sent = W4OS\Views\AccountForm::sent($form, $posted, ['held' => fn (string $name): ?string => SignIn::holder($name), 'confirm' => true, 'sends' => false, 'link' => fn () => 'https://site.test/?t={token}']);

        expect($form['sends']['held'] ?? null)->toBeTrue()
            ->and($contract->accountOf('another')['sends']['held'] ?? null)->toBeTrue()
            ->and($sent['attributes']['held'])->toBe(['email' => 'mariejeanne@example.org'])
            ->and(W4OS\Engine\I18n\Catalog::MESSAGES['error_name_held'])->toContain('belongs to an account of this site');
    });
});
