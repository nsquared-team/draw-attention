#!/usr/bin/env bash
# Runs Draw Attention's tests on a plugin zip, the same way here and in CI.
#
# Usage: tests/run.sh [suite...]      (default: every suite)
#   packaging  what is in the zip
#   php        PHPUnit: logic, permissions and data
#   scripts    the shell checks in tests/e2e
#   browser    Playwright, in the container that holds the pinned browsers
#
# PLUGIN_ZIP       zip to test (default: built from this checkout)
# BROWSER_ARGS     more arguments for Playwright, such as --project=webkit
# PHPUNIT_ARGS     more arguments for PHPUnit, such as --filter=Load
# SCRIPT           one file of tests/e2e (default: all)
# BESIDE           a plugin from WordPress.org to run next to ours in the browser
# BESIDE_CONTENT   what that plugin puts on the page with our image, such as a shortcode
# WP_ENV_CORE and WP_ENV_PHP_VERSION pick the WordPress and PHP versions.
#
# Needs Docker, Node 20 or later, and PHP on this machine. The browser suite reaches the
# site through Docker's host network, which Docker Desktop leaves off until you turn it on.
set -euo pipefail
if [ -n "${PLUGIN_ZIP:-}" ]; then
  PLUGIN_ZIP="$(cd "$(dirname "$PLUGIN_ZIP")" && pwd)/$(basename "$PLUGIN_ZIP")"
fi
cd "$(dirname "$0")"
ROOT="$(cd .. && pwd)"
SITE_URL="${SITE_URL:-http://localhost:8888}"
PLAYWRIGHT_IMAGE="mcr.microsoft.com/playwright:v1.66.1-noble"
SUITES="${*:-packaging php scripts browser}"
export PATH="$PWD/node_modules/.bin:$PATH"

for suite in $SUITES; do
  [[ " packaging php scripts browser " == *" $suite "* ]] || { echo "No such suite: $suite" >&2; exit 1; }
done
wants() { [[ " $SUITES " == *" $1 "* ]]; }

if [ -z "${PLUGIN_ZIP:-}" ]; then
  bash build-zip.sh
  PLUGIN_ZIP="$ROOT/build/draw-attention.zip"
fi
export PLUGIN_ZIP
# Empty the folder rather than replace it: a running site has it mounted.
mkdir -p "$ROOT/build/draw-attention"
find "$ROOT/build/draw-attention" -mindepth 1 -delete
unzip -q "$PLUGIN_ZIP" -d "$ROOT/build"
mkdir -p build

if wants packaging; then
  bash packaging/check-build.sh "$ROOT/build/draw-attention"
fi

if wants php || wants scripts || wants browser; then
  [ -x node_modules/.bin/wp-env ] || npm ci --no-audit --no-fund
  # The start downloads WordPress and its images, so one lost connection gets a second try.
  wp-env start || wp-env start
  # An earlier run on this machine may have left another plugin on.
  wp-env run cli wp plugin deactivate --all --exclude=draw-attention
  wp-env run cli wp plugin activate draw-attention
fi

if wants php; then
  wp-env run tests-cli --env-cwd=wp-content/da-tests/php composer install --no-interaction --no-progress
  : >build/php.xml
  # shellcheck disable=SC2086 # PHPUNIT_ARGS holds several arguments.
  wp-env run tests-cli --env-cwd=wp-content/da-tests/php \
    vendor/bin/phpunit --log-junit /var/www/html/wp-content/da-tests/build/php.xml ${PHPUNIT_ARGS:-}
  # Plugin code that calls exit ends PHPUnit early, and without an error.
  [ -s build/php.xml ] || { echo "PHPUnit stopped before its last test" >&2; exit 1; }
fi

if wants scripts; then
  # shellcheck disable=SC2231 # SCRIPT is a file name, or unset for all of them.
  for script in e2e/${SCRIPT:-*.sh}; do
    echo "=== $script"
    bash "$script" "$SITE_URL"
  done
fi

if wants browser; then
  if [ -n "${BESIDE:-}" ]; then
    install() { wp-env run cli wp plugin install "$BESIDE" --activate; }
    install || install
    # Some plugins send the first visit to wp-admin to their welcome page.
    curl -fsSL --cookie "" -o /dev/null "$SITE_URL/?da_login=admin&to=/wp-admin/"
  fi
  # Themes, buttons and other plugins change the look, so the pictures are compared only on
  # current WordPress with our plugin alone.
  if [ -n "${BESIDE:-}" ] || [[ "${WP_ENV_CORE:-latest}" != *latest* ]] || [[ "${WP_ENV_CORE:-}" == *nightly* ]]; then
    echo "The screenshots are not compared: this is not current WordPress with our plugin alone."
    BROWSER_ARGS="${BROWSER_ARGS:-} --grep-invert=screens.spec"
  fi
  # shellcheck disable=SC2086 # BROWSER_ARGS holds several arguments.
  docker run --rm --init --platform linux/amd64 --network host --ipc host \
    --user "$(id -u):$(id -g)" -e HOME=/tmp -e CI -e SITE_URL="$SITE_URL" -e BESIDE_CONTENT \
    -v "$ROOT:/repo" -w /repo/tests "$PLAYWRIGHT_IMAGE" \
    npx playwright test --config browser/playwright.config.mjs ${BROWSER_ARGS:-}
fi
