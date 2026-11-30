# w4os - The Way for OpenSimulator

WordPress interface for [OpenSimulator](http://opensimulator.org/) grids and standalone simulators (w4os, Way for OpenSimulator).

Version 3 is a new plugin on the same site: it is a bridge between WordPress and the **w4os engine**, the same engine the command
line, the helpers and the other sites of the suite use. The plugin shows what the engine gives, with WordPress's own tools.

> 3.0 is in beta. The stable version for production sites is 2.9.4 (branch `2.x`, WordPress plugins directory).

## Requirements

- WordPress 6.5 or newer, PHP 8.2 or newer.
- A grid, reached one of two ways (Settings › Connection):
  - **the engine API of the machine of the grid** (recommended): its address and a key (`opensim api-key create`). Every page works.
  - **the engine in the plugin**, on the database of Robust, from the login URI of the grid: nothing to install on the grid.
    Needs the PHP extension `pdo_mysql`. The pages that read the files of the grid (search, economy, offline messages, guide,
    grid settings) need the engine API.

## Features

- **Avatars**: list with views, search, sort and filters; enable, disable, password reset link.
- **Avatar models**: the rule that picks them, the outfits offered at registration.
- **Regions** and **simulators**: lists with their state, start, stop, restart.
- **Services**: search engine, destinations guide, economy, offline messages, web assets, each with the lines of the grid's
  files it needs.
- **Status**: grid info, grid status, new avatars, and the health of the grid (every address checked, what was expected, what
  answered).
- **Profile page** (`/profile/First.Last`), login with the avatar name or email and the password of the grid, avatar creation
  with a first outfit, email confirmation, forgotten password.
- **An avatar at admin level administers the site** (the level is a setting).
- **Shortcodes and blocks**, one for each: `[grid-info]`, `[grid-status]`, `[avatar-profile]`, `[popular-places]`, `[web-search]`,
  `[destination-guide]`, `[new-avatars]`, `[motd]`, `[grid-map]`, `[directory-info]`, `[login-uri]`, `[grid-name]`, `[base_url]`.
- **Pictures of the grid** on the site (`/assets/<uuid>.jpg`), and what viewers and simulators call (search, currency, offline
  messages) under `/helpers`.
- English, French, German, Dutch, Italian, Portuguese (Brazil) and Welsh.

## Coming from 2.x

Install the 3.0 zip over 2.x. The connection to the grid is read from the 2.x settings: the site works at once. The profile
page, its slug, the shortcodes and blocks of your pages, the avatars linked to your users are kept. Where a service setting of
2.x differs from what the grid has, the Status page shows both and lets you apply it to the grid. No option of 2.x is deleted.

Not in the first 3.0 release yet:

- Divi modules
- WooCommerce "Avatar" account tab
- Avatar menu block and menu items
- Flux (posts of the avatars)
- Dashboard widgets, users list column
- Users synchronisation in bulk (a user is made when its avatar first logs in), several avatars for one user
- Installation wizard
- Podex

## Development

See [DEVELOPERS.md](DEVELOPERS.md).
