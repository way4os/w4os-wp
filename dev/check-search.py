#!/usr/bin/env python3
"""Checks that the search page of a test site loads what its results are drawn with.

Usage, on the machine of the test site:

    WP="wp --path=/var/www/site" URL=https://site.test dev/check-search.py [QUERY] [TOPIC...]

WP is the WP-CLI command of the site, URL its address (its search page under /search/). For each topic (people, places and
events by default) the page of the results of QUERY ("spe" by default, three letters at least) must load every
stylesheet and script the views say a page and a list with its detail need. Each check says what it expects and what it got;
the script ends with 1 when one differs. It reads only.
"""
import json
import os
import shlex
import ssl
import subprocess
import sys
import urllib.parse
import urllib.request

WP = shlex.split(os.environ.get('WP', 'wp'))
URL = os.environ.get('URL', '').rstrip('/')
CTX = ssl._create_unverified_context()
query = sys.argv[1] if len(sys.argv) > 1 else 'spe'
topics = sys.argv[2:] or ['people', 'places', 'events']

php = 'echo json_encode(array_merge_recursive(W4OS\\Views\\Assets::page("browser"), W4OS\\Views\\ListDetailView::ASSETS));'
out = subprocess.run(WP + ['eval', php], capture_output=True, text=True).stdout
files = json.loads([line for line in out.splitlines() if line.startswith('{')][-1])
expected = sorted(set(files['css'] + files['js']))
failed = 0
for topic in topics:
    address = '%s/search/?%s' % (URL, urllib.parse.urlencode({'go': 1, 'topic': topic, 'q': query}))
    page = urllib.request.urlopen(address, context=CTX, timeout=60).read().decode('utf-8', 'replace')
    listed = 'data-w4os-list-detail' in page
    missing = [name for name in expected if '/w4os-views/assets/' + name not in page]
    print('%s: expected a list of results with %d files of the views; got %s, missing: %s' % (topic, len(expected), 'a list' if listed else 'no list (no result for "%s"?)' % query, missing or 'none'))
    failed += 1 if missing else 0
print('FAILED: %d' % failed if failed else 'ok')
sys.exit(1 if failed else 0)
