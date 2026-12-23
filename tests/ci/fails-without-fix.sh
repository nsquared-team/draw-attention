#!/usr/bin/env bash
# Runs test files on the plugin as it was before a fix, and passes only when at least one
# of them fails there. A run that breaks before testing anything counts as an error, not
# as a failing test.
#
# Usage: tests/ci/fails-without-fix.sh <zip of the old plugin> <test file>...
set -euo pipefail
cd "$(dirname "$0")/.."
PLUGIN_ZIP="$(cd "$(dirname "$1")" && pwd)/$(basename "$1")"
export PLUGIN_ZIP
shift

# How many tests a report says failed.
failures() { grep -oE '<testsuites?[^>]*' "$1" | grep -oE '(failures|errors)="[0-9]+"' | tr -dc '0-9\n' | sort -n | tail -1; }

caught=0
for file in "$@"; do
  echo "=== $file, on the code without the fix"
  rm -rf build
  case "$file" in
    tests/php/*) suite=php report=build/php.xml ;;
    tests/browser/*) suite=browser report=build/browser.xml ;;
    *) suite=scripts report="" ;;
  esac
  name=$(basename "$file")
  if PHPUNIT_ARGS="cases/$name" BROWSER_ARGS="$name" SCRIPT="$name" bash run.sh "$suite" 2>&1 | tee build.log; then
    echo "$file passes without the fix."
    continue
  fi
  if [ -n "$report" ]; then
    [ -f "$report" ] || { echo "::error::$file never ran: no report." >&2; exit 1; }
    [ "$(failures "$report")" -gt 0 ] || { echo "::error::$file stopped without a failing test." >&2; exit 1; }
  else
    grep -q '^FAIL:' build.log || { echo "::error::$file stopped without a failing check." >&2; exit 1; }
  fi
  echo "$file fails without the fix, as it should."
  caught=1
done
rm -f build.log

if [ "$caught" = 0 ]; then
  echo "::error::The changed tests also pass on the code without the fix, so they do not guard it." >&2
  exit 1
fi
