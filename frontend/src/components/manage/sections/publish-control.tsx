"use client";

import { useTranslations } from "next-intl";
import type { EditableCompany } from "@/lib/types";
import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { useSaver } from "../use-saver";

type Props = { company: EditableCompany; onChange: (c: EditableCompany) => void };

export function PublishControl({ company, onChange }: Props) {
  const t = useTranslations("Manage");
  const { save, pending, fieldError, formError } = useSaver(onChange, company.slug);
  const published = company.status === "published";
  const error = fieldError("status") ?? formError;

  return (
    <div className="flex flex-col gap-2">
      <Button
        type="button"
        variant={published ? "secondary" : "primary"}
        loading={pending}
        onClick={() =>
          void save(`/manage/companies/${company.id}`, "PATCH", {
            status: published ? "draft" : "published",
          })
        }
      >
        {published ? t("unpublish") : t("publish")}
      </Button>
      {error && <Alert tone="error">{error}</Alert>}
    </div>
  );
}
