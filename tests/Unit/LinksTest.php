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

/** A site on the engine API of a grid that lists no avatar and answers 404 for each one asked, but $there. */
function grid_without_avatars(array $there = []): void
{
    site_options(['w4os_connection' => ['engine' => 'remote', 'api_url' => 'https://grid.test/api', 'grid' => 'test'], 'w4os_secrets' => ['api_key' => 'secret-key']]);
    Brain\Monkey\Functions\when('is_wp_error')->justReturn(false);
    Brain\Monkey\Functions\when('wp_remote_retrieve_headers')->justReturn([]);
    Brain\Monkey\Functions\when('wp_remote_request')->alias(function (string $url) use ($there) {
        if (preg_match('#/avatars/([0-9a-f-]{36})#', $url, $m)) {
            return in_array($m[1], $there, true)
                ? ['code' => 200, 'body' => json_encode(['data' => ['type' => 'avatars', 'id' => $m[1], 'attributes' => ['name' => 'Still There']]])]
                : ['code' => 404, 'body' => json_encode(['errors' => [['status' => '404', 'title' => 'Not Found']]])];
        }

        return ['code' => 200, 'body' => json_encode(['data' => [], 'meta' => ['total' => 0]])];
    });
    Brain\Monkey\Functions\when('wp_remote_retrieve_response_code')->alias(fn ($answer) => $answer['code']);
    Brain\Monkey\Functions\when('wp_remote_retrieve_body')->alias(fn ($answer) => $answer['body']);
    Brain\Monkey\Functions\when('get_user_by')->justReturn(false);
    Brain\Monkey\Functions\when('update_option')->justReturn(true);
    W4OS\WP\Connection::reset();
}

describe('links never taken back by a sync', function () {
    test('a grid that answers 404 for every avatar keeps every link after a sync: the links are only told missing', function () {
        grid_without_avatars();
        Links::add(7, ADA, Links::IMPORTED);
        Links::add(8, BOB, Links::IMPORTED);
        $done = W4OS\WP\Users\Scan::sync();

        expect(Links::owner(ADA))->toBe(7)->and(Links::owner(BOB))->toBe(8)
            ->and($done)->toBe(['linked' => 0, 'missing' => 2]);
    });

    test('nor when a manager applies a check that lists them missing', function () {
        grid_without_avatars();
        Links::add(7, ADA, Links::IMPORTED);
        $done = W4OS\WP\Users\Scan::apply(['proposed' => [], 'missing' => [['uuid' => ADA, 'user' => 7]]]);

        expect(Links::owner(ADA))->toBe(7)->and($done)->toBe(['linked' => 0, 'missing' => 1]);
    });

    test('a manager takes one back by hand, only once the grid says that avatar is not there', function () {
        grid_without_avatars([BOB]);
        Links::add(7, ADA, Links::IMPORTED);
        Links::add(8, BOB, Links::IMPORTED);

        expect(W4OS\WP\Users\Scan::release(ADA))->toBeTrue()
            ->and(Links::owner(ADA))->toBeNull()
            ->and(W4OS\WP\Users\Scan::release(BOB))->toBeFalse()
            ->and(Links::owner(BOB))->toBe(8);
    });
});
