#!/usr/bin/env python3
"""Checks that the public pages of a test site load every stylesheet and script what they show is drawn with.

Usage, on the machine of the test site:

    WP="wp --path=/var/www/site" URL=https://site.test dev/check-pages.py [PATH...]

WP is the WP-CLI command of the site, URL its address. Each PATH is a page of the site (default: its home, its search page
with the results of each topic, its profile page and its forms, and the pages of the map, the guide, the popular places and
the splash when it has them). A page must load the files the views say every page has, and the files the helpers say for
each block it shows (found by the name each block carries in the page). Each page says what it expects and what it got; the
script ends with 1 when a file is missing. A page that does not exist is skipped. It reads only.
"""
import json
import os
import re
import shlex
import ssl
import subprocess
import sys
import urllib.error
import urllib.request

WP = shlex.split(os.environ.get('WP', 'wp'))
URL = os.environ.get('URL', '').rstrip('/')
CTX = ssl._create_unverified_context()
PAGES = ['/', '/search/'] + ['/search/?go=1&topic=%s&q=spe' % topic for topic in ('people', 'groups', 'places', 'land', 'events', 'classifieds')] + [
    '/profile/', '/profile/?w4os_register=1', '/profile/?w4os_forgot=1', '/world-map/', '/guide/', '/popular-places/', '/splash/']


def wp(php):
    """Runs PHP in the site, the last line of JSON it prints."""
    out = subprocess.run(WP + ['eval', php], capture_output=True, text=True).stdout
    return json.loads([line for line in out.splitlines() if line[:1] in '{['][-1])


every = wp('echo json_encode(W4OS\\Views\\Assets::page("browser"));')
of_blocks = {}
failed = 0
for path in sys.argv[1:] or PAGES:
    try:
        page = urllib.request.urlopen(URL + path, context=CTX, timeout=60).read().decode('utf-8', 'replace')
    except urllib.error.HTTPError as error:
        print('%s: skipped (HTTP %s)' % (path, error.code))
        continue
    blocks = sorted(set(re.findall(r'data-helpers-block="([a-z_-]+)"', page)))
    expected = {'/w4os-views/assets/' + name for name in every['css'] + every['js']}
    for block in blocks:
        if block not in of_blocks:
            of_blocks[block] = wp('$f = W4OS\\Helpers\\View\\View::blockFiles(%s, "browser"); echo json_encode(array_map([W4OS\\WP\\Front\\Shortcodes::class, "asset"], array_merge($f["css"], $f["js"])));' % json.dumps(block))
        expected |= {re.sub(r'^https?://[^/]+', '', address) for address in of_blocks[block]}
    missing = sorted(name for name in expected if name not in page)
    print('%s: expected %d files for %s; missing: %s' % (path, len(expected), ', '.join(blocks) or 'no block', missing or 'none'))
    failed += 1 if missing else 0
print('FAILED: %d' % failed if failed else 'ok')
sys.exit(1 if failed else 0)
