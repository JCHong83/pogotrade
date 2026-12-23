"use client";

import { useTranslations } from "next-intl";
import { useState } from "react";
import { useFormSubmit } from "@/components/auth/use-form";
import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Field, SelectField, TextareaField } from "@/components/ui/field";
import { api } from "@/lib/api";

const RELATIONSHIPS = ["owner", "employee", "representative", "other"] as const;

/** Asks for an unclaimed listing to be taken down; reviewed by the team, no account needed. */
export function RemovalForm({ slug }: { slug: string }) {
  const t = useTranslations("Removal");
  const tAuth = useTranslations("Auth");
  const { pending, submit, fieldError, formError } = useFormSubmit();
  const [sent, setSent] = useState<string | null>(null);

  if (sent) return <Alert tone="success">{sent}</Alert>;

  return (
    <form
      className="flex flex-col gap-4"
      onSubmit={(e) => {
        e.preventDefault();
        const form = new FormData(e.currentTarget);
        void submit(async () => {
          const { message } = await api<{ message: string }>(
            `/companies/${encodeURIComponent(slug)}/removal-request`,
            { method: "POST", body: Object.fromEntries(form) },
          );
          setSent(message);
        }, tAuth("errors.generic"));
      }}
    >
      {formError && <Alert tone="error">{formError}</Alert>}
      <Field
        label={t("name")}
        name="name"
        autoComplete="name"
        required
        error={fieldError("name")}
      />
      <Field
        label={t("email")}
        name="email"
        type="email"
        autoComplete="email"
        required
        hint={t("emailHint")}
        error={fieldError("email")}
      />
      <SelectField
        label={t("relationship")}
        name="relationship"
        required
        placeholder=""
        options={RELATIONSHIPS.map((r) => ({ value: r, label: t(`relationships.${r}`) }))}
        error={fieldError("relationship")}
      />
      <TextareaField
        label={t("reason")}
        name="reason"
        required
        minLength={10}
        maxLength={5000}
        error={fieldError("reason")}
      />
      <Button type="submit" loading={pending} className="sm:self-start">
        {t("submit")}
      </Button>
    </form>
  );
}
