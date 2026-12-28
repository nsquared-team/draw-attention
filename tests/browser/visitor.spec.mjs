import { test, expect, hotspot, moreInfo, expectInPlace } from "./strict.mjs";

/** Counts how often a hotspot opens and closes, however it is asked to. */
const countChanges = (page) =>
  page.evaluate(() => {
    window.daChanges = [];
    window
      .jQuery(document)
      .on("active.responsilight inactive.responsilight", (e) =>
        window.daChanges.push(e.type),
      );
  });
const changes = (page) => page.evaluate(() => window.daChanges);

const open = async (page, site, change) => {
  const image = await site.image(change);
  const { url } = await site.page();
  await page.goto(url);
  await expect(hotspot(page, "Tickets")).toBeVisible();
  return { ...image, url };
};

const TEXTS = {
  Kitchen: "Where the bread is made.",
  Garden: "Open in summer.",
  Fountain: "Built in 1901.",
};

test("each shape lies on its part of the picture and opens its own text", async ({
  page,
  site,
}) => {
  await open(page, site);
  await expectInPlace(page);
  await expect(moreInfo(page)).toContainText("Pick a room");
  for (const [title, text] of Object.entries(TEXTS)) {
    await hotspot(page, title).click();
    await expect(moreInfo(page)).toHaveCount(1);
    await expect(moreInfo(page).getByRole("heading")).toHaveText(title);
    await expect(moreInfo(page)).toContainText(text);
  }
});

const WAYS = {
  click: (spot) => spot.click(),
  tap: (spot) => spot.tap(),
  Enter: (spot) => spot.press("Enter"),
  Space: (spot) => spot.press("Space"),
};
for (const [way, act] of Object.entries(WAYS)) {
  test.describe(way, () => {
    test.use({ hasTouch: way === "tap" });

    test(`${way} opens a hotspot once, and closes it once`, async ({
      page,
      site,
    }) => {
      await open(page, site);
      await countChanges(page);
      const kitchen = hotspot(page, "Kitchen");

      await act(kitchen);
      await expect(moreInfo(page)).toContainText(TEXTS.Kitchen);
      await expect(kitchen).toHaveClass(/hotspot-active/);
      expect(await changes(page)).toEqual(["active"]);

      await act(kitchen);
      await expect(moreInfo(page)).toContainText("Pick a room");
      await expect(kitchen).not.toHaveClass(/hotspot-active/);
      expect(await changes(page)).toEqual(["active", "inactive"]);
    });
  });
}

test("a link to a hotspot opens the right one the first time", async ({
  page,
  site,
}) => {
  const { id } = await site.image();
  const { url } = await site.page(
    `[drawattention]<p><a href="#hotspot-hotspot-${id}-2">See the fountain</a></p>`,
  );
  await page.goto(`${url}#hotspot-hotspot-${id}-1`);
  await expect(moreInfo(page)).toContainText(TEXTS.Garden);

  await page.getByRole("link", { name: "See the fountain" }).click();
  await expect(moreInfo(page)).toContainText(TEXTS.Fountain);
  await expect(hotspot(page, "Garden")).not.toHaveClass(/hotspot-active/);
});

test("a second link to an open hotspot leaves it open", async ({
  page,
  site,
}) => {
  const { id, url } = await open(page, site);
  await hotspot(page, "Garden").click();
  await countChanges(page);
  await page.evaluate(
    (spot) => (window.location.hash = spot),
    `hotspot-hotspot-${id}-1`,
  );
  await page.waitForURL(`${url}#hotspot-hotspot-${id}-1`);
  // The page reacts to the address in a task of its own, before the next one it is given.
  await page.evaluate(() => new Promise((done) => setTimeout(done)));
  await expect(moreInfo(page)).toContainText(TEXTS.Garden);
  expect(await changes(page)).toEqual([]);
});

test("a hotspot can lead to another place, here or in a new window", async ({
  page,
  site,
  context,
  isMobile,
}) => {
  await context.route("**/elsewhere*", (route) =>
    route.fulfill({
      contentType: "text/html",
      body: "<h1>Elsewhere</h1>",
    }),
  );
  const link = (title, left, change) => ({
    title,
    shape: "polygon",
    coordinates: `${left},100,${left + 150},100,${left + 150},250,${left},250`,
    action: "url",
    ...change,
  });
  await site.image({
    meta: {
      _da_hotspots: [
        link("On this page", 50, { "action-url-url": "#tickets" }),
        link("New window", 300, {
          "action-url-url": "/elsewhere?a=1&b=2",
          "action-url-open-in-window": "on",
        }),
        link("Same window", 550, { "action-url-url": "/elsewhere?c=3" }),
      ],
    },
  });
  const { url } = await site.page(
    '[drawattention]<div style="height:2000px"></div><h2 id="tickets">Buy tickets</h2><div style="height:2000px"></div>',
  );
  await page.goto(url);

  // Safari on a phone blocks windows a script opens, so the plugin uses the same one there.
  const opened = isMobile ? page : page.waitForEvent("popup");
  await hotspot(page, "New window").click();
  await expect(await opened).toHaveURL(/\/elsewhere\?a=1&b=2$/);
  if (isMobile) {
    await page.goto(url);
  }

  await hotspot(page, "On this page").click();
  await expect(page.getByText("Buy tickets")).toBeInViewport();
  await expect(page).toHaveURL(/#tickets$/);

  await hotspot(page, "Same window").click();
  await expect(page).toHaveURL(/\/elsewhere\?c=3$/);
});

test("a hotspot shows on a phone's narrow screen", async ({ page, site }) => {
  await page.setViewportSize({ width: 360, height: 640 });
  await open(page, site);
  await expectInPlace(page);
  await hotspot(page, "Fountain").click();
  await expect(moreInfo(page)).toContainText(TEXTS.Fountain);
});
