import type { Metadata } from "next";
import { defaultLocale, locales } from "@/i18n/routing";

/** The public origin of the site, for canonical URLs, sitemaps and structured data. */
export const SITE_URL = (process.env.NEXT_PUBLIC_SITE_URL ?? "http://localhost:3000").replace(
  /\/$/,
  "",
);

/** Open Graph locale names (`ko_KR`) for our language codes. */
export const OG_LOCALES: Record<string, string> = {
  en: "en_GB",
  ko: "ko_KR",
  ja: "ja_JP",
  th: "th_TH",
  fil: "fil_PH",
  it: "it_IT",
  de: "de_DE",
  fr: "fr_FR",
  es: "es_ES",
  pt: "pt_PT",
  nl: "nl_NL",
  pl: "pl_PL",
};

/**
 * Canonical URL and hreflang alternates for a page that exists in every
 * language. `path` is the part after the locale ("" for the home page,
 * "/companies?country=DE" for a directory view); x-default is English.
 */
export function alternates(locale: string, path: string): NonNullable<Metadata["alternates"]> {
  return {
    canonical: `/${locale}${path}`,
    languages: {
      ...Object.fromEntries(locales.map((l) => [l, `/${l}${path}`])),
      "x-default": `/${defaultLocale}${path}`,
    },
  };
}

/**
 * Open Graph defaults for a page: its locale, the other languages it exists in
 * and, unless the page has its own image, the site image
 * (app/[locale]/opengraph-image.tsx; a page's own openGraph replaces the
 * inherited one, image included).
 */
export function openGraph(locale: string, extra: NonNullable<Metadata["openGraph"]> = {}) {
  return {
    siteName: "Sogdan",
    locale: OG_LOCALES[locale],
    alternateLocale: locales.filter((l) => l !== locale).map((l) => OG_LOCALES[l]),
    type: "website",
    images: [{ url: `/${locale}/opengraph-image`, width: 1200, height: 630, alt: "Sogdan" }],
    ...extra,
  } as NonNullable<Metadata["openGraph"]>;
}

/** An absolute URL on this site. */
export const absolute = (path: string) => `${SITE_URL}${path}`;
