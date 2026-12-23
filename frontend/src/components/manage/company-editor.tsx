"use client";

import { useCallback, useEffect, useState } from "react";
import { useTranslations } from "next-intl";
import { useParams, useSearchParams } from "next/navigation";
import { Link } from "@/i18n/navigation";
import { api, ApiError } from "@/lib/api";
import { cn } from "@/lib/cn";
import type { EditableCompany } from "@/lib/types";
import { Alert } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { buttonClass } from "@/components/ui/button";
import { Spinner } from "@/components/ui/spinner";
import { RequireAuth } from "@/components/auth/guards";
import { ContactSection } from "./sections/contact-section";
import { ProductsSection } from "./sections/products-section";
import { ProfileSection } from "./sections/profile-section";
import { PublishControl } from "./sections/publish-control";
import { TextsSection } from "./sections/texts-section";

const SECTIONS = ["profile", "texts", "contact", "products"] as const;
type Section = (typeof SECTIONS)[number];

export function CompanyEditor() {
  return (
    <RequireAuth verified>
      <Editor />
    </RequireAuth>
  );
}

function Editor() {
  const t = useTranslations("Manage");
  const { id } = useParams<{ id: string }>();
  const [company, setCompany] = useState<EditableCompany | null>(null);
  const [error, setError] = useState<string | null>(null);
  const requested = useSearchParams().get("section");
  const [section, setSection] = useState<Section>(
    SECTIONS.find((s) => s === requested) ?? "profile",
  );

  const load = useCallback(async () => {
    try {
      const { data } = await api<{ data: EditableCompany }>(`/manage/companies/${id}`);
      setCompany(data);
    } catch (e) {
      setError(e instanceof ApiError && e.status === 403 ? t("noAccess") : t("loadError"));
    }
  }, [id, t]);

  useEffect(() => {
    // eslint-disable-next-line react-hooks/set-state-in-effect -- initial load
    void load();
  }, [load]);

  if (error) {
    return (
      <div className="mx-auto w-full max-w-3xl px-4 py-8">
        <Alert tone="error">{error}</Alert>
      </div>
    );
  }
  if (!company) return <Spinner />;

  const canEdit = company.role === "owner" || company.role === "admin";

  return (
    <div className="mx-auto flex w-full max-w-3xl flex-col gap-6 px-4 py-6 sm:px-6 sm:py-10">
      <div className="flex flex-col gap-4">
        <Link
          href={`/manage/companies/${company.id}`}
          className="self-start text-sm text-zinc-600 hover:underline dark:text-zinc-400"
        >
          ← {t("backToDashboard")}
        </Link>
        <div className="flex flex-wrap items-center gap-2">
          <h1 className="text-2xl font-semibold tracking-tight sm:text-3xl">{company.name}</h1>
          <Badge tone={company.status === "published" ? "success" : "warning"}>
            {t(`status.${company.status}`)}
          </Badge>
        </div>
        <div className="flex flex-col gap-3 sm:flex-row">
          {canEdit && (
            // Re-mount when the description changes, clearing an outdated "add a description" error.
            <PublishControl
              key={company.translations.description[company.source_locale] ?? ""}
              company={company}
              onChange={setCompany}
            />
          )}
          {company.status === "published" && (
            <Link
              href={`/companies/${company.slug}`}
              className={buttonClass("secondary")}
              target="_blank"
            >
              {t("viewPage")}
            </Link>
          )}
        </div>
        {!canEdit && <Alert>{t("readOnly")}</Alert>}
      </div>

      {/* Section tabs: scroll sideways on phones, sticky under the header. */}
      <nav className="bg-background sticky top-14 z-30 -mx-4 overflow-x-auto border-b border-black/10 px-4 sm:mx-0 sm:px-0 md:top-16 dark:border-white/10">
        <div role="tablist" className="flex gap-1">
          {SECTIONS.map((s) => (
            <button
              key={s}
              role="tab"
              type="button"
              aria-selected={section === s}
              onClick={() => setSection(s)}
              className={cn(
                "h-12 shrink-0 border-b-2 px-4 text-sm font-medium transition",
                section === s ? "border-foreground" : "border-transparent text-zinc-500",
              )}
            >
              {t(`sections.${s}`)}
            </button>
          ))}
        </div>
      </nav>

      <fieldset disabled={!canEdit} className="flex min-w-0 flex-col gap-6">
        {section === "profile" && <ProfileSection company={company} onChange={setCompany} />}
        {section === "texts" && <TextsSection company={company} onChange={setCompany} />}
        {section === "contact" && <ContactSection company={company} onChange={setCompany} />}
        {section === "products" && <ProductsSection company={company} onChange={setCompany} />}
      </fieldset>
    </div>
  );
}
