# Developing w4os for WordPress

The plugin is a thin bridge between WordPress and the w4os engine. It holds no rule of the grid: the lists, the forms, the settings
pages, their texts and their checks are the engine's (`way4os/w4os-engine`), the blocks of the site are the helpers'
(`way4os/w4os-helpers`), the view models are w4os-views' (`way4os/w4os-views`). What is here is WordPress: menu, list table, form
table, shortcodes and blocks, users, options.

## Layout

| Path | What |
| --- | --- |
| `w4os.php` | Header, requirements, autoload, `Plugin::boot()` |
| `src/Plugin.php` | Every hook of the plugin |
| `src/Connection.php` | The engine from the options: its API with a key, or the bundled engine. The client classes are the shared ones (`W4OS\Engine\Client`, `W4OS\Helpers\Embedded`, `W4OS\Views`) |
| `src/Admin/` | Menu (`Pages`), one form renderer (`Fields`, `SettingsPage`), one list table (`ListTable`), status, connection, shortcodes |
| `src/Front/` | Shortcodes, editor blocks, profile page and its forms, pictures, helpers under their slug |
| `src/Users/SignIn.php` | Avatars as WordPress users |
| `src/Upgrade.php` | What a 2.x site keeps |
| `src/Texts.php` | The engine's catalog in the language of the page |

A new list or settings page of the engine needs one line in `Admin\Pages::PAGES`; a new block one line in `Front\Shortcodes::BLOCKS`
(and `Front\BlockTypes::BLOCKS` for the editor). Nothing else.

Texts: the engine's through `Texts::t()` (its catalog keys); the plugin's own few through `__()`, text domain `w4os`.

## Setup

The family is required from the folders next to this one (path repositories, `@dev`), as the other bridges do:
`../opensim-engine`, `../opensim-helpers`, `../w4os-views`, `../opensim-rest-php`, `../container-tools`, on their `charm-dev` branch.

```bash
composer install
```

## Tests

```bash
vendor/bin/pest
```

Pest with Brain Monkey for the functions of WordPress: what the plugin does with the engine's contract (forms, lists), its
shortcodes and blocks, what it keeps of a 2.x site. No WordPress is started.

On a test WordPress (never a live site), the admin pages are walked for PHP notices and errors, in the pages and in the debug log:

```bash
WP="wp --path=/var/www/site" URL=https://site.test dev/check-admin.sh --zip dist/w4os-wp-<version>.zip
```

The registration of an avatar is played there too, with and without an account of WordPress of that name or email, where
avatars and accounts are apart and where they are linked, then with the registration closed; each case says what it expects.
It makes avatars on the grid of the test site (disabled at the end) and removes the accounts it makes:

```bash
WP="wp --path=/var/www/site" URL=https://site.test dev/check-accounts.py [separate] [linked] [closed]
```

The public pages have their check too: each must load every stylesheet and script what it shows is drawn with (the files the
views say every page has, and the ones the helpers say for each block of the page). It reads only.

```bash
WP="wp --path=/var/www/site" URL=https://site.test dev/check-pages.py [PATH...]
```


`dev/sync.sh host:path/to/plugins/w4os-wp` copies the working files to a test site that has the zip installed.

## Build

```bash
vendor/bin/build-tools build zip
```

`dist/w4os-wp-<version>.zip`, from the last commit, with its `vendor` folder: what WordPress installs. Its folder is `w4os-wp`, the slug
of the plugin (`packaging/build-zip`), which is also its package id on its update server (packages.magiiic.com, named in
`updatepulse.json`). `<version>` is the one the plugin says (its header and `W4OS_VERSION`): the last version tag with the commits
since, or, while that tag is of a former series, the version in progress (`.version`) with the commits since, e.g.
`3.0.0-dev+318.g7c1d5c04`.

## Options

| Option | What |
| --- | --- |
| `w4os_connection` | engine (`remote`, `bundled`), `api_url`, `grid`, `helpers_url`, `login`, `db_*`, `admin_level` |
| `w4os_secrets` | `api_key`, `db_password`; not autoloaded |
| `w4os_engine_settings` | what the bundled engine keeps for a grid whose files it cannot write |
| `w4os_profile_slug`, `w4os_assets_slug`, `w4os_helpers_slug`, `w4os_tos_page_id` | of 2.x, kept |
| user meta `w4os_uuid`, `w4os_firstname`, `w4os_lastname`, `w4os_avatarname` | of 2.x, kept; `w4os_level` added |

The other options of 2.x are read once (`Upgrade`) and left as they are.
