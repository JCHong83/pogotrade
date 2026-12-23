"use client";

import { useCallback, useEffect, useState } from "react";
import { useParams } from "next/navigation";
import { useLocale, useTranslations } from "next-intl";
import { Link } from "@/i18n/navigation";
import { api, ApiError } from "@/lib/api";
import { cn } from "@/lib/cn";
import { useConversationUpdates } from "@/lib/realtime";
import type { CompletenessKey, Dashboard, StatTotals, Usage } from "@/lib/types";
import { RequireAuth } from "@/components/auth/guards";
import { CompanyLogo } from "@/components/company/company-logo";
import { Alert } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { buttonClass } from "@/components/ui/button";
import { Spinner } from "@/components/ui/spinner";
import { ViewsChart } from "./views-chart";

/** Where in the editor each part of the completeness score is filled in. */
const CHECK_SECTION: Record<CompletenessKey, string | null> = {
  claimed: null,
  description: "texts",
  tagline: "texts",
  logo: "profile",
  website: "profile",
  city: "profile",
  products: "products",
};

const TILES = ["profile_views", "search_appearances", "contact_requests"] as const;

export function CompanyDashboard() {
  return (
    <RequireAuth verified>
      <DashboardContent />
    </RequireAuth>
  );
}

function DashboardContent() {
  const t = useTranslations("Dashboard");
  const tManage = useTranslations("Manage");
  const { id } = useParams<{ id: string }>();
  const [data, setData] = useState<Dashboard | null>(null);
  const [error, setError] = useState<string | null>(null);

  const load = useCallback(() => {
    api<{ data: Dashboard }>(`/manage/companies/${id}/dashboard`)
      .then(({ data }) => setData(data))
      .catch((e) =>
        setError(
          e instanceof ApiError && e.status === 403 ? tManage("noAccess") : tManage("loadError"),
        ),
      );
  }, [id, tManage]);

  useEffect(load, [load]);
  // New requests and messages update the inbox card live.
  useConversationUpdates(data ? [data.company.id] : [], load);

  if (error) {
    return (
      <div className="mx-auto w-full max-w-5xl px-4 py-8">
        <Alert tone="error">{error}</Alert>
      </div>
    );
  }
  if (!data) return <Spinner />;

  const { company } = data;
  const canEdit = company.role === "owner" || company.role === "admin";
  const base = `/manage/companies/${company.id}`;

  return (
    <div className="mx-auto flex w-full max-w-5xl flex-col gap-6 px-4 py-6 sm:px-6 sm:py-10">
      <header className="flex flex-col gap-4">
        <Link
          href="/onboarding"
          className="self-start text-sm text-zinc-600 hover:underline dark:text-zinc-400"
        >
          ← {t("allCompanies")}
        </Link>
        <div className="flex items-center gap-4">
          <CompanyLogo logo={company.logo} name={company.name} className="size-14 sm:size-16" />
          <div className="flex min-w-0 flex-col gap-1">
            <h1 className="truncate text-2xl font-semibold tracking-tight sm:text-3xl">
              {company.name}
            </h1>
            <div className="flex flex-wrap gap-1.5">
              <Badge tone={company.status === "published" ? "success" : "warning"}>
                {tManage(`status.${company.status}`)}
              </Badge>
              {company.suspended && <Badge tone="danger">{t("suspended")}</Badge>}
              <Badge>{t(`roles.${company.role}`)}</Badge>
            </div>
          </div>
        </div>
        <div className="flex flex-col gap-3 sm:flex-row">
          <Link href={`${base}/edit`} className={buttonClass("primary")}>
            {canEdit ? t("editProfile") : t("viewProfile")}
          </Link>
          {company.status === "published" && !company.suspended && (
            <Link
              href={`/companies/${company.slug}`}
              target="_blank"
              className={buttonClass("secondary")}
            >
              {tManage("viewPage")}
            </Link>
          )}
        </div>
        {company.suspended && <Alert tone="error">{t("suspendedNote")}</Alert>}
        {company.status === "draft" && !company.suspended && (
          <Alert>{canEdit ? t("draftNote") : t("draftNoteMember")}</Alert>
        )}
      </header>

      <Card title={t("visibility")} hint={t("periodHint", { days: data.stats.period_days })}>
        <ul className="grid gap-3 sm:grid-cols-3">
          {TILES.map((key) => (
            <li key={key}>
              <StatTile metric={key} totals={data.stats.totals} previous={data.stats.previous} />
            </li>
          ))}
        </ul>
        <ViewsChart days={data.stats.days} />
      </Card>

      <div className="grid gap-6 lg:grid-cols-2">
        <InboxCard data={data} />
        <CompletenessCard data={data} canEdit={canEdit} />
        <TeamCard data={data} />
        <PlanCard data={data} />
      </div>
    </div>
  );
}

