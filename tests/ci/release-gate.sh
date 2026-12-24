#!/usr/bin/env bash
# Decides whether what is on a commit may be released. Every refusal says why.
#
# Always:
#  - the last night on master passed, and it started less than 24 hours ago;
#  - since that night only the version number and the changelog changed.
# With a release, before it goes to WordPress.org, also:
#  - it is the newest release, so an old version can never replace a newer one;
#  - every file in the zip is the one in the release's commit;
#  - the zip holds that version, and a changelog entry for it when a change has one.
#
# Usage: tests/ci/release-gate.sh <commit or tag>                       before the version bump
#        tests/ci/release-gate.sh <tag> <folder of the unpacked zip>    before the deploy
# Needs gh, with GH_REPO and GH_TOKEN, and the full git history with its tags.
set -euo pipefail
TARGET="$1"
ZIP="${2:-}"
refuse() { echo "::error::No release: $*" >&2; exit 1; }

NIGHT=$(gh api "repos/{owner}/{repo}/actions/workflows/nightly.yml/runs?branch=master&per_page=30" |
  jq -c '[.workflow_runs[] | select(.event == "schedule" or .event == "workflow_dispatch")] | max_by(.created_at) // empty')
[ -n "$NIGHT" ] || refuse "the nightly has never run on master."
URL=$(jq -r .html_url <<<"$NIGHT")
[ "$(jq -r .status <<<"$NIGHT")" = completed ] || refuse "the nightly is still running: $URL"
jq -e '(.created_at | fromdate) > now - 24 * 3600' <<<"$NIGHT" >/dev/null ||
  refuse "the last nightly is more than 24 hours old: $URL"
RESULT=$(gh api --paginate "repos/{owner}/{repo}/actions/runs/$(jq -r .id <<<"$NIGHT")/jobs?per_page=100" |
  jq -rs '[.[].jobs[] | select(.name == "Nightly passed") | .conclusion][0] // "missing"')
[ "$RESULT" = success ] || refuse "the nightly did not pass ($RESULT): $URL"

TESTED=$(jq -r .head_sha <<<"$NIGHT")
git merge-base --is-ancestor "$TESTED" "$TARGET" || refuse "$TARGET does not contain ${TESTED:0:7}, the commit the nightly tested."
# A file without what the version bump rewrites, and the readme without its changelog.
# The patterns are the ones of increment-version in Gruntfile.js.
without_version() {
  case "$2" in
    *.json) git show "$1:$2" | jq 'del(.version, .packages[""]?.version)' ;;
    readme.txt) git show "$1:$2" | sed -E -e '/^== Changelog ==/,$d' -e 's/^(Stable tag:[[:space:]]*)[0-9.]+/\1X/' ;;
    *) git show "$1:$2" | sed -E -e 's/((Version:|@version)[[:space:]]*)[0-9.]+$/\1X/' \
      -e "s/(VERSION[[:space:]]*=[[:space:]]*['\"])[0-9.]+/\\1X/" -e "s/(@since.*)(NEXT|$NEW)/\\1X/" ;;
  esac
}
NEW=$(git show "$TARGET:package.json" | jq -r .version)
while read -r file; do
  case "$file" in
    CHANGELOG.md) ;;
    package.json | package-lock.json | readme.txt | *.php)
      [ "$(without_version "$TESTED" "$file")" = "$(without_version "$TARGET" "$file")" ] ||
        refuse "$file changed by more than its version since the nightly. Run the nightly again." ;;
    *) refuse "$file changed since the nightly. Run the nightly again." ;;
  esac
done < <(git diff --name-only --no-renames "$TESTED" "$TARGET")

if [ -n "$ZIP" ]; then
  NEWEST=$(gh api "repos/{owner}/{repo}/releases?per_page=100" | jq -r '.[] | select(.draft | not) | .tag_name' | sort -V | tail -1)
  [ "$TARGET" = "$NEWEST" ] || refuse "$TARGET is not the newest release, which is $NEWEST."
  grep -qxF "Version:           $TARGET" "$ZIP/draw-attention.php" || refuse "the zip does not hold version $TARGET."
  grep -qxF "Stable tag: $TARGET" "$ZIP/readme.txt" || refuse "the readme in the zip does not name version $TARGET as stable."
  if ! grep -qxF "= $TARGET =" <(sed -n '/^== Changelog ==/,$p' "$ZIP/readme.txt" | sed -E 's/^(= [0-9.]+).*/\1 =/'); then
    # Fine only when no change since the last release was meant for the changelog.
    LAST=$(git describe --tags --abbrev=0 "$TARGET^")
    for number in $(git log --format=%s "$LAST..$TARGET" | sed -nE 's/.*\(#([0-9]+)\)$/\1/p'); do
      gh api "repos/{owner}/{repo}/pulls/$number" | jq -e 'any(.labels[].name; . == "no-changelog")' >/dev/null ||
        refuse "the changelog has no entry for $TARGET, and pull request $number belongs in it."
    done
  fi
  while read -r file; do
    git show "$TARGET:$file" 2>/dev/null | cmp -s - "$ZIP/$file" || refuse "$file in the zip is not the one in $TARGET."
  done < <(cd "$ZIP" && find . ! -type d | sed 's|^\./||')
fi
echo "OK: $TARGET may be released. The nightly that covers it: $URL"
