#!/usr/bin/env bash
# Installs the locked packages and runs a grunt task, both in a container. Package code then
# sees this checkout and nothing else: no token, and nothing that a later step of the job runs.
#
# Usage: external/actions-scripts/grunt.sh <task>, from the checkout. Needs Docker.
set -euo pipefail
IMAGE="node:20.20.2-bookworm-slim@sha256:2cf067cfed83d5ea958367df9f966191a942351a2df77d6f0193e162b5febfc0"
KEPT=()
for path in .git .github external; do
  [ ! -e "$path" ] || KEPT+=(-v "$PWD/$path:/repo/$path:ro")
done
# One lost connection to the registry gets a second try.
docker pull --quiet "$IMAGE" || docker pull --quiet "$IMAGE"
docker run --rm --user "$(id -u):$(id -g)" -e HOME=/tmp -v "$PWD:/repo" "${KEPT[@]}" -w /repo "$IMAGE" \
  sh -c 'npm ci --no-audit --no-fund && npx grunt "$1"' sh "$1"
