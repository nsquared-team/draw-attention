## Goal
People reading Draw Attention's WordPress.org page see what changed in the 2.1 releases, which the changelog skipped.

Focus of this PR: WordPress.org lists the changes shipped in the 2.1 releases — the missed entries in `CHANGELOG.md` and `readme.txt` only, nothing else.

Scope: nine versions shipped customer-facing changes with no changelog entry, because their pull requests carried no changelog label. This PR writes those entries into `CHANGELOG.md` by hand and regenerates the readme's changelog section from it with the release job's readme step. Each line says what the release changed for customers, read from the files the plugin ships and not from a pull request or task title, in plain words. Each release is read at its version-bump commit, the files that release built, because a release tag can later move onto a newer commit, as the 2.1.0 tag did.
- 2.1.14 - 2026-12-11. Fixes: Security: an image a contributor types into a post can no longer run code in the browser of whoever views that post. Screen readers now announce an interactive image by its title.
- 2.1.13 - 2026-12-05. Fixes: Security: logged-in users can no longer see or replace the featured image of posts they are not allowed to edit. The image uploader now accepts only the allowed file types, and a refused or failed upload says why and lets you try again. Users who cannot upload files now see a note asking an editor or administrator to add the image.
- 2.1.12 - 2026-11-26. Fixes: Interactive images that are private, or still a draft, pending or scheduled, are now hidden from visitors who are not allowed to see them. Password-protected interactive images now ask for the password before they show. Draft, pending and scheduled images you already had before this update stay visible, so your site does not change. A new button on the image's edit screen hides them. Features and Improvements: Marked as compatible with WordPress 7.2.
- 2.1.9 - 2026-09-08. Fixes: The hotspot description editor no longer goes blank after you drag hotspots into a new order. Clicking a hotspot's title bar now opens it even if the mouse moves slightly during the click.
- 2.1.8 - 2026-08-25. Fixes: Long words in a hotspot title now wrap onto the next line instead of being cut off. The Beaver Builder module's settings now show the heading "Image" instead of "Section Title". Features and Improvements: The plugin's admin menu labels and its Beaver Builder module can now be translated. Marked as compatible with WordPress 7.1.
- 2.1.4 - 2026-04-14. Fixes: On WordPress 7.0, the "Open in New Window" checkbox looked empty right after you ticked it. The tick now shows.
- 2.1.3 - 2026-03-24. Features and Improvements: Interactive images now carry the image's alt text, or its title when there is none, so screen readers can describe them.
- 2.1.1 - 2026-02-10. Features and Improvements: Marked as compatible with WordPress 7.0.
- 2.1.0 - 2025-11-26. Features and Improvements: Marked as compatible with WordPress 6.9.

The long-title fix sits under 2.1.8 because 2.1.7 never reached WordPress.org. 2.1.13 and 2.1.14 are not on WordPress.org yet, but they are tagged and built, and the release job reads only pull requests merged after the last tag, so no later release would write their entries. ⏩ Out: releases before 2.1.0, the wording of the entries the changelog already had, the releases that changed nothing in the plugin for customers (2.1.5, 2.1.10 and 2.1.11), 2.1.2, which changed only the lightbox that just Pro uses, and the direct-access guards in 2.1.8, which customers cannot see. Shape: about seventy lines in `CHANGELOG.md`, the changelog section of `readme.txt`, plus this file.
Risk: text only, in two files; no code runs differently. The readme ships to WordPress.org on the next release. Undo: revert this PR. The 1%: the wording, which customers read as written.

## Definition of Done
- [x] `CHANGELOG.md` lists 2.1.14, 2.1.13, 2.1.12, 2.1.9, 2.1.8, 2.1.4, 2.1.3, 2.1.1 and 2.1.0 with the lines in Scope, newest first.
- [x] Every one of those lines matches a change between that release's version-bump commit and the previous release's, 2.1.7 skipped because it never reached WordPress.org, over the files the plugin ships, and none describes a change customers cannot see.
- [x] `readme.txt` is exactly what the release job's readme step writes from that `CHANGELOG.md`.
- [x] `tests/packaging/check-build.sh` passes on this branch's WordPress.org file set.
