#!/usr/bin/env bash
# Shows what the release gate allows and refuses, on a made-up repository with made-up
# answers from GitHub. Nothing here can release or deploy.
#
# Usage: tests/ci/release-gate.test.sh
set -uo pipefail
cd "$(dirname "$0")"
CI="$PWD"
WORK=$(mktemp -d)
trap 'rm -rf "$WORK"' EXIT
# shellcheck source=tests/ci/expect.sh
source expect.sh

# A repository: 1.0.0 is out, one fix is merged, the night tests it, 1.0.1 is made from it.
REPO="$WORK/repo"
g() { git -C "$REPO" -c user.name=t -c user.email=t@example.com "$@"; }
commit() { g add -A && g commit -qm "$1"; }
version() {
  echo "{\"version\": \"$1\"}" >"$REPO/package.json"
  # The lock file may lag behind until npm writes the version into it.
  echo "{\"version\": \"${3:-$1}\", \"packages\": {\"\": {\"version\": \"${3:-$1}\"}, \"a\": {\"version\": \"5.0.0\"}}}" >"$REPO/package-lock.json"
  printf 'Version:           %s\n' "$1" >"$REPO/draw-attention.php"
  printf "const VERSION = '%s';\n" "$1" >"$REPO/public/class-drawattention.php"
  printf 'Stable tag: %s\nAbout\n== Changelog ==\n%s\n' "$1" "$2" >"$REPO/readme.txt"
}
mkdir -p "$REPO/public"
git init -q "$REPO"
version 1.0.0 "= 1.0.0 - 2026-01-01 =" 0.9.0
commit "Update to 1.0.0 [version-bump]" && g tag 1.0.0
echo "<?php // @since NEXT" >"$REPO/public/fix.php"
commit "Fix a thing (#7)"
NIGHT=$(g rev-parse HEAD)
version 1.0.1 "= 1.0.1 - 2026-01-08 ="
echo "## 1.0.1" >"$REPO/CHANGELOG.md"
echo "<?php // @since 1.0.1" >"$REPO/public/fix.php"
commit "Update to 1.0.1 [version-bump]" && g tag 1.0.1

mkdir "$WORK/bin"
cat >"$WORK/bin/gh" <<'GH'
if [ -e "$ANSWERS/lost" ]; then rm "$ANSWERS/lost"; echo '{"message":"Bad gateway"}'; exit 1; fi
case "$*" in
  *"nightly.yml/runs?branch=master&"*) cat "$ANSWERS/runs" ;;
  */jobs*) cat "$ANSWERS/jobs" ;;
  *releases*) cat "$ANSWERS/releases" ;;
  *pulls/7*) cat "$ANSWERS/pull" ;;
  *) echo "unexpected: gh $*" >&2; exit 1 ;;
esac
GH
chmod +x "$WORK/bin/gh"

# Starts every case from a night that passed and a good release.
night() { # <status> <hours ago> <event> <result of "Nightly passed", or none>
  jq -n --arg s "$1" --argjson h "$2" --arg e "$3" --arg sha "$NIGHT" \
    '{workflow_runs: [
      {id: 2, status: $s, event: $e, head_sha: $sha, html_url: "https://example.com/night", created_at: (now - $h * 3600 | todate)},
      {id: 1, status: "completed", event: "schedule", head_sha: $sha, html_url: "https://example.com/old", created_at: (now - 100 * 3600 | todate)}]}' >"$WORK/runs"
  jq -n --arg r "$4" '{jobs: ([{name: "Build", conclusion: "success"}] + if $r == "none" then [] else [{name: "Nightly passed", conclusion: $r}] end)}' >"$WORK/jobs"
}
ready() {
  g checkout -q 1.0.1
  night completed 4 schedule success
  echo '[{"tag_name":"1.0.1","draft":false},{"tag_name":"1.0.0","draft":false},{"tag_name":"2.0.0","draft":true}]' >"$WORK/releases"
  echo '{"labels":[{"name":"bugfix"}]}' >"$WORK/pull"
  rm -rf "$WORK/zip" && mkdir "$WORK/zip"
  cp "$REPO/draw-attention.php" "$REPO/readme.txt" "$WORK/zip/"
}
gate() { (cd "$REPO" && PATH="$WORK/bin:$PATH" ANSWERS="$WORK" PAUSE=0 bash "$CI/release-gate.sh" "$@"); }

