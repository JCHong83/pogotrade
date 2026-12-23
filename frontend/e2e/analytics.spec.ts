import { expect, test } from "@playwright/test";

// Plausible must never receive query strings: they can carry tokens or personal
// data (a password-reset link has a token). Runs when the build has analytics on
// (NEXT_PUBLIC_PLAUSIBLE_DOMAIN set); Plausible's script is replaced by a recorder.
test("analytics get the path without the query string", async ({ page }) => {
  await page.route("**/script.manual.js", (route) =>
    route.fulfill({
      contentType: "application/javascript",
      body: `(() => {
        const queued = (window.plausible && window.plausible.q) || [];
        window.__plausible = [];
        window.plausible = (event, options) => window.__plausible.push({ event, u: options && options.u });
        queued.forEach((args) => window.plausible(...args));
      })();`,
    }),
  );

  await page.goto("/en/reset-password?token=secret-token&utm_source=newsletter");
  const enabled = await page.locator('script[src$="script.manual.js"]').count();
  test.skip(enabled === 0, "analytics are off in this build");

  await expect
    .poll(() =>
      page.evaluate(
        () => (window as unknown as { __plausible?: unknown[] }).__plausible?.length ?? 0,
      ),
    )
    .toBeGreaterThan(0);
  const sent = await page.evaluate(
    () => (window as unknown as { __plausible: { event: string; u: string }[] }).__plausible,
  );
  expect(sent[0].event).toBe("pageview");
  expect(sent[0].u).toMatch(/\/en\/reset-password\?utm_source=newsletter$/);
  expect(JSON.stringify(sent)).not.toContain("secret-token");
});
