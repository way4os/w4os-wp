<?php

describe('architecture', function () {
    test('the bridge client knows nothing of WordPress nor of the plugin')
        ->expect('W4OS\Bridge')
        ->not->toUse('W4OS\WP');
});