function Card({
  title,
  hint,
  action,
  children,
}: {
  title: string;
  hint?: string;
  action?: React.ReactNode;
  children: React.ReactNode;
}) {
  return (
    <section className="flex min-w-0 flex-col gap-4 rounded-2xl border border-black/10 p-4 sm:p-5 dark:border-white/15">
      <div className="flex flex-col gap-0.5">
        <h2 className="text-lg font-semibold">{title}</h2>
        {hint && <p className="text-sm text-zinc-600 dark:text-zinc-400">{hint}</p>}
      </div>
      {children}
      {action && <div className="mt-auto flex flex-col sm:flex-row">{action}</div>}
    </section>
  );
}

function StatTile({
  metric,
  totals,
  previous,
}: {
  metric: keyof StatTotals;
  totals: StatTotals;
  previous: StatTotals;
}) {
  const t = useTranslations("Dashboard");
  const locale = useLocale();
  const value = totals[metric];
  const before = previous[metric];

  let change: string;
  if (value === before) change = t("delta.same");
  else if (before === 0) change = t("delta.new");
  else {
    const pct = Math.round(((value - before) / before) * 100);
    change = t(pct >= 0 ? "delta.up" : "delta.down", { pct: Math.abs(pct) });
  }

  return (
    <div className="flex h-full flex-col gap-1 rounded-xl bg-black/[.03] p-4 dark:bg-white/5">
      <span className="text-sm text-zinc-600 dark:text-zinc-400">{t(`tiles.${metric}`)}</span>
      <span className="text-3xl font-semibold tracking-tight tabular-nums">
        {new Intl.NumberFormat(locale).format(value)}
      </span>
      <span className="text-xs text-zinc-600 dark:text-zinc-400">
        {value !== before && before !== 0 && (
          <span aria-hidden>{value > before ? "▲ " : "▼ "}</span>
        )}
        {change}
      </span>
    </div>
  );
}

function InboxCard({ data }: { data: Dashboard }) {
  const t = useTranslations("Dashboard");
  const tContact = useTranslations("Contact");
  const locale = useLocale();
  const { inbox, company } = data;
  const inboxHref = `/inbox?company=${company.id}`;

  return (
    <Card
      title={t("inbox")}
      action={
        <Link href={inboxHref} className={buttonClass("secondary")}>
          {t("openInbox")}
        </Link>
      }
    >
      <div className="grid grid-cols-2 gap-3">
        <Link
          href={`${inboxHref}&box=messages`}
          className="flex flex-col rounded-xl bg-black/[.03] p-4 hover:bg-black/[.06] dark:bg-white/5 dark:hover:bg-white/10"
        >
          <span className="text-2xl font-semibold tabular-nums">{inbox.unread}</span>
          <span className="text-sm text-zinc-600 dark:text-zinc-400">{t("unread")}</span>
        </Link>
        <Link
          href={`${inboxHref}&box=requests`}
          className="flex flex-col rounded-xl bg-black/[.03] p-4 hover:bg-black/[.06] dark:bg-white/5 dark:hover:bg-white/10"
        >
          <span className="text-2xl font-semibold tabular-nums">{inbox.requests}</span>
          <span className="text-sm text-zinc-600 dark:text-zinc-400">{t("pendingRequests")}</span>
        </Link>
      </div>

      {inbox.recent_requests.length > 0 ? (
        <ul className="flex flex-col divide-y divide-black/10 dark:divide-white/10">
          {inbox.recent_requests.map((r) => (
            <li key={r.id}>
              <Link
                href={`/inbox/${r.id}`}
                className="flex items-center gap-3 py-3 hover:bg-black/[.03] sm:px-2 dark:hover:bg-white/5"
              >
                <CompanyLogo
                  logo={r.company.logo}
                  name={r.company.name}
                  className="size-10 rounded-xl"
                />
                <div className="flex min-w-0 flex-1 flex-col">
                  <span className="truncate font-medium">{r.company.name}</span>
                  <span className="truncate text-sm text-zinc-600 dark:text-zinc-400">
                    {tContact(`purposes.${r.purpose}`)} · {r.subject}
                  </span>
                </div>
                <time dateTime={r.created_at} className="shrink-0 text-xs text-zinc-500">
                  {new Intl.DateTimeFormat(locale, { dateStyle: "short" }).format(
                    new Date(r.created_at),
                  )}
                </time>
              </Link>
            </li>
          ))}
        </ul>
      ) : (
        <p className="text-sm text-zinc-600 dark:text-zinc-400">{t("noRequests")}</p>
      )}
    </Card>
  );
}

/** A filled bar against a limit; the track is the same hue, lighter. */
function Meter({ value, max, label }: { value: number; max: number; label: string }) {
  const pct = Math.min(100, Math.round((value / max) * 100));
  return (
    <div
      role="meter"
      aria-label={label}
      aria-valuenow={value}
      aria-valuemin={0}
      aria-valuemax={max}
      className="h-2 overflow-hidden rounded-full bg-[#257de0]/20 dark:bg-[#338ced]/25"
    >
      <div
        className="h-full rounded-full bg-[#257de0] dark:bg-[#338ced]"
        style={{ width: `${pct}%` }}
      />
    </div>
  );
}

