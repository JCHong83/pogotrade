import { defaultLocale, isLocale, locales } from "@/i18n/routing";
import { directoryHref } from "./directory";
import { getSitemapCompanies, getSitemapIndex, orDefer } from "./server-api";
import { SITE_URL } from "./site";

/**
 * Sitemaps, one set per language: `/sitemaps/<locale>.xml` (home, pricing and
 * the directory views) and `/sitemaps/<locale>-companies-<n>.xml` (company
 * and product pages). Every URL lists its versions in the other languages.
 */

type Entry = { path: string; updatedAt?: string | null };

const escape = (value: string) =>
  value.replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;");

function urlset(locale: string, entries: Entry[]) {
  const urls = entries.map(({ path, updatedAt }) => {
    const links = [...locales, "x-default" as const]
      .map((l) => {
        const target = l === "x-default" ? defaultLocale : l;
        return `<xhtml:link rel="alternate" hreflang="${l}" href="${escape(`${SITE_URL}/${target}${path}`)}"/>`;
      })
      .join("");
    const lastmod = updatedAt ? `<lastmod>${updatedAt}</lastmod>` : "";
    return `<url><loc>${escape(`${SITE_URL}/${locale}${path}`)}</loc>${lastmod}${links}</url>`;
  });

  return `<?xml version="1.0" encoding="UTF-8"?>\n<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">${urls.join("")}</urlset>`;
}

export async function sitemapIndex() {
  const index = await orDefer(getSitemapIndex());
  const names = locales.flatMap((l) => [
    `${l}.xml`,
    ...Array.from({ length: index.pages }, (_, i) => `${l}-companies-${i + 1}.xml`),
  ]);
  const items = names
    .map((name) => `<sitemap><loc>${SITE_URL}/sitemaps/${name}</loc></sitemap>`)
    .join("");

  return `<?xml version="1.0" encoding="UTF-8"?>\n<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">${items}</sitemapindex>`;
}

/** The sitemap called `name`, or null if there is none by that name. */
export async function sitemap(name: string): Promise<string | null> {
  const match = /^([a-z]{2})(?:-companies-(\d+))?\.xml$/.exec(name);
  if (!match || !isLocale(match[1])) return null;
  const [, locale, page] = match;

  if (!page) {
    const index = await getSitemapIndex();
    return urlset(locale, [
      { path: "", updatedAt: index.updated_at },
      { path: "/pricing" },
      { path: "/terms" },
      { path: "/privacy" },
      { path: "/companies", updatedAt: index.updated_at },
      ...index.views.map((view) => ({
        path: directoryHref({
          country: view.country ? [view.country] : [],
          sector: view.sector ? [view.sector] : [],
        }),
        updatedAt: view.updated_at,
      })),
    ]);
  }

  const companies = await getSitemapCompanies(Number(page));
  if (!companies.length) return null;

  return urlset(
    locale,
    companies.flatMap((company) => [
      { path: `/companies/${company.slug}`, updatedAt: company.updated_at },
      ...company.products.map((product) => ({
        path: `/companies/${company.slug}/products/${product.slug}`,
        updatedAt: product.updated_at,
      })),
    ]),
  );
}
