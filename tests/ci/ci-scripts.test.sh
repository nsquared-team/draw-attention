#!/usr/bin/env bash
# Checks the scripts and workflow steps that decide what may merge, compare the live version
# and write to Slack, with made-up results, pull requests and downloads.
#
# Usage: tests/ci/ci-scripts.test.sh
set -uo pipefail
cd "$(dirname "$0")"
ROOT="$(cd ../.. && pwd)"
WORK=$(mktemp -d)
trap 'rm -rf "$WORK"' EXIT
# shellcheck source=tests/ci/expect.sh
source expect.sh
mkdir "$WORK/bin"
# stand_in <command> <what it does instead>
stand_in() { printf '#!/usr/bin/env bash\n%s\n' "$2" >"$WORK/bin/$1" && chmod +x "$WORK/bin/$1"; }
# The script of a workflow's step, which is the last one of its job unless a name is given.
step() { # <workflow> <job> [name]
  ruby -ryaml -e 'steps = YAML.load_file(ARGV[0])["jobs"][ARGV[1]]["steps"]
    puts "set -e", (ARGV[2] ? steps.find { |step| step["name"] == ARGV[2] } : steps.last)["run"]' "$ROOT/.github/workflows/$1" "${@:2}"
}

results() { bash all-passed.sh "$1"; }
expect "every job passed" pass results '{"build":{"result":"success"},"test":{"result":"success"}}'
for bad in failure cancelled skipped; do
  expect "one job was $bad" "did not pass: test: $bad" results "{\"build\":{\"result\":\"success\"},\"test\":{\"result\":\"$bad\"}}"
done
expect "no results at all" "No job results" results ''
expect "an empty list of results" "No job results" results '{}'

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
expect "a bug fix with no test" "changes no test" rule bugfix "Also in Pro: no" public/a.php
expect "a bug fix that only touches a test helper" "changes no test" rule bugfix "Also in Pro: no" tests/site/sample.php
expect "a bug fix with a stated reason" pass rule bugfix $'Also in Pro: no\r\nNo regression test: only the readme changed' readme.txt
expect "a bug fix with an empty reason" "changes no test" rule bugfix $'Also in Pro: no\nNo regression test: n/a' readme.txt
expect "a bug fix silent about Pro" "whether Draw Attention Pro has this bug" rule bugfix "" tests/php/cases/SaveTest.php
expect "a bug fix with a script test" pass rule bugfix "Also in Pro: no" tests/e2e/smoke.sh
expect "a bug fix whose lines are bold" pass rule bugfix $'- **Also in Pro:** no\n- **No regression test:** `only the readme` changed' readme.txt

# Every label the changelog lists under Fixes marks a bug fix, also one added later.
for label in $(jq -r '.categories[] | select(.title == "## Fixes") | .labels[]' "$ROOT/.github/config/changelog_configuration.json"); do
  expect "the label $label marks a bug fix" "whether Draw Attention Pro has this bug" rule "$label" "" readme.txt
done

# without_fix <what tests/run.sh does on the old plugin> <test file>, started as the workflow
# starts it: from the top of the repository, with the zip named from there.
mkdir -p "$WORK/repo/tests/ci" "$WORK/repo/build"
cp fails-without-fix.sh "$WORK/repo/tests/ci/"
touch "$WORK/repo/build/old.zip"
without_fix() {
  printf '[ -f "$PLUGIN_ZIP" ] || exit 1\nmkdir -p build\n%s\n' "$1" >"$WORK/repo/tests/run.sh"
  (cd "$WORK/repo" && bash tests/ci/fails-without-fix.sh "${3:-build/old.zip}" "$2")
}
report() { echo "echo '<testsuites tests=\"3\" failures=\"$2\" errors=\"0\">' >build/$1.xml; exit $3"; }
expect "a PHP test that fails without the fix" pass without_fix "$(report php 1 1)" tests/php/cases/SaveTest.php
expect "a browser test that fails without the fix" pass without_fix "$(report browser 1 1)" tests/browser/visitor.spec.mjs
expect "a script that fails without the fix" pass without_fix 'echo "FAIL: broken"; exit 1' tests/e2e/smoke.sh
expect "an old plugin that stops PHP" pass without_fix 'echo "PHP Fatal error: x in /plugins/draw-attention/a.php"; exit 255' tests/php/cases/SaveTest.php
expect "a test that also passes without the fix" "do not guard it" without_fix "$(report php 0 0)" tests/php/cases/SaveTest.php
expect "a run that breaks before its tests" "never ran: no report" without_fix 'exit 1' tests/php/cases/SaveTest.php
expect "a run that breaks after its tests" "stopped without a failing test" without_fix "$(report php 0 1)" tests/php/cases/SaveTest.php
expect "a script that breaks before its checks" "stopped without a failing check" without_fix 'exit 1' tests/e2e/smoke.sh
expect "an old zip that is not there" "No zip at" without_fix 'exit 1' tests/e2e/smoke.sh build/none.zip

