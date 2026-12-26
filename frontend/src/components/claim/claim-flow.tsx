"use client";

import { useState } from "react";
import { useParams } from "next/navigation";
import { useTranslations } from "next-intl";
import { Link, useRouter } from "@/i18n/navigation";
import { refreshCompanyPages } from "@/lib/actions";
import { api } from "@/lib/api";
import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Field } from "@/components/ui/field";
import { Spinner } from "@/components/ui/spinner";
import { useAuth } from "@/components/auth/auth-provider";
import { RequireAuth } from "@/components/auth/guards";
import { useFormSubmit } from "@/components/auth/use-form";
import { track } from "@/lib/analytics";
import {
  ClaimantFields,
  ClaimOutcome,
  ClaimPage,
  CompanySummary,
  useClaimInfo,
} from "@/components/claim/claim-shared";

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
  const router = useRouter();
  const { user } = useAuth();
  const { info, missing } = useClaimInfo(slug);
  const [sent, setSent] = useState(false);
  const { pending, submit, fieldError, formError } = useFormSubmit();

  if (missing) return <ClaimPage title={t("notFound")} />;
  if (!info) return <Spinner />;

  const outcome = <ClaimOutcome info={info} sent={sent} />;
  if (info.member || info.claimed || sent || info.pending) return outcome;

  function claim(body: Record<string, string> = {}) {
    void submit(async () => {
      const { data } = await api<{ data: { status: string; company_id?: number } }>(
        `/claims/${encodeURIComponent(slug)}`,
        { method: "POST", body },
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

  return (
    <ClaimPage title={t("title", { name: info.company.name })} text={t("intro")}>
      <CompanySummary company={info.company} />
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
            const form = new FormData(event.currentTarget);
            const value = (name: string) => String(form.get(name) ?? "").trim();
            claim({
              first_name: value("first_name"),
              last_name: value("last_name"),
              message: value("message"),
              ...(value("company_email") ? { company_email: value("company_email") } : {}),
            });
          }}
        >
          <p className="text-sm text-zinc-600 dark:text-zinc-400">{t("reviewText")}</p>
          <ClaimantFields fieldError={fieldError} />
          <Field
            label={t("companyEmailLabel")}
            name="company_email"
            type="email"
            autoComplete="work email"
            maxLength={255}
            hint={t("companyEmailHint")}
            error={fieldError("company_email")}
          />
          <Button type="submit" loading={pending} className="sm:self-start">
            {t("reviewAction")}
          </Button>
        </form>
      )}

      {!info.instant && (
        <div className="flex flex-col gap-1 rounded-2xl bg-zinc-100 p-4 text-sm dark:bg-zinc-900">
          <span className="font-medium">{t("noDomainTitle")}</span>
          <span className="text-zinc-600 dark:text-zinc-400">{t("noDomainText")}</span>
          <Link
            href={`/claim/${encodeURIComponent(slug)}/documents`}
            className="mt-1 font-medium underline underline-offset-4"
          >
            {t("noDomainAction")}
          </Link>
        </div>
      )}
    </ClaimPage>
  );
}
