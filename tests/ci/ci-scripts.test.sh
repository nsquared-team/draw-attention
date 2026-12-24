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

# The Slack message, from the step itself, with a stand-in for GitHub and for Slack.
ruby -ryaml -e 'puts YAML.load_file("../../.github/workflows/nightly-alert.yml")["jobs"]["alert"]["steps"][0]["run"]' >"$WORK/alert.sh"
mkdir "$WORK/bin"
echo 'cat "$JOBS"' >"$WORK/bin/gh"
echo 'cp message.json "$SENT"' >"$WORK/bin/curl"
chmod +x "$WORK/bin/"*
# message <words it holds> <word it lacks> <name=conclusion...>
message() {
  local holds="$1" lacks="$2"
  shift 2
  printf '%s\n' "$@" | jq -R 'split("=") | {name: .[0], conclusion: .[1]}' >"$WORK/jobs"
  rm -f "$WORK/sent"
  (cd "$WORK" && PATH="$WORK/bin:$PATH" JOBS="$WORK/jobs" SENT="$WORK/sent" RUN_ID=1 GITHUB_REPOSITORY=a/b \
    RUN_URL=https://example.com/run SLACK_WEBHOOK_URL=none bash alert.sh) || return 1
  jq -r .text "$WORK/sent" | tee "$WORK/text"
  grep -qF "$holds" "$WORK/text" && grep -qF "https://example.com/run" "$WORK/text" && ! grep -qF "$lacks" "$WORK/text"
}
expect "a failed night names the failed job" pass message "Oldest PHP / PHP: failure" "Newest PHP" \
  "Oldest PHP / PHP=failure" "Newest PHP / PHP=success" "Nightly passed=failure"
expect "a failed night says the release waits" pass message "release waits" "Releases go on" \
  "Oldest PHP / PHP=cancelled" "Nightly passed=failure"
expect "a night with no other failed job still names one" pass message "Nightly passed: did not pass" "success" \
  "Oldest PHP / PHP=success" "Nightly passed=cancelled"
expect "a break on a coming version says releases go on" pass message "Releases go on" "release waits" \
  "Coming PHP / PHP=failure" "Nightly passed=success"

exit $fail
