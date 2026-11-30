<?php

use Brain\Monkey\Functions;
use W4OS\WP\Feeds;

/** A site whose options are kept in an array, with the categories it has. */
function feeds_site(array &$options, array &$categories): void
{
    Functions\when('get_option')->alias(function (string $name, $default = false) use (&$options) {
        return $options[$name] ?? $default;
    });
    Functions\when('update_option')->alias(function (string $name, $value) use (&$options) {
        $options[$name] = $value;

        return true;
    });
    Functions\when('term_exists')->alias(function ($term, $taxonomy = '') use (&$categories) {
        $id = is_int($term) ? (isset($categories[$term]) ? $term : 0) : (int) array_search($term, $categories, true);

        return $id > 0 ? ['term_id' => $id] : null;
    });
    Functions\when('wp_insert_term')->alias(function ($name, $taxonomy) use (&$categories) {
        $categories[] = $name;

        return ['term_id' => array_key_last($categories)];
    });
}

describe('category of the status of the grid', function () {
    test('made when the plugin is first installed, once', function () {
        $options = [];
        $categories = [1 => 'Uncategorized'];
        feeds_site($options, $categories);
        Feeds::install(false);

        expect($categories)->toContain('Grid Status')
            ->and(Feeds::category())->toBe(array_search('Grid Status', $categories, true))
            ->and($options[Feeds::INSTALLED])->toBeInt();
    });

    test('never made on an update: a site that had the plugin keeps its categories as they are', function () {
        $options = [];
        $categories = [1 => 'Uncategorized', 5 => 'Important Updates'];
        feeds_site($options, $categories);
        Feeds::install(true);

        expect($categories)->toBe([1 => 'Uncategorized', 5 => 'Important Updates'])->and(Feeds::category())->toBe(0);
    });

    test('removed by its manager, it does not come back', function () {
        $options = [];
        $categories = [1 => 'Uncategorized'];
        feeds_site($options, $categories);
        Feeds::install(false);
        $made = Feeds::category();
        unset($categories[$made]);
        Feeds::install(false);
        Feeds::install(true);

        expect($categories)->toBe([1 => 'Uncategorized'])->and(Feeds::category())->toBe(0);
    });

    test('a category of that name the site has already is the one kept, not a second', function () {
        $options = [];
        $categories = [1 => 'Uncategorized', 7 => 'Grid Status'];
        feeds_site($options, $categories);
        Feeds::install(false);

        expect($categories)->toHaveCount(2)->and(Feeds::category())->toBe(7);
    });
});
