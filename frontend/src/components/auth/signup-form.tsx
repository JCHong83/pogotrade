"use client";

import { useLocale, useTranslations } from "next-intl";
import { Link, useRouter } from "@/i18n/navigation";
import { api, type User } from "@/lib/api";
import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Checkbox, Field } from "@/components/ui/field";
import { AuthHeading } from "./auth-heading";
import { useAuth } from "./auth-provider";
import { RedirectIfAuthenticated } from "./guards";
import { useFormSubmit } from "./use-form";
import { track } from "@/lib/analytics";

export function SignupForm() {
  const t = useTranslations("Auth");
  const locale = useLocale();
  const router = useRouter();
  const { setUser } = useAuth();
  const { pending, submit, fieldError, formError } = useFormSubmit();

  function onSubmit(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = new FormData(event.currentTarget);

    void submit(async () => {
      const { data } = await api<{ data: User }>("/register", {
        method: "POST",
        body: {
          name: form.get("name"),
          email: form.get("email"),
          password: form.get("password"),
          password_confirmation: form.get("password_confirmation"),
          terms: form.get("terms") === "on",
          locale,
        },
      });
      track("Signup");
      router.replace("/verify-email");
      setUser(data);
    }, t("errors.generic"));
  }

  return (
    <RedirectIfAuthenticated>
      <AuthHeading
        title={t("Signup.title")}
        subtitle={t.rich("Signup.subtitle", {
          link: (chunks) => (
            <Link
              href="/login"
              className="text-foreground font-medium underline underline-offset-4"
            >
              {chunks}
            </Link>
          ),
        })}
      />
      {formError && <Alert tone="error">{formError}</Alert>}
      <form onSubmit={onSubmit} className="flex flex-col gap-4" noValidate>
        <Field
          label={t("fields.name")}
          name="name"
          autoComplete="name"
          required
          error={fieldError("name")}
        />
        <Field
          label={t("fields.email")}
          name="email"
          type="email"
          autoComplete="email"
          inputMode="email"
          required
          error={fieldError("email")}
        />
        <Field
          label={t("fields.password")}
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
        <Checkbox
          label={t.rich("Signup.terms", {
            terms: (chunks) => (
              <Link href="/terms" target="_blank" className="underline underline-offset-4">
                {chunks}
              </Link>
            ),
            privacy: (chunks) => (
              <Link href="/privacy" target="_blank" className="underline underline-offset-4">
                {chunks}
              </Link>
            ),
          })}
          name="terms"
          error={fieldError("terms")}
        />
        <Button type="submit" loading={pending} className="sm:w-full">
          {t("Signup.submit")}
        </Button>
      </form>
    </RedirectIfAuthenticated>
  );
}
