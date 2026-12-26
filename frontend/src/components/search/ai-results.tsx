"use client";

import { useEffect, useState } from "react";
import { useTranslations } from "next-intl";
import { useAuth } from "@/components/auth/auth-provider";
import { CompanyCardView } from "@/components/directory/company-card-view";
import { TrackAppearances } from "@/components/stats/track";
import { RobotIcon } from "@/components/search/ai-search-toggle";
import { Alert } from "@/components/ui/alert";
import { Spinner } from "@/components/ui/spinner";
import { Link } from "@/i18n/navigation";
import { api, ApiError } from "@/lib/api";
import { directoryHref } from "@/lib/directory";
import type { DirectoryCompany } from "@/lib/types";

type Result =
  | { q: string; companies: DirectoryCompany[]; remaining: number | null }
  | { q: string; error: string };

/** The companies AI search found for a description: just the list, no write-up. */
export function AiResults({ q, locale }: { q: string; locale: string }) {
  const t = useTranslations("AiSearch");
  const tDirectory = useTranslations("Directory");
  const tCompany = useTranslations("Company");
  const { user, status } = useAuth();
  const available = user?.ai_search.available ?? false;
  const [result, setResult] = useState<Result | null>(null);

  useEffect(() => {
    if (!available || q.length < 3) return;
    let cancelled = false;
    api<{ data: DirectoryCompany[]; meta: { remaining: number | null } }>("/ai-search", {
      method: "POST",
      body: { q },
    })
      .then(({ data, meta }) => {
        if (cancelled) return;
        setResult({ q, companies: data, remaining: meta.remaining });
      })
      .catch((error: unknown) => {
        if (cancelled) return;
        setResult({
          q,
          error: error instanceof ApiError ? error.message : tDirectory("unavailable"),
        });
      });
    return () => {
      cancelled = true;
    };
  }, [q, available, tDirectory]);

  const regular = (
    <Link
      href={directoryHref({ q: q.slice(0, 120) })}
      className="text-sm font-medium underline underline-offset-4"
    >
      {t("regular")}
    </Link>
  );

  if (status === "loading") return <Spinner />;

  if (!user) {
    return (
      <Notice text={t("signIn")}>
        <Link
          href={`/login?next=${encodeURIComponent(directoryHref({ q, ai: true }))}`}
          className="text-sm font-medium underline underline-offset-4"
        >
          {t("signInAction")}
        </Link>
        {regular}
      </Notice>
    );
  }

  if (!available) {
    return (
      <Notice text={t("upgrade")}>
        <Link href="/pricing" className="text-sm font-medium underline underline-offset-4">
          {t("upgradeAction")}
        </Link>
        {regular}
      </Notice>
    );
  }

  if (q.length < 3) return <Notice text={t("tooShort")}>{regular}</Notice>;

  if (!result || result.q !== q) {
    return (
      <div className="flex items-center gap-3 rounded-2xl border border-black/10 p-6 text-sm dark:border-white/15">
        <RobotIcon className="animate-pulse text-violet-600 dark:text-violet-400" />
        <span aria-live="polite">{t("searching")}</span>
      </div>
    );
  }

  if ("error" in result) {
    return (
      <div className="flex flex-col items-start gap-3">
        <Alert tone="error">{result.error}</Alert>
        {regular}
      </div>
    );
  }

  return (
    <div className="flex flex-col gap-4">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <p className="flex items-center gap-2 text-sm font-medium" aria-live="polite">
          <RobotIcon className="size-4 text-violet-600 dark:text-violet-400" />
          {t("results", { count: result.companies.length })}
        </p>
        {result.remaining !== null && (
          <p className="text-sm text-zinc-600 dark:text-zinc-400">
            {t("remaining", { count: result.remaining })}
          </p>
        )}
      </div>
      {result.companies.length ? (
        <ul className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
          {result.companies.map((company) => (
            <li key={company.slug}>
              <CompanyCardView
                company={company}
                locale={locale}
                labels={{
                  verified: tCompany("verified"),
                  employees: (size) => tCompany("employees", { size }),
                  productCount: (count) => tDirectory("productCount", { count }),
                }}
              />
            </li>
          ))}
          <TrackAppearances slugs={result.companies.map((c) => c.slug)} />
        </ul>
      ) : (
        <Notice text={t("empty")}>{regular}</Notice>
      )}
    </div>
  );
}

function Notice({ text, children }: { text: string; children: React.ReactNode }) {
  return (
    <div className="flex flex-col items-start gap-2 rounded-2xl border border-dashed border-black/15 p-6 dark:border-white/20">
      <p className="font-medium">{text}</p>
      <div className="flex flex-wrap gap-4">{children}</div>
    </div>
  );
}
