#!/usr/bin/env bash
# Checks the GitHub workflows, because most of them only run for real on release day.
#
#  - actionlint reads their syntax, expressions and references;
#  - a release once stopped because a step called a tool the runner no longer had, so
#    grunt is only ever called through npx, from this repo's own packages;
#  - every script a workflow runs from this repo exists.
#
# Usage: tests/ci/check-workflows.sh
set -euo pipefail
cd "$(dirname "$0")/../.."
fail=0
err() { echo "FAIL: $*" >&2; fail=1; }

# Two workflows older than this check use a retired version of an action. Leave that one be.
docker run --rm -v "$PWD:/repo:ro" -w /repo \
  rhysd/actionlint@sha256:b1934ee5f1c509618f2508e6eb47ee0d3520686341fec936f3b79331f9315667 \
  -color=false -shellcheck= -ignore 'the runner of "actions/checkout@v2" action is too old' || fail=1

for file in .github/workflows/*.y*ml; do
  if grep -nE '(^|[ |;&])grunt( |$)' "$file" | grep -vE 'npx grunt|^[0-9]+: *#'; then
    err "$file calls grunt without npx, so it needs a grunt the runner may not have"
  fi
  while read -r script; do
    [ -f "$script" ] || err "$file runs $script, which does not exist"
  done < <(grep -oE '(tests|external)/[A-Za-z0-9_./-]+\.(sh|php|mjs)' "$file" | sort -u)
done

[ "$fail" = 0 ] && echo "OK: workflows checked"
exit $fail
