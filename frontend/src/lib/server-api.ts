import "server-only";
import { cacheLife, cacheTag } from "next/cache";
import type { PublicCompany, PublicProduct } from "./types";

const BACKEND = process.env.BACKEND_URL ?? "http://localhost:8000";

/** Cache tag for everything shown on a company's public pages. */
export const companyTag = (slug: string) => `company:${slug}`;

async function get<T>(path: string, locale: string): Promise<T | null> {
  const response = await fetch(`${BACKEND}/api/v1${path}`, {
    headers: { Accept: "application/json", "Accept-Language": locale },
  });
  if (response.status === 404) return null;
  if (!response.ok) throw new Error(`API ${path} failed: ${response.status}`);
  return ((await response.json()) as { data: T }).data;
}

export async function getCompany(slug: string, locale: string) {
  "use cache";
  cacheLife("minutes");
  cacheTag(companyTag(slug));
  return get<PublicCompany>(`/companies/${encodeURIComponent(slug)}`, locale);
}

export async function getProduct(slug: string, productSlug: string, locale: string) {
  "use cache";
  cacheLife("minutes");
  cacheTag(companyTag(slug));
  return get<PublicProduct>(
    `/companies/${encodeURIComponent(slug)}/products/${encodeURIComponent(productSlug)}`,
    locale,
  );
}
