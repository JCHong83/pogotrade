"use client";

import { useEffect, useState } from "react";
import { useLocale, useTranslations } from "next-intl";
import { Link } from "@/i18n/navigation";
import { api, ApiError } from "@/lib/api";
import { countryName, flag } from "@/lib/regions";
import type { ClaimInfo } from "@/lib/types";
import { buttonClass } from "@/components/ui/button";
import { Field, TextareaField } from "@/components/ui/field";
import { useAuth } from "@/components/auth/auth-provider";

/** Whether, and how, the current user can claim the company (`missing` when there's no such company). */
export function useClaimInfo(slug: string) {
  const [info, setInfo] = useState<ClaimInfo | null>(null);
  const [missing, setMissing] = useState(false);

  useEffect(() => {
    api<{ data: ClaimInfo }>(`/claims/${encodeURIComponent(slug)}`)
      .then(({ data }) => setInfo(data))
      .catch((e) => (e instanceof ApiError && e.status === 404 ? setMissing(true) : null));
  }, [slug]);

  return { info, missing };
}

export function CompanySummary({ company }: { company: ClaimInfo["company"] }) {
  const locale = useLocale();

  return (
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
}

/**
 * The screens shown instead of a claim form: the user already manages the
 * company, someone else claimed it, or their request is waiting for review.
 * Returns null when the user can still claim it.
 */
export function ClaimOutcome({ info, sent }: { info: ClaimInfo; sent: boolean }) {
  const t = useTranslations("Claim");
  const { user } = useAuth();
  const summary = <CompanySummary company={info.company} />;

  if (info.member) {
    return (
      <ClaimPage title={t("alreadyYours")}>
        {summary}
        <Link href="/onboarding" className={buttonClass("primary", "sm:self-start")}>
          {t("toYourCompanies")}
        </Link>
      </ClaimPage>
    );
  }

  if (info.claimed) {
    return (
      <ClaimPage title={t("takenTitle")} text={t("takenText")}>
        {summary}
      </ClaimPage>
    );
  }

  if (sent || info.pending) {
    return (
      <ClaimPage title={t("pendingTitle")} text={t("pendingText", { email: user?.email ?? "" })}>
        {summary}
      </ClaimPage>
    );
  }

  return null;
}

/** First name, last name and role: asked by every claim that's reviewed by the team. */
export function ClaimantFields({
  fieldError,
}: {
  fieldError: (name: string) => string | undefined;
}) {
  const t = useTranslations("Claim");

  return (
    <>
      <div className="grid gap-4 sm:grid-cols-2">
        <Field
          label={t("firstName")}
          name="first_name"
          autoComplete="given-name"
          required
          maxLength={100}
          error={fieldError("first_name")}
        />
        <Field
          label={t("lastName")}
          name="last_name"
          autoComplete="family-name"
          required
          maxLength={100}
          error={fieldError("last_name")}
        />
      </div>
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
    </>
  );
}

export function ClaimPage({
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