ready
expect "a night that passed allows the version bump" pass gate HEAD
expect "and the deploy" pass gate 1.0.1 "$WORK/zip"
expect "of the newest release's own zip" pass gate --zip 1.0.1 "$WORK/zip"
touch "$WORK/lost"
expect "one lost answer from GitHub changes nothing" pass gate HEAD
night completed 4 workflow_dispatch success
expect "a night started by hand counts" pass gate HEAD
for result in failure cancelled skipped; do
  night completed 4 schedule "$result"
  expect "a night whose result is $result refuses" "did not pass ($result)" gate HEAD
done
night completed 4 schedule none
expect "a night without its last job refuses" "did not pass (missing)" gate HEAD
night in_progress 1 schedule success
expect "a night that still runs refuses" "still running" gate HEAD
night completed 25 schedule success
expect "a night from yesterday refuses" "more than 24 hours old" gate HEAD
night completed 1 pull_request success
expect "a run on a pull request is not a night" "https://example.com/old" gate HEAD
echo '{"workflow_runs":[]}' >"$WORK/runs"
expect "no night at all refuses" "never run" gate HEAD

ready
echo later >"$REPO/public/fix.php" && commit "Change it again (#8)"
expect "a plugin file changed after the night refuses" "public/fix.php changed by more than its version" gate HEAD
g checkout -q 1.0.1
sed -i.bak "s/^Version.*/&\nexit;/" "$REPO/draw-attention.php" && find "$REPO" -name '*.bak' -delete
commit "Update to 1.0.1 [version-bump]"
expect "code hidden in a version bump refuses" "draw-attention.php changed by more than its version" gate HEAD
g checkout -q 1.0.1
sed -i.bak "s/5.0.0/6.0.0/" "$REPO/package-lock.json" && find "$REPO" -name '*.bak' -delete
commit "Update a package"
expect "another package in the lock file refuses" "package-lock.json changed by more" gate HEAD
g checkout -q 1.0.1
echo x >"$REPO/public/new.js" && commit "Add a script"
expect "a new file refuses" "public/new.js changed since the nightly" gate HEAD
g checkout -q 1.0.1
sed -i.bak "s/^About/Another text/" "$REPO/readme.txt" && find "$REPO" -name '*.bak' -delete
commit "Edit the readme"
expect "a readme changed outside its changelog refuses" "readme.txt changed by more" gate HEAD
expect "a commit from before the night refuses" "does not contain" gate 1.0.0

ready
expect "a release from before the night refuses" "does not contain" gate 1.0.0 "$WORK/zip"
night completed 25 schedule success
expect "a deploy says what helps once master has moved on" "If not, make a new release" gate 1.0.1 "$WORK/zip"
echo '[{"tag_name":"1.0.10","draft":false},{"tag_name":"1.0.1","draft":false}]' >"$WORK/releases"
expect "a release that is not the newest refuses" "not the newest release, which is 1.0.10" gate --zip 1.0.1 "$WORK/zip"
ready
sed -i.bak 's/1\.0\.1/1.0.0/' "$WORK/zip/draw-attention.php"
expect "a zip of another version refuses" "zip does not hold version 1.0.1" gate --zip 1.0.1 "$WORK/zip"
ready
sed -i.bak 's/^Stable tag.*/Stable tag: 1.0.0/' "$WORK/zip/readme.txt"
expect "a readme that names another stable version refuses" "does not name version 1.0.1 as stable" gate --zip 1.0.1 "$WORK/zip"
ready
echo "// slipped in" >>"$WORK/zip/draw-attention.php"
expect "a zip with a file changed after the release was made refuses" "draw-attention.php in the zip is not the one in 1.0.1" gate --zip 1.0.1 "$WORK/zip"
ready
echo "<?php" >"$WORK/zip/extra.php"
expect "a zip with an extra file refuses" "extra.php in the zip is not the one in 1.0.1" gate --zip 1.0.1 "$WORK/zip"
# The last cases need a release whose own readme lacks the entry.
sed -i.bak 's/^= 1.0.1.*/= 1.0.0 - 2026-01-01 =/' "$REPO/readme.txt" && find "$REPO" -name '*.bak' -delete
commit "Forget the changelog" && g tag -f 1.0.1 >/dev/null
ready
expect "a changelog without the version refuses" "pull request 7 belongs in it" gate 1.0.1 "$WORK/zip"
echo '{"labels":[{"name":"no-changelog"}]}' >"$WORK/pull"
expect "unless every change was labeled no-changelog" pass gate 1.0.1 "$WORK/zip"
grep -qF "every pull request since 1.0.0 is labeled no-changelog" "$WORK/out" || { echo "FAIL the gate does not say why it let a missing entry pass" >&2; fail=1; }

