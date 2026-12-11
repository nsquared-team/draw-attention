## Goal

Every pull request's Asana sync runs one fixed version of each of its actions, so a push to an action's main branch cannot reach this repo's secrets.

Focus of this PR: the Asana sync cannot change under this repo — pinning both of its actions to one commit only, nothing else.

Scope: every `@main` call of nsquared-team/asana-comment-on-task-github-action in .github/workflows moves to commit 9777e00d75370a7dbcc7795f8d7b7465a99fb084, which is main today, and `Asana/create-app-attachment-github-action` moves to d8b090a1304227bb4ecfd48d8b4921e2a15a41ba, Asana's main today, so behaviour stays the same. 2 lines in 1 file. ⏩ Out: the other actions still on a tag or branch, such as the conflict-label action in maintenance.yaml.

Risk: only the Asana sync's steps use these actions. A wrong SHA fails that step on this PR's own run, where it shows at once. Undo is reverting the commits.

## Definition of Done

- [x] `grep -rn 'asana-comment-on-task-github-action@' .github/workflows` on this branch shows only `@9777e00d75370a7dbcc7795f8d7b7465a99fb084`.
- [x] This PR's own run of each changed workflow downloads the action at 9777e00d75370a7dbcc7795f8d7b7465a99fb084 and passes.
- [x] `grep -rn 'create-app-attachment-github-action@' .github/workflows` on this branch shows only `@d8b090a1304227bb4ecfd48d8b4921e2a15a41ba`.
- [x] This PR's own run of the attachment job, started by a description edit, downloads the action at d8b090a1304227bb4ecfd48d8b4921e2a15a41ba and passes.
