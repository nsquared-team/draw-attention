## Goal
Site owners on WordPress 7.2 keep the HTML they type into a hotspot's Description and the image's Default More Info, however many times they save.

Focus of this PR: the HTML in both fields survives every save — filtering the unslashed value in the two field definitions only, nothing else.

Scope: WordPress adds a backslash before every quote in submitted form data. CMB2, the field library the plugin bundles, runs `wp_kses_post()` on that slashed value for its rich-text and textarea fields. Up to WordPress 7.1, kses removed those backslashes itself, so this never showed. WordPress 7.2 rebuilt `wp_kses()` on its HTML API and dropped that step. Each save now wraps attribute values in `&quot;`, drops `style`, and cuts `https:` from links. In: one sanitizing callback on the hotspot `description` field and on `_da_map_more_info`, the same fix Draw Attention Pro got. It removes the backslashes, filters the HTML with `wp_kses_post()`, and adds them back for `update_post_meta()`, which removes them again. A search of the plugin found no other field or handler that filters slashed HTML. Plus one end-to-end script that saves both fields twice through the edit screen's own request, and one step that runs it in the Tests workflow's end-to-end job. ⏩ Out: repairing content already damaged on customer sites; updating the bundled CMB2, whose latest release still filters the slashed value. Shape: about 10 lines in `public/includes/custom_fields.php`, a test script of about 110 lines, one step in `.github/workflows/tests.yml`, plus this file.
Risk: every save of an image runs the new callback on both fields. On WordPress before 7.2 the stored HTML is the same as before, because kses there removed the same backslashes. Script tags and event attributes are still removed. Undo: revert this PR. The 1%: a hotspot with an empty Description must still save as empty, with no warning.

## Definition of Done
- [x] On WordPress 7.2, a hotspot Description holding `<div class="testcontainer" id="test" style="color:red">Test</div>` keeps exactly that markup after two saves through the edit screen's Update request.
- [x] A second hotspot's `<a href="https://example.com/page">Test link</a>` keeps its full address after two saves, and the image's page links to that address.
- [x] The image's Default More Info keeps the same div markup after two saves.
- [x] A caption shortcode around an image keeps its wrapper, its caption text, and the image's address and width after two saves.
- [x] Script tags and `on…` event attributes are still removed on save.
- [x] A hotspot with an empty Description still saves as empty, with no PHP warning.
- [x] No other field or request handler in the plugin passes slashed HTML to kses, proven by the search that found none.
- [x] `tests/e2e/hotspot-html-save.sh` fails against `master`'s fields on WordPress 7.2 with "hotspot 1 keeps its HTML after save 1", passes on this branch, and runs green in the Tests workflow.
- [x] Saving logs nothing to debug.log through all of the above.
