#!/usr/bin/env bash
# Lets a refused release go on, for one person and with a written reason.
#
# Usage: ACTOR=<who started the run> TRIGGERING_ACTOR=<who started this attempt> \
#          REASON=<why> tests/ci/release-override.sh
set -euo pipefail
OWNER="hsein-bitar"
if [ "${ACTOR:-}" != "$OWNER" ] || [ "${TRIGGERING_ACTOR:-}" != "$OWNER" ]; then
  echo "::error::Refused. Only $OWNER can release anyway, by starting this workflow with a reason." >&2
  exit 1
fi
# At least three words, so "n/a" is not a reason.
if [ "$(wc -w <<<"${REASON:-}")" -lt 3 ]; then
  echo "::error::Refused. Releasing anyway needs a reason of at least three words." >&2
  exit 1
fi
echo "::warning::$OWNER releases past the refusal. The reason: $(tr '\r\n' '  ' <<<"$REASON")"
