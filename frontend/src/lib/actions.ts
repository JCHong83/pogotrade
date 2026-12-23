"use server";

import { updateTag } from "next/cache";
import { companyTag } from "./server-api";

/** Called after a company is edited, so its public pages show the change right away. */
export async function refreshCompanyPages(slug: string) {
  updateTag(companyTag(slug));
}
