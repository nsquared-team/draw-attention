#!/usr/bin/env bash
# Builds the plugin zip the way release.yml does, from this checkout or another one.
# Needs Docker.
#
# Usage: tests/build-zip.sh [checkout] [zip]   (default: this checkout, build/draw-attention.zip)
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
SOURCE="$(cd "${1:-$ROOT}" && pwd)"
mkdir -p "$ROOT/build"
ZIP="${2:-$ROOT/build/draw-attention.zip}"
ZIP="$(cd "$(dirname "$ZIP")" && pwd)/$(basename "$ZIP")"

cd "$SOURCE"
bash "$ROOT/external/actions-scripts/grunt.sh" wporg
WORK=$(mktemp -d)
trap 'rm -rf "$WORK"' EXIT
cp -R release/svn "$WORK/draw-attention"
rm -f "$ZIP"
(cd "$WORK" && zip -qr "$ZIP" draw-attention)
echo "Built $ZIP"
