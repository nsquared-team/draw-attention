import { test, expect, hotspot, moreInfo, expectInPlace } from "./strict.mjs";

/**
 * The boxes themes and page builders put an image in. Each is a page around the
 * shortcode, and what the visitor does to see it.
 */
const show = (selector) => (page) =>
  page.evaluate(
    (box) => (document.querySelector(box).style.display = "block"),
    selector,
  );
const BOXES = {
  "the page itself": { html: "[drawattention]" },
  "a hidden tab": {
    html: '<div id="tab" style="display:none">[drawattention]</div>',
    see: show("#tab"),
  },
  "a hidden tab inside a hidden tab": {
    html: '<div id="outer" style="display:none"><div id="tab" style="display:none">[drawattention]</div></div>',
    see: async (page) => {
      await show("#outer")(page);
      await show("#tab")(page);
    },
  },
  "a closed accordion": {
    html: "<details><summary>Our house</summary>[drawattention]</details>",
    see: (page) => page.getByText("Our house").click(),
  },
  "a popup": {
    html: '<dialog style="width:700px">[drawattention]</dialog>',
    see: (page) =>
      page.evaluate(() => document.querySelector("dialog").showModal()),
  },
  "a narrow column": {
    html: '<div style="width:280px;float:right">[drawattention]</div>',
  },
  "a flex row": {
    html: '<div style="display:flex"><p>Beside</p><div style="flex:1">[drawattention]</div></div>',
  },
  "a page read from right to left": {
    html: '<div dir="rtl">[drawattention]</div>',
  },
};
for (const [name, { html, see }] of Object.entries(BOXES)) {
  test(`hotspots lie on the picture in ${name}`, async ({ page, site }) => {
    await site.image();
    await page.goto((await site.page(html)).bare);
    await page.waitForFunction(() =>
      document.querySelector(".hotspots-container.loaded"),
    );
    await see?.(page);
    await expectInPlace(page);
    await hotspot(page, "Garden").click();
    await expect(moreInfo(page)).toContainText("Open in summer.");
  });
}

test("hotspots follow the picture when the window changes size", async ({
  page,
  site,
}) => {
  await site.image();
  await page.goto((await site.page()).bare);
  for (const width of [1280, 500, 900]) {
    await page.setViewportSize({ width, height: 700 });
    await expectInPlace(page);
  }
});

test("Elementor's popup shows the picture once", async ({ page, site }) => {
  await site.image();
  await page.goto((await site.page()).bare);
  await expect(hotspot(page, "Kitchen")).toBeVisible();
  // Drawn a second time first, or a count of one would prove nothing.
  await page.evaluate(
    () =>
      new Promise((drawnTwice) => {
        const count = () =>
          document.querySelectorAll(".hotspots-map-container").length;
        new MutationObserver(() => count() === 2 && drawnTwice()).observe(
          document.body,
          { childList: true, subtree: true },
        );
        window.jQuery(document).trigger("elementor/popup/show");
      }),
  );
  await expect(page.locator(".hotspots-map-container")).toHaveCount(1);
  await expectInPlace(page);
});

test("our image keeps working when another plugin brings its own Leaflet", async ({
  page,
  site,
}) => {
  await site.image();
  // Beside a real map plugin its own Leaflet is on the page, so no stand-in is needed.
  const real = Boolean(process.env.BESIDE_CONTENT);
  if (!real) {
    // Theirs loads after ours, and before our picture has arrived and is drawn on.
    await page.addInitScript(() =>
      document.addEventListener(
        "DOMContentLoaded",
        () => (window.L = { version: "theirs" }),
        { capture: true },
      ),
    );
  }
  await page.goto((await site.page()).bare);
  await expectInPlace(page);
  expect(await page.evaluate(() => window.L?.version)).toEqual(
    real ? expect.any(String) : "theirs",
  );
  await hotspot(page, "Kitchen").click();
  await expect(moreInfo(page)).toContainText("bread");
});

test("a long word in a title stays inside its box", async ({ page, site }) => {
  const word = "Donaudampfschifffahrtsgesellschaftskapitänsmützenabzeichen";
  await site.image({
    meta: {
      _da_hotspots: [
        {
          title: word,
          description: "Long",
          shape: "circle",
          coordinates: "400,300,100",
          action: "",
        },
      ],
    },
  });
  await page.setViewportSize({ width: 900, height: 700 });
  await page.goto((await site.page()).bare);
  // Many themes leave long words whole. The sample site's own theme breaks them.
  await page.addStyleTag({ content: "h2 { overflow-wrap: normal; }" });
  await hotspot(page, word).click();
  const cut = await moreInfo(page)
    .getByRole("heading")
    .evaluate((heading) => heading.scrollWidth - heading.clientWidth);
  expect(cut, "pixels of the title cut off").toBeLessThanOrEqual(0);
});
