<?php

use Brain\Monkey\Functions;
use W4OS\Bridge\Blocks;
use W4OS\WP\Front\BlockTypes;
use W4OS\WP\Front\Pictures;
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

describe('shortcodes', function () {
    test('every shortcode of 2.x is there', function () {
        expect(array_keys(Shortcodes::BLOCKS))->toContain('grid-info', 'gridinfo', 'grid-status', 'gridstatus', 'avatar-profile', 'w4os_profile',
            'gridprofile', 'popular-places', 'web-search');
    });

    test('each shows a block the helpers have', function (string $tag, string $block) {
        expect(Blocks::asked($block))->not->toBeNull();
    })->with(fn () => array_map(fn ($tag, $block) => [$tag, $block], array_keys(Shortcodes::BLOCKS), Shortcodes::BLOCKS));

    test('registered once each, with base_url and login-uri', function () {
        $added = [];
        Functions\when('add_shortcode')->alias(function (string $tag) use (&$added) {
            $added[] = $tag;
        });
        Shortcodes::register();

        expect($added)->toContain(...array_keys(Shortcodes::BLOCKS))->toContain('base_url', 'login-uri', 'grid-name')
            ->and($added)->toHaveCount(count(array_unique($added)));
    });

    test('a block is the HTML of the helpers, in the wrapper of its name', function () {
        helpers_answer(200, '<p>Speculoos</p>');

        expect(Shortcodes::block('grid-info'))->toBe('<div class="w4os-block w4os-block-grid-info"><p>Speculoos</p></div>');
    });

    test('the options of a shortcode reach the helpers under their names', function () {
        helpers_answer(200, '<ul></ul>');
        $asked = null;
        Functions\when('wp_remote_get')->alias(function (string $url) use (&$asked) {
            $asked = $url;

            return ['status' => 200, 'body' => '<ul></ul>'];
        });
        Shortcodes::block('popular_places', Blocks::shortcodeArgs(['max' => '5', 'include-hypergrid' => '']));
        parse_str((string) parse_url((string) $asked, PHP_URL_QUERY), $query);

        expect($asked)->toStartWith('https://grid.test/helpers/blocks/popular_places?')
            ->and($query)->toMatchArray(['count' => '5', 'include_hypergrid' => '1', 'client' => 'browser', 'assets' => 'https://site.test/assets']);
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

describe('editor blocks', function () {
    test('every block of 2.x is there, under its name', function () {
        expect(array_keys(BlockTypes::BLOCKS))->toContain('grid-info', 'grid-status', 'avatar-profile', 'popular-places', 'web-search');
    });

    test('a box left unchecked is no option', function () {
        expect(BlockTypes::given(['title' => 'Places', 'max' => 5, 'include_hypergrid' => true, 'include_landsales' => false, 'level' => '']))
            ->toBe(['title' => 'Places', 'max' => 5, 'include_hypergrid' => '1']);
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
