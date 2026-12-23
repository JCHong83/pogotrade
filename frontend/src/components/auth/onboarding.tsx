"use client";

import { useEffect, useState } from "react";
import { useTranslations } from "next-intl";
import { Link } from "@/i18n/navigation";
import { api } from "@/lib/api";
import type { EditableCompany } from "@/lib/types";
import { Badge } from "@/components/ui/badge";
import { buttonClass } from "@/components/ui/button";
import { RemoteImage } from "@/components/ui/remote-image";
import { Spinner } from "@/components/ui/spinner";
import { useAuth } from "./auth-provider";
import { CompanySearch } from "@/components/claim/company-search";
import { RequireAuth } from "./guards";

export function Onboarding() {
  return (
    <RequireAuth verified>
      <OnboardingContent />
    </RequireAuth>
  );
}

/** The account home: your companies, or the ways to get started. */
function OnboardingContent() {
  const t = useTranslations("Onboarding");
  const tManage = useTranslations("Manage");
  const { user } = useAuth();
  const [companies, setCompanies] = useState<EditableCompany[] | null>(null);

  useEffect(() => {
    api<{ data: EditableCompany[] }>("/manage/companies")
      .then(({ data }) => setCompanies(data))
      .catch(() => setCompanies([]));
  }, []);

  if (!companies) return <Spinner />;

  return (
    <section className="mx-auto flex w-full max-w-3xl flex-col gap-6 px-4 py-8 sm:px-6 sm:py-16">
      <div className="flex flex-col gap-2">
        <h1 className="text-2xl font-semibold tracking-tight sm:text-3xl">
          {t("welcome", { name: user?.name ?? "" })}
        </h1>
        <p className="text-zinc-600 dark:text-zinc-400">
          {companies.length ? t("yourCompanies") : t("subtitle")}
        </p>
      </div>

      {companies.length > 0 && (
        <ul className="flex flex-col gap-3">
          {companies.map((company) => (
            <li key={company.id}>
              <Link
                href={`/manage/companies/${company.id}`}
                className="flex items-center gap-4 rounded-2xl border border-black/10 p-4 transition hover:bg-black/[.03] dark:border-white/15 dark:hover:bg-white/5"
              >
                <div className="flex size-12 shrink-0 items-center justify-center overflow-hidden rounded-xl bg-black/5 font-semibold dark:bg-white/10">
                  {company.logo ? (
                    <RemoteImage src={company.logo.sm} alt="" className="size-full object-cover" />
                  ) : (
                    company.name.slice(0, 1).toUpperCase()
                  )}
                </div>
                <span className="flex-1 font-medium">{company.name}</span>
                <Badge tone={company.status === "published" ? "success" : "warning"}>
                  {tManage(`status.${company.status}`)}
                </Badge>
              </Link>
            </li>
          ))}
        </ul>
      )}

      <div className="flex flex-col gap-2 rounded-2xl border border-black/10 p-5 dark:border-white/15">
        <h2 className="text-lg font-semibold">{t("findTitle")}</h2>
        <p className="text-sm text-zinc-600 dark:text-zinc-400">{t("findText")}</p>
        <CompanySearch />
      </div>

      <ul className="grid gap-4 sm:grid-cols-2">
        <li className="flex flex-col gap-3 rounded-2xl border border-black/10 p-5 dark:border-white/15">
          <h2 className="text-lg font-semibold">{t("createTitle")}</h2>
          <p className="flex-1 text-sm text-zinc-600 dark:text-zinc-400">{t("createText")}</p>
          <Link
            href="/manage/companies/new"
            className={buttonClass(companies.length ? "secondary" : "primary")}
          >
            {t("createAction")}
          </Link>
        </li>
        <li className="flex flex-col gap-3 rounded-2xl border border-black/10 p-5 dark:border-white/15">
          <div className="flex items-start justify-between gap-3">
            <h2 className="text-lg font-semibold">{t("joinTitle")}</h2>
            <Badge>{t("soon")}</Badge>
          </div>
          <p className="text-sm text-zinc-600 dark:text-zinc-400">{t("joinText")}</p>
        </li>
      </ul>
    </section>
  );
}
