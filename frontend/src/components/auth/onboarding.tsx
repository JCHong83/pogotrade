"use client";

import { useEffect, useState } from "react";
import { useTranslations } from "next-intl";
import { Link, useRouter } from "@/i18n/navigation";
import { api, ApiError } from "@/lib/api";
import type { EditableCompany, ReceivedInvitation } from "@/lib/types";
import { Alert } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { buttonClass } from "@/components/ui/button";
import { RemoteImage } from "@/components/ui/remote-image";
import { Spinner } from "@/components/ui/spinner";
import { useAuth } from "./auth-provider";
import { CompanySearch } from "@/components/claim/company-search";
import { RequireAuth } from "./guards";

export function Onboarding() {
  return (
    <RequireAuth verified>
      <OnboardingContent />
    </RequireAuth>
  );
}

/** The account home: your companies, or the ways to get started. */
function OnboardingContent() {
  const t = useTranslations("Onboarding");
  const tManage = useTranslations("Manage");
  const tAccount = useTranslations("Account");
  const { user } = useAuth();
  const [companies, setCompanies] = useState<EditableCompany[] | null>(null);
  const [invitations, setInvitations] = useState<ReceivedInvitation[]>([]);

  useEffect(() => {
    api<{ data: EditableCompany[] }>("/manage/companies")
      .then(({ data }) => setCompanies(data))
      .catch(() => setCompanies([]));
    api<{ data: ReceivedInvitation[] }>("/invitations")
      .then(({ data }) => setInvitations(data))
      .catch(() => undefined);
  }, []);

  if (!companies) return <Spinner />;

  return (
    <section className="mx-auto flex w-full max-w-3xl flex-col gap-6 px-4 py-8 sm:px-6 sm:py-16">
      <div className="flex flex-col gap-2">
        <h1 className="text-2xl font-semibold tracking-tight sm:text-3xl">
          {t("welcome", { name: user?.name ?? "" })}
        </h1>
        <p className="text-zinc-600 dark:text-zinc-400">
          {companies.length ? t("yourCompanies") : t("subtitle")}
        </p>
        <Link href="/account" className="self-start text-sm underline underline-offset-4">
          {tAccount("link")}
        </Link>
      </div>

      {invitations.length > 0 && (
        <Invitations
          invitations={invitations}
          onDeclined={(id) => setInvitations((list) => list.filter((i) => i.id !== id))}
        />
      )}

      {companies.length > 0 && (
        <ul className="flex flex-col gap-3">
          {companies.map((company) => (
            <li key={company.id}>
              <Link
                href={`/manage/companies/${company.id}`}
                className="flex items-center gap-4 rounded-2xl border border-black/10 p-4 transition hover:bg-black/[.03] dark:border-white/15 dark:hover:bg-white/5"
              >
                <div className="flex size-12 shrink-0 items-center justify-center overflow-hidden rounded-xl bg-black/5 font-semibold dark:bg-white/10">
                  {company.logo ? (
                    <RemoteImage src={company.logo.sm} alt="" className="size-full object-cover" />
                  ) : (
                    company.name.slice(0, 1).toUpperCase()
                  )}
                </div>
                <span className="flex-1 font-medium">{company.name}</span>
                <Badge tone={company.status === "published" ? "success" : "warning"}>
                  {tManage(`status.${company.status}`)}
                </Badge>
              </Link>
            </li>
          ))}
        </ul>
      )}

      <div className="flex flex-col gap-2 rounded-2xl border border-black/10 p-5 dark:border-white/15">
        <h2 className="text-lg font-semibold">{t("findTitle")}</h2>
        <p className="text-sm text-zinc-600 dark:text-zinc-400">{t("findText")}</p>
        <CompanySearch />
      </div>

      <ul className="grid gap-4 sm:grid-cols-2">
        <li className="flex flex-col gap-3 rounded-2xl border border-black/10 p-5 dark:border-white/15">
          <h2 className="text-lg font-semibold">{t("createTitle")}</h2>
          <p className="flex-1 text-sm text-zinc-600 dark:text-zinc-400">{t("createText")}</p>
          <Link
            href="/manage/companies/new"
            className={buttonClass(companies.length ? "secondary" : "primary")}
          >
            {t("createAction")}
          </Link>
        </li>
        <li className="flex flex-col gap-3 rounded-2xl border border-black/10 p-5 dark:border-white/15">
          <h2 className="text-lg font-semibold">{t("joinTitle")}</h2>
          <p className="text-sm text-zinc-600 dark:text-zinc-400">
            {t("joinText", { email: user?.email ?? "" })}
          </p>
        </li>
      </ul>
    </section>
  );
}

/** Invitations to join a company's team, sent to the user's email address. */
function Invitations({
  invitations,
  onDeclined,
}: {
  invitations: ReceivedInvitation[];
  onDeclined: (id: number) => void;
}) {
  const t = useTranslations("Onboarding");
  const tTeam = useTranslations("Team");
  const tAuth = useTranslations("Auth");
  const router = useRouter();
  const [busy, setBusy] = useState<number | null>(null);
  const [error, setError] = useState<string | null>(null);

  async function answer(id: number, accept: boolean) {
    setBusy(id);
    setError(null);
    try {
      if (accept) {
        const { data } = await api<{ data: { company_id: number } }>(`/invitations/${id}/accept`, {
          method: "POST",
        });
        router.push(`/manage/companies/${data.company_id}`);
      } else {
        await api(`/invitations/${id}/decline`, { method: "POST" });
        onDeclined(id);
      }
    } catch (e) {
      setError(e instanceof ApiError ? e.message : tAuth("errors.generic"));
    } finally {
      setBusy(null);
    }
  }

  return (
    <section className="flex flex-col gap-3">
      <h2 className="text-lg font-semibold">{t("invitationsTitle")}</h2>
      {error && <Alert tone="error">{error}</Alert>}
      <ul className="flex flex-col gap-3">
        {invitations.map((i) => (
          <li
            key={i.id}
            className="flex flex-col gap-3 rounded-2xl border border-black/10 p-4 sm:flex-row sm:items-center dark:border-white/15"
          >
            <div className="flex min-w-0 flex-1 flex-col">
              <span className="font-medium">{i.company.name}</span>
              <span className="text-sm text-zinc-600 dark:text-zinc-400">
                {i.invited_by
                  ? t("invitedBy", { name: i.invited_by, role: tTeam(`roles.${i.role}`) })
                  : tTeam(`roles.${i.role}`)}
              </span>
            </div>
            <div className="flex flex-col gap-2 sm:flex-row">
              <Button
                loading={busy === i.id}
                disabled={busy !== null}
                onClick={() => void answer(i.id, true)}
                className="h-11"
              >
                {t("accept")}
              </Button>
              <Button
                variant="ghost"
                disabled={busy !== null}
                onClick={() => void answer(i.id, false)}
                className="h-11"
              >
                {t("decline")}
              </Button>
            </div>
          </li>
        ))}
      </ul>
    </section>
  );
}
