"use client";

import { useEffect, useState } from "react";
import { useParams } from "next/navigation";
import { useLocale, useTranslations } from "next-intl";
import { Link, useRouter } from "@/i18n/navigation";
import { refreshCompanyPages } from "@/lib/actions";
import { api, ApiError } from "@/lib/api";
import { countryName, flag } from "@/lib/regions";
import type { ClaimInfo } from "@/lib/types";
import { Alert } from "@/components/ui/alert";
import { Button, buttonClass } from "@/components/ui/button";
import { TextareaField } from "@/components/ui/field";
import { Spinner } from "@/components/ui/spinner";
import { useAuth } from "@/components/auth/auth-provider";
import { RequireAuth } from "@/components/auth/guards";
import { useFormSubmit } from "@/components/auth/use-form";
import { track } from "@/lib/analytics";

export function ClaimFlow() {
  return (
    <RequireAuth verified>
      <ClaimContent />
    </RequireAuth>
  );
}

function ClaimContent() {
  const { slug } = useParams<{ slug: string }>();
  const t = useTranslations("Claim");
  const tAuth = useTranslations("Auth");
  const locale = useLocale();
  const router = useRouter();
  const { user } = useAuth();
  const [info, setInfo] = useState<ClaimInfo | null>(null);
  const [missing, setMissing] = useState(false);
  const [sent, setSent] = useState(false);
  const { pending, submit, fieldError, formError } = useFormSubmit();

  useEffect(() => {
    api<{ data: ClaimInfo }>(`/claims/${encodeURIComponent(slug)}`)
      .then(({ data }) => setInfo(data))
      .catch((e) => (e instanceof ApiError && e.status === 404 ? setMissing(true) : null));
  }, [slug]);

  if (missing) return <Page title={t("notFound")} />;
  if (!info) return <Spinner />;

  const { company } = info;

  function claim(message?: string) {
    void submit(async () => {
      const { data } = await api<{ data: { status: string; company_id?: number } }>(
        `/claims/${encodeURIComponent(slug)}`,
        { method: "POST", body: message === undefined ? {} : { message } },
      );
      track("Claim", { method: data.status === "approved" ? "email_domain" : "review" });
      if (data.status === "approved" && data.company_id) {
        void refreshCompanyPages(slug);
        router.replace(`/manage/companies/${data.company_id}`);
      } else {
        setSent(true);
      }
    }, tAuth("errors.generic"));
  }

  const summary = (
    <div className="flex flex-col gap-1 rounded-2xl border border-black/10 p-4 dark:border-white/15">
      <span className="font-semibold">{company.name}</span>
      <span className="text-sm text-zinc-600 dark:text-zinc-400">
        {[
          `${flag(company.country)} ${[company.city, countryName(company.country, locale)].filter(Boolean).join(", ")}`,
          company.sector.label,
          company.website_domain,
        ]
          .filter(Boolean)
          .join(" · ")}
      </span>
    </div>
  );

  if (info.member) {
    return (
      <Page title={t("alreadyYours")}>
        {summary}
        <Link href="/onboarding" className={buttonClass("primary", "sm:self-start")}>
          {t("toYourCompanies")}
        </Link>
      </Page>
    );
  }

  if (info.claimed) {
    return (
      <Page title={t("takenTitle")} text={t("takenText")}>
        {summary}
      </Page>
    );
  }

  if (sent || info.pending) {
    return (
      <Page title={t("pendingTitle")} text={t("pendingText", { email: user?.email ?? "" })}>
        {summary}
      </Page>
    );
  }

  return (
    <Page title={t("title", { name: company.name })} text={t("intro")}>
      {summary}
      {formError && <Alert tone="error">{formError}</Alert>}
      {fieldError("company") && <Alert tone="error">{fieldError("company")}</Alert>}

      {info.instant ? (
        <div className="flex flex-col gap-4">
          <Alert tone="success">{t("instantText", { email: user?.email ?? "" })}</Alert>
          <Button loading={pending} onClick={() => claim()} className="sm:self-start">
            {t("instantAction")}
          </Button>
        </div>
      ) : (
        <form
          className="flex flex-col gap-4"
          noValidate
          onSubmit={(event) => {
            event.preventDefault();
            claim(String(new FormData(event.currentTarget).get("message") ?? ""));
          }}
        >
          <p className="text-sm text-zinc-600 dark:text-zinc-400">{t("reviewText")}</p>
          <TextareaField
            label={t("messageLabel")}
            name="message"
            hint={t("messageHint")}
            required
            minLength={20}
            maxLength={2000}
            className="[&_textarea]:min-h-32"
            error={fieldError("message")}
          />
          <Button type="submit" loading={pending} className="sm:self-start">
            {t("reviewAction")}
          </Button>
        </form>
      )}
    </Page>
  );
}

function Page({
  title,
  text,
  children,
}: {
  title: string;
  text?: string;
  children?: React.ReactNode;
}) {
  return (
    <section className="mx-auto flex w-full max-w-xl flex-col gap-6 px-4 py-8 sm:px-6 sm:py-12">
      <div className="flex flex-col gap-2">
        <h1 className="text-2xl font-semibold tracking-tight sm:text-3xl">{title}</h1>
        {text && <p className="text-zinc-600 dark:text-zinc-400">{text}</p>}
      </div>
      {children}
    </section>
  );
}
