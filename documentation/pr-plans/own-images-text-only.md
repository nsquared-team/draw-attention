## Goal
Site owners stop having a post a contributor wrote run code in the browser of whoever views it, through Draw Attention's script taking an image typed into that post for one of its own.

Focus of this PR: the cross-site scripting Patchstack reported against 2.1.12 — nothing else.

Scope: `public/assets/js/public.js` set up every `img.hotspots-image` on a page, including one a contributor typed into a post with made-up data in its attributes, and then read some of that data as HTML: the image title and description (the line Patchstack named), the image's `data-id`, a hotspot's link and title, the address box an administrator gets on right-click, and the `?da_debug=1` error box. In: the script sets up only the images the plugin printed. Each one now carries a `script.hotspots-data` tag, which WordPress strips from what users without `unfiltered_html` save. A page with no such tag, such as one a cache kept from before the update, has every image set up as before. And every value is read as text: the map container is built as an element, a hotspot's link is only ever looked up as an `#id`, and tooltips, the address box and the error box get text. The SVG takes its name on `aria-label` and its description in an SVG-namespace `<desc>`, as Pro has done since 3.1.11. The templates escape every attribute they print, as Patchstack also asked. Plus one end-to-end script and its CI step. ⏩ Out: Draw Attention Pro, whose script still has every one of these problems apart from the title and description; the existing warnings the shortcode logs for an image saved without its border settings. Shape: about 60 lines in `public.js`, about 25 in the two templates, one test script and one CI step, plus this file.
Risk: every image's setup on the front end goes through this script. A page a cache kept from before the update has no marker, so its images are set up as before, with the values now read as text. A hotspot title that holds entity-encoded markup now shows that markup as text in its tooltip instead of rendering it. Screen readers now hear the image's title as its name; before, the name pointed at an element SVG ignores, so they heard none. Undo: revert this PR. The 1%: a normal image must look and behave exactly as before — hotspots, info box, tooltips, links and keyboard.

## Definition of Done
- [x] On a post that types in images carrying Patchstack's payload and five other ways in, none runs on this branch in Chrome, Firefox and WebKit, while every one runs on master.
- [x] A hotspot title holding entity-encoded markup shows it as text in its tooltip on this branch, where master runs it.
- [x] The same holds on a page whose HTML lacks the marker, as a page cached before the update does, and its real image still works.
- [x] With the shortcode inside bold, italic or link text, which the browser repeats inside the image's box, the image is set up and works as on master in Chrome, Firefox and WebKit, and images typed into that same text still run nothing.
- [x] A real image's attributes decode to the same values as on master, and its hotspots, info box, tooltips, `#id` link, admin address box and keyboard behave as on master.
- [x] Chrome's accessibility tree names the image after its title and describes it with its description.
- [x] `tests/e2e/image-markup.sh` assertions pass on this branch's output and fail on master's, checked locally with the same data.
- [x] `tests/e2e/image-markup.sh` passes in CI's end-to-end job.
- [x] No new line in the PHP error log from the change.
