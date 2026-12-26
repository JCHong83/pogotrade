"use client";

import { useEffect, useState } from "react";
import { useLocale, useTranslations } from "next-intl";
import { Link } from "@/i18n/navigation";
import { api } from "@/lib/api";
import { cn } from "@/lib/cn";
import { formatMoney } from "@/lib/money";
import type { BillingInterval, EditableCompany, PlanInfo, Plans } from "@/lib/types";
import { useAuth } from "@/components/auth/auth-provider";
import { Badge } from "@/components/ui/badge";
import { buttonClass } from "@/components/ui/button";
import { IntervalSwitch } from "./interval-switch";

/** Rows of the comparison, in order. */
const ROWS = [
  "directory",
  "profile",
  "messaging",
  "team",
  "requests",
  "translation",
  "chatTranslation",
  "ai",
  "contacts",
] as const;

export function PricingTable({ plans }: { plans: Plans }) {
  const t = useTranslations("Pricing");
  const [interval, setInterval] = useState<BillingInterval>("month");

  return (
    <div className="flex flex-col gap-5">
      <IntervalSwitch value={interval} onChange={setInterval} />
      <ul className="grid gap-4 md:grid-cols-2">
        {plans.data.map((plan) => (
          <li key={plan.key}>
            <PlanCard plan={plan} plans={plans} interval={interval} />
          </li>
        ))}
      </ul>
      <p className="sr-only">{t("compareHint")}</p>
    </div>
  );
}

function PlanCard({
  plan,
  plans,
  interval,
}: {
  plan: PlanInfo;
  plans: Plans;
  interval: BillingInterval;
}) {
  const t = useTranslations("Pricing");
  const locale = useLocale();
  const paid = !!plan.prices.month;
  const price = plan.prices[interval];
  const monthly = plan.prices.month?.amount ?? 0;

  /** Whether a row is included, and the text to show for it. */
  const row = (key: (typeof ROWS)[number]) => {
    if (key === "requests") {
      return {
        on: true,
        label: t("rows.requests", { count: plan.limits.daily_requests ?? 0 }),
        note: null,
      };
    }
    const on =
      key === "translation"
        ? plan.features.translation
        : key === "chatTranslation"
          ? plan.features.chat_translation
          : key === "ai"
            ? plan.features.ai_search
            : key === "contacts"
              ? plan.features.contact_people
              : true;
    return { on, label: t(`rows.${key}`), note: null };
  };

  return (
    <div
      className={cn(
        "flex h-full flex-col gap-5 rounded-2xl border p-5 sm:p-6",
        paid ? "border-foreground border-2" : "border-black/10 dark:border-white/15",
      )}
    >
      <div className="flex flex-col gap-1">
        <div className="flex items-center gap-2">
          <h2 className="text-xl font-semibold">{t(`plans.${plan.key as "free" | "pro"}.name`)}</h2>
          {paid && <Badge>{t("recommended")}</Badge>}
        </div>
        <p className="text-sm text-zinc-600 dark:text-zinc-400">
          {t(`plans.${plan.key as "free" | "pro"}.description`)}
        </p>
      </div>

      <div className="flex flex-col gap-1">
        <p className="flex items-baseline gap-1.5">
          <span className="text-4xl font-semibold tracking-tight">
            {formatMoney(price?.amount ?? 0, plans.currency, locale)}
          </span>
          <span className="text-sm text-zinc-600 dark:text-zinc-400">
            {paid ? t(`per.${interval}`) : t("forever")}
          </span>
        </p>
        {paid && interval === "year" && price && (
          <p className="text-sm text-zinc-600 dark:text-zinc-400">
            {t("yearSaving", {
              amount: formatMoney(monthly * 12 - price.amount, plans.currency, locale),
            })}
          </p>
        )}
      </div>

      <ul className="flex flex-1 flex-col gap-2.5 text-sm">
        {ROWS.map((key) => {
          const { on, label, note } = row(key);
          return (
            <li key={key} className={cn("flex gap-2.5", !on && "text-zinc-400 dark:text-zinc-500")}>
              <span aria-hidden className="w-4 shrink-0 text-center">
                {on ? "✓" : "–"}
              </span>
              <span>
                {label}
                {note && <span className="text-zinc-500"> · {note}</span>}
                {!on && <span className="sr-only"> ({t("notIncluded")})</span>}
              </span>
            </li>
          );
        })}
      </ul>

      {paid ? <ProCta available={plans.available} interval={interval} /> : <FreeCta />}
    </div>
  );
}

function FreeCta() {
  const t = useTranslations("Pricing");
  const { user } = useAuth();
  return (
    <Link href={user ? "/onboarding" : "/signup"} className={buttonClass("secondary")}>
      {user ? t("cta.yourCompanies") : t("cta.free")}
    </Link>
  );
}

/** Guests sign up; owners go to their company's billing page (or choose one). */
function ProCta({ available, interval }: { available: boolean; interval: BillingInterval }) {
  const t = useTranslations("Pricing");
  const { user, status } = useAuth();
  const [owned, setOwned] = useState<EditableCompany[] | null>(null);

  useEffect(() => {
    if (!user?.email_verified || !available) return;
    api<{ data: EditableCompany[] }>("/manage/companies")
      .then(({ data }) => setOwned(data.filter((c) => c.role === "owner")))
      .catch(() => setOwned([]));
  }, [user, available]);

  if (!available) {
    return (
      <span className={buttonClass("primary", "pointer-events-none opacity-50")} aria-disabled>
        {t("cta.soon")}
      </span>
    );
  }
  if (status !== "authenticated") {
    return (
      <Link href="/signup" className={buttonClass("primary")}>
        {t("cta.signup")}
      </Link>
    );
  }
  if (owned && owned.length > 1) {
    return (
      <div className="flex flex-col gap-2">
        <p className="text-sm font-medium">{t("cta.choose")}</p>
        {owned.map((c) => (
          <Link
            key={c.id}
            href={`/manage/companies/${c.id}/billing?interval=${interval}`}
            className={buttonClass("primary", "justify-between")}
          >
            <span className="truncate">{c.name}</span>
            {c.plan !== "free" && <Badge className="bg-white/20">{t(`plans.pro.name`)}</Badge>}
          </Link>
        ))}
      </div>
    );
  }
  const company = owned?.[0];
  return (
    <Link
      href={
        company ? `/manage/companies/${company.id}/billing?interval=${interval}` : "/onboarding"
      }
      className={buttonClass("primary")}
    >
      {company?.plan === "pro" ? t("cta.manage") : t("cta.upgrade")}
    </Link>
  );
}
