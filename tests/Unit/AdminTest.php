<?php

use W4OS\Views\Contract;
use W4OS\Views\FormView;
use W4OS\WP\Admin\Fields;
use W4OS\WP\Admin\HealthPage;
use W4OS\WP\Admin\ListTable;
use W4OS\WP\Admin\Pages;
use W4OS\WP\Texts;

/** The contract of the engine the plugin bundles. */
function contract(): Contract
{
    return new Contract(W4OS\Engine\Api\Contract::document());
}

describe('admin pages', function () {
    test('every list page is a list the engine describes', function (string $type) {
        expect(contract()->listOf($type))->not->toBeNull();
    })->with(fn () => array_values(array_filter(array_column(Pages::PAGES, 'list'))));

    test('every settings page is a form the engine describes', function (string $group) {
        expect(contract()->settingsOf($group))->not->toBeNull();
    })->with(fn () => [...array_values(array_filter(array_column(Pages::PAGES, 'settings'))), ...array_merge(...array_values(array_map('array_keys', Pages::TABS)))]);

    test('every page has a label of the catalog', function (string $key) {
        expect(Texts::has($key))->toBeTrue();
    })->with(fn () => [...array_values(array_filter(array_column(Pages::PAGES, 'label'))), ...array_merge(...array_values(array_map('array_values', Pages::TABS)))]);
});

describe('menu', function () {
    test('settings come right after the dashboard', function () {
        expect(array_slice(array_keys(Pages::PAGES), 0, 2))->toBe(['w4os', 'w4os-settings']);
    });

    test('avatar models and avatar settings are tabs of the avatars page', function () {
        expect(array_keys(Pages::TABS['w4os-avatars']))->toBe(['models', 'avatars'])
            ->and(Pages::PAGES)->not->toHaveKey('w4os-models');
    });
});

describe('health', function () {
    $health = ['groups' => [
        ['file' => 'get_grid_info', 'title' => '', 'rows' => [['level' => 'ok'], ['level' => 'error']]],
        ['file' => 'Robust.HG.ini', 'title' => '[GridInfoService]', 'rows' => [['level' => 'warning'], ['level' => 'slow'], ['level' => 'unset']]],
    ]];

    test('errors and warnings are counted', function () use ($health) {
        expect(HealthPage::counts($health))->toBe([1, 2])
            ->and(HealthPage::summary(1, 2))->toBe('1 error, 2 warnings')
            ->and(HealthPage::summary(0, 0))->toBe('No problem found');
    });

    test('a group has a plain title, without brackets', function () use ($health) {
        expect(HealthPage::title($health['groups'][0]))->toBe('Grid info')
            ->and(HealthPage::title($health['groups'][1]))->toBe('Robust.HG.ini › GridInfoService');
    });
});

describe('form of the engine', function () {
    test('the lines of a file are one block, its name a plain line', function () {
        expect(Fields::snippet('Robust.ini', "[Search]\nProvide = true"))
            ->toContain('<p class="w4os-file">Robust.ini</p>')->toContain("<pre>[Search]\nProvide = true</pre>")->not->toContain('<code>');
    });

    test('a settings form is a form table, one row by field, named as the engine names them', function () {
        $form = contract()->settingsOf('search');
        $view = FormView::of($form, ['provide' => true, 'include2do' => false, 'registers' => ['https://a.test/register.php']], null, true, 250);
        $html = Fields::table($view);

        expect($html)->toContain('<table class="form-table w4os-form"')
            ->toContain('name="w4os[provide]"')
            ->toContain('data-w4os-field="include2do"')
            ->toContain(Texts::t((string) array_column($form['fields'], 'label', 'name')['provide']));
        foreach ($view->fields as $field) {
            expect($html)->toContain('data-w4os-field="'.$field['name'].'"');
        }
    });

    test('a setting the site cannot write is shown with its reason, not as an input to change', function () {
        $view = FormView::of(contract()->settingsOf('search'), ['provide' => true], null, true, 250);
        $html = Fields::table($view, ['provide' => ['reason' => 'Set in the files of the grid.', 'file' => 'Robust.ini', 'text' => "[Search]\nProvide = true"]]);

        expect($html)->toContain('Set in the files of the grid.')->toContain('Robust.ini')
            ->toMatch('/name="w4os\[provide\]"[^>]* disabled/');
    });

    test('a list typed one by line is posted as a list', function () {
        $view = FormView::of(contract()->settingsOf('search'), ['provide' => true, 'registers' => []], null, true, 250);
        $posted = Fields::posted($view, ['registers' => "https://a.test/register.php\n\n https://b.test/register.php \n"]);

        expect($posted['registers'])->toBe(['https://a.test/register.php', 'https://b.test/register.php']);
    });
});

describe('list of the engine', function () {
    test('the search, the sort and the page of WordPress are asked under the names of the engine', function () {
        expect(ListTable::asked(['page' => 'w4os-avatars', 's' => 'gudule', 'orderby' => 'name', 'order' => 'desc', 'paged' => '3', 'type' => 'user', '_wpnonce' => 'x']))
            ->toBe(['type' => 'user', 'search' => 'gudule', 'sort' => '-name', 'page' => 3]);
    });

    test('without them, the first page as the list sorts it', function () {
        expect(ListTable::asked(['page' => 'w4os-regions']))->toBe(['search' => '', 'sort' => '', 'page' => 1]);
    });
});

describe('texts', function () {
    test('a key of the catalog in English, its values put in', function () {
        expect(Texts::t('registered', ['Ada Lovelace']))->toBe('Avatar Ada Lovelace created successfully. Log in with its name or your email.');
    });

    test('an unknown key is itself', function () {
        expect(Texts::t('no_such_key'))->toBe('no_such_key');
    });

    test('a notice of the engine without a text of the catalog says its own words', function () {
        expect(Texts::notice(['code' => 'never-heard-of', 'detail' => 'Something was done.']))->toBe('Something was done.');
    });
});
