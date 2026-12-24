import { test as base, expect } from "@playwright/test";

/** What WordPress and the browsers themselves say on any site, with or without us. */
const NOT_OURS = [
  // A failed request that counts is reported by its address instead.
  /^Failed to load resource/,
  // WordPress's text editor still uses an event that Chromium retires.
  /unload is not allowed in this document/,
  // Pages that fade into each other, left before the fade ended.
  /ViewTransition/,
  // Safari fetches the next page early on secure sites only.
  /Prefetch request denied/,
];

/**
 * The one way every browser test starts.
 *
 * A test fails when the page throws a script error, logs one, misses one of the plugin's
 * files, or makes the plugin raise a PHP message, even if everything it checked passed.
 */
export const test = base.extend({
  /** Builds the sample site: site.image(), site.page(), site.meta(). */
  site: [
    async ({ request }, use) => {
      const ask = async (route, data = {}) => {
        const answer = await request.post(`/?rest_route=/da-test/v1/${route}`, {
          data,
        });
        expect(answer.ok(), `the test site answers "${route}"`).toBe(true);
        return answer.json();
      };
      await ask("reset");
      await use({
        image: (change = {}) => ask("image", change),
        page: (content = "[drawattention]", by = "") =>
          ask("page", {
            content: content + (process.env.BESIDE_CONTENT ?? ""),
            by,
          }),
        meta: (id) => ask("meta", { id }),
      });
      if (process.env.BESIDE_CONTENT) {
        expect(
          await ask("beside", { content: process.env.BESIDE_CONTENT }),
          "the other plugin draws its part of the page",
        ).toBe(true);
      }
      expect(
        await ask("messages"),
        "PHP messages caused by the plugin",
      ).toEqual([]);
    },
    { auto: true },
  ],

  /** Everything that went wrong in any tab of the test. */
  problems: [
    async ({ context }, use) => {
      const problems = [];
      // The plugin's files, the pictures, and what the edit screen sends.
      const isOurs = (url) =>
        /\/plugins\/draw-attention\/|\/uploads\/|admin-ajax\.php/.test(url);
      context.on("weberror", (e) => {
        const { message } = e.error();
        if (!NOT_OURS.some((known) => known.test(message))) {
          problems.push(`script error: ${message}`);
        }
      });
      context.on("console", (message) => {
        const text = message.text();
        if (
          message.type() === "error" &&
          !NOT_OURS.some((known) => known.test(text))
        ) {
          problems.push(`console error: ${text}`);
        }
      });
      context.on("response", (response) => {
        if (response.status() >= 400 && isOurs(response.url())) {
          problems.push(`HTTP ${response.status()}: ${response.url()}`);
        }
      });
      context.on("requestfailed", (request) => {
        // Leaving a page cancels what it was still loading.
        const reason = request.failure()?.errorText ?? "";
        if (isOurs(request.url()) && !/abort|cancel/i.test(reason)) {
          problems.push(`${reason}: ${request.url()}`);
        }
      });
      await use(problems);
      expect(problems, "problems in the browser").toEqual([]);
    },
    { auto: true },
  ],

  /** Log in as an administrator and open an address. */
  openAsAdmin: async ({ page }, use) => {
    await use((address) =>
      page.goto(`/?da_login=admin&to=${encodeURIComponent(address)}`),
    );
  },
});

export { expect };

/** The hotspot with this title, once it is drawn. */
export const hotspot = (scope, title) =>
  scope.locator(`path.leaflet-interactive[aria-label="${title}"]`);

/** The text the More Info box shows now: a hotspot's, or the default text. */
export const moreInfo = (scope) =>
  scope.locator(".hotspots-placeholder > .visible");

/** The sample hotspots with their place on the 800 by 600 picture: left, top, width, height. */
export const PLACES = {
  Kitchen: [100, 100, 150, 150],
  Garden: [350, 100, 150, 150],
  Fountain: [575, 100, 150, 150],
  Tickets: [100, 350, 150, 150],
};

/** Every hotspot lies on its own part of the picture, whatever size the picture has now. */
export const expectInPlace = async (scope) => {
  const drift = async () => {
    const picture = await scope
      .locator(".leaflet-image-layer")
      .first()
      .boundingBox();
    if (!picture || picture.width < 50) {
      return "the picture does not show";
    }
    // Leaflet shows its own copy of the picture. The page lays out the real one under it.
    const real = await scope
      .locator("img.hotspots-image")
      .first()
      .boundingBox();
    const apart = Math.max(
      ...["x", "y", "width", "height"].map((side) =>
        Math.abs(picture[side] - real[side]),
      ),
    );
    if (apart > 3) {
      return `the picture is ${apart.toFixed(0)} pixels from its place on the page`;
    }
    const scale = picture.width / 800;
    for (const [title, [left, top, width, height]] of Object.entries(PLACES)) {
      const box = await hotspot(scope, title).first().boundingBox();
      // Compared by its middle, because Firefox counts the line around a shape as part of it.
      const off = box
        ? Math.max(
            Math.abs(
              box.x + box.width / 2 - picture.x - (left + width / 2) * scale,
            ),
            Math.abs(
              box.y + box.height / 2 - picture.y - (top + height / 2) * scale,
            ),
            Math.abs(box.width - width * scale) / 2,
            Math.abs(box.height - height * scale) / 2,
          )
        : Infinity;
      if (off > 3) {
        return `${title} is ${off.toFixed(0)} pixels off`;
      }
    }
    return "in place";
  };
  await expect.poll(drift, "hotspots on the picture").toBe("in place");
};
