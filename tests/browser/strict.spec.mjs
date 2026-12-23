import { test, expect } from "./strict.mjs";

/**
 * The strict setup itself: each kind of trouble must fail a test whose own checks all
 * pass. test.fail() turns that failure into a pass, and a pass into a failure.
 */
const plant = (page, body) =>
  page.route("**/planted", (route) =>
    route.fulfill({ contentType: "text/html", body }),
  );

test("a script error fails a test", async ({ page }) => {
  test.fail();
  await plant(page, "<script>notDefinedAnywhere()</script>");
  await page.goto("/planted");
});

test("a logged error fails a test", async ({ page }) => {
  test.fail();
  await plant(page, "<script>console.error('planted')</script>");
  await page.goto("/planted");
});

test("a missing plugin file fails a test", async ({ page }) => {
  test.fail();
  await plant(
    page,
    '<img src="/wp-content/plugins/draw-attention/missing.png">',
  );
  await page.goto("/planted");
  await page.waitForLoadState("networkidle");
});

test("a PHP warning from the plugin fails a test", async ({ page, site }) => {
  test.fail();
  await site.image();
  await page.goto((await site.page()).bare + "&da_warning=1");
});

test("a page with none of them passes", async ({ page }) => {
  await plant(page, "<p>Fine</p>");
  await page.goto("/planted");
  await expect(page.getByText("Fine")).toBeVisible();
});
