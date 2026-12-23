"use client";

import { useState } from "react";
import { useTranslations } from "next-intl";
import { useSearchParams } from "next/navigation";
import { Link } from "@/i18n/navigation";
import { api } from "@/lib/api";
import { Alert } from "@/components/ui/alert";
import { Button, buttonClass } from "@/components/ui/button";
import { Field } from "@/components/ui/field";
import { AuthHeading } from "./auth-heading";
import { useFormSubmit } from "./use-form";

export function ResetPasswordForm() {
  const t = useTranslations("Auth");
  const params = useSearchParams();
  const token = params.get("token");
  const email = params.get("email") ?? "";
  const [done, setDone] = useState(false);
  const { pending, submit, fieldError, formError } = useFormSubmit();

  function onSubmit(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = new FormData(event.currentTarget);

    void submit(async () => {
      await api("/reset-password", {
        method: "POST",
        body: {
          token,
          email: form.get("email"),
          password: form.get("password"),
          password_confirmation: form.get("password_confirmation"),
        },
      });
      setDone(true);
    }, t("errors.generic"));
  }

  if (!token) {
    return (
      <>
        <AuthHeading title={t("ResetPassword.title")} />
        <Alert tone="error">{t("ResetPassword.invalidLink")}</Alert>
        <Link href="/forgot-password" className={buttonClass("primary", "sm:w-full")}>
          {t("ResetPassword.requestNew")}
        </Link>
      </>
    );
  }

  if (done) {
    return (
      <>
        <AuthHeading title={t("ResetPassword.title")} />
        <Alert tone="success">{t("ResetPassword.success")}</Alert>
        <Link href="/login" className={buttonClass("primary", "sm:w-full")}>
          {t("Login.submit")}
        </Link>
      </>
    );
  }

  return (
    <>
      <AuthHeading title={t("ResetPassword.title")} subtitle={t("ResetPassword.subtitle")} />
      {formError && <Alert tone="error">{formError}</Alert>}
      <form onSubmit={onSubmit} className="flex flex-col gap-4" noValidate>
        <Field
          label={t("fields.email")}
          name="email"
          type="email"
          autoComplete="email"
          defaultValue={email}
          required
          error={fieldError("email")}
        />
        <Field
          label={t("fields.newPassword")}
          name="password"
          type="password"
          autoComplete="new-password"
          required
          hint={t("fields.passwordHint")}
          error={fieldError("password")}
        />
        <Field
          label={t("fields.passwordConfirm")}
          name="password_confirmation"
          type="password"
          autoComplete="new-password"
          required
        />
        <Button type="submit" loading={pending} className="sm:w-full">
          {t("ResetPassword.submit")}
        </Button>
      </form>
    </>
  );
}
