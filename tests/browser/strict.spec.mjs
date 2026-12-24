import { test, expect } from "./strict.mjs";

/**
 * The strict setup itself: each kind of trouble must fail a test whose own checks all
 * pass. test.fail() turns that failure into a pass, and a pass into a failure. It comes last,
 * so trouble before it, such as a site that is down, still fails.
 */
const plant = (page, body) =>
  page.route("**/planted", (route) =>
    route.fulfill({ contentType: "text/html", body }),
  );

test("a script error fails a test", async ({ page, problems }) => {
  await plant(page, "<script>notDefinedAnywhere()</script>");
  await page.goto("/planted");
  await expect.poll(() => problems.join()).toContain("notDefinedAnywhere");
  test.fail();
});

test("a logged error fails a test", async ({ page, problems }) => {
  await plant(page, "<script>console.error('planted')</script>");
  await page.goto("/planted");
  await expect.poll(() => problems.join()).toBe("console error: planted");
  test.fail();
});

test("a missing plugin file fails a test", async ({ page, problems }) => {
  await plant(
    page,
    '<img src="/wp-content/plugins/draw-attention/missing.png">',
  );
  await page.goto("/planted");
  await expect.poll(() => problems.join()).toContain("HTTP 404");
  test.fail();
});

test("a PHP warning from the plugin fails a test", async ({
  page,
  site,
  problems,
}) => {
  await site.image();
  await page.goto((await site.page()).bare + "&da_warning=1");
  await expect(page.locator(".leaflet-image-layer")).toBeVisible();
  // Nothing is wrong in the browser, so only the PHP warning can fail this one.
  expect(problems).toEqual([]);
  test.fail();
});

test("a page with none of them passes", async ({ page }) => {
  await plant(page, "<p>Fine</p>");
  await page.goto("/planted");
  await expect(page.getByText("Fine")).toBeVisible();
});
