import { expect, type Page } from "@playwright/test";

const MAILPIT = process.env.E2E_MAILPIT_URL ?? "http://localhost:8025";

/** The first link in the newest email to `to` whose URL contains `path`, from Mailpit. */
export async function linkFromEmail(to: string, path: string): Promise<string> {
  let link: string | undefined;
  await expect
    .poll(
      async () => {
        const search = await fetch(
          `${MAILPIT}/api/v1/search?query=${encodeURIComponent(`to:${to}`)}`,
        );
        const { messages } = (await search.json()) as { messages: { ID: string }[] };
        if (!messages?.length) return false;
        const message = await (await fetch(`${MAILPIT}/api/v1/message/${messages[0].ID}`)).json();
        link = (message.Text as string).match(new RegExp(`https?://\\S*${path}\\S*`))?.[0];
        return !!link;
      },
      { timeout: 30_000, message: `email with a ${path} link to ${to}` },
    )
    .toBe(true);
  return link!.replace(/[)\]>]+$/, "");
}

/** Mobile layouts keep navigation in a menu. */
export async function openMenuIfMobile(page: Page) {
  const menu = page.getByRole("button", { name: "Open menu" });
  if (await menu.isVisible()) await menu.click();
}
