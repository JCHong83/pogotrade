"use client";

import { useState } from "react";
import { useTranslations } from "next-intl";
import { Link } from "@/i18n/navigation";
import { api } from "@/lib/api";
import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Field } from "@/components/ui/field";
import { AuthHeading } from "./auth-heading";
import { useFormSubmit } from "./use-form";

export function ForgotPasswordForm() {
  const t = useTranslations("Auth");
  const [sent, setSent] = useState<string | null>(null);
  const { pending, submit, fieldError, formError } = useFormSubmit();

  function onSubmit(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = new FormData(event.currentTarget);

    void submit(async () => {
      const { message } = await api<{ message: string }>("/forgot-password", {
        method: "POST",
        body: { email: form.get("email") },
      });
      setSent(message);
    }, t("errors.generic"));
  }

  return (
    <>
      <AuthHeading title={t("ForgotPassword.title")} subtitle={t("ForgotPassword.subtitle")} />
      {sent ? (
        <Alert tone="success">{sent}</Alert>
      ) : (
        <>
          {formError && <Alert tone="error">{formError}</Alert>}
          <form onSubmit={onSubmit} className="flex flex-col gap-4" noValidate>
            <Field
              label={t("fields.email")}
              name="email"
              type="email"
              autoComplete="email"
              inputMode="email"
              required
              error={fieldError("email")}
            />
            <Button type="submit" loading={pending} className="sm:w-full">
              {t("ForgotPassword.submit")}
            </Button>
          </form>
        </>
      )}
      <Link href="/login" className="text-sm underline underline-offset-4">
        {t("backToLogin")}
      </Link>
    </>
  );
}
