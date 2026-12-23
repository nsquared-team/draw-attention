## Goal
Every pull request is tested on the exact zip customers get, by one workflow that later parts can reuse.
Focus of this PR: one trusted test run for the zip customers get — the shared test workflow and the pieces its tests share only, nothing else.

Scope: the engine the other tests plug into.
- In: a reusable workflow that takes a plugin zip, one sample site, one list of awkward values, one strict browser setup, and one check named `Tests passed`.
- In: formatting commits and master get their own test run.
- In: a bug fix must come with a test that fails without it, or state why not.
- ⏩ Out: the PHP tests, browser tests, nightly and release gate, which follow in their own pull requests.
- Shape: about 25 files under `tests/` and `.github/workflows/`. No plugin file changes.

Risk: a wrong workflow blocks pull requests. Reverting the merge commit restores the old Tests workflow.
The load-bearing 1%: `Tests passed` must fail when any job fails, is cancelled or is skipped.

## Definition of Done
- [x] One workflow takes a plugin zip and runs every suite on it, and pull requests call it.
- [x] `Tests passed` is red when a job fails, is cancelled or is skipped.
- [x] A PHP warning, a script error and a missing plugin file each fail a browser test by name.
- [x] Each past bug this part covers fails with a clear name on its old code and passes on current code.
- [x] A bug fix without a test that fails on the old code is refused, and a stated exception passes.
- [x] The suite passed 5 times in a row.
- [x] One command runs the suite locally from a clean clone.
- [x] The plugin zip holds none of the new files, and no plugin file changed.
