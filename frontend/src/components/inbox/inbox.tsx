"use client";

import { useCallback, useEffect, useState } from "react";
import { useSearchParams } from "next/navigation";
import { useLocale, useTranslations } from "next-intl";
import { Link, useRouter } from "@/i18n/navigation";
import { api } from "@/lib/api";
import { cn } from "@/lib/cn";
import { useConversationUpdates } from "@/lib/realtime";
import type { ConversationSummary, EditableCompany, InboxCounts } from "@/lib/types";
import { CompanyLogo } from "@/components/company/company-logo";
import { Badge } from "@/components/ui/badge";
import { buttonClass } from "@/components/ui/button";
import { Spinner } from "@/components/ui/spinner";
import { RequireAuth } from "@/components/auth/guards";

const BOXES = ["messages", "requests", "sent"] as const;
type Box = (typeof BOXES)[number];

export function Inbox() {
  return (
    <RequireAuth verified>
      <InboxContent />
    </RequireAuth>
  );
}

function InboxContent() {
  const t = useTranslations("Inbox");
  const router = useRouter();
  const search = useSearchParams();
  const [companies, setCompanies] = useState<EditableCompany[] | null>(null);
  const [counts, setCounts] = useState<InboxCounts>({});
  const [items, setItems] = useState<ConversationSummary[] | null>(null);

  const companyId = Number(search.get("company")) || companies?.[0]?.id || null;
  const box: Box = BOXES.find((b) => b === search.get("box")) ?? "messages";

  useEffect(() => {
    api<{ data: EditableCompany[] }>("/manage/companies")
      .then(({ data }) => setCompanies(data))
      .catch(() => setCompanies([]));
  }, []);

  const load = useCallback(() => {
    if (!companyId) return;
    api<{ data: InboxCounts }>("/conversations/counts").then(({ data }) => setCounts(data));
    api<{ data: ConversationSummary[] }>(`/conversations?company=${companyId}&box=${box}`)
      .then(({ data }) => setItems(data))
      .catch(() => setItems([]));
  }, [companyId, box]);

  useEffect(load, [load]);
  useConversationUpdates(companyId ? [companyId] : [], load);

  const go = (changes: { company?: number; box?: Box }) => {
    setItems(null);
    const next = { company: companyId, box, ...changes };
    router.replace(`/inbox?company=${next.company}&box=${next.box}`);
  };

  if (!companies) return <Spinner />;

  if (!companies.length) {
    return (
      <Page title={t("title")}>
        <p className="text-zinc-600 dark:text-zinc-400">{t("noCompany")}</p>
        <Link href="/onboarding" className={buttonClass("primary", "sm:self-start")}>
          {t("noCompanyAction")}
        </Link>
      </Page>
    );
  }

  const count = companyId ? counts[companyId] : undefined;

  return (
    <Page title={t("title")}>
      {companies.length > 1 && (
        <select
          value={companyId ?? ""}
          onChange={(e) => go({ company: Number(e.target.value), box: "messages" })}
          aria-label={t("company")}
          className="h-11 rounded-xl border border-black/15 bg-transparent px-3 sm:self-start dark:border-white/20"
        >
          {companies.map((c) => (
            <option key={c.id} value={c.id}>
              {c.name}
            </option>
          ))}
        </select>
      )}

      <nav className="flex gap-1 overflow-x-auto border-b border-black/10 dark:border-white/15">
        {BOXES.map((b) => {
          const n = b === "messages" ? count?.unread : b === "requests" ? count?.requests : 0;
          return (
            <button
              key={b}
              type="button"
              onClick={() => go({ box: b })}
              aria-current={b === box ? "page" : undefined}
              className={cn(
                "-mb-px flex h-11 shrink-0 items-center gap-2 border-b-2 px-3 text-sm font-medium",
                b === box ? "border-foreground" : "border-transparent text-zinc-500",
              )}
            >
              {t(`boxes.${b}`)}
              {!!n && (
                <span className="bg-foreground text-background rounded-full px-2 text-xs leading-5">
                  {n}
                </span>
              )}
            </button>
          );
        })}
      </nav>

      {!items ? (
        <Spinner />
      ) : items.length === 0 ? (
        <p className="py-8 text-center text-zinc-600 dark:text-zinc-400">{t(`empty.${box}`)}</p>
      ) : (
        <ul className="flex flex-col divide-y divide-black/10 dark:divide-white/10">
          {items.map((item) => (
            <li key={item.id}>
              <ConversationRow item={item} />
            </li>
          ))}
        </ul>
      )}
    </Page>
  );
}

function ConversationRow({ item }: { item: ConversationSummary }) {
  const t = useTranslations("Inbox");
  const tContact = useTranslations("Contact");
  const locale = useLocale();
  const at = item.last_message?.at ?? item.created_at;

  return (
    <Link
      href={`/inbox/${item.id}`}
      className="flex items-start gap-3 py-4 transition hover:bg-black/[.03] sm:px-2 dark:hover:bg-white/5"
    >
      <CompanyLogo
        logo={item.company.logo}
        name={item.company.name}
        className="size-11 rounded-xl"
      />
      <div className="flex min-w-0 flex-1 flex-col gap-0.5">
        <div className="flex items-baseline justify-between gap-2">
          <span className={cn("truncate", item.unread ? "font-semibold" : "font-medium")}>
            {item.company.name}
          </span>
          <time dateTime={at} className="shrink-0 text-xs text-zinc-500">
            {new Intl.DateTimeFormat(locale, { dateStyle: "short" }).format(new Date(at))}
          </time>
        </div>
        <span className={cn("truncate text-sm", item.unread && "font-semibold")}>
          {item.subject}
        </span>
        {item.last_message && (
          <span className="truncate text-sm text-zinc-600 dark:text-zinc-400">
            {item.last_message.mine && `${t("you")}: `}
            {item.last_message.excerpt || "📎"}
          </span>
        )}
        <div className="mt-1 flex flex-wrap gap-1.5">
          <Badge>{tContact(`purposes.${item.purpose}`)}</Badge>
          {item.status !== "open" && (
            <Badge tone={item.status === "declined" ? "warning" : undefined}>
              {t(`status.${item.status}`)}
            </Badge>
          )}
        </div>
      </div>
      {item.unread && (
        <span
          className="bg-foreground mt-2 size-2.5 shrink-0 rounded-full"
          aria-label={t("unread")}
        />
      )}
    </Link>
  );
}

function Page({ title, children }: { title: string; children: React.ReactNode }) {
  return (
    <section className="mx-auto flex w-full max-w-3xl flex-col gap-4 px-4 py-6 sm:px-6 sm:py-10">
      <h1 className="text-2xl font-semibold tracking-tight sm:text-3xl">{title}</h1>
      {children}
    </section>
  );
}
