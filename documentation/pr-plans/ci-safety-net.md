## Goal
Customers never meet a kind of bug we have shipped before, because CI names it before a merge or a release.
Focus of this PR: every kind of bug we have shipped fails CI first — tests and CI workflows only, nothing else.

Scope: one shared workflow tests one plugin zip, and pull requests, the nightly and the release all call it.
- In: PHP tests of saving, permissions, hostile text, updates and where our files load.
- In: browser tests of visitors, containers, keyboard and the edit screen, with a first set of screenshots.
- In: a nightly on other versions and beside other plugins, with a message to Slack when it fails.
- In: a release gate, and a check of the live version after each release.
- In: a pull request labeled as a bug fix needs a test that fails without the fix, or a stated reason.
- ⏩ Out: every change of the plugin itself. Bugs the tests found are reported apart, each with its held test.
- Shape: about 80 files, nearly all under `tests/` and `.github/workflows`, merged part by part after review.

Risk: a flaky test or a wrong refusal holds a merge or a release. Reverting the merge commit removes all of it.
The schedule, the Slack messages and the real deploy run only from master, so they are confirmed after the merge.
The load-bearing 1%: the release gate, which stands between a merge and every customer.

## Definition of Done
- [ ] Every past bug on the approved map has a test that fails on its old code, or a stated reason why not.
- [ ] Each of 20 small faults, chosen by someone who had not seen the tests, is caught or explained.
- [ ] The full suite passed 5 times in a row on the final code, in under 10 minutes each.
- [ ] The nightly's blocking jobs passed 5 times in a row.
- [ ] The release gate refuses a failed, cancelled, skipped, running, old and missing night.
- [ ] No plugin file changed, and the plugin zip holds none of the new files.
