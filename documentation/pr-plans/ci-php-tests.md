## Goal
Owners keep their images, and only the right people reach them, because CI checks every save, permission and page.
Focus of this PR: owners keep their images and only the right people reach them — PHP tests and an update check only, nothing else.

Scope: the tests that need no browser.
- In: what an owner types survives saving, saving again, reordering, and a copy to another site.
- In: every request handler against every role, post status and nonce, and a new handler without a test fails.
- In: who sees an image, what a page prints, hostile text, where our files load, and stand-ins for plugins that once broke ours.
- In: an update from the version on WordPress.org, then off, deleted and back.
- ⏩ Out: anything that needs a real browser, the nightly and the release gate.
- Shape: about 15 files under `tests/`. No plugin file changes.

Risk: a flaky test blocks pull requests. Reverting the merge commit removes them all.
The load-bearing 1%: the access test must find new handlers by itself.

## Definition of Done
- [ ] Every shared text value survives two saves, and each setting and hotspot field does too.
- [ ] Every request handler of the plugin refuses the wrong role, status and nonce.
- [ ] A request handler that is not in the list fails the tests by name.
- [ ] An image that is not published stays hidden in every place that can show it.
- [ ] No hostile text typed in the edit screen can run in a visitor's page.
- [ ] Updating from the WordPress.org version changes no stored data and no page.
- [ ] Each past bug this part covers fails with a clear name on its old code and passes on current code.
- [ ] The suite passed 5 times in a row.
- [ ] The plugin zip holds none of the new files, and no plugin file changed.
