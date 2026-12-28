#!/usr/bin/env bash
# A customer updates from the version on WordPress.org to this build, then switches it off
# and deletes it. Nothing they made may change or go.
#
# Works on its own WordPress inside the tests container, because the site the other checks
# use has the plugin's folder mounted, so WordPress cannot replace it there.
#
# Usage: tests/e2e/update.sh
set -euo pipefail
cd "$(dirname "$0")/.."
cp "${PLUGIN_ZIP:-../build/draw-attention.zip}" build/update.zip

for network in 0 1; do
  wp-env run tests-cli bash wp-content/da-tests/site/update.sh "$network" | tee build/update.log
  grep -q '^OK: ' build/update.log || { echo "FAIL: the update check did not finish"; exit 1; }
done
