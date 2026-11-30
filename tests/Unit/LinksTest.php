<?php

use W4OS\WP\Users\Links;

const ADA = 'aaaaaaaa-0000-4000-8000-000000000001';
const BOB = 'bbbbbbbb-0000-4000-8000-000000000002';
const CAT = 'cccccccc-0000-4000-8000-000000000003';

beforeEach(function () {
    $GLOBALS['wpdb'] = new FakeDatabase;
});

describe('links of the users to the avatars', function () {
    test('an avatar has one owner, the first to have it', function () {
        expect(Links::add(7, ADA, Links::MANUAL))->toBeTrue()
            ->and(Links::add(8, ADA, Links::MANUAL))->toBeFalse()
            ->and(Links::add(7, strtoupper(ADA), Links::MANUAL))->toBeFalse()
            ->and(Links::owner(ADA))->toBe(7)
            ->and(Links::owner(BOB))->toBeNull();
    });

    test('what is no UUID of an avatar is never linked', function (string $uuid) {
        expect(Links::add(7, $uuid, Links::MANUAL))->toBeFalse()->and(Links::all())->toBe([]);
    })->with(['', 'ada lovelace', '00000000-0000-0000-0000-000000000000']);

    test('a user owns several, the first its default until another is preferred', function () {
        Links::add(7, ADA, Links::IMPORTED);
        Links::add(7, BOB, Links::BY_EMAIL);

        expect(Links::of(7))->toBe([ADA, BOB])->and(Links::default(7))->toBe(ADA)
            ->and(Links::prefer(7, BOB))->toBeTrue()
            ->and(Links::of(7))->toBe([BOB, ADA])
            ->and(Links::prefer(8, ADA))->toBeFalse()
            ->and(Links::all()[BOB])->toBe(['user' => 7, 'origin' => Links::BY_EMAIL, 'default' => true]);
    });

    test('the default taken back, another of the user is its default', function () {
        Links::add(7, ADA, Links::MANUAL);
        Links::add(7, BOB, Links::MANUAL);
        Links::remove(ADA);

        expect(Links::of(7))->toBe([BOB])->and(Links::all()[BOB]['default'])->toBeTrue()->and(Links::owner(ADA))->toBeNull();
    });

    test('a user removed from the site owns nothing', function () {
        Links::add(7, ADA, Links::MANUAL);
        Links::add(8, BOB, Links::MANUAL);
        Links::forget(7);

        expect(array_keys(Links::all()))->toBe([BOB]);
    });

    test('the links of w4os 2.x are taken in once, the meta left as it is, an avatar claimed twice left to the first', function () {
        global $wpdb;
        foreach ([[7, ADA], [8, BOB], [9, ADA], [10, ''], [11, 'not-a-uuid']] as [$user, $uuid]) {
            $wpdb->insert('wp_usermeta', ['user_id' => $user, 'meta_key' => Links::LEGACY, 'meta_value' => $uuid]);
        }
        $wpdb->insert('wp_usermeta', ['user_id' => 12, 'meta_key' => 'w4os_avatarname', 'meta_value' => CAT]);

        expect(Links::import())->toBe(2)
            ->and(Links::import())->toBe(0)
            ->and(Links::all())->toBe([ADA => ['user' => 7, 'origin' => Links::IMPORTED, 'default' => true], BOB => ['user' => 8, 'origin' => Links::IMPORTED, 'default' => true]])
            ->and((int) $wpdb->get_var("SELECT COUNT(*) FROM wp_usermeta WHERE meta_key = 'w4os_uuid'"))->toBe(5);
    });
});

describe('check of the links against the grid', function () {
    $avatars = [
        ['uuid' => ADA, 'name' => 'Ada Lovelace', 'email' => 'ada@example.org'],
        ['uuid' => BOB, 'name' => 'Bob Builder', 'email' => 'Shared@Example.org', 'accessLevel' => 200],
        ['uuid' => CAT, 'name' => 'Cat Second', 'email' => 'shared@example.org'],
        ['uuid' => 'dddddddd-0000-4000-8000-000000000004', 'name' => 'Grid Service', 'email' => 'shared@example.org', 'type' => 'service'],
        ['uuid' => 'eeeeeeee-0000-4000-8000-000000000005', 'name' => 'No Mail', 'email' => ''],
    ];

    test('an avatar nobody owns is proposed to the user that has its email, several to the same user, never a service', function () use ($avatars) {
        $found = W4OS\WP\Users\Scan::compare($avatars, [ADA => ['user' => 7, 'origin' => Links::IMPORTED, 'default' => true]], [], ['shared@example.org' => 9, 'ada@example.org' => 3]);

        expect($found['proposed'])->toBe([
            ['uuid' => BOB, 'name' => 'Bob Builder', 'email' => 'shared@example.org', 'user' => 9, 'accessLevel' => 200],
            ['uuid' => CAT, 'name' => 'Cat Second', 'email' => 'shared@example.org', 'user' => 9, 'accessLevel' => 0],
        ])->and([$found['avatars'], $found['owned'], $found['free']])->toBe([5, 1, 4]);
    });

    test('a link to an avatar the grid has not got is missing, an avatar w4os 2.x gave two users is told', function () use ($avatars) {
        $gone = 'ffffffff-0000-4000-8000-000000000006';
        $links = [ADA => ['user' => 7, 'origin' => Links::IMPORTED, 'default' => true], $gone => ['user' => 8, 'origin' => Links::MANUAL, 'default' => true]];
        $found = W4OS\WP\Users\Scan::compare($avatars, $links, [7 => ADA, 9 => strtoupper(ADA), 10 => 'not-a-uuid'], []);

        expect($found['missing'])->toBe([['uuid' => $gone, 'user' => 8]])
            ->and($found['claimed'])->toBe([['uuid' => ADA, 'user' => 9, 'owner' => 7]])
            ->and($found['proposed'])->toBe([]);
    });
});
