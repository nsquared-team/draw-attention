## Goal
Customers never meet a kind of bug we have shipped before, because CI names it before a merge or a release.
Focus of this PR: every kind of bug we have shipped fails CI first — tests, CI workflows and three PHP 8.6 fixes only, nothing else.

Scope: one shared workflow tests one plugin zip, and pull requests, the nightly and the release all call it.
- In: PHP tests of saving, permissions, hostile text, updates and where our files load.
- In: browser tests of visitors, containers, keyboard and the edit screen, with a first set of screenshots.
- In: a nightly on other versions and beside other plugins, with a message to Slack when it fails.
- In: a release gate, and a check of the live version after each release.
- In: a pull request labeled as a bug fix needs a test that fails without the fix, or a stated reason.
- In: the calls in our copy of CMB2 that PHP 8.6 objects to, because they keep the nightly red.
- ⏩ Out: every other change of the plugin. Other bugs the tests found are reported apart, each with its held test.
- Shape: about 80 files, nearly all under `tests/` and `.github/workflows`, merged part by part after review.

Risk: a flaky test or a wrong refusal holds a merge or a release. Reverting the merge commit removes all of it.
The schedule, the Slack messages and the real deploy run only from master, so they are confirmed after the merge.
The load-bearing 1%: the release gate, which stands between a merge and every customer.

## Definition of Done
- [x] Every past bug on the approved map has a test that fails on its old code, or a stated reason why not.
- [x] Each of 20 small faults, chosen by someone who had not seen the tests, is caught or explained.
- [x] The full suite passed 5 times in a row on the final code, in under 10 minutes each.
- [x] The nightly's blocking jobs passed 5 times in a row.
- [x] The release gate refuses a failed, cancelled, skipped, running, old and missing night.
- [x] Every nightly job is green, the ones on PHP 8.6 included.
- [x] Only three CMB2 files of the plugin changed, and the plugin zip holds none of the new files.
