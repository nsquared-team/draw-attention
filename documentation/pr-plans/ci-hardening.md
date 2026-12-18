## Goal
Reviewers approve Draw Attention's CI hardening in one pass instead of three.
Focus of this PR: one review for CI and build safety — the three CI hardening PRs merged into this branch, plus a `.gitattributes` that keeps dev files out of the repo's archive, only, nothing else.

Scope: this branch carries this plan and a `.gitattributes`. The three PRs merge into it, then it merges into master.
- In: pin the Asana sync actions, install from a committed lockfile, keep CI credentials away from installed packages.
- In: `.gitattributes` marks the dev files the Gruntfile's release copy leaves out as `export-ignore`, so GitHub's archive of a commit matches the zip WordPress.org gets.
- ⏩ Out: switching to Otto's job-named tokens, which waits on the paused token rotation. Dependabot bumps.
- Shape: about 8 workflow files, one lockfile and `.gitattributes`.

Risk: a broken workflow stops CI or the weekly release. Reverting the merge commit restores master.
Once the lockfile lands, open branches fail Static Code Analysis until they merge master.

## Definition of Done
- [x] The pin, lockfile and credentials PRs are merged into this branch, each with green CI.
- [x] CI passes on this branch's head.
- [x] `grep -rn 'asana-comment-on-task-github-action@' .github/workflows` shows only the pinned SHA.
- [x] Every workflow installs with `npm ci`.
- [x] `git archive HEAD` holds the same files as the folder `grunt wporg` builds.
