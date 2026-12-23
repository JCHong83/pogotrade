import { expect, test } from "@playwright/test";
import { linkFromEmail } from "./helpers";

// Sign up, verify the email, create a company, download the data, delete the account.
test("an account from signup to deletion", async ({ page }, testInfo) => {
  const email = `e2e-${testInfo.project.name}-${Date.now()}@example.com`;
  const password = "e2e-Password-123";

  await page.goto("/en/signup");
  await page.getByLabel("Full name").fill("E2E Tester");
  await page.getByLabel("Email").fill(email);
  await page.getByLabel("Password", { exact: true }).fill(password);
  await page.getByLabel("Confirm password").fill(password);
  await page.getByRole("checkbox").check();
  await page.getByRole("button", { name: "Create account" }).click();
  await expect(page.getByRole("heading", { name: "Check your inbox" })).toBeVisible();

  await page.goto(await linkFromEmail(email, "verify-email"));
  await expect(page.getByText("Your email address is verified.")).toBeVisible();
  await page.goto("/en/onboarding");

  await page.getByRole("link", { name: "Create company profile" }).click();
  await expect(page).toHaveURL(/\/manage\/companies\/new/);
  await page.waitForLoadState("networkidle"); // countries and sectors loaded
  const company = `E2E Test Company ${Date.now()}`;
  await page.getByRole("textbox", { name: "Company name", exact: true }).fill(company);
  await page.getByRole("combobox", { name: "Country", exact: true }).selectOption("DE");
  await page.getByRole("combobox", { name: "Sector", exact: true }).selectOption("electronics");
  await page.getByRole("button", { name: "Create profile" }).click();
  await expect(page).toHaveURL(/\/manage\/companies\/\d+\/edit/);

  await page.goto("/en/account");
  const download = page.waitForEvent("download");
  await page.getByRole("button", { name: "Download my data" }).click();
  expect((await download).suggestedFilename()).toMatch(/^pogo-trade-data-.*\.json$/);

  await page.getByRole("button", { name: "Delete my account" }).click();
  await expect(page.getByText(company)).toBeVisible(); // deleted with the account
  await page.getByLabel("Your password, to confirm").fill(password);
  await page.getByRole("button", { name: "Delete my account for good" }).click();
  await expect(page).toHaveURL(/\/en$/);

  // The account is gone.
  await page.goto("/en/login");
  await page.getByLabel("Email").fill(email);
  await page.getByLabel("Password").fill(password);
  await page.getByRole("button", { name: "Log in" }).click();
  await expect(page.getByRole("alert")).toBeVisible();
});
