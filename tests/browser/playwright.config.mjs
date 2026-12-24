import { defineConfig, devices } from "@playwright/test";

export default defineConfig({
  testDir: ".",
  outputDir: "../build/browser-results",
  snapshotPathTemplate: "{testDir}/screenshots/{arg}{ext}",
  // Every test rebuilds the one sample site, because the free shortcode always shows
  // the newest image. CI runs browsers side by side on sites of their own instead.
  workers: 1,
  fullyParallel: false,
  retries: 0,
  forbidOnly: !!process.env.CI,
  timeout: 30_000,
  expect: { timeout: 7_000 },
  reporter: [
    ["list"],
    ["junit", { outputFile: "../build/browser.xml" }],
    ["html", { outputFolder: "../build/browser-report", open: "never" }],
  ],
  use: {
    baseURL: process.env.SITE_URL || "http://localhost:8888",
    trace: "retain-on-failure",
    screenshot: "only-on-failure",
  },
  projects: [
    { name: "chromium", use: devices["Desktop Chrome"] },
    // The visitor's page also runs in the other engines. Everything else is Chromium only.
    {
      name: "firefox",
      testMatch: /visitor.*\.spec\.mjs/,
      use: devices["Desktop Firefox"],
    },
    {
      name: "webkit",
      testMatch: /visitor.*\.spec\.mjs/,
      use: devices["iPhone 15"],
    },
  ],
});
