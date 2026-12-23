import { test, expect, hotspot } from "./strict.mjs";

test("a visitor opens a hotspot and reads its text", async ({ page, site }) => {
  await site.image();
  await page.goto((await site.page()).url);
  await expect(page.getByText("Pick a room to read about it.")).toBeVisible();

  await hotspot(page, "Kitchen").click();

  await expect(page.getByText("Where the bread is made.")).toBeVisible();
  await expect(page.getByText("Pick a room to read about it.")).toBeHidden();
});
