<?php

use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use W4OS\WP\Languages;

/**
 * A site of three languages (en by default, fr, nl), as the multilingual plugins answer the shared filters: the pages 1 (en),
 * 2 (fr), 3 (nl) are one page and its translations; 4 (fr) and 5 (nl) another with no English; 6 (en) has no translation.
 */
function three_languages(string $current = ''): void
{
    $groups = [[1 => 'en', 2 => 'fr', 3 => 'nl'], [4 => 'fr', 5 => 'nl'], [6 => 'en']];
    $group = fn (int $page) => array_values(array_filter($groups, fn ($one) => isset($one[$page])))[0] ?? [];
    Functions\when('has_filter')->alias(fn ($name) => str_starts_with($name, 'wpml_'));
    Functions\when('get_post_type')->justReturn('page');
    Functions\when('apply_filters')->alias(function (string $name, ...$args) use ($group, $current) {
        return match ($name) {
            'wpml_active_languages' => ['en' => [], 'fr' => [], 'nl' => []],
            'wpml_default_language' => 'en',
            'wpml_current_language' => $current === '' ? false : $current,
            'wpml_post_language_details' => ['language_code' => $group((int) $args[1])[(int) $args[1]] ?? ''],
            'wpml_object_id' => array_search($args[3], $group((int) $args[0]), true) ?: null,
            default => $args[0] ?? null,
        };
    });
}

describe('pages of a site of several languages', function () {
    test('a page and its translations are one choice: in the language asked, else the one of the site by default, else the first that has it', function () {
        three_languages();

        expect(Languages::grouped([1, 2, 3, 4, 5, 6], 'en'))->toBe([1, 4, 6])
            ->and(Languages::grouped([3, 2, 1, 5, 4, 6], 'fr'))->toBe([2, 4, 6])
            ->and(Languages::grouped([1, 2, 3, 4, 5, 6], 'nl'))->toBe([3, 5, 6])
            ->and(Languages::standing(2, 'en'))->toBe(1)
            ->and(Languages::standing(5, 'en'))->toBe(4)
            ->and(Languages::of(2))->toBe('fr');
    });

    test('a visitor is sent to the page in the language being read, a manager in the admin to the page as it is kept', function () {
        three_languages('fr');
        Functions\when('wp_parse_url')->alias(fn ($url, $part = -1) => parse_url($url, $part));
        // The page of an address is found by its path: WordPress' own search is narrowed to the language being read
        Functions\when('get_page_by_path')->alias(fn ($path) => isset(['profile' => 1, 'only-english' => 6][$path]) ? (object) ['ID' => ['profile' => 1, 'only-english' => 6][$path]] : null);
        Functions\when('get_permalink')->alias(fn ($page) => [2 => 'https://site.test/fr/profil/'][$page] ?? '');

        expect(Languages::url('https://site.test/profile/'))->toBe('https://site.test/fr/profil/')
            ->and(Languages::url('https://site.test/profile/?w4os_register=1'))->toBe('https://site.test/fr/profil/?w4os_register=1')
            ->and(Languages::url('https://site.test/only-english/'))->toBe('https://site.test/only-english/')
            ->and(Languages::url('https://elsewhere.example.org/page/'))->toBe('https://elsewhere.example.org/page/');
        Functions\when('is_admin')->justReturn(true);
        expect(Languages::url('https://site.test/profile/'))->toBe('https://site.test/profile/');
    });

    test('a site with no multilingual plugin is unchanged', function () {
        Functions\when('has_filter')->justReturn(false);

        expect(Languages::several())->toBeFalse()
            ->and(Languages::grouped([1, 2, 3], ''))->toBe([1, 2, 3])
            ->and(Languages::url('https://site.test/profile/'))->toBe('https://site.test/profile/')
            ->and(Languages::in(1, 'fr'))->toBe(0)
            ->and(Languages::current())->toBe('');
    });
});
