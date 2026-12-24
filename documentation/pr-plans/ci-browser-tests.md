## Goal
Visitors can always open hotspots, and owners can always draw them, because CI does both in a real browser.
Focus of this PR: visitors open hotspots and owners draw them in a real browser — browser tests only, nothing else.

Scope: the tests where only a real browser shows the fault.
- In: visitors open, close and link to hotspots with mouse, touch and keyboard, in Chromium, Firefox and WebKit.
- In: hotspots lie on the picture in tabs, accordions, popups, narrow columns and resized windows.
- In: an accessibility scan, hostile text, and owners drawing, moving, sorting and saving hotspots.
- In: a small set of screenshots of the visitor's page and the edit screen.
- ⏩ Out: the nightly and the release gate.
- Shape: about 8 files under `tests/browser` and its screenshots. No plugin file changes.

Risk: a flaky browser test blocks pull requests. Reverting the merge commit removes them all.
The load-bearing 1%: a hotspot's place is checked against the picture, not only that it exists.

## Definition of Done
- [x] Mouse, touch, Enter and Space each open a hotspot once and close it once.
- [x] Hotspots lie on the picture in every listed container.
- [x] The keyboard alone reaches and names every hotspot and opens its text, and the scan finds no fault on the visitor's image.
- [x] No hostile text or typed image runs a script in the browser.
- [x] An owner can draw, move, delete, sort and save hotspots, and change the picture.
- [x] Screenshots cover the visitor's page and the edit screen, on a desktop and a phone width.
- [x] Each past bug this part covers fails with a clear name on its old code and passes on current code.
- [x] The suite passed 5 times in a row.
- [x] The plugin zip holds none of the new files, and no plugin file changed.
