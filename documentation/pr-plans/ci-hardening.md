## Goal
Reviewers approve Draw Attention's CI hardening in one pass instead of three.
Focus of this PR: one review for CI safety — the three CI hardening PRs merged into this branch only, nothing else.

Scope: this branch carries only this plan. The three PRs merge into it, then it merges into master.
- In: pin the Asana sync actions, install from a committed lockfile, keep CI credentials away from installed packages.
- ⏩ Out: switching to Otto's job-named tokens, which waits on the paused token rotation. Dependabot bumps.
- Shape: about 8 workflow files and one lockfile, all from the three PRs.

Risk: a broken workflow stops CI or the weekly release. Reverting the merge commit restores master.
Once the lockfile lands, open branches fail Static Code Analysis until they merge master.

## Definition of Done
- [ ] The pin, lockfile and credentials PRs are merged into this branch, each with green CI.
- [ ] CI passes on this branch's head.
- [ ] `grep -rn 'asana-comment-on-task-github-action@' .github/workflows` shows only the pinned SHA.
- [ ] Every workflow installs with `npm ci`.
