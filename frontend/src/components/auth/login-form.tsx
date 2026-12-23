"use client";

import { useTranslations } from "next-intl";
import { useSearchParams } from "next/navigation";
import { Link, useRouter } from "@/i18n/navigation";
import { api, safeRedirect, type User } from "@/lib/api";
import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Checkbox, Field } from "@/components/ui/field";
import { AuthHeading } from "./auth-heading";
import { useAuth } from "./auth-provider";
import { RedirectIfAuthenticated } from "./guards";
import { useFormSubmit } from "./use-form";

export function LoginForm() {
  const t = useTranslations("Auth");
  const router = useRouter();
  const next = useSearchParams().get("next");
  const { setUser } = useAuth();
  const { pending, submit, fieldError, formError } = useFormSubmit();

  function onSubmit(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = new FormData(event.currentTarget);

    void submit(async () => {
      const { data } = await api<{ data: User }>("/login", {
        method: "POST",
        body: {
          email: form.get("email"),
          password: form.get("password"),
          remember: form.get("remember") === "on",
        },
      });
      // Navigate before updating auth state, so the guest guard doesn't redirect first.
      router.replace(data.email_verified ? safeRedirect(next, "/onboarding") : "/verify-email");
      setUser(data);
    }, t("errors.generic"));
  }

  return (
    <RedirectIfAuthenticated>
      <AuthHeading
        title={t("Login.title")}
        subtitle={t.rich("Login.subtitle", {
          link: (chunks) => (
            <Link
              href="/signup"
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
          autoComplete="current-password"
          required
          error={fieldError("password")}
        />
        <div className="flex flex-wrap items-center justify-between gap-x-4">
          <Checkbox label={t("Login.remember")} name="remember" />
          <Link href="/forgot-password" className="py-3 text-sm underline underline-offset-4">
            {t("Login.forgot")}
          </Link>
        </div>
        <Button type="submit" loading={pending} className="sm:w-full">
          {t("Login.submit")}
        </Button>
      </form>
    </RedirectIfAuthenticated>
  );
}
