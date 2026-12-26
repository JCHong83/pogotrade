import "server-only";
import { cacheLife, cacheTag } from "next/cache";
import { connection } from "next/server";
import type { DirectoryParams } from "./directory";
import type {
  DirectoryResults,
  HomeData,
  Plans,
  PublicCompany,
  PublicProduct,
  SitemapCompany,
  SitemapIndex,
  Taxonomy,
} from "./types";

const BACKEND = process.env.BACKEND_URL ?? "http://localhost:8000";

// Every server-rendered page reaches the API from this server's IP, so the API's
// per-IP limit on public reads would throttle the whole site. This shared secret
// (the backend's FRONTEND_API_KEY) exempts these requests. Never sent to browsers.
const FRONTEND_KEY = process.env.FRONTEND_API_KEY;

/**
 * Awaits an API read made while rendering a page. If it fails while the page is
 * being prerendered (a build with no backend running, as in CI), that part of the
 * page is left to request time instead of failing the build: connection() defers
 * it. At request time the error is rethrown for the caller to handle.
 */
export async function orDefer<T>(read: Promise<T>): Promise<T> {
  try {
    return await read;
  } catch (error) {
    await connection();
    throw error;
  }
}

/** Cache tag for everything shown on a company's public pages. */
export const companyTag = (slug: string) => `company:${slug}`;

async function request<T>(path: string, locale: string): Promise<T | null> {
  const response = await fetch(`${BACKEND}/api/v1${path}`, {
    headers: {
      Accept: "application/json",
      "Accept-Language": locale,
      ...(FRONTEND_KEY ? { "X-Frontend-Key": FRONTEND_KEY } : {}),
    },
  });
  if (response.status === 404) return null;
  if (!response.ok) throw new Error(`API ${path} failed: ${response.status}`);
  return (await response.json()) as T;
}

async function get<T>(path: string, locale: string): Promise<T | null> {
  return (await request<{ data: T }>(path, locale))?.data ?? null;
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

/** Sector labels, countries and sizes in one language. */
export async function getTaxonomy(locale: string) {
  "use cache";
  cacheLife("hours");
  return (await request<Taxonomy>("/taxonomy", locale))!;
}

/** Plans and prices for the pricing page. */
export async function getPlans(locale: string) {
  "use cache";
  cacheLife("hours");
  return (await request<Plans>("/plans", locale))!;
}

/** One page of directory results. Cached briefly: imports and edits show up within minutes. */
export async function searchDirectory(params: DirectoryParams, locale: string) {
  "use cache";
  cacheLife("minutes");
  cacheTag("directory");

  const query = new URLSearchParams();
  if (params.q) query.set("q", params.q);
  for (const key of ["country", "sector", "size"] as const) {
    for (const value of params[key]) query.append(`${key}[]`, value);
  }
  if (params.verified) query.set("verified", "1");
  if (params.sort) query.set("sort", params.sort);
  query.set("page", String(params.page));

  return (await request<DirectoryResults>(`/companies?${query}`, locale))!;
}

/** Featured companies and directory counts for the landing page. */
export async function getHome(locale: string) {
  "use cache";
  cacheLife("minutes");
  cacheTag("directory");
  return (await request<HomeData>("/home", locale))!;
}

/** Directory views and the number of company pages, for the sitemaps. */
export async function getSitemapIndex() {
  "use cache";
  cacheLife("hours");
  return (await request<SitemapIndex>("/sitemap", "en"))!;
}

/** One page of public companies (with their products), for a sitemap. */
export async function getSitemapCompanies(page: number) {
  "use cache";
  cacheLife("hours");
  return (await get<SitemapCompany[]>(`/sitemap/companies?page=${page}`, "en")) ?? [];
}
