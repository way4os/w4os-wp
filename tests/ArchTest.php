<?php

describe('architecture', function () {
    test('the plugin keeps no copy of the client of the engine: it uses the shared packages', function () {
        expect(is_dir(dirname(__DIR__).'/src/Bridge'))->toBeFalse();
    });

    test('the plugin is one namespace')
        ->expect('W4OS\\WP')
        ->toBeClasses();
});
