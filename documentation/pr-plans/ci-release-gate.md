## Goal
Customers only ever get a version whose exact zip passed every test, on a night that passed too.
Focus of this PR: customers only get tested versions — a release gate and a check of the live version only, nothing else.

Scope: what may be released, and what happens right after.
- In: before the version bump, the last night on master must have passed, within 24 hours.
- In: after that night, only the version bump and the changelog may have changed.
- In: before the deploy, the same questions, plus every test on the exact zip that is deployed.
- In: the deploy refuses any version but the newest release, and a changelog that misses the version.
- In: only Hsein can release past a refusal, with a written reason in the run. Nobody can release an older version, or a zip that is not the release's own.
- In: after the deploy, the live zip must hold the tested files, and it is tested on a clean site.
- In: one message to Slack for every way a deploy can stop, in place of a step that never ran after a failure.
- ⏩ Out: how a version is bumped, how the changelog is written, and the deploy step itself.
- Shape: about 9 files under `.github/workflows` and `tests/ci`. No plugin file changes.

Risk: a wrong refusal stops a Tuesday release. Reverting the merge commit removes the gate.
Nothing tries a refused release again before the next Tuesday. Once a night passes, someone starts it by hand, as the Slack message says.
A change merged on Tuesday after the night started makes the gate refuse that release.
The load-bearing 1%: the deploy job starts only after the gate said yes in the same attempt of the same run.

## Definition of Done
- [x] A passing night allows a release. A failed, cancelled, skipped, running, old or missing one refuses it.
- [x] A changed plugin file since that night refuses it. A version bump and changelog do not.
- [x] An older version, a zip of another version and a missing changelog entry each refuse the deploy.
- [x] A test that did not pass on the zip refuses the deploy.
- [x] An override works only for Hsein, only with a written reason, and says so in the run.
- [x] The deploy uses the same file the tests used.
- [x] A refusal and a broken live version each send a message to the release Slack channel.
- [x] The new jobs that hold the Slack address run no code from the repository.
- [x] The suite passed 5 times in a row.
- [x] No plugin file changed.
