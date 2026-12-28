## Goal
We hear about a break on another WordPress, another PHP or beside another plugin before a customer does.
Focus of this PR: test every night what a pull request has no time for — nightly workflow and its alert only, nothing else.

Scope: one run a day on master, 13:00 UTC, on the same zip and through the same shared workflow.
- In: WordPress 6.2 on PHP 7.4, current WordPress on PHP 7.4 and 8.5. These block a release.
- In: current WordPress on PHP 8.6, and the next WordPress as built last night. These only alert.
- In: a check for flaws made public in the packages that build and test the plugin. It only alerts.
- In: the free plugins that have clashed with ours, each active on the site while the browser tests run.
- In: a test site never updates its own WordPress, and expects no message that an old WordPress does not have.
- In: the block test also finds the block in old WordPress, which draws it without a frame.
- In: a message to the release Slack channel that names the failed jobs.
- ⏩ Out: the release gate. Paid plugins stay a manual check: Beaver Builder, Elementor Pro and WPML.
- Shape: about 8 files under `.github/workflows` and `tests`. No plugin file changes.

Risk: a wrong alert is noise, and a missing one hides a break. Reverting the merge commit removes both workflows.
A new release of another plugin, or an outage of the server its map loads from, can make the gate refuse our release until a rerun passes.
GitHub stops schedules in a repository that is quiet for 60 days. No night then means no release, because the gate wants one.
The load-bearing 1%: the job named Nightly passed is green only when every blocking job passed.

## Definition of Done
- [x] One run on this pull request shows every blocking job and every plugin job green.
- [x] The alert-only jobs run, and a failure there leaves Nightly passed green.
- [x] A made-up failed night builds a message that names the failed jobs, and a green one sends nothing.
- [x] The job that holds the Slack address checks out no code.
- [x] The nightly passed 5 times in a row on its blocking jobs.
- [x] No plugin file changed.
