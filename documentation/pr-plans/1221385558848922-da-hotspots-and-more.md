## Goal
A visitor who uses a keyboard or a screen reader can open each hotspot on a Draw Attention image, hear what it is and whether it is open, and reach the More Info it reveals.

Focus of this PR: keyboard and screen reader visitors can use every hotspot — hotspot roles, states, focus and detail image alt only, nothing else.

Scope: Every hotspot is drawn as an SVG shape that the plugin's script marks as a list item, so a screen reader hears "list item" with no hint that it can be pressed or that anything opened. After Enter or Space the More Info changes in another part of the page, but focus stays on the hotspot and nothing is announced. In: the script gives each More Info hotspot the button role, its title as name, `aria-expanded` and `aria-controls`, and a URL hotspot the link role. When a visitor opens a hotspot with Enter or Space, focus moves into the More Info it revealed, and Escape there returns focus to the hotspot. A mouse click still opens it without moving focus. The two detail images printed from a bare URL get an alt attribute, taken from the attachment's alt text when the URL belongs to one. A browser test, run in the Tests workflow's end-to-end job, checks all of it. Space already opens a hotspot on a site with only this plugin active, so the Space handling is unchanged. ⏩ Out: offering the lightbox layout in the free plugin or a filter for the layout; an alt field next to the detail image; images an editor puts in a description; the tooltip and lightbox layouts, which keep their own dialog handling. Shape: about 60 lines in `public/assets/js/public.js`, about 10 in `public/views/shortcode_template.php`, a test script of about 150 lines, one workflow step, one pinned dev dependency, plus this file.

Risk: every More Info and URL hotspot on every site changes role, so a site's own accessibility script that sets roles keeps working but is no longer needed. Undo: revert this PR. The 1%: focus must move only on a key press, because moving it on a click would scroll the page under a mouse user.

## Definition of Done
- [x] Enter on a focused More Info hotspot shows its More Info and moves focus into it.
- [x] Space does the same, and the page does not scroll.
- [x] Escape inside the revealed More Info returns focus to the hotspot.
- [x] A mouse click opens the More Info without moving focus.
- [x] A More Info hotspot has the button role, its title as name, `aria-expanded="false"` and `aria-controls` naming the More Info area.
- [x] Opening a hotspot sets it to `aria-expanded="true"` and every other hotspot of that image to false, and closing it sets it back to false.
- [x] A URL hotspot has the link role, and no hotspot keeps the list item role.
- [x] Both detail images printed from a bare URL carry an alt attribute: the attachment's alt text when the URL maps to one, else empty.
- [x] A browser test seeds an image with More Info and URL hotspots on a page, checks every item above, and runs in the Tests workflow.
- [x] The test goes red with the script change reverted, and red with the template change reverted.
- [x] The test fails when the page shows no hotspot.
- [x] Playwright is pinned to an exact version with no known advisories, and CI installs it before the test.
- [x] The test closes the browser on every exit path.
- [x] A search of the plugin finds no other shape given the list item role and no other detail image printed without alt.
- [x] A focused hotspot shows a visible focus ring.
- [x] A hotspot with no title is announced by its position, such as "Hotspot 4", in a translatable string; the keyboard test fails without it.
