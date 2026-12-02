## Goal

Every pull request's Asana sync runs one fixed version of the action, so a push to the action's main branch cannot reach this repo's secrets.

Focus of this PR: the Asana sync cannot change under this repo — pinning its action to one commit only, nothing else.

Scope: every `@main` call of nsquared-team/asana-comment-on-task-github-action in .github/workflows moves to commit 9777e00d75370a7dbcc7795f8d7b7465a99fb084, which is main today, so behaviour stays the same. 1 line in 1 file. ⏩ Out: nothing left.

Risk: only the Asana comment and review-subtask steps use this action. A wrong SHA fails that step on this PR's own run, where it shows at once. Undo is reverting the one commit.

## Definition of Done

- [ ] `grep -rn 'asana-comment-on-task-github-action@' .github/workflows` on this branch shows only `@9777e00d75370a7dbcc7795f8d7b7465a99fb084`.
- [ ] This PR's own run of each changed workflow downloads the action at 9777e00d75370a7dbcc7795f8d7b7465a99fb084 and passes.
