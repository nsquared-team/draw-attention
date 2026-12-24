## Goal
Customers only ever get a version whose exact zip passed every test, on a night that passed too.
Focus of this PR: customers only get tested versions — a gate in the two release workflows and a check of the live version, nothing else.

Scope: what may be released, and what happens right after.
- In: before the version bump, the last night on master must have passed, within 24 hours.
- In: after that night, only the version bump and the changelog may have changed.
- In: before the deploy, the same questions, plus every test on the exact zip that is deployed.
- In: the deploy refuses any version but the newest release, and a changelog that misses the version.
- In: only Hsein can release past a refusal, with a written reason in the run.
- In: after the deploy, the live zip must hold the tested files, and it is tested on a clean site.
- In: one message to Slack for every way a deploy can stop, in place of a step that never ran after a failure.
- ⏩ Out: how a version is bumped, how the changelog is written, and the deploy step itself.
- Shape: about 9 files under `.github/workflows` and `tests/ci`. No plugin file changes.

Risk: a wrong refusal holds back a Tuesday release until the nightly runs again. Reverting the merge commit removes the gate.
A change merged on Tuesday after the night started holds the release until a new night passes.
The load-bearing 1%: the deploy job waits for the gate and for the tests, and no condition lets it start without them.

## Definition of Done
- [ ] A passing night allows a release. A failed, cancelled, skipped, running, old or missing one refuses it.
- [ ] A changed plugin file since that night refuses it. A version bump and changelog do not.
- [ ] An older version, a zip of another version and a missing changelog entry each refuse the deploy.
- [ ] A test that did not pass on the zip refuses the deploy.
- [ ] An override works only for Hsein, only with a written reason, and says so in the run.
- [ ] The deploy uses the same file the tests used.
- [ ] A refusal and a broken live version each send a message to the release Slack channel.
- [ ] The new jobs that hold the Slack address run no code from the repository.
- [ ] The suite passed 5 times in a row.
- [ ] No plugin file changed.
