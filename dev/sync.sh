#!/usr/bin/env bash
# Copies the working files of the plugin (not its vendor folder) to a test site, to try a change before it is committed:
#   dev/sync.sh ursull:domains/metis.speculoos.world/www/w/wp-content/plugins/w4os-wp
# The site has the plugin from its zip already (dev/check-admin.sh --zip). Never a live site.

set -euo pipefail
: "${1:?where the plugin is on the test site (host:path)}"
cd "$(dirname "$0")/.."
rsync -a --delete src assets images languages w4os.php "$1/"
