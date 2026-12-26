"use client";

import { createContext, use, useState, useTransition } from "react";
import { useLocale, useTranslations } from "next-intl";
import { useRouter } from "@/i18n/navigation";
import { cn } from "@/lib/cn";
import {
  activeFilterCount,
  directoryHref,
  type DirectoryParams,
  type DirectorySort,
} from "@/lib/directory";
import { countryOptions } from "@/lib/regions";
import {
  AiSearchToggle,
  SearchSubmit,
  useAiSearchAvailable,
} from "@/components/search/ai-search-toggle";
import type { DirectoryFacets, Taxonomy } from "@/lib/types";

type Navigate = (changes: Partial<DirectoryParams>) => void;

const DirectoryContext = createContext<{
  params: DirectoryParams;
  navigate: Navigate;
  pending: boolean;
} | null>(null);

function useDirectory() {
  const context = use(DirectoryContext);
  if (!context) throw new Error("Directory controls must be inside <DirectoryProvider>.");
  return context;
}

/**
 * Holds the current search (from the URL) and moves to a new one. Any change
 * other than the page number goes back to page 1.
 */
export function DirectoryProvider({
  params,
  children,
}: {
  params: DirectoryParams;
  children: React.ReactNode;
}) {
  const router = useRouter();
  const [pending, startTransition] = useTransition();

  const navigate: Navigate = (changes) => {
    const next = { ...params, page: 1, ...changes };
    startTransition(() => router.push(directoryHref(next), { scroll: false }));
  };

  return <DirectoryContext value={{ params, navigate, pending }}>{children}</DirectoryContext>;
}

/** Dims the results while the next page of results loads. */
export function PendingResults({ children }: { children: React.ReactNode }) {
  const { pending } = useDirectory();
  return (
    <div aria-busy={pending} className={cn("transition-opacity", pending && "opacity-50")}>
      {children}
    </div>
  );
}

export function SearchBar() {
  const t = useTranslations("Directory");
  const tAi = useTranslations("AiSearch");
  const { params, navigate } = useDirectory();
  const [ai, setAi] = useState(params.ai);
  const available = useAiSearchAvailable();
  // The switch shows off for people who can't use it, even on an ?ai=1 link.
  const on = ai && available !== false;

  return (
    <form
      role="search"
      className="flex flex-col gap-2 sm:flex-row"
      onSubmit={(event) => {
        event.preventDefault();
        const q = String(new FormData(event.currentTarget).get("q") ?? "").trim();
        navigate({ q, ai: on && q !== "" });
      }}
    >
      <input
        // Re-mount when the URL's words change (e.g. "clear all"), so the box shows them.
        key={params.q}
        name="q"
        type="search"
        defaultValue={params.q}
        maxLength={on ? 500 : 120}
        placeholder={on ? tAi("placeholder") : t("searchPlaceholder")}
        aria-label={on ? tAi("placeholder") : t("searchPlaceholder")}
        enterKeyHint="search"
        className="focus:ring-foreground/20 h-12 w-full min-w-0 rounded-xl border border-black/15 bg-transparent px-4 text-base outline-none focus:ring-2 sm:flex-1 dark:border-white/20"
      />
      <div className="flex items-center gap-2">
        <AiSearchToggle on={on} onChange={setAi} />
        <SearchSubmit ai={on} label={t("searchAction")} className="flex-1 sm:flex-none" />
      </div>
    </form>
  );
}

export function SortSelect() {
  const t = useTranslations("Directory");
  const { params, navigate } = useDirectory();

  return (
    <label className="flex items-center gap-2 text-sm">
      <span className="shrink-0 text-zinc-600 dark:text-zinc-400">{t("sort")}</span>
      <select
        value={params.sort}
        onChange={(e) => navigate({ sort: e.target.value as DirectorySort })}
        className="h-10 rounded-lg border border-black/15 bg-transparent px-2 dark:border-white/20"
      >
        <option value="">{params.q ? t("sortRelevance") : t("sortRecommended")}</option>
        <option value="name">{t("sortName")}</option>
        <option value="newest">{t("sortNewest")}</option>
      </select>
    </label>
  );
}