# live <version on offer> <text in the live file>: WordPress.org, with 2.0.0 as the tested version.
zip_of() { rm -rf "$WORK/draw-attention" "$2" && mkdir "$WORK/draw-attention" && echo "$1" >"$WORK/draw-attention/a.php" && (cd "$WORK" && zip -qr "$2" draw-attention); }
stand_in curl 'while [ $# -gt 1 ]; do [ "$1" = -o ] && to="$2"; shift; done
case "$1" in *api.wordpress.org*) cp "$OFFER/offer" "$to" ;; *) cp "$OFFER/live.zip" "$to" ;; esac'
live() {
  zip_of tested "$WORK/tested.zip" && zip_of "$2" "$WORK/live.zip"
  echo "{\"version\": \"$1\", \"download_link\": \"https://example.com/live.zip\"}" >"$WORK/offer"
  OFFER="$WORK" PATH="$WORK/bin:$PATH" TRIES=2 PAUSE=0 bash fetch-live.sh 2.0.0 "$WORK/tested.zip" "$WORK/got/live.zip"
}
expect "a live version with the tested files" pass live 2.0.0 tested
expect "a version WordPress.org does not offer yet" "offers version 1.9.0, not 2.0.0" live 1.9.0 tested
expect "a live version with another file" "differs from the one that was tested" live 2.0.0 changed

# checked <a workflow's command>: check-workflows.sh on a repository with that workflow alone.
cp check-workflows.sh "$WORK/repo/tests/ci/"
mkdir -p "$WORK/repo/.github/workflows"
stand_in docker 'exit 0'
checked() {
  echo "run: $1" >"$WORK/repo/.github/workflows/a.yml"
  (cd "$WORK/repo" && PATH="$WORK/bin:$PATH" bash tests/ci/check-workflows.sh)
}
expect "a workflow that runs a script of ours" pass checked "bash tests/ci/check-workflows.sh"
expect "a workflow that runs a script that is gone" "tests/gone.sh, which does not exist" checked "bash tests/gone.sh"
expect "a workflow that needs a grunt of the runner" "calls grunt without npx" checked "grunt wporg"

# A check started by hand lands on a branch, and reads the pull request of a typed number.
stand_in gh 'echo "$PULL"'
step ci.yml static-code-analysis "Require a changelog label" >"$WORK/label.sh"
step bugfix-test.yml bugfix-test "Read the pull request" >"$WORK/read.sh"
typed() { # <step> <event> <branch of the pull request> <label>
  (cd "$ROOT" && PATH="$WORK/bin:$PATH" PR_NUMBER=5 NUMBER=5 GITHUB_EVENT_NAME="$2" GITHUB_REF_NAME=mine \
    PULL="{\"headRefName\":\"$3\",\"labels\":[{\"name\":\"$4\"}]}" bash "$WORK/$1.sh")
}
expect "the label of the branch's own pull request" pass typed label workflow_dispatch mine bug
expect "the label of another pull request" "is not the one of branch mine" typed label workflow_dispatch other bug
expect "the rule read from another pull request" "is not the one of branch mine" typed read workflow_dispatch other bug
expect "a pull request without a changelog label" "Add one changelog label" typed label pull_request mine question

