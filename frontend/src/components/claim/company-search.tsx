"use client";

import { useEffect, useId, useState } from "react";
import { useLocale, useTranslations } from "next-intl";
import { Link } from "@/i18n/navigation";
import { api } from "@/lib/api";
import { countryName, flag } from "@/lib/regions";
import type { ClaimCandidate } from "@/lib/types";

/** Search the imported directory for your own company, to claim it. */
export function CompanySearch() {
  const t = useTranslations("Claim");
  const locale = useLocale();
  const id = useId();
  const [query, setQuery] = useState("");
  const [results, setResults] = useState<ClaimCandidate[] | null>(null);
  const term = query.trim();

  useEffect(() => {
    if (term.length < 2) return;
    const timer = setTimeout(() => {
      api<{ data: ClaimCandidate[] }>(`/claims/search?q=${encodeURIComponent(term)}`)
        .then(({ data }) => setResults(data))
        .catch(() => setResults([]));
    }, 300);
    return () => clearTimeout(timer);
  }, [term]);

  const shown = term.length >= 2 ? results : null;

  return (
    <div className="flex flex-col gap-3">
      <label htmlFor={id} className="text-sm font-medium">
        {t("searchLabel")}
      </label>
      <input
        id={id}
        type="search"
        value={query}
        onChange={(e) => {
          setQuery(e.target.value);
          setResults(null);
        }}
        placeholder={t("searchPlaceholder")}
        autoComplete="off"
        className="focus:ring-foreground/20 h-12 w-full rounded-xl border border-black/15 bg-transparent px-4 text-base outline-none focus:ring-2 dark:border-white/20"
      />
      {shown && shown.length === 0 && (
        <p className="text-sm text-zinc-600 dark:text-zinc-400">{t("noResults")}</p>
      )}
      {shown && shown.length > 0 && (
        <ul className="flex flex-col divide-y divide-black/10 rounded-2xl border border-black/10 dark:divide-white/15 dark:border-white/15">
          {shown.map((company) => (
            <li key={company.slug}>
              <Link
                href={`/claim/${company.slug}`}
                className="flex items-center gap-3 p-4 transition hover:bg-black/[.03] dark:hover:bg-white/5"
              >
                <div className="flex min-w-0 flex-1 flex-col">
                  <span className="truncate font-medium">{company.name}</span>
                  <span className="truncate text-sm text-zinc-600 dark:text-zinc-400">
                    {[
                      `${flag(company.country)} ${company.city ?? countryName(company.country, locale)}`,
                      company.sector.label,
                      company.website_domain,
                    ]
                      .filter(Boolean)
                      .join(" · ")}
                  </span>
                </div>
                <span className="shrink-0 text-sm font-medium">{t("claimShort")} →</span>
              </Link>
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}
