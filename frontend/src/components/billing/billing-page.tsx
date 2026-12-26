"use client";

import { useCallback, useEffect, useState } from "react";
import { useParams, useSearchParams } from "next/navigation";
import { useLocale, useTranslations } from "next-intl";
import { Link } from "@/i18n/navigation";
import { api, ApiError } from "@/lib/api";
import { formatMoney } from "@/lib/money";
import type { Billing, BillingInterval, Plans } from "@/lib/types";
import { RequireAuth } from "@/components/auth/guards";
import { Alert } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Spinner } from "@/components/ui/spinner";
import { IntervalSwitch } from "./interval-switch";
import { track } from "@/lib/analytics";

export function BillingPage() {
  return (
    <RequireAuth verified>
      <BillingContent />
    </RequireAuth>
  );
}

function BillingContent() {
  const t = useTranslations("Billing");
  const tManage = useTranslations("Manage");
  const { id } = useParams<{ id: string }>();
  const search = useSearchParams();
  const checkout = search.get("checkout");
  const locale = useLocale();
  const [billing, setBilling] = useState<Billing | null>(null);
  const [plans, setPlans] = useState<Plans | null>(null);
  const [error, setError] = useState<string | null>(null);

  const load = useCallback(
    () =>
      api<{ data: Billing }>(`/manage/companies/${id}/billing`)
        .then(({ data }) => setBilling(data))
        .catch((e) =>
          setError(
            e instanceof ApiError && e.status === 403 ? t("ownersOnly") : tManage("loadError"),
          ),
        ),
    [id, t, tManage],
  );

  useEffect(() => {
    void load();
    api<Plans>("/plans")
      .then(setPlans)
      .catch(() => undefined);
  }, [load]);

  // Back from Stripe Checkout: the plan changes once Stripe's webhook arrives, usually within seconds.
  const waiting = checkout === "success" && billing?.plan === "free";
  useEffect(() => {
    if (!waiting) return;
    const timer = setInterval(() => void load(), 3000);
    const stop = setTimeout(() => clearInterval(timer), 60000);
    return () => {
      clearInterval(timer);
      clearTimeout(stop);
    };
  }, [waiting, load]);

  if (error) {
    return (
      <Page id={id}>
        <Alert tone="error">{error}</Alert>
      </Page>
    );
  }
  if (!billing || !plans) return <Spinner />;

  const sub = billing.subscription;
  const hasCustomer = !!(sub || billing.payment_method || billing.invoices.length);

  return (
    <Page id={id} company={billing.company.name}>
      {checkout === "success" &&
        (waiting ? (
          <Alert>{t("checkout.processing")}</Alert>
        ) : (
          <Alert tone="success">{t("checkout.success")}</Alert>
        ))}
      {checkout === "cancelled" && <Alert>{t("checkout.cancelled")}</Alert>}
      {sub?.past_due && <Alert tone="error">{t("pastDue")}</Alert>}

      <section className="flex flex-col gap-3 rounded-2xl border border-black/10 p-4 sm:p-5 dark:border-white/15">
        <h2 className="text-sm font-medium text-zinc-600 dark:text-zinc-400">{t("currentPlan")}</h2>
        <div className="flex flex-wrap items-center gap-2">
          <span className="text-2xl font-semibold">
            {t(`plans.${billing.plan as "free" | "pro"}`)}
          </span>
          {sub?.ends_at && <Badge tone="warning">{t("cancelled")}</Badge>}
        </div>
        {sub ? (
          <p className="text-sm text-zinc-600 dark:text-zinc-400">
            {sub.ends_at
              ? t("endsOn", { date: formatDate(sub.ends_at) })
              : sub.interval
                ? t(`billed.${sub.interval}`)
                : null}
            {billing.payment_method && (
              <>
                {" · "}
                {t("paymentMethod", {
                  type: billing.payment_method.type,
                  last4: billing.payment_method.last4,
                })}
              </>
            )}
          </p>
        ) : (
          <p className="text-sm text-zinc-600 dark:text-zinc-400">{t("freeText")}</p>
        )}
        {hasCustomer && billing.available && <PortalButton companyId={billing.company.id} />}
      </section>

      {!sub && <Upgrade billing={billing} plans={plans} />}

      {billing.invoices.length > 0 && <Invoices billing={billing} />}
    </Page>
  );

  function formatDate(iso: string) {
    return new Intl.DateTimeFormat(locale, { dateStyle: "long" }).format(new Date(iso));
  }
}

function Page({
  id,
  company,
  children,
}: {
  id: string;
  company?: string;
  children: React.ReactNode;
}) {
  const t = useTranslations("Billing");
  return (
    <div className="mx-auto flex w-full max-w-3xl flex-col gap-6 px-4 py-6 sm:px-6 sm:py-10">
      <div className="flex flex-col gap-2">
        <Link
          href={`/manage/companies/${id}`}
          className="self-start text-sm text-zinc-600 hover:underline dark:text-zinc-400"
        >
          ← {t("backToDashboard")}
        </Link>
        <h1 className="text-2xl font-semibold tracking-tight sm:text-3xl">{t("title")}</h1>
        {company && <p className="text-zinc-600 dark:text-zinc-400">{company}</p>}
      </div>
      {children}
    </div>
  );
}

