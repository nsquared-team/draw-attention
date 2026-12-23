import { test, expect, hotspot, moreInfo } from "./strict.mjs";

test("a visitor opens a hotspot and reads its text", async ({ page, site }) => {
  await site.image();
  await page.goto((await site.page()).url);
  await expect(moreInfo(page)).toContainText("Pick a room");

  await hotspot(page, "Kitchen").click();

  await expect(moreInfo(page)).toContainText("Where the bread is made.");
  await expect(moreInfo(page)).not.toContainText("Pick a room");
});
