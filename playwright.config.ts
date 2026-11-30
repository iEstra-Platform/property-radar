import { defineConfig, devices } from "@playwright/test";
export default defineConfig({
  testDir: "./tests/browser",
  outputDir: "./artifacts/browser",
  use: { baseURL: "http://127.0.0.1:3100", trace: "retain-on-failure" },
  projects: [{ name: "chromium", use: { ...devices["Desktop Chrome"] } }],
  webServer: [
    {
      command: "pnpm --filter @propertyradar/web exec next start --port 3100",
      url: "http://127.0.0.1:3100/health",
      reuseExistingServer: !process.env.CI,
    },
    {
      command: "pnpm --filter @propertyradar/admin exec next start --port 3101",
      url: "http://127.0.0.1:3101/health",
      reuseExistingServer: !process.env.CI,
    },
  ],
});
