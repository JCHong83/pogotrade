import { defineConfig, devices } from "@playwright/test";

/**
 * End-to-end tests against a running stack: `make up` (API, database, search,
 * queue, Mailpit) and the frontend (`pnpm dev`, or a production build).
 * Run with `pnpm e2e`. Each test cleans up the data it creates.
 */
export default defineConfig({
  testDir: "./e2e",
  timeout: 60_000,
  expect: { timeout: 10_000 },
  fullyParallel: true,
  retries: process.env.CI ? 1 : 0,
  reporter: process.env.CI ? "github" : "list",
  use: {
    baseURL: process.env.E2E_BASE_URL ?? "http://localhost:3000",
    trace: "retain-on-failure",
  },
  // Mobile first: every flow runs on a phone and on a desktop.
  projects: [
    { name: "mobile", use: { ...devices["Pixel 7"] } },
    { name: "desktop", use: { ...devices["Desktop Chrome"] } },
  ],
});