/** Pro offer with monthly/yearly choice; goes to Stripe Checkout. */
function Upgrade({ billing, plans }: { billing: Billing; plans: Plans }) {
  const t = useTranslations("Billing");
  const tPricing = useTranslations("Pricing");
  const tAuth = useTranslations("Auth");
  const locale = useLocale();
  const requested = useSearchParams().get("interval");
  const [interval, setInterval] = useState<BillingInterval>(
    requested === "month" ? "month" : "year",
  );
  const [pending, setPending] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const pro = plans.data.find((p) => p.key === "pro");
  const price = pro?.prices[interval];

  if (!pro || !price) return null;

  async function start() {
    setPending(true);
    setError(null);
    try {
      const { data } = await api<{ data: { url: string } }>(
        `/manage/companies/${billing.company.id}/checkout`,
        { method: "POST", body: { interval } },
      );
      track("Checkout", { interval });
      window.location.assign(data.url);
    } catch (e) {
      setError(e instanceof ApiError ? e.message : tAuth("errors.generic"));
      setPending(false);
    }
  }

  return (
    <section className="border-foreground flex flex-col gap-4 rounded-2xl border-2 p-4 sm:p-5">
      <div className="flex flex-col gap-1">
        <h2 className="text-lg font-semibold">{t("upgradeTitle")}</h2>
        <p className="text-sm text-zinc-600 dark:text-zinc-400">
          {tPricing("plans.pro.description")}
        </p>
      </div>
      <ul className="flex flex-col gap-2 text-sm">
        {(["translation", "chatTranslation", "requests", "ai"] as const).map((key) => (
          <li key={key} className="flex gap-2.5">
            <span aria-hidden>✓</span>
            <span>
              {key === "requests"
                ? tPricing("rows.requests", { count: pro.limits.daily_requests ?? 0 })
                : tPricing(`rows.${key}`)}
              {key === "ai" && <span className="text-zinc-500"> · {tPricing("soon")}</span>}
            </span>
          </li>
        ))}
      </ul>
      <IntervalSwitch value={interval} onChange={setInterval} />
      <p className="flex items-baseline gap-1.5">
        <span className="text-3xl font-semibold">
          {formatMoney(price.amount, plans.currency, locale)}
        </span>
        <span className="text-sm text-zinc-600 dark:text-zinc-400">
          {tPricing(`per.${interval}`)}
        </span>
      </p>
      {error && <Alert tone="error">{error}</Alert>}
      {billing.available ? (
        <Button onClick={() => void start()} loading={pending} className="sm:self-start">
          {t("upgrade")}
        </Button>
      ) : (
        <Alert>{t("unavailable")}</Alert>
      )}
      <p className="text-xs text-zinc-500">{t("checkoutNote")}</p>
    </section>
  );
}

/** Stripe's billing portal: payment method, billing details, invoices, cancellation. */
function PortalButton({ companyId }: { companyId: number }) {
  const t = useTranslations("Billing");
  const tAuth = useTranslations("Auth");
  const [pending, setPending] = useState(false);
  const [error, setError] = useState<string | null>(null);

  async function open() {
    setPending(true);
    setError(null);
    try {
      const { data } = await api<{ data: { url: string } }>(
        `/manage/companies/${companyId}/billing-portal`,
        { method: "POST" },
      );
      window.location.assign(data.url);
    } catch (e) {
      setError(e instanceof ApiError ? e.message : tAuth("errors.generic"));
      setPending(false);
    }
  }

  return (
    <div className="flex flex-col gap-2">
      {error && <Alert tone="error">{error}</Alert>}
      <Button
        variant="secondary"
        onClick={() => void open()}
        loading={pending}
        className="sm:self-start"
      >
        {t("manage")}
      </Button>
      <p className="text-xs text-zinc-500">{t("manageHint")}</p>
    </div>
  );
}

function Invoices({ billing }: { billing: Billing }) {
  const t = useTranslations("Billing");
  const locale = useLocale();
  const date = new Intl.DateTimeFormat(locale, { dateStyle: "medium" });

  return (
    <section className="flex flex-col gap-2">
      <h2 className="text-lg font-semibold">{t("invoices")}</h2>
      <ul className="flex flex-col divide-y divide-black/10 dark:divide-white/10">
        {billing.invoices.map((invoice) => (
          <li key={invoice.id} className="flex flex-wrap items-center gap-x-4 gap-y-1 py-3 text-sm">
            <span className="flex-1">
              {date.format(new Date(invoice.date))}
              {invoice.number && <span className="text-zinc-500"> · {invoice.number}</span>}
            </span>
            <span className="tabular-nums">
              {formatMoney(invoice.total, invoice.currency, locale)}
            </span>
            {invoice.status !== "paid" && (
              <Badge tone="warning">
                {t(`invoiceStatus.${invoice.status === "open" ? "open" : "other"}`)}
              </Badge>
            )}
            {invoice.url && (
              <a
                href={invoice.url}
                target="_blank"
                rel="noreferrer"
                className="underline underline-offset-4"
              >
                {t("viewInvoice")}
              </a>
            )}
            {invoice.pdf && (
              <a href={invoice.pdf} className="underline underline-offset-4">
                PDF
              </a>
            )}
          </li>
        ))}
      </ul>
    </section>
  );
}
