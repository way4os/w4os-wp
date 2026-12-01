<?php

/** The plugin file of a build made from the source with a version, as packaging/stamp-version writes it, after its status and the version it says. */
function stamped(string $version, string $progress): string
{
    $root = dirname(__DIR__, 2);
    $file = tempnam(sys_get_temp_dir(), 'w4os-stamp');
    copy($root.'/w4os.php', $file);
    exec(escapeshellarg($root.'/packaging/stamp-version').' '.escapeshellarg($file).' '.escapeshellarg($version).' '.escapeshellarg($progress).' 2>/dev/null', $out, $status);
    $text = (string) file_get_contents($file);
    unlink($file);

    return $status.'|'.implode("\n", $out).'|'.$text;
}

describe('version of a build', function () {
    test('the zip says the version of its build in its header and its constant, the source the one in progress', function () {
        $source = (string) file_get_contents(dirname(__DIR__, 2).'/w4os.php');
        $built = stamped('3.0.0-beta.15+12.g1a2b3c4', '3.0.0-dev');

        expect($built)->toStartWith('0|3.0.0-beta.15+12.g1a2b3c4|')
            ->toContain(' * Version:           3.0.0-beta.15+12.g1a2b3c4', "define( 'W4OS_VERSION', '3.0.0-beta.15+12.g1a2b3c4' );")
            ->and(substr_count($built, '3.0.0-beta.15+12.g1a2b3c4'))->toBe(3)
            // Nothing else of the file changes
            ->and(count(array_diff(explode("\n", explode('|', $built, 3)[2]), explode("\n", $source))))->toBe(2)
            ->and(stamped('3.1.0', '3.0.0-dev'))->toContain(' * Version:           3.1.0');
    });

    test('never a version of a series below the one in progress: the build is the one in progress, with the commit of the build', function () {
        expect(stamped('2.9.5-beta-9+305.g4bf9a243', '3.0.0-dev'))->toStartWith('0|3.0.0-dev+305.g4bf9a243|')
            ->toContain(' * Version:           3.0.0-dev+305.g4bf9a243', "define( 'W4OS_VERSION', '3.0.0-dev+305.g4bf9a243' );")
            ->and(stamped('2.9.5', '3.0.0-dev'))->toStartWith('0|3.0.0-dev|');
    });

    test('the zip is named after the version its plugin says', function () {
        expect((string) file_get_contents(dirname(__DIR__, 2).'/packaging/build-zip'))
            ->toContain('VERSION=$(packaging/stamp-version build/zip/w4os-wp/w4os.php');
    });
});

describe('updates of the plugin', function () {
    test('come from its own update server, as mum wires a package: never from wordpress.org', function () {
        $root = dirname(__DIR__, 2);
        $plugin = (string) file_get_contents($root.'/w4os.php');
        $settings = json_decode((string) file_get_contents($root.'/updatepulse.json'), true);

        expect($plugin)->toContain(' * Update URI:        https://packages.magiiic.com/', "require_once __DIR__ . '/lib/package-updater.php';", 'w4os_updater( __FILE__ )', 'return updatepulse_package_updater( $file );', 'new WP_Filesystem_Direct( null )', '$wp_filesystem = $kept;')
            ->and($settings)->toBe(['server' => 'https://packages.magiiic.com'])
            ->and($root.'/lib/updatepulse-updater/class-updatepulse-updater.php')->toBeFile()
            ->and($root.'/lib/plugin-update-checker/plugin-update-checker.php')->toBeFile()
            ->and(file_get_contents($root.'/lib/package-updater.php'))->toBe(file_get_contents($root.'/packaging/updater/package-updater.php'))
            // Its folder is the package id the updater sends: w4os-wp, the name of the repository and of the composer package
            ->and((string) file_get_contents($root.'/packaging/build-zip'))->toContain('"$tools/libexec/stage" build/zip/w4os-wp zip', 'w4os-wp-$VERSION.zip" w4os-wp)')
            ->and(json_decode((string) file_get_contents($root.'/composer.json'), true)['name'])->toBe('way4os/w4os-wp')
            // The zip leaves none of it out
            ->and((string) file_get_contents($root.'/.distignore'))->not->toContain('/lib', 'updatepulse.json');
    });
});
