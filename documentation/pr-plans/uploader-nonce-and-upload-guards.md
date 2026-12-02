## Goal
Site owners stop having a crafted page read a post's featured picture through a signed-in editor's browser, and stop anything but a picture becoming a post's featured picture.

Focus of this PR: the items Patchstack asked for after re-testing 2.1.12, on top of the edit-permission check in #104 — nothing else.

Scope: stacked on `uploader-edit-post-check` (#104), which made both handlers ask whether the user may edit the post. Patchstack re-tested 2.1.12 and asked for four more things. In: the read request carries the nonce the image's edit screen already prints, and the handler verifies it, so a crafted page cannot read a picture through an editor's own browser; the upload request asks for `upload_files`, the capability WordPress withholds from a contributor, so the uploader stops being a way around it; both handlers read the post ID with `absint()`; and the upload stops on an upload error before the file, the library entry or the post's picture change, which also holds the server to the same picture-only list the browser filter shows. The uploader's script is registered with the plugin version, so a site that updates fetches the script that sends the nonce instead of the copy its browser cached. ⏩ Out: Draw Attention Pro, which bundles the same uploader and takes the same change apart from `upload_files`; the pre-existing warning the read handler logs for a post with no picture. Shape: about 15 lines in one file, one line in its script; plus this file.
Risk: the read request now needs a nonce, so a browser running the old cached script would be refused — the version on the script registration is what prevents that, and it is why that one line is in this PR. On this plugin a `da_image` needs `edit_others_posts`, so everyone who can reach the uploader is an editor or an administrator and already holds `upload_files`: nobody loses an upload they have today. A file WordPress refuses now leaves nothing behind, where before it became the post's picture. Undo: revert this PR. The 1%: an upload on the image's own edit screen must still set the picture, and the picture must still appear after one is picked from the library.

Review round, on the same branch: the Image box now matches what the server allows. A user who may edit an image but holds no `upload_files` sees a sentence saying an editor or administrator can add the image, in place of Upload Image and Media Library, where they used to start an upload that ended on a spinner that never stopped. An upload that fails or is refused brings the box back, says so in a `role="alert"` message and puts focus on Upload Image. Focus also returns to Upload Image after a successful upload, where it used to drop to the page body. The new sentences are English-only, like every other string in this bundled uploader.

## Definition of Done
- [ ] A read request without a nonce, or with a wrong one, is refused even for an administrator, and one with the nonce the edit screen prints still answers with the picture's address.
- [ ] A contributor holding an upload nonce can no longer set a picture on a post of their own, and no file or library entry is stored.
- [ ] An editor's upload of anything but a picture is refused, and the post keeps the picture it had.
- [ ] An editor still uploads a picture to an image, and the Image box still shows it.
- [ ] Each refusal above answers differently on #104's code, proven side by side on one site.
- [ ] `tests/e2e/uploader-access.sh` covers the two new refusals, still passes, and fails when either new guard is taken out.
- [ ] A user who may edit the image but not upload sees the sentence and no upload buttons, and the same script covers it.
- [ ] A refused or failed upload brings the box back with an alert message and focus on Upload Image, and a successful one returns focus there too, checked in a browser with the keyboard against the code before this round.
- [ ] All of the above holds with no new line in the PHP error log.
