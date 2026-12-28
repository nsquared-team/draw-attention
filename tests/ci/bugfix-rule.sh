#!/usr/bin/env bash
# Decides whether a pull request keeps the bug fix rule, before any test runs.
#
# A pull request with a label that puts it under Fixes in the changelog must:
#  - say whether Draw Attention Pro has the bug too, on a line "Also in Pro: yes" or
#    "Also in Pro: no", because the two plugins share code and fixes went missing;
#  - change a test, which the workflow then runs on the old plugin code to see it fail;
#    or say why it cannot, on a line "No regression test: <reason>".
#
# Usage: tests/ci/bugfix-rule.sh <pull request JSON> <file listing the changed files>
#   The JSON holds .labels[].name and .body, as `gh pr view --json labels,body` prints it.
# Prints the test files to run on the old code, one per line, or nothing when none are needed.
set -euo pipefail
PR="$1"
CHANGED="$2"

FIXES=$(jq -ce '.categories[] | select(.title == "## Fixes") | .labels' "$(dirname "$0")/../../.github/config/changelog_configuration.json")
if ! jq -e --argjson fixes "$FIXES" 'any(.labels[]?.name; IN($fixes[]))' <<<"$PR" >/dev/null; then
  echo "Not a bug fix." >&2
  exit 0
fi

# Without the marks that make text bold or code.
BODY=$(jq -r '.body // ""' <<<"$PR" | tr -d '\r*_`')
if ! grep -qiE '^[- ]*Also in Pro: *(yes|no)\b' <<<"$BODY"; then
  echo '::error::Add a line to the description that says whether Draw Attention Pro has this bug: "Also in Pro: yes" or "Also in Pro: no".' >&2
  exit 1
fi

# At least three words, so "n/a" is not a reason.
if REASON=$(grep -iE '^[- ]*No regression test: *[^ ]+ +[^ ]+ +[^ ]+' <<<"$BODY"); then
  echo "::notice::$REASON" >&2
  exit 0
fi

TESTS=$(grep -E '^tests/(php/cases/.+Test\.php|browser/.+\.spec\.mjs|e2e/.+\.sh)$' "$CHANGED" || true)
if [ -z "$TESTS" ]; then
  echo '::error::This bug fix changes no test. Add one that fails without the fix, or say why not on a line "No regression test: <reason>" in the description.' >&2
  exit 1
fi
echo "$TESTS"