override() { ACTOR="$1" TRIGGERING_ACTOR="$2" REASON="$3" bash "$CI/release-override.sh"; }
expect "Hsein can release anyway with a reason" pass override hsein-bitar hsein-bitar "Security fix, the beta plugin is down"
expect "without a reason nobody can" "needs a reason" override hsein-bitar hsein-bitar "  n/a "
expect "someone else cannot" "Only hsein-bitar" override someone someone "It is urgent, trust me"
expect "nor by running it again" "Only hsein-bitar" override hsein-bitar someone "It is urgent, trust me"
expect "nor can a bot" "Only hsein-bitar" override "github-actions[bot]" "github-actions[bot]" "It is urgent, trust me"

# Kept because: GitHub Actions reads these files, and only a real release runs most of them.
# The gate is worth nothing if a workflow can go around it, or hands a token to other code.
wired() {
  ruby -ryaml -e '
    jobs = Dir["../../.github/workflows/*.y*ml"].to_h { |file| [File.basename(file, ".*"), YAML.load_file(file)["jobs"]] }
    release, deploy = jobs.values_at("release", "deploy")
    abort "the release does not wait for the gate" unless release["github-release"]["needs"] == "gate" && !release["github-release"].key?("if")
    abort "the release takes a gate answer from an earlier attempt" unless release["github-release"]["steps"][0]["run"].start_with?(%q([ "$ASKED" = "$GITHUB_RUN_ATTEMPT" ] || {))
    abort "the gate does not wait for the tests" unless deploy["gate"]["needs"] == %w[zip test]
    abort "the deploy does not wait for the gate" unless deploy["deploy"]["needs"] == "gate" && deploy["deploy"]["if"] == "!cancelled() && needs.gate.result == \x27success\x27 && needs.gate.outputs.attempt == github.run_attempt"
    [release["gate"], deploy["gate"]].each { |job| abort "a gate may fail and go on" if job["continue-on-error"] || job["steps"].any? { |step| step["continue-on-error"] } }
    abort "the release asks something else than the gate" unless release["gate"]["steps"].last["run"] == "bash tests/ci/release-gate.sh HEAD || bash tests/ci/release-override.sh"
    abort "the deploy asks something else than the gate" unless deploy["gate"]["steps"].last["run"].lines.map(&:strip).reject { |line| line.start_with?("#") } == [
      "unzip -q draw-attention.zip -d unpacked",
      %q(bash tests/ci/release-gate.sh --zip "$TAG" unpacked/draw-attention),
      %q({ bash tests/ci/all-passed.sh "$NEEDS" && bash tests/ci/release-gate.sh "$TAG" unpacked/draw-attention; } ||),
      "bash tests/ci/release-override.sh"]
    abort "the gate looks for another job than the nightly has" unless jobs["nightly"]["passed"]["name"] == "Nightly passed"
    [release["refused"], deploy["alert"], jobs["nightly-alert"]["alert"]].each { |job| abort "a job with the Slack address uses an action" if job["steps"].any? { |step| step.key?("uses") } }
    holders = deploy.select { |_, job| job.to_s.include?("SVN_PASSWORD") }.keys
    abort "WordPress.org password in #{holders}" unless holders == %w[deploy]

    # Three workflows are older than this check.
    steps = jobs.reject { |name, _| %w[maintenance remove-review-requires require-assignees-reviews].include?(name) }
      .flat_map { |name, all| all.values.flat_map { |job| job["steps"] || [] }.map { |step| [name, step] } }
    steps.each do |name, step|
      uses, run = step["uses"].to_s, step["run"].to_s
      abort "#{name} leaves the checkout token on disk" if uses.start_with?("actions/checkout@") && step.dig("with", "persist-credentials") != false
      abort "#{name} uses #{uses}, which can change under us" unless uses.empty? || uses.match?(/@\h{40}\z/)
      abort "#{name} pastes a value into a command: #{run}" if run.match?(/\$\{\{[^}]*\b(inputs|steps)\b/)
      abort "#{name} runs package code beside a token: #{run}" if %w[release plugin-check].include?(name) && run.match?(/\b(npm (ci|install)|npx)\b/)
    end'
}
expect "the workflows cannot go around the gate" pass wired

exit $fail
