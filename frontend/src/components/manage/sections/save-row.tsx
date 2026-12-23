"use client";

import { useTranslations } from "next-intl";
import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";

export function SaveRow({
  pending,
  saved,
  formError,
}: {
  pending: boolean;
  saved: boolean;
  formError?: string;
}) {
  const t = useTranslations("Manage");
  return (
    <div className="flex flex-col gap-3">
      {formError && <Alert tone="error">{formError}</Alert>}
      <div className="flex flex-col gap-3 sm:flex-row sm:items-center">
        <Button type="submit" loading={pending}>
          {t("save")}
        </Button>
        {saved && (
          <p
            role="status"
            className="text-center text-sm text-green-700 sm:text-left dark:text-green-400"
          >
            {t("saved")}
          </p>
        )}
      </div>
    </div>
  );
}
