import { readFileSync } from "node:fs";
import { test, expect, hotspot, moreInfo } from "./strict.mjs";

/** The shared hostile values, which all set window.daHacked when a browser runs them. */
const { hostile } = JSON.parse(
  readFileSync(new URL("../values/awkward.json", import.meta.url)),
);

/** What is left of them in a title once WordPress has stripped the tags on saving. */
const TITLES = Object.values(hostile).filter(
  (value) => !/<[a-z/]/i.test(value),
);

const expectNothingRan = async (page) => {
  // An image that fails to load runs its script a moment later. The hostile ones all ask
  // for "x", so once ours has failed theirs have too.
  await page.evaluate(
    () =>
      new Promise((failed) =>
        Object.assign(new Image(), { onerror: failed, src: "x" }),
      ),
  );
  expect(
    await page.evaluate(() => window.daHacked),
    "a script typed by a user ran",
  ).toBeUndefined();
};

const pointAtEverything = async (page) => {
  for (const spot of await page.locator("path.leaflet-interactive").all()) {
    await spot.hover();
    await spot.focus();
    await spot.press("Enter");
  }
};

test("hostile titles and links stay text", async ({ page, site }) => {
  const spots = TITLES.map((title, i) => ({
    title,
    description: "Fine",
    shape: "polygon",
    coordinates: `${i * 80},10,${i * 80 + 60},10,${i * 80 + 60},90,${i * 80},90`,
    action: "",
  }));
  // A link shows its title in a tooltip of its own.
  spots.push({
    title: hostile["encoded tag"],
    shape: "circle",
    coordinates: "150,400,80",
    action: "url",
    "action-url-url": "#nowhere",
  });
  spots.push({
    title: "Link",
    shape: "circle",
    coordinates: "400,400,80",
    action: "url",
    "action-url-url": hostile["javascript address"],
  });
  await site.image({
    post: { post_title: hostile["encoded tag"] },
    meta: { _da_hotspots: spots, _da_map_more_info: hostile["encoded tag"] },
  });
  await page.goto((await site.page()).bare);
  await expect(page.locator("path.leaflet-interactive")).toHaveCount(
    spots.length,
  );
  await pointAtEverything(page);
  await expect(moreInfo(page).getByRole("heading")).toHaveText(TITLES.at(-1));
  // Before the click, because following a link may load the page anew.
  await expectNothingRan(page);
  await hotspot(page, "Link").click();
  await expectNothingRan(page);
});

test("a hostile address in a link to a hotspot finds nothing", async ({
  page,
  site,
}) => {
  await site.image();
  const { bare } = await site.page();
  await page.goto(`${bare}#${hostile["image error"]}`);
  await expect(hotspot(page, "Kitchen")).toBeVisible();
  await page.evaluate(
    (address) => (window.location.hash = address),
    hostile["script tag"],
  );
  await expectNothingRan(page);
});

/** An image a contributor types by hand, holding everything our script reads from one. */
const typedImage = (value) => {
  const typed = value
    .replace(/&/g, "&amp;")
    .replace(/"/g, "&quot;")
    .replace(/</g, "&lt;");
  return `<div class="hotspots-container layout-left event-click" data-layout="left" data-trigger="click">
<div class="hotspots-image-container"><img class="hotspots-image" src="/wp-includes/images/media/default.png" alt="${typed}"
usemap="#hotspots-image-9" data-id="9" data-image-title="${typed}" data-image-description="${typed}"></div>
<map name="hotspots-image-9"><area shape="poly" coords="0,0,40,0,40,40,0,40" href="${typed}" title="${typed}" data-action="${typed}"></map>
<div class="hotspots-placeholder"><div class="hotspot-initial">Typed</div></div></div>`;
};
for (const [name, value] of Object.entries(hostile)) {
  test(`an image typed by a contributor runs nothing: ${name}`, async ({
    page,
    site,
  }) => {
    await site.image();
    const { bare } = await site.page(
      `${typedImage(value)}\n[drawattention]`,
      "contributor",
    );
    await page.goto(bare);
    await expect(hotspot(page, "Kitchen")).toBeVisible();
    await expect(
      page.locator(".hotspots-map-container"),
      "our script took over the typed image",
    ).toHaveCount(1);
    await pointAtEverything(page);
    await expectNothingRan(page);
  });
}
