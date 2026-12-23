"use client";

import { useRef } from "react";
import { useTranslations } from "next-intl";
import type { EditableCompany } from "@/lib/types";
import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { RemoteImage } from "@/components/ui/remote-image";
import { useSaver } from "../use-saver";

type Props = { company: EditableCompany; onChange: (c: EditableCompany) => void };

export function LogoUploader({ company, onChange }: Props) {
  const t = useTranslations("Manage.logo");
  const input = useRef<HTMLInputElement>(null);
  const { save, pending, fieldError, formError } = useSaver(onChange, company.slug);

  function upload(file: File) {
    const body = new FormData();
    body.append("logo", file);
    void save(`/manage/companies/${company.id}/logo`, "POST", body);
  }

  return (
    <div className="flex flex-col gap-3">
      <span className="text-sm font-medium">{t("label")}</span>
      <div className="flex items-center gap-4">
        <div className="flex size-20 shrink-0 items-center justify-center overflow-hidden rounded-2xl border border-black/10 bg-black/[.03] text-2xl font-semibold dark:border-white/15 dark:bg-white/5">
          {company.logo ? (
            <RemoteImage src={company.logo.sm} alt="" className="size-full object-cover" />
          ) : (
            company.name.slice(0, 1).toUpperCase()
          )}
        </div>
        <div className="flex flex-1 flex-col gap-2 sm:flex-row">
          <Button
            type="button"
            variant="secondary"
            loading={pending}
            onClick={() => input.current?.click()}
          >
            {company.logo ? t("change") : t("upload")}
          </Button>
          {company.logo && (
            <Button
              type="button"
              variant="ghost"
              disabled={pending}
              onClick={() => void save(`/manage/companies/${company.id}/logo`, "DELETE")}
            >
              {t("remove")}
            </Button>
          )}
        </div>
        <input
          ref={input}
          type="file"
          accept="image/jpeg,image/png,image/webp"
          className="hidden"
          onChange={(e) => {
            const file = e.target.files?.[0];
            if (file) upload(file);
            e.target.value = "";
          }}
        />
      </div>
      <p className="text-sm text-zinc-600 dark:text-zinc-400">{t("hint")}</p>
      {(fieldError("logo") || formError) && (
        <Alert tone="error">{fieldError("logo") ?? formError}</Alert>
      )}
    </div>
  );
}
