"use client";

import { useLocale, useTranslations } from "next-intl";
import { locales } from "@/i18n/routing";
import { cn } from "@/lib/cn";
import type { StatusMap } from "@/lib/types";

export type LanguageState = "original" | "machine" | "edited" | "missing";

/** Summarizes where the text of the given fields in one language came from. */
export function languageState(
  locale: string,
  sourceLocale: string,
  fields: string[],
  translations: Record<string, Record<string, string>>,
  status: StatusMap,
): LanguageState {
  if (locale === sourceLocale) return "original";
  const present = fields.filter((f) => translations[f]?.[locale]);
  const withSource = fields.filter((f) => translations[f]?.[sourceLocale]);
  if (present.length === 0 && withSource.length > 0) return "missing";
  if (present.some((f) => status[locale]?.[f] === "edited")) return "edited";
  if (present.length < withSource.length) return "missing";
  return "machine";
}

const dot: Record<LanguageState, string> = {
  original: "bg-foreground",
  machine: "bg-sky-500",
  edited: "bg-green-600",
  missing: "bg-amber-500",
};

/** Horizontally scrolling language chips (mobile-first), each with its translation state. */
export function LanguageTabs({
  value,
  onChange,
  states,
}: {
  value: string;
  onChange: (locale: string) => void;
  states: Record<string, LanguageState>;
}) {
  const t = useTranslations("Manage.languages");
  const uiLocale = useLocale();
  const names = new Intl.DisplayNames([uiLocale], { type: "language" });

  return (
    <div className="flex flex-col gap-2">
      <div
        role="tablist"
        aria-label={t("label")}
        className="relative -mx-4 flex gap-2 overflow-x-auto px-4 pb-1 sm:mx-0 sm:flex-wrap sm:px-0"
      >
        {locales.map((locale) => (
          <button
            key={locale}
            type="button"
            role="tab"
            aria-selected={value === locale}
            onClick={() => onChange(locale)}
            className={cn(
              "flex h-10 shrink-0 items-center gap-2 rounded-full border px-4 text-sm transition",
              value === locale
                ? "border-foreground bg-foreground text-background"
                : "border-black/15 dark:border-white/20",
            )}
          >
            <span
              className={cn("size-2 rounded-full", dot[states[locale] ?? "missing"])}
              aria-hidden
            />
            {names.of(locale)}
            <span className="sr-only">({t(`state.${states[locale] ?? "missing"}`)})</span>
          </button>
        ))}
      </div>
      <p className="flex flex-wrap gap-x-4 gap-y-1 text-xs text-zinc-600 dark:text-zinc-400">
        {(["original", "machine", "edited", "missing"] as const).map((s) => (
          <span key={s} className="flex items-center gap-1.5">
            <span className={cn("size-2 rounded-full", dot[s])} aria-hidden />
            {t(`state.${s}`)}
          </span>
        ))}
      </p>
    </div>
  );
}
