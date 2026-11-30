<?php

/** The plugin file of a build made from the source with a version, as packaging/stamp-version writes it. */
function stamped(string $version, string $progress): string
{
    $root = dirname(__DIR__, 2);
    $file = tempnam(sys_get_temp_dir(), 'w4os-stamp');
    copy($root.'/w4os.php', $file);
    exec(escapeshellarg($root.'/packaging/stamp-version').' '.escapeshellarg($file).' '.escapeshellarg($version).' '.escapeshellarg($progress).' 2>/dev/null', $out, $status);
    $text = (string) file_get_contents($file);
    unlink($file);

    return $status.'|'.$text;
}

describe('version of a build', function () {
    test('the zip says the version of its build in its header and its constant, the source the one in progress', function () {
        $source = (string) file_get_contents(dirname(__DIR__, 2).'/w4os.php');
        $built = stamped('3.0.0-beta.15+12.g1a2b3c4', '3.0.0-dev');

        expect($built)->toStartWith('0|')
            ->toContain(' * Version:           3.0.0-beta.15+12.g1a2b3c4', "define( 'W4OS_VERSION', '3.0.0-beta.15+12.g1a2b3c4' );")
            ->and(substr_count($built, '3.0.0-beta.15+12.g1a2b3c4'))->toBe(2)
            // Nothing else of the file changes
            ->and(count(array_diff(explode("\n", substr($built, 2)), explode("\n", $source))))->toBe(2)
            ->and(stamped('3.1.0', '3.0.0-dev'))->toContain(' * Version:           3.1.0');
    });

    test('never a version of a series below the one in progress: the file keeps its own', function () {
        $source = (string) file_get_contents(dirname(__DIR__, 2).'/w4os.php');

        expect(stamped('2.9.5-beta-9+305.g4bf9a243', '3.0.0-dev'))->toBe('0|'.$source);
    });
});
