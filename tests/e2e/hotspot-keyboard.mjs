// Drives a page that hotspot-keyboard.sh seeded, in Chromium, the way a keyboard
// user does. Usage: node tests/e2e/hotspot-keyboard.mjs <page-url>
import { chromium } from "playwright";

const pageUrl = process.argv[2];
const failures = [];
const check = (ok, what) => {
  if (!ok) failures.push(what);
};

const browser = await chromium.launch();
try {
  const page = await browser.newPage();
  await page.goto(pageUrl);
  // A page with no hotspot must fail, never pass with nothing checked.
  await page.waitForSelector("path.leaflet-interactive", { timeout: 15000 });

  const spot = (name) =>
    page.locator(`path.leaflet-interactive[aria-label="${name}"]`);
  const attr = (name, a) => spot(name).getAttribute(a);
  const shown = () =>
    page.evaluate(
      () =>
        document
          .querySelector(".hotspots-placeholder > .visible .hotspot-title")
          ?.textContent.trim() ?? "",
    );
  const focused = () =>
    page.evaluate(() => {
      const el = document.activeElement;
      return (
        el.getAttribute("aria-label") ||
        el
          .closest(".hotspot-info")
          ?.querySelector(".hotspot-title")
          ?.textContent.trim() ||
        el.tagName
      );
    });

  // Roles and names
  check(
    (await spot("Hotspot 4").count()) === 1,
    "an untitled hotspot has no name",
  );
  check(
    (await attr("Alpha spot", "role")) === "button",
    "a More Info hotspot is not a button",
  );
  check(
    (await attr("Gamma link", "role")) === "link",
    "a URL hotspot is not a link",
  );
  check(
    (await attr("Gamma link", "aria-expanded")) === null,
    "a URL hotspot claims an open state",
  );
  check(
    (await page.locator('[role="listitem"]').count()) === 0,
    "a hotspot is still a list item",
  );
  check(
    (await attr("Alpha spot", "aria-expanded")) === "false",
    "a closed hotspot does not say it is collapsed",
  );
  const controls = await attr("Alpha spot", "aria-controls");
  check(
    !!controls && (await page.locator(`[id="${controls}"]`).count()) === 1,
    "aria-controls does not name the More Info area",
  );

  // A visible focus ring
  await spot("Alpha spot").focus();
  const outline = await spot("Alpha spot").evaluate(
    (el) => getComputedStyle(el).outlineStyle,
  );
  check(outline !== "none", "a focused hotspot shows no focus ring");

  // Enter opens it and moves focus into what it revealed
  await page.keyboard.press("Enter");
  check(
    (await shown()) === "Alpha spot",
    "Enter did not show the hotspot's More Info",
  );
  check(
    (await attr("Alpha spot", "aria-expanded")) === "true",
    "an open hotspot does not say it is expanded",
  );
  check(
    (await focused()) === "Alpha spot",
    "focus did not move into the revealed More Info",
  );
  check(
    await page.evaluate(
      () => !!document.activeElement.closest(".hotspot-info"),
    ),
    "focus is not inside the revealed More Info",
  );

  // Escape returns focus to the hotspot
  await page.keyboard.press("Escape");
  check(
    await spot("Alpha spot").evaluate((el) => el === document.activeElement),
    "Escape did not return focus to the hotspot",
  );

  // Space opens another one without scrolling, and the first collapses
  // A page taller than the window, so a Space that scrolls would show
  await page.evaluate(() => (document.body.style.minHeight = "300vh"));
  await spot("Beta spot").focus();
  const scrollBefore = await page.evaluate(() => window.scrollY);
  await page.keyboard.press("Space");
  check(
    (await shown()) === "Beta spot",
    "Space did not show the hotspot's More Info",
  );
  check(
    (await page.evaluate(() => window.scrollY)) === scrollBefore,
    "Space scrolled the page",
  );
  check(
    (await attr("Beta spot", "aria-expanded")) === "true",
    "Space did not mark the hotspot expanded",
  );
  check(
    (await attr("Alpha spot", "aria-expanded")) === "false",
    "the hotspot opened before still says it is expanded",
  );

  // Pressing the open hotspot again closes it
  await spot("Beta spot").focus();
  await page.keyboard.press("Enter");
  check(
    (await attr("Beta spot", "aria-expanded")) === "false",
    "closing a hotspot leaves it marked expanded",
  );

  // A mouse click opens it and leaves focus where it was
  await page.locator("body").focus();
  await spot("Alpha spot").click({ force: true });
  check(
    (await shown()) === "Alpha spot",
    "a click did not show the hotspot's More Info",
  );
  check(
    await page.evaluate(() => !document.activeElement.closest(".hotspot-info")),
    "a click moved focus into the More Info",
  );
} finally {
  await browser.close();
}

if (failures.length) {
  console.error("FAIL:\n - " + failures.join("\n - "));
  process.exit(1);
}
console.log("ok: keyboard, roles and states");
