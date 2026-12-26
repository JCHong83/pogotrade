"use client";

import { useState } from "react";
import { useTranslations } from "next-intl";
import { useRouter } from "@/i18n/navigation";
import { directoryHref } from "@/lib/directory";
import { AiSearchToggle, SearchSubmit } from "@/components/search/ai-search-toggle";

/** The search box on the home page, with the AI search switch. */
export function HomeSearch() {
  const t = useTranslations("Home");
  const tAi = useTranslations("AiSearch");
  const router = useRouter();
  const [ai, setAi] = useState(false);

  return (
    <form
      role="search"
      className="flex w-full max-w-2xl flex-col gap-2 sm:flex-row"
      onSubmit={(event) => {
        event.preventDefault();
        const q = String(new FormData(event.currentTarget).get("q") ?? "").trim();
        router.push(directoryHref({ q, ai: ai && q !== "" }));
      }}
    >
      <label htmlFor="home-search" className="sr-only">
        {t("searchLabel")}
      </label>
      <input
        id="home-search"
        name="q"
        type="search"
        maxLength={ai ? 500 : 120}
        placeholder={ai ? tAi("placeholder") : t("searchPlaceholder")}
        className="h-12 w-full min-w-0 rounded-xl border border-black/15 bg-white px-4 text-base outline-none focus:border-blue-600 focus:ring-2 focus:ring-blue-600/20 dark:border-white/20 dark:bg-zinc-900"
      />
      <div className="flex items-center gap-2">
        <AiSearchToggle on={ai} onChange={setAi} />
        <SearchSubmit ai={ai} label={t("search")} className="flex-1 sm:flex-none" />
      </div>
    </form>
  );
}
