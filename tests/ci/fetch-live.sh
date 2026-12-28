#!/usr/bin/env bash
# Waits until WordPress.org offers a version, downloads it the way a customer's site does,
# and checks that every file in it is the one that was tested.
#
# Usage: tests/ci/fetch-live.sh <version> <the zip that was tested> <where to put the live zip>
set -euo pipefail
VERSION="$1" TESTED="$2" LIVE="$3"
API="https://api.wordpress.org/plugins/info/1.0/draw-attention.json"
WORK=$(mktemp -d)
trap 'rm -rf "$WORK"' EXIT

# WordPress.org builds the zip some minutes after the deploy.
offered=""
for _ in $(seq "${TRIES:-60}"); do
  curl -sf -o "$WORK/offer.json" "$API" || true
  offered=$(jq -r .version "$WORK/offer.json" || true)
  [ "$offered" = "$VERSION" ] && break
  sleep "${PAUSE:-30}"
done
[ "$offered" = "$VERSION" ] || { echo "::error::WordPress.org offers version ${offered:-unknown}, not $VERSION."; exit 1; }
mkdir -p "$(dirname "$LIVE")"
curl -sf --retry 5 --retry-all-errors -o "$LIVE" "$(jq -r .download_link "$WORK/offer.json")"
unzip -q "$TESTED" -d "$WORK/tested"
unzip -q "$LIVE" -d "$WORK/live"
diff -rq "$WORK/tested" "$WORK/live" || { echo "::error::The live zip differs from the one that was tested."; exit 1; }
echo "OK: WordPress.org offers $VERSION, with the files that were tested"
