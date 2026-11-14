# OSCC26 proposal, as submitted (Gudule Lapointe)

Form: https://conference.opensimulator.org/call-for-proposals/ (2026-11-14). Conference: December 5-6, 2026; props and audio-visuals due November 30.

- Identity: Gudule Lapointe (Olivier van Helden), both names
- Professional website: https://speculoos.world
- Personal website: https://van-helden.net/
- Instagram: https://instagram.com/speculoos.world/
- Facebook: https://facebook.com/speculoos.world/
- Other: https://w4os.org/, https://github.com/GuduleLapointe, https://magiiic.com/
- Picture: Gudule Snapshot-20261114-142526-crop.png
- Format: presentation, single speaker, no co-presenter, no video

## Presentation Title

w4os v3: the open toolbox for OpenSimulator grids, with or without WordPress

## Presentation Abstract

For years, w4os has brought OpenSimulator grid management to WordPress: avatar registration, profiles, grid status, search, events, currency helpers. With v3, the work done inside the plugin becomes a set of independent tools that any grid can use: a framework-agnostic engine with its own API, a more complete command line to install and run a grid, a lightweight web front-end that does not need WordPress, and w4os itself rebuilt on top of them. This session showcases the new ecosystem, what it already does, and how other apps and plugins can build on it.

## Presenter Bio

Gudule Lapointe runs the Speculoos grid and has been building open-source tools for OpenSimulator for many years: w4os, opensim-helpers (search, events, currency and other web services for grids), opensim-debian / opensim-kit and the OpenSim Engine. The person between the keyboard and the chair is Olivier van Helden, a singer-songwriter based in Guadeloupe. But shhh, don't tell anyone.

## Full Session Description

w4os started as a WordPress plugin, and most of its features lived inside WordPress. Grids that did not want WordPress had little to reuse, and every improvement was locked in one platform.

Version 3 splits that work into independent, open-source pieces:
- OpenSim Engine: a framework-agnostic PHP library handling grid configuration, database access and communication with Robust and simulators. It does nothing on its own; it is the shared core.
- An independent API, usable not only by w4os but by any other application or plugin.
- OpenSim CLI / opensim-kit: the command line to install and manage a grid or a standalone simulator (setup wizard, status, ports, start/stop/restart, console), packaged for Debian and Ubuntu.
- opensim-helpers: a basic web implementation without WordPress, providing the web services grids need (search, events, currency, profiles).
- w4os v3: the WordPress integration, now a thin layer over the engine.

The ecosystem is functional on the presenter's own grids and hopefully released by the time of the presentation ;-). The session explains how it works and the design choices (one engine, thin integrations, open standards), and invites grid operators and developers to try it and build on it.

## Target Audience & Outcomes

Grid or standalone operators, simulator owners and developers, from small standalone regions to full grids.

Attendees will leave knowing:
- what the v3 tools are and which one fits their setup (with or without WordPress);
- how to install and manage a grid from the command line;
- how to connect their own applications or plugins to the engine and its API;
- where the project stands, what comes next, and how to test and contribute.

## Presentation Flow

1. Where we come from: w4os today and why it had to change (3 min)
2. The v3 ecosystem: engine, API, CLI, web helpers, w4os (5 min)
3. A tour of the toolbox: installing and managing a grid with the CLI, the web front-end without WordPress, w4os on top (7 min)
4. Building on it: the API for other apps and plugins (3 min)
5. Roadmap, testing and how to contribute; questions (2 min)

## Technical Requirements & Special Needs

Slides (textures). Presenter connects from Guadeloupe (UTC-4).