/** Filter panel: collapsible on phones, a sidebar from lg up. */
export function Filters({
  taxonomy,
  facets,
}: {
  taxonomy: Taxonomy;
  facets: DirectoryFacets | null;
}) {
  const t = useTranslations("Directory");
  const tManage = useTranslations("Manage");
  const locale = useLocale();
  const { params, navigate } = useDirectory();
  const [open, setOpen] = useState(false);
  const active = activeFilterCount(params);

  const countries = countryOptions(taxonomy.regions, locale);
  const sectors = taxonomy.sectors
    .map((s) => ({ value: s.key, label: s.label }))
    .sort((a, b) => a.label.localeCompare(b.label, locale));
  const sizes = taxonomy.sizes.map((s) => ({
    value: s,
    label: tManage("sizeOption", { size: s }),
  }));

  return (
    <div className="flex flex-col gap-4">
      <div className="flex items-center justify-between gap-3 lg:hidden">
        <button
          type="button"
          onClick={() => setOpen(!open)}
          aria-expanded={open}
          className="flex h-11 items-center gap-2 rounded-xl border border-black/15 px-4 font-medium dark:border-white/20"
        >
          {t("filters")}
          {active > 0 && (
            <span className="bg-foreground text-background rounded-full px-2 text-xs leading-5">
              {active}
            </span>
          )}
          <span aria-hidden>{open ? "▴" : "▾"}</span>
        </button>
        {active > 0 && <ClearAll />}
      </div>

      <div className={cn("flex-col gap-6", open ? "flex" : "hidden lg:flex")}>
        <div className="hidden items-center justify-between lg:flex">
          <h2 className="font-semibold">{t("filters")}</h2>
          {active > 0 && <ClearAll />}
        </div>

        <label className="flex items-center gap-3 text-sm">
          <input
            type="checkbox"
            checked={params.verified}
            onChange={(e) => navigate({ verified: e.target.checked })}
            className="accent-foreground size-5"
          />
          {t("verifiedOnly")}
        </label>

        <FilterGroup
          title={t("country")}
          group="country"
          options={countries}
          counts={facets?.country}
        />
        <FilterGroup title={t("sector")} group="sector" options={sectors} counts={facets?.sector} />
        <FilterGroup title={t("size")} group="size" options={sizes} counts={facets?.size} />
      </div>
    </div>
  );
}

const COLLAPSED = 8;

function FilterGroup({
  title,
  group,
  options,
  counts,
}: {
  title: string;
  group: "country" | "sector" | "size";
  options: { value: string; label: string }[];
  counts: Record<string, number> | undefined;
}) {
  const t = useTranslations("Directory");
  const locale = useLocale();
  const { params, navigate } = useDirectory();
  const [expanded, setExpanded] = useState(false);
  const selected = params[group];

  // With counts: hide empty options (unless selected) and put the selected ones first.
  const visible = options
    .filter((o) => !counts || (counts[o.value] ?? 0) > 0 || selected.includes(o.value))
    .sort((a, b) => Number(selected.includes(b.value)) - Number(selected.includes(a.value)));
  const shown = expanded ? visible : visible.slice(0, Math.max(COLLAPSED, selected.length));

  if (!visible.length) return null;

  const toggle = (value: string, on: boolean) =>
    navigate({ [group]: on ? [...selected, value] : selected.filter((v) => v !== value) });

  return (
    <fieldset className="flex flex-col gap-2">
      <legend className="mb-2 text-sm font-semibold">{title}</legend>
      {shown.map((option) => (
        <label key={option.value} className="flex min-h-9 items-center gap-3 text-sm">
          <input
            type="checkbox"
            checked={selected.includes(option.value)}
            onChange={(e) => toggle(option.value, e.target.checked)}
            className="accent-foreground size-5 shrink-0"
          />
          <span className="flex-1">{option.label}</span>
          {counts && (
            <span className="text-xs text-zinc-500 tabular-nums dark:text-zinc-400">
              {(counts[option.value] ?? 0).toLocaleString(locale)}
            </span>
          )}
        </label>
      ))}
      {visible.length > shown.length || expanded ? (
        <button
          type="button"
          onClick={() => setExpanded(!expanded)}
          className="self-start text-sm font-medium underline-offset-4 hover:underline"
        >
          {expanded ? t("showLess") : t("showAll", { count: visible.length })}
        </button>
      ) : null}
    </fieldset>
  );
}

function ClearAll() {
  const t = useTranslations("Directory");
  const { params, navigate } = useDirectory();
  return (
    <button
      type="button"
      onClick={() => navigate({ q: params.q, country: [], sector: [], size: [], verified: false })}
      className="text-sm font-medium underline-offset-4 hover:underline"
    >
      {t("clearAll")}
    </button>
  );
}
