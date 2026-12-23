"use client";

import { useTranslations } from "next-intl";
import { api } from "@/lib/api";
import type { EditableCompany } from "@/lib/types";
import { upgradeHref } from "../options";
import { useSaver } from "../use-saver";
import { TranslatedForm } from "./translated-form";

type Props = { company: EditableCompany; onChange: (c: EditableCompany) => void };

export function TextsSection({ company, onChange }: Props) {
  const t = useTranslations("Manage.fields");
  const saver = useSaver(onChange, company.slug);

  async function onSave(locale: string, values: Record<string, string>) {
    const ok = await saver.save(`/manage/companies/${company.id}`, "PATCH", { locale, ...values });
    // Machine translation runs in the background: pick up its results shortly after.
    if (ok && locale === company.source_locale && company.features.translation) {
      setTimeout(async () => {
        const { data } = await api<{ data: EditableCompany }>(`/manage/companies/${company.id}`);
        onChange(data);
      }, 3000);
    }
    return ok;
  }

  return (
    <TranslatedForm
      fields={[
        { name: "tagline", label: t("tagline"), maxLength: 160 },
        { name: "description", label: t("description"), multiline: true, maxLength: 5000 },
      ]}
      sourceLocale={company.source_locale}
      translations={company.translations}
      status={company.translation_status}
      saver={saver}
      onSave={onSave}
      autoTranslate={company.features.translation}
      upgradeHref={upgradeHref(company)}
    />
  );
}
