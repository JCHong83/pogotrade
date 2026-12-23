import { expect, test } from "@playwright/test";

test("landing page leads into the directory and a company profile", async ({ page }) => {
  await page.goto("/en");
  await expect(page.getByRole("heading", { level: 1 })).toContainText("Korea and Europe");

  await page
    .getByRole("link", { name: /Browse companies/ })
    .first()
    .click();
  await expect(page).toHaveURL(/\/en\/companies/);

  const first = page.locator("main a[href*='/companies/']").first();
  const name = (await first.getByRole("heading").textContent())!;
  await first.click();
  await expect(page.getByRole("heading", { level: 1 })).toHaveText(name);
  // Structured data for search engines: the company, with breadcrumbs.
  const types = await page
    .locator('script[type="application/ld+json"]')
    .evaluateAll((scripts) =>
      scripts.flatMap((s) => [JSON.parse(s.textContent!)].flat().map((d) => d["@type"])),
    );
  expect(types).toEqual(expect.arrayContaining(["Organization", "BreadcrumbList"]));
});

test("search from the landing page", async ({ page }) => {
  await page.goto("/de");
  await page.getByRole("searchbox").fill("GmbH");
  await page.getByRole("button", { name: "Suchen" }).click();
  await expect(page).toHaveURL(/\/de\/companies\?q=GmbH/);
});

test("every page has its language alternates, and the sitemaps list them", async ({
  page,
  request,
}) => {
  await page.goto("/ko/pricing");
  await expect(page.locator('link[rel="canonical"]')).toHaveAttribute("href", /\/ko\/pricing$/);
  await expect(page.locator('link[rel="alternate"][hreflang="x-default"]')).toHaveAttribute(
    "href",
    /\/en\/pricing$/,
  );

  const index = await (await request.get("/sitemap.xml")).text();
  expect(index).toContain("/sitemaps/ko.xml");
  const ko = await (await request.get("/sitemaps/ko.xml")).text();
  expect(ko).toContain("/ko/pricing");
  expect(await (await request.get("/robots.txt")).text()).toContain("Sitemap:");
});

test("legal pages are reachable from the footer", async ({ page }) => {
  await page.goto("/fr");
  await page
    .getByRole("contentinfo")
    .getByRole("link", { name: "Politique de confidentialité" })
    .click();
  await expect(page).toHaveURL(/\/fr\/privacy$/);
  await expect(page.getByRole("heading", { level: 1 })).toHaveText("Privacy Policy");
  // No French translation yet: the English text with a note.
  await expect(page.getByText("disponible qu’en anglais")).toBeVisible();
});