step deploy.yml zip "Fetch it" >"$WORK/zip.sh"
tag() { PATH="$WORK/bin:$PATH" PULL="" TAG="$1" bash "$WORK/zip.sh"; }
expect "a version to deploy" pass tag 2.1.15
expect "something else to deploy" "is not a version" tag '2.1.15"; exit'

# The Slack messages, from the steps themselves, with a stand-in for GitHub and for Slack.
stand_in gh 'cat "$JOBS"'
stand_in curl 'cp message.json "$SENT"'
step nightly-alert.yml alert >"$WORK/nightly.sh"
step deploy.yml alert >"$WORK/deploy.sh"
step release.yml refused >"$WORK/release.sh"
# message <step> <words it holds> <words it lacks> [NAME=value...]
message() {
  local step="$1" holds="$2" lacks="$3"
  shift 3
  rm -f "$WORK/sent"
  (cd "$WORK" && env PATH="$WORK/bin:$PATH" JOBS="$WORK/jobs" SENT="$WORK/sent" RUN_ID=1 GITHUB_REPOSITORY=a/b \
    RUN_URL=https://example.com/run SLACK_WEBHOOK_URL=none GITHUB_RUN_ATTEMPT=1 "$@" bash "$step.sh") || return 1
  # Slack shows the blocks, and the text only in a notification.
  jq -r '[.blocks[1].text.text, .blocks[2].text.text] | join("\n")' "$WORK/sent" | tee "$WORK/text"
  [ "$(jq -r .text "$WORK/sent")" = "$(cat "$WORK/text")" ] || return 1
  grep -qF -- "$holds" "$WORK/text" && grep -qF "https://example.com/run" "$WORK/text" && ! grep -qF -- "$lacks" "$WORK/text"
}
# night <words it holds> <words it lacks> <name=conclusion...>
night() {
  printf '%s\n' "${@:3}" | jq -R 'split("=") | {name: .[0], conclusion: .[1]}' >"$WORK/jobs"
  message nightly "$1" "$2"
}
expect "a failed night names the failed job" pass night "Oldest PHP / PHP: failure" "Newest PHP" \
  "Oldest PHP / PHP=failure" "Newest PHP / PHP=success" "Nightly passed=failure"
expect "a failed night says what to do" pass night "run DA GitHub Release by hand" "Releases go on" \
  "Oldest PHP / PHP=cancelled" "Nightly passed=failure"
expect "a night with no other failed job still names one" pass night "Nightly passed: did not pass" "success" \
  "Oldest PHP / PHP=success" "Nightly passed=cancelled"
expect "a break on a coming version says releases go on" pass night "Releases go on" "refused" \
  "Coming PHP / PHP=failure" "Nightly passed=success"
expect "a refused release says what to do" pass message release "run DA GitHub Release by hand" "waits"

# deployed <words it holds> <words it lacks> <the job, the deploy and the live test> [NAME=value...]
deployed() {
  local results
  IFS=/ read -ra results <<<"$3"
  message deploy "$1" "$2" TAG=2.1.15 JOB="${results[0]}" DEPLOYED="${results[1]}" LIVE="${results[2]}" "${@:4}"
}
expect "a refused deploy" pass deployed "Draw Attention 2.1.15" "An earlier try" skipped//skipped
expect "a refused deploy, tried again" pass deployed "An earlier try of this run may have" "Stopped" skipped//skipped GITHUB_RUN_ATTEMPT=2
expect "a job that failed before the deploy" pass deployed "Not deployed" "Stopped" failure/skipped/skipped
expect "a deploy that failed" pass deployed "Stopped while it was deployed" "Not deployed" failure/failure/skipped
expect "a runner lost during the deploy" pass deployed "Stopped while it was deployed" "Not deployed" failure//skipped
expect "a live version that fails its check" pass deployed "check of the live version did not pass" "Not deployed" success/success/failure
expect "a failure after a good deploy" pass deployed "a step after the deploy failed" "did not pass" failure/success/success
expect "a tag that would call everyone in Slack" pass deployed "(not a version)" "<!channel>" skipped//skipped TAG='<!channel>'

exit $fail
