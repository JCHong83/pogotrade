import { defineRouting } from "next-intl/routing";

export const locales = [
  "en",
  "ko",
  "ja",
  "th",
  "fil",
  "it",
  "de",
  "fr",
  "es",
  "pt",
  "nl",
  "pl",
] as const;

export type Locale = (typeof locales)[number];

export const defaultLocale: Locale = "en";

export const routing = defineRouting({
  locales,
  defaultLocale,
  localePrefix: "always",
  // Every URL carries its language, so no cookie is needed to remember it: the bare
  // domain follows the browser's language. Keeps the site to the sign-in and security
  // cookies the privacy policy lists.
  localeCookie: false,
});

export function isLocale(value: string): value is Locale {
  return (locales as readonly string[]).includes(value);
}
