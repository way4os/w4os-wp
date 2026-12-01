<?php

use Brain\Monkey;

require_once __DIR__.'/FakeDatabase.php';
require_once __DIR__.'/FakeHtmlTagProcessor.php';

// What WordPress defines before a plugin runs
defined('ABSPATH') || define('ABSPATH', sys_get_temp_dir().'/w4os-no-wordpress/');
defined('W4OS_VERSION') || define('W4OS_VERSION', 'test');
defined('W4OS_PLUGIN_FILE') || define('W4OS_PLUGIN_FILE', dirname(__DIR__).'/w4os.php');
defined('HOUR_IN_SECONDS') || define('HOUR_IN_SECONDS', 3600);
defined('MINUTE_IN_SECONDS') || define('MINUTE_IN_SECONDS', 60);

if (! class_exists('WP_List_Table')) {
    /** The list table of WordPress, as far as the tests need it. */
    class WP_List_Table
    {
        public function __construct($args = []) {}
    }
}

uses()->beforeEach(function () {
    Monkey\setUp();
    Monkey\Functions\stubEscapeFunctions();
    Monkey\Functions\stubTranslationFunctions();
    Monkey\Functions\stubs([
        'determine_locale' => 'en_US',
        'get_pages' => fn () => [],
        'untrailingslashit' => fn ($text) => rtrim((string) $text, '/'),
        'number_format_i18n' => fn ($number) => (string) $number,
        'wp_unslash' => fn ($value) => $value,
        'sanitize_title' => fn ($value) => strtolower(preg_replace('/[^A-Za-z0-9]+/', '-', $value)),
        'plugins_url' => fn ($path = '', $plugin = '') => 'https://site.test/wp-content/plugins/w4os-wp/'.ltrim($path, '/'),
        'home_url' => fn ($path = '') => 'https://site.test'.$path,
        'site_url' => fn ($path = '') => 'https://site.test/'.ltrim((string) $path, '/'),
        'wp_register_style' => fn () => true,
        'get_feed_link' => fn () => 'https://site.test/feed/',
        'get_bloginfo' => fn () => 'Site',
        'get_categories' => fn () => [],
        'user_trailingslashit' => fn ($path) => rtrim($path, '/').'/',
        'wp_enqueue_style' => null,
        'wp_enqueue_script' => null,
        'wp_json_encode' => fn ($value) => json_encode($value),
        'checked' => fn ($a, $b = true, $echo = true) => $a == $b ? ' checked' : '',
        'wp_validate_redirect' => fn ($location, $default = '') => $location !== '' && str_starts_with((string) $location, 'https://site.test') ? $location : $default,
        'add_query_arg' => fn ($key, $value = '', $url = '') => is_array($key) ? ($value ?: 'https://site.test/here/').($key === [] ? '' : (str_contains((string) $value, '?') ? '&' : '?').http_build_query($key)) : $url.(str_contains((string) $url, '?') ? '&' : '?').$key.'='.$value,
        'user_can' => fn ($user, $capability) => false,
        'wp_kses_post' => fn ($html) => $html,
        'is_admin' => fn () => false,
        'url_to_postid' => fn ($url) => 0,
        'get_page_by_path' => fn ($path) => null,
        'wp_parse_url' => fn ($url, $part = -1) => parse_url($url, $part),
    ]);
    W4OS\WP\Connection::reset();
    W4OS\WP\Users\Viewer::reset();
    $GLOBALS['wpdb'] = new FakeDatabase;
})->afterEach(function () {
    Monkey\tearDown();
})->in('Unit');

/**
 * The options of a site, for the functions of WordPress that read them.
 *
 * @param array<string,mixed> $options
 */
function site_options(array $options): void
{
    Monkey\Functions\when('get_option')->alias(fn (string $name, $default = false) => $options[$name] ?? $default);
}
