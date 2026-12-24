import AxeBuilder from "@axe-core/playwright";
import { test, expect, hotspot, moreInfo } from "./strict.mjs";

/** What the scan found inside a part of the page, short enough to read in a log. */
const faults = async (page, part) => {
  // A theme may fade its page in, and half-faded text has less contrast.
  await page.evaluate(() =>
    Promise.all(document.getAnimations().map(({ finished }) => finished)),
  );
  const { violations } = await new AxeBuilder({ page })
    .include(part)
    .withTags(["wcag2a", "wcag2aa", "wcag21a", "wcag21aa", "wcag22aa"])
    .analyze();
  return violations.map(
    ({ id, nodes }) =>
      `${id}: ${nodes.map((node) => `${node.target} ${node.failureSummary}`).join(", ")}`,
  );
};

test("the keyboard alone reaches and names every hotspot, opens its text and leaves", async ({
  page,
  site,
}) => {
  await site.image();
  await page.goto(
    (await site.page('[drawattention]<a href="#">After</a>')).bare,
  );
  await expect(hotspot(page, "Tickets")).toBeVisible();

  for (const title of ["Kitchen", "Garden", "Fountain"]) {
    await page.keyboard.press("Tab");
    await expect(hotspot(page, title)).toBeFocused();
    // The last one's name takes a moment to fade.
    await expect(page.locator(".leaflet-tooltip")).toHaveCount(1);
    await expect(
      page.locator(".leaflet-tooltip"),
      "the name of the focused hotspot",
    ).toHaveText(title);
    await page.keyboard.press("Enter");
    await expect(moreInfo(page).getByRole("heading")).toHaveText(title);
  }
  await page.keyboard.press("Tab");
  await expect(hotspot(page, "Tickets")).toBeFocused();
  await page.keyboard.press("Tab");
  await expect(page.getByRole("link", { name: "After" })).toBeFocused();
  await expect(page.locator(".leaflet-tooltip")).toHaveCount(0);
});

test("a screen reader hears what the picture is and what it is for", async ({
  page,
  site,
}) => {
  await site.image();
  await page.goto((await site.page()).bare);
  await expect(page.locator(".leaflet-image-layer")).toHaveAttribute(
    "alt",
    "Floor plan of the house",
  );
  const drawing = page.getByRole("group", { name: "Floor plan" });
  await expect(drawing).toHaveAccessibleDescription(
    "Pick a room to read about it.",
  );
  // Browsers ignore a description that is not made for drawings.
  expect(
    await drawing.evaluate((svg) => svg.firstChild instanceof SVGDescElement),
    "the description is the drawing's own",
  ).toBe(true);
  // Each hotspot is something with a name, whatever kind of thing it is.
  for (const title of ["Kitchen", "Garden", "Fountain", "Tickets"]) {
    await expect(hotspot(page, title)).toHaveAccessibleName(title);
    await expect(hotspot(page, title)).toHaveAttribute(
      "role",
      /^(?!none$|presentation$)./,
    );
  }
});

test("the scan finds no fault, with a hotspot closed or open", async ({
  page,
  site,
}) => {
  await site.image();
  await page.goto((await site.page()).bare);
  await expect(hotspot(page, "Kitchen")).toBeVisible();
  expect(await faults(page, ".hotspots-container")).toEqual([]);
  await hotspot(page, "Kitchen").click();
  await expect(moreInfo(page)).toContainText("bread");
  expect(await faults(page, ".hotspots-container")).toEqual([]);
});
