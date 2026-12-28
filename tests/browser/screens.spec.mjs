import { test, expect, hotspot, moreInfo } from "./strict.mjs";

/**
 * What a visitor and an owner see, on a desktop and on a phone. A small change of
 * color, size or place fails, so a wanted one comes with new pictures in the same PR.
 */
const WIDTHS = { desktop: 1280, phone: 390 };

test.use({ reducedMotion: "reduce" });
const SAME = { threshold: 0.05 };

for (const [name, width] of Object.entries(WIDTHS)) {
  test(`the visitor's image looks the same on a ${name}`, async ({
    page,
    site,
  }) => {
    await page.setViewportSize({ width, height: 900 });
    await site.image();
    await page.goto((await site.page()).bare);
    const image = page.locator(".hotspots-container");
    await expect(hotspot(page, "Kitchen")).toBeVisible();
    await expect(image).toHaveScreenshot(`visitor-closed-${name}.png`, SAME);
    await hotspot(page, "Kitchen").click();
    await expect(moreInfo(page)).toContainText("bread");
    await page.mouse.move(0, 0);
    await expect(image).toHaveScreenshot(`visitor-open-${name}.png`, SAME);
  });

  test(`the edit screen looks the same on a ${name}`, async ({
    page,
    site,
    openAsAdmin,
  }) => {
    await page.setViewportSize({ width, height: 900 });
    await openAsAdmin((await site.image()).edit);
    const area = page
      .locator("#_da_hotspots_repeat > .cmb-repeatable-grouping")
      .first();
    await area.locator(".cmb-group-title").click();
    await expect(area.locator("path.leaflet-interactive")).toBeVisible();
    await expect(
      area.frameLocator("iframe[id$=_description_ifr]").locator("body"),
    ).toContainText("bread");
    await expect(area).toHaveScreenshot(`editor-area-${name}.png`, SAME);
    await expect(page.locator("#highlight_styling_metabox")).toHaveScreenshot(
      `editor-highlight-${name}.png`,
      SAME,
    );
    await expect(page.locator("#moreinfo_metabox")).toHaveScreenshot(
      `editor-more-info-${name}.png`,
      SAME,
    );
  });
}
