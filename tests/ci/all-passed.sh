#!/usr/bin/env bash
# Passes only when every job a workflow needed passed. GitHub counts a skipped job as
# fine and starts no job after a cancelled one, so the check that guards a merge or a
# release reads the results itself.
#
# Usage: tests/ci/all-passed.sh '<toJSON(needs)>'
set -euo pipefail
NEEDS="${1:-}"
if ! jq -e 'type == "object" and length > 0' <<<"$NEEDS" >/dev/null 2>&1; then
  echo "::error::No job results to read, so nothing proves the tests ran."
  exit 1
fi
BAD=$(jq -r 'to_entries[] | select(.value.result != "success") | "\(.key): \(.value.result)"' <<<"$NEEDS")
if [ -n "$BAD" ]; then
  echo "::error::These did not pass: $(paste -sd ',' - <<<"$BAD")"
  exit 1
fi
echo "Passed: $(jq -r 'keys | join(", ")' <<<"$NEEDS")"
