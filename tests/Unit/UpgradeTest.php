<?php

use W4OS\WP\Connection;
use W4OS\WP\Upgrade;

describe('connection of a 2.x site', function () {
    $wordpress = ['wp-db', 'wordpress', 'wp-user', 'wp-pass'];

    test('its own Robust database and its login URI become the bundled engine', function () use ($wordpress) {
        $options = ['w4os_login_uri' => 'http://grid.example.org:8002/', 'w4os_db_host' => 'db.example.org', 'w4os_db_port' => '3306',
            'w4os_db_database' => 'robust', 'w4os_db_user' => 'opensim', 'w4os_db_pass' => 'secret'];
        [$settings, $secrets] = Upgrade::connection(fn ($name) => $options[$name] ?? null, $wordpress);

        expect($settings)->toMatchArray(['engine' => 'bundled', 'login' => 'grid.example.org:8002', 'db_host' => 'db.example.org', 'db_port' => '',
            'db_name' => 'robust', 'db_user' => 'opensim'])
            ->and($settings)->toHaveKeys(array_keys(Connection::DEFAULTS))
            ->and($secrets)->toBe(['db_password' => 'secret']);
    });

    test('a host written with its port keeps the port', function () use ($wordpress) {
        $options = ['w4os_login_uri' => 'grid.example.org:8002', 'w4os_db_host' => 'db.example.org:3307', 'w4os_db_database' => 'robust'];
        [$settings] = Upgrade::connection(fn ($name) => $options[$name] ?? null, $wordpress);

        expect($settings['db_host'])->toBe('db.example.org')->and($settings['db_port'])->toBe('3307');
    });

    test('the database of WordPress when 2.x used it for Robust', function () use ($wordpress) {
        $options = ['w4os_login_uri' => 'grid.example.org:8002', 'w4os_db_use_default' => '1', 'w4os_db_host' => 'ignored'];
        [$settings, $secrets] = Upgrade::connection(fn ($name) => $options[$name] ?? null, $wordpress);

        expect($settings)->toMatchArray(['db_host' => 'wp-db', 'db_name' => 'wordpress', 'db_user' => 'wp-user'])
            ->and($secrets['db_password'])->toBe('wp-pass');
    });

    test('nothing for a site that never had a login URI', function () use ($wordpress) {
        expect(Upgrade::connection(fn () => null, $wordpress))->toBe([null, []]);
    });
});

describe('services of a 2.x site', function () {
    $options = ['w4os_provide_search' => '1', 'w4os_provide_economy_helpers' => '1', 'w4os_currency_rate' => '4', 'w4os_offline_sender' => false,
        'w4os-guide' => ['provide' => 1, 'source' => 'https://site.test/destinations'], 'w4os-models' => ['match' => 'any', 'name' => 'Default']];

    test('only what 2.x had a value for, in the fields of the engine', function () use ($options) {
        expect(Upgrade::services(fn ($name) => $options[$name] ?? null))->toBe([
            'search' => ['provide' => true],
            'economy' => ['provide' => true, 'currencyRate' => 4],
            'guide' => ['provide' => true, 'guideSource' => 'https://site.test/destinations'],
            'models' => ['match' => 'any', 'pattern' => 'Default'],
        ]);
    });

    test('what the grid has otherwise is told, field by field', function () use ($options) {
        $had = Upgrade::services(fn ($name) => $options[$name] ?? null);
        $grid = ['search' => ['provide' => false], 'economy' => ['provide' => true, 'currencyRate' => 10],
            'guide' => ['provide' => true, 'guideSource' => 'https://site.test/destinations'], 'models' => ['match' => 'any', 'pattern' => 'Default', 'list' => []]];

        expect(Upgrade::differences($had, $grid))->toBe([
            'search' => ['provide' => ['was' => true, 'is' => false]],
            'economy' => ['currencyRate' => ['was' => 4, 'is' => 10]],
        ]);
    });

    test('a field the engine does not have is left out', function () {
        expect(Upgrade::differences(['search' => ['provide' => true]], ['search' => []]))->toBe([]);
    });

    test('a setting set aside is not proposed again', function () {
        $had = ['economy' => ['currencyRate' => 4, 'provide' => true]];
        $grid = ['economy' => ['currencyRate' => 10, 'provide' => false]];

        expect(Upgrade::differences($had, $grid, ['economy.currencyRate']))->toBe(['economy' => ['provide' => ['was' => true, 'is' => false]]]);
    });
});
