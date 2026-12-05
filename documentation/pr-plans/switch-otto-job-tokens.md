## Goal

Otto's workflows in draw-attention keep working after the old, never-expiring Otto secrets are deleted on Mon 12/7.

Focus of this PR: Otto's workflows keep working once the old secrets go — each workflow reads its job-named Otto secret only, nothing else.

Scope: one responsibility, every workflow here that reads an old Otto secret (OTTO_GITHUB_PAT, OTTO_ACTIONS_SSH_KEY, OTTO_PAT, OTTO_GITHUB_SSH_KEY, GH_ACTIONS_SSH_KEY) reads its job-named secret instead. In: Asana sync, labels, comments and reviewer requests read `OTTO_PR_SYNC_PAT`; a job that pushes binds the `otto-branch-push` environment, reads `OTTO_BRANCH_PUSH_PAT` and pushes over https; a checkout of another repo reads `OTTO_REPO_READ_PAT`; a checkout that only reads this repo drops the SSH key and uses the job's own token; an old secret that is set but never read is deleted. The workflows that commit marker files or push the master cleanup are deleted, as the Otto handover task decided. ⏩ Out: creating the new tokens and secrets, deleting the old ones, and any other workflow change. Shape: workflow files only, a few lines each.

Risk: a wrong mapping leaves a job without the token it needs, and that job fails on its next run. The new secrets exist only after Nathan's step 6 on the Otto handover task, so this PR merges after that. A switched job that runs before then reads an empty secret. The undo is reverting this PR while the old secrets still exist, before Mon 12/7. The load-bearing 1%: a push job that does not bind its environment gets an empty token, because the push token lives only in that environment.

## Definition of Done

- [ ] No file under `.github/` reads OTTO_GITHUB_PAT, OTTO_ACTIONS_SSH_KEY, OTTO_PAT, OTTO_GITHUB_SSH_KEY or GH_ACTIONS_SSH_KEY.
- [ ] Every job that reads `OTTO_BRANCH_PUSH_PAT` binds the `otto-branch-push` environment.
- [ ] No workflow in the repo commits marker files or pushes the master cleanup.
- [ ] `actionlint` passes on every workflow file this PR changes.
- [ ] Once Nathan's step 6 has created the new secrets, this PR's own Asana sync run passes on `OTTO_PR_SYNC_PAT`.
