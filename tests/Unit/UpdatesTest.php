<?php

use Brain\Monkey\Functions;
use W4OS\WP\Updates;

/** A copy of the plugin's main file in a folder of its own, with or without the updater in lib/. */
function plugin_copy(bool $with_updater): string
{
    $dir = sys_get_temp_dir().'/w4os-updates-'.bin2hex(random_bytes(4));
    mkdir($dir.'/lib', 0777, true);
    file_put_contents($dir.'/updatepulse.json', '{"server": "https://packages.example.test"}');
    $with_updater && file_put_contents($dir.'/lib/package-updater.php', '<?php');

    return $dir.'/w4os.php';
}

/** The row of the Diagnostics and the admin notice, as they are after the updater started. */
function updates_said(): array
{
    Functions\when('get_site_option')->alias(fn ($name, $default = false) => 'external_updates-w4os' === $name ? (object) ['lastCheck' => 1796088200, 'checkedVersion' => '3.0.0-dev'] : $default);
    Functions\when('get_option')->justReturn('Y-m-d H:i');
    Functions\when('admin_url')->alias(fn ($path = '') => 'https://site.test/wp-admin/'.$path);
    Functions\when('wp_date')->alias(fn ($format, $time) => gmdate('Y-m-d H:i', $time));

    return [Updates::row(), Updates::notice()];
}

describe('updates of the plugin', function () {
    test('started: the Diagnostics say ok with the server and the last check, no notice', function () {
        $updater = Updates::start(plugin_copy(true), fn () => new stdClass);
        [$row, $notice] = updates_said();

        expect($updater)->toBeObject()
            ->and($row['level'])->toBe('ok')
            ->and($row['cells']['value'][0])->toBe(['text' => 'https://packages.example.test', 'url' => 'https://packages.example.test'])
            ->and($row['cells']['answer'][0]['text'])->toBe('last check 2026-12-01 01:23')
            ->and($notice)->toBe('');
    });

    test('updater missing from the plugin files: an error row and one notice, never a failure', function () {
        $updater = Updates::start(plugin_copy(false), fn () => throw new LogicException('never called'));
        [$row, $notice] = updates_said();

        expect($updater)->toBeNull()
            ->and($row['level'])->toBe('error')
            ->and($row['cells']['answer'][0]['text'])->toBe('updater missing from the plugin files: no updates')
            ->and($notice)->toContain('notice-error', 'Updates are not checked: updater missing from the plugin files: no updates', 'page=w4os-health');
    });

    test('updater failing: its message in the row and in the notice, never a failure', function () {
        $updater = Updates::start(plugin_copy(true), fn () => throw new RuntimeException('cannot find the updatepulse.json'));
        [$row, $notice] = updates_said();

        expect($updater)->toBeNull()
            ->and($row['level'])->toBe('error')
            ->and($row['cells']['answer'][0]['text'])->toBe('updater failed: cannot find the updatepulse.json')
            ->and($notice)->toContain('Updates are not checked: updater failed: cannot find the updatepulse.json');
    });
});
