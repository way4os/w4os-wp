<?php

describe('architecture', function () {
    test('the plugin keeps no copy of the client of the engine: it uses the shared packages', function () {
        expect(is_dir(dirname(__DIR__).'/src/Bridge'))->toBeFalse();
    });

    test('every script of the plugin is valid JavaScript', function (string $file) {
        exec('node --check '.escapeshellarg($file).' 2>&1', $said, $status);

        expect($status)->toBe(0, implode("\n", $said));
    })->with(fn () => glob(dirname(__DIR__).'/assets/*.js'))->skip(fn () => trim((string) shell_exec('command -v node')) === '', 'node is not installed');

    test('the plugin is one namespace')
        ->expect('W4OS\\WP')
        ->toBeClasses();
});
