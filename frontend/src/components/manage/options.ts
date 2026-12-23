"use client";

import { useLocale, useTranslations } from "next-intl";
import { locales } from "@/i18n/routing";
import { countryName, flag } from "@/lib/regions";
import type { Taxonomy } from "@/lib/types";

/** Select options built from the taxonomy, localized for the current UI language. */
export function useOptions(taxonomy: Taxonomy | null) {
  const locale = useLocale();
  const t = useTranslations("Manage");
  const names = new Intl.DisplayNames([locale], { type: "language" });

  const countries = (taxonomy?.countries ?? [])
    .map((code) => ({ value: code, label: `${flag(code)} ${countryName(code, locale)}` }))
    // Korea first, then Europe alphabetically.
    .sort((a, b) =>
      a.value === "KR"
        ? -1
        : b.value === "KR"
          ? 1
          : a.label.slice(5).localeCompare(b.label.slice(5), locale),
    );

  return {
    countries,
    sectors: (taxonomy?.sectors ?? []).map((s) => ({ value: s.key, label: s.label })),
    sizes: (taxonomy?.sizes ?? []).map((s) => ({ value: s, label: t("sizeOption", { size: s }) })),
    languages: locales.map((l) => ({ value: l, label: names.of(l) ?? l })),
  };
}

/** Owners go to their billing page to get Pro; others to the public plans. */
export function upgradeHref(company: { id: number; role: string | null }) {
  return company.role === "owner" ? `/manage/companies/${company.id}/billing` : "/pricing";
}
