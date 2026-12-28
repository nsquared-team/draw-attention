#!/usr/bin/env bash
# Runs test files on the plugin as it was before a fix, and passes only when at least one
# of them fails there. The Tests workflow shows that they pass with the fix. A run that
# breaks before testing anything is an error, unless the old plugin itself broke it.
#
# Usage: tests/ci/fails-without-fix.sh <zip of the old plugin> <test file>...
set -euo pipefail
# Before the change of folder, because the zip may be named from where this starts.
PLUGIN_ZIP="$(cd "$(dirname "$1")" && pwd)/$(basename "$1")"
[ -f "$PLUGIN_ZIP" ] || { echo "::error::No zip at $1." >&2; exit 1; }
export PLUGIN_ZIP
shift
cd "$(dirname "$0")/.."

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
  name=${file#tests/php/cases/}
  name=${name#tests/browser/}
  name=${name#tests/e2e/}
  if PHPUNIT_ARGS="cases/$name" BROWSER_ARGS="$name" SCRIPT="$name" bash run.sh "$suite" 2>&1 | tee build.log; then
    echo "$file passes without the fix."
    continue
  fi
  if grep -qE 'Fatal error.*/draw-attention/' build.log; then
    echo "The old plugin stops with a fatal error."
  elif [ -n "$report" ]; then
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