function CompletenessCard({ data, canEdit }: { data: Dashboard; canEdit: boolean }) {
  const t = useTranslations("Dashboard");
  const { score, checks } = data.completeness;
  const base = `/manage/companies/${data.company.id}/edit`;
  // Being claimed is a given for the company's own team; list the rest.
  const items = checks.filter((c) => c.key !== "claimed");

  return (
    <Card title={t("completeness")} hint={t("completenessHint")}>
      <div className="flex flex-col gap-2">
        <div className="flex items-baseline justify-between">
          <span className="text-3xl font-semibold tabular-nums">{score}%</span>
          {score === 100 && <Badge tone="success">✓ {t("complete")}</Badge>}
        </div>
        <Meter value={score} max={100} label={t("completeness")} />
      </div>
      <ul className="flex flex-col gap-1">
        {items.map((c) => {
          const section = CHECK_SECTION[c.key];
          const label = (
            <>
              <span
                aria-hidden
                className={cn(
                  "flex size-5 shrink-0 items-center justify-center rounded-full text-xs",
                  c.done
                    ? "bg-foreground text-background"
                    : "border border-black/25 dark:border-white/30",
                )}
              >
                {c.done && "✓"}
              </span>
              <span className={cn("flex-1", c.done && "text-zinc-500 line-through")}>
                {t(`checks.${c.key}`)}
                <span className="sr-only">{c.done ? ` (${t("done")})` : ` (${t("todo")})`}</span>
              </span>
              {!c.done && <span className="text-xs text-zinc-500 tabular-nums">+{c.points}</span>}
            </>
          );
          return (
            <li key={c.key}>
              {!c.done && canEdit && section ? (
                <Link
                  href={`${base}?section=${section}`}
                  className="flex min-h-11 items-center gap-3 rounded-lg px-2 text-sm hover:bg-black/[.03] dark:hover:bg-white/5"
                >
                  {label}
                </Link>
              ) : (
                <div className="flex min-h-11 items-center gap-3 px-2 text-sm">{label}</div>
              )}
            </li>
          );
        })}
      </ul>
    </Card>
  );
}

function TeamCard({ data }: { data: Dashboard }) {
  const t = useTranslations("Dashboard");
  const { team } = data;

  return (
    <Card
      title={t("team")}
      action={
        <Link
          href={`/manage/companies/${data.company.id}/team`}
          className={buttonClass("secondary")}
        >
          {team.invitations === null ? t("viewTeam") : t("manageTeam")}
        </Link>
      }
    >
      <p className="text-sm">
        {t("members", { count: team.members })}
        {!!team.invitations && <> · {t("openInvitations", { count: team.invitations })}</>}
      </p>
      <p className="text-sm text-zinc-600 dark:text-zinc-400">{t("teamHint")}</p>
    </Card>
  );
}

function PlanCard({ data }: { data: Dashboard }) {
  const t = useTranslations("Dashboard");
  const locale = useLocale();
  const number = new Intl.NumberFormat(locale);
  const rows = Object.entries(data.plan.usage) as [keyof Dashboard["plan"]["usage"], Usage][];

  const isOwner = data.company.role === "owner";
  const isFree = data.plan.key === "free";

  return (
    <Card
      title={t("plan")}
      action={
        <Link
          href={isOwner ? `/manage/companies/${data.company.id}/billing` : "/pricing"}
          className={buttonClass(isOwner && isFree ? "primary" : "secondary")}
        >
          {!isOwner ? t("seePlans") : isFree ? t("upgrade") : t("manageBilling")}
        </Link>
      }
    >
      <div className="flex items-center gap-2">
        <span className="text-xl font-semibold">
          {t(`plans.${data.plan.key as "free" | "pro"}`)}
        </span>
      </div>
      <ul className="flex flex-col gap-4">
        {rows.map(([key, usage]) => (
          <li key={key} className="flex flex-col gap-1.5">
            <div className="flex items-baseline justify-between gap-3 text-sm">
              <span>{t(`usage.${key}`)}</span>
              <span className="text-zinc-600 tabular-nums dark:text-zinc-400">
                {usage.limit === null
                  ? `${number.format(usage.used)} · ${t("unlimited")}`
                  : t("usedOf", {
                      used: number.format(usage.used),
                      limit: number.format(usage.limit),
                    })}
              </span>
            </div>
            {usage.limit !== null && (
              <Meter value={usage.used} max={usage.limit} label={t(`usage.${key}`)} />
            )}
          </li>
        ))}
      </ul>
      {isFree && <p className="text-sm text-zinc-600 dark:text-zinc-400">{t("proPitch")}</p>}
    </Card>
  );
}
