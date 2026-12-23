#!/usr/bin/env bash
# Checks the rules that decide what may merge, with made-up results and pull requests.
#
# Usage: tests/ci/ci-scripts.test.sh
set -uo pipefail
cd "$(dirname "$0")"
fail=0
WORK=$(mktemp -d)
trap 'rm -rf "$WORK"' EXIT

# expect <what it shows> <pass|refuse> <command...>
expect() {
  local shows="$1" wanted="$2" got=pass
  shift 2
  "$@" >"$WORK/out" 2>&1 || got=refuse
  if [ "$got" = "$wanted" ]; then
    echo "ok   $shows"
  else
    echo "FAIL $shows: expected $wanted, got $got" >&2
    sed 's/^/     /' "$WORK/out" >&2
    fail=1
  fi
}

results() { bash all-passed.sh "$1"; }
expect "every job passed" pass results '{"build":{"result":"success"},"test":{"result":"success"}}'
for bad in failure cancelled skipped; do
  expect "one job was $bad" refuse results "{\"build\":{\"result\":\"success\"},\"test\":{\"result\":\"$bad\"}}"
done
expect "no results at all" refuse results ''
expect "an empty list of results" refuse results '{}'

# rule <label> <body> <changed file...>
rule() {
  local label="$1" body="$2"
  shift 2
  printf '%s\n' "$@" >"$WORK/changed"
  bash bugfix-rule.sh "$(jq -n --arg l "$label" --arg b "$body" '{labels: [{name: $l}], body: $b}')" "$WORK/changed"
}
expect "a feature needs no regression test" pass rule feature "" public/a.php
expect "a bug fix with a PHP test" pass rule bugfix "Also in Pro: no" public/a.php tests/php/cases/SaveTest.php
expect "a bug fix with a browser test" pass rule bug "Also in Pro: yes, fixed there" tests/browser/visitor.spec.mjs
expect "a bug fix with no test" refuse rule bugfix "Also in Pro: no" public/a.php
expect "a bug fix that only touches a test helper" refuse rule bugfix "Also in Pro: no" tests/site/sample.php
expect "a bug fix with a stated reason" pass rule bugfix $'Also in Pro: no\r\nNo regression test: only the readme changed' readme.txt
expect "a bug fix with an empty reason" refuse rule bugfix $'Also in Pro: no\nNo regression test: n/a' readme.txt
expect "a bug fix silent about Pro" refuse rule bugfix "" tests/php/cases/SaveTest.php

exit $fail
