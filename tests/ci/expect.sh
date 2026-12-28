# shellcheck shell=bash disable=SC2034
# What the script tests share. Sourced, with $WORK set to a folder for what a command prints.
fail=0

# expect <what it shows> <pass, or words of the refusal> <command...>
expect() {
  local shows="$1" wanted="$2" status=0
  shift 2
  "$@" >"$WORK/out" 2>&1 || status=$?
  if { [ "$wanted" = pass ] && [ "$status" = 0 ]; } ||
    { [ "$wanted" != pass ] && [ "$status" != 0 ] && grep -qF -- "$wanted" "$WORK/out"; }; then
    echo "ok   $shows"
  else
    echo "FAIL $shows: expected $wanted, got status $status" >&2
    sed 's/^/     /' "$WORK/out" >&2
    fail=1
  fi
}
