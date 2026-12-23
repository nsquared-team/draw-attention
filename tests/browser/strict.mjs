import { test as base, expect } from "@playwright/test";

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
        page: (content = "[drawattention]") => ask("page", { content }),
        meta: (id) => ask("meta", { id }),
      });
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
      const isOurs = (url) => url.includes("/plugins/draw-attention/");
      context.on("weberror", (e) =>
        problems.push(`script error: ${e.error().message}`),
      );
      context.on("console", (message) => {
        // A missing file is reported below, with its address.
        if (
          message.type() === "error" &&
          !message.text().startsWith("Failed to load resource")
        ) {
          problems.push(`console error: ${message.text()}`);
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
