<?php

use Brain\Monkey\Functions;
use W4OS\WP\Connection;

/**
 * A site on the API of an engine that answers its contract with the version `$version` says (none: no header), counting how
 * many times the contract is read.
 */
function remote_engine(array &$state): void
{
    $state += ['version' => null, 'read' => 0, 'options' => [], 'transients' => []];
    $state['options'] += ['w4os_connection' => ['engine' => 'remote', 'api_url' => 'https://yourgrid.org/api'], 'w4os_secrets' => ['api_key' => 'key']];
    Functions\when('get_option')->alias(function (string $name, $default = false) use (&$state) {
        return $state['options'][$name] ?? $default;
    });
    Functions\when('update_option')->alias(function (string $name, $value) use (&$state) {
        $state['options'][$name] = $value;
    });
    Functions\when('get_transient')->alias(function (string $key) use (&$state) {
        return $state['transients'][$key] ?? false;
    });
    Functions\when('set_transient')->alias(function (string $key, $value) use (&$state) {
        $state['transients'][$key] = $value;
    });
    Functions\when('is_wp_error')->justReturn(false);
    Functions\when('wp_remote_request')->alias(function (string $url) use (&$state) {
        $state['read'] += (int) str_ends_with($url, '/openapi.json');

        return ['version' => $state['version']];
    });
    Functions\when('wp_remote_retrieve_headers')->alias(fn ($answer) => $answer['version'] === null ? [] : ['x-engine-version' => $answer['version']]);
    Functions\when('wp_remote_retrieve_response_code')->justReturn(200);
    Functions\when('wp_remote_retrieve_body')->alias(fn ($answer) => json_encode(['openapi' => '3.1.0', 'info' => ['version' => (string) $answer['version']], 'paths' => []]));
    Connection::reset();
}

describe('contract of a remote engine', function () {
    test('it is kept for the version the answers of the engine say, and read again for another', function () {
        $state = ['version' => '3.0.0~beta.15+54.g855f3d8'];
        remote_engine($state);
        Connection::get()->contract();
        Connection::reset();
        Connection::get()->contract();

        expect($state['read'])->toBe(1)->and($state['options'][Connection::ENGINE_VERSION])->toBe('3.0.0~beta.15+54.g855f3d8');

        // The engine is updated: an answer says so, the contract is read again
        $state['version'] = '3.0.0~beta.15+55.gabcdef0';
        Connection::reset();
        Connection::get()->engine()->openapi();
        $read = $state['read'];
        Connection::get()->contract();
        Connection::reset();
        Connection::get()->contract();

        expect($state['read'])->toBe($read + 1)->and($state['options'][Connection::ENGINE_VERSION])->toBe('3.0.0~beta.15+55.gabcdef0')
            ->and(count($state['transients']))->toBe(2);
    });

    test('an engine that says no version keeps its contract too, under no version', function () {
        $state = [];
        remote_engine($state);
        Connection::get()->contract();
        Connection::reset();
        Connection::get()->contract();

        expect($state['read'])->toBe(1)->and($state['options'])->not->toHaveKey(Connection::ENGINE_VERSION);
    });
});
