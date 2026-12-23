"use client";

import { useCallback, useEffect, useState } from "react";
import { useParams } from "next/navigation";
import { useLocale, useTranslations } from "next-intl";
import { Link, useRouter } from "@/i18n/navigation";
import { api, ApiError } from "@/lib/api";
import { cn } from "@/lib/cn";
import type { CompanyRole, Team, TeamMember } from "@/lib/types";
import { RequireAuth } from "@/components/auth/guards";
import { useFormSubmit } from "@/components/auth/use-form";
import { Alert } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Field, SelectField } from "@/components/ui/field";
import { Spinner } from "@/components/ui/spinner";

const ROLES: CompanyRole[] = ["owner", "admin", "member"];

export function TeamManager() {
  return (
    <RequireAuth verified>
      <TeamContent />
    </RequireAuth>
  );
}

function TeamContent() {
  const t = useTranslations("Team");
  const tManage = useTranslations("Manage");
  const { id } = useParams<{ id: string }>();
  const [team, setTeam] = useState<Team | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [actionError, setActionError] = useState<string | null>(null);
  const router = useRouter();

  const load = useCallback(() => {
    api<{ data: Team }>(`/manage/companies/${id}/team`)
      .then(({ data }) => setTeam(data))
      .catch((e) =>
        setError(
          e instanceof ApiError && e.status === 403 ? tManage("noAccess") : tManage("loadError"),
        ),
      );
  }, [id, tManage]);

  useEffect(load, [load]);

  /** Run a change, then reload; errors (e.g. "keep an owner") show above the list. */
  const act = async (action: () => Promise<unknown>) => {
    setActionError(null);
    try {
      await action();
      load();
    } catch (e) {
      setActionError(e instanceof ApiError ? e.message : tManage("loadError"));
    }
  };

  if (error) {
    return (
      <div className="mx-auto w-full max-w-3xl px-4 py-8">
        <Alert tone="error">{error}</Alert>
      </div>
    );
  }
  if (!team) return <Spinner />;

  const canInvite = team.role === "owner" || team.role === "admin";
  const base = `/manage/companies/${team.company.id}`;

  const canRemove = (m: TeamMember) =>
    m.you || team.role === "owner" || (team.role === "admin" && m.role === "member");

  const remove = (m: TeamMember) => {
    if (!window.confirm(m.you ? t("confirmLeave") : t("confirmRemove", { name: m.name }))) return;
    void act(async () => {
      await api(`${base}/members/${m.id}`, { method: "DELETE" });
      // Having left, you no longer see this company.
      if (m.you) router.replace("/onboarding");
    });
  };

  return (
    <div className="mx-auto flex w-full max-w-3xl flex-col gap-6 px-4 py-6 sm:px-6 sm:py-10">
      <div className="flex flex-col gap-2">
        <Link
          href={base}
          className="self-start text-sm text-zinc-600 hover:underline dark:text-zinc-400"
        >
          ← {t("backToDashboard")}
        </Link>
        <h1 className="text-2xl font-semibold tracking-tight sm:text-3xl">{t("title")}</h1>
        <p className="text-zinc-600 dark:text-zinc-400">
          {t("subtitle", { company: team.company.name })}
        </p>
      </div>

      {canInvite && <InviteForm companyId={team.company.id} role={team.role} onInvited={load} />}

      {actionError && <Alert tone="error">{actionError}</Alert>}

      <section className="flex flex-col gap-2">
        <h2 className="text-lg font-semibold">
          {t("members")}{" "}
          <span className="font-normal text-zinc-500">
            {team.limit === null ? team.members.length : `${team.members.length} / ${team.limit}`}
          </span>
        </h2>
        <ul className="flex flex-col divide-y divide-black/10 dark:divide-white/10">
          {team.members.map((m) => (
            <li key={m.id} className="flex flex-col gap-3 py-4 sm:flex-row sm:items-center">
              <div className="flex min-w-0 flex-1 flex-col">
                <span className="truncate font-medium">
                  {m.name} {m.you && <span className="text-zinc-500">({t("you")})</span>}
                </span>
                <span className="truncate text-sm text-zinc-600 dark:text-zinc-400">{m.email}</span>
              </div>
              <div className="flex items-center gap-2">
                {team.role === "owner" ? (
                  <select
                    value={m.role}
                    aria-label={t("roleOf", { name: m.name })}
                    onChange={(e) =>
                      void act(() =>
                        api(`${base}/members/${m.id}`, {
                          method: "PATCH",
                          body: { role: e.target.value },
                        }),
                      )
                    }
                    className="h-11 min-w-0 flex-1 rounded-xl border border-black/15 bg-transparent px-3 text-sm sm:flex-none dark:border-white/20"
                  >
                    {ROLES.map((r) => (
                      <option key={r} value={r}>
                        {t(`roles.${r}`)}
                      </option>
                    ))}
                  </select>
                ) : (
                  <Badge>{t(`roles.${m.role}`)}</Badge>
                )}
                {canRemove(m) && (
                  <SmallButton
                    className="px-3 text-sm text-red-700 dark:text-red-400"
                    onClick={() => remove(m)}
                  >
                    {m.you ? t("leave") : t("remove")}
                  </SmallButton>
                )}
              </div>
            </li>
          ))}
        </ul>
        <p className="text-sm text-zinc-600 dark:text-zinc-400">{t("rolesHint")}</p>
      </section>

      {canInvite && team.invitations.length > 0 && (
        <InvitationList
          team={team}
          onCancel={(id) => act(() => api(`${base}/invitations/${id}`, { method: "DELETE" }))}
        />
      )}
    </div>
  );
}

function InviteForm({
  companyId,
  role,
  onInvited,
}: {
  companyId: number;
  role: CompanyRole;
  onInvited: () => void;
}) {
  const t = useTranslations("Team");
  const tAuth = useTranslations("Auth");
  const { pending, submit, fieldError, formError } = useFormSubmit();
  const [sent, setSent] = useState<string | null>(null);
  // Admins invite plain members; owners choose.
  const roles: CompanyRole[] = role === "owner" ? ["member", "admin"] : ["member"];

  function onSubmit(e: React.FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const form = e.currentTarget;
    const values = new FormData(form);
    setSent(null);
    void submit(async () => {
      const { data } = await api<{ data: { email: string } }>(
        `/manage/companies/${companyId}/invitations`,
        { method: "POST", body: { email: values.get("email"), role: values.get("role") } },
      );
      setSent(data.email);
      form.reset();
      onInvited();
    }, tAuth("errors.generic"));
  }

  return (
    <form
      onSubmit={onSubmit}
      noValidate
      className="flex flex-col gap-4 rounded-2xl border border-black/10 p-4 sm:p-5 dark:border-white/15"
    >
      <h2 className="text-lg font-semibold">{t("inviteTitle")}</h2>
      {formError && <Alert tone="error">{formError}</Alert>}
      {sent && <Alert tone="success">{t("inviteSent", { email: sent })}</Alert>}
      <div className="grid gap-4 sm:grid-cols-[1fr_12rem]">
        <Field
          label={t("email")}
          name="email"
          type="email"
          autoComplete="off"
          required
          error={fieldError("email")}
          hint={t("emailHint")}
        />
        <SelectField
          label={t("role")}
          name="role"
          defaultValue="member"
          error={fieldError("role")}
          options={roles.map((r) => ({ value: r, label: t(`roles.${r}`) }))}
        />
      </div>
      <Button type="submit" loading={pending} className="sm:self-start">
        {t("invite")}
      </Button>
    </form>
  );
}

function InvitationList({ team, onCancel }: { team: Team; onCancel: (id: number) => void }) {
  const t = useTranslations("Team");
  const locale = useLocale();
  const date = new Intl.DateTimeFormat(locale, { dateStyle: "medium" });

  return (
    <section className="flex flex-col gap-2">
      <h2 className="text-lg font-semibold">{t("invitations")}</h2>
      <ul className="flex flex-col divide-y divide-black/10 dark:divide-white/10">
        {team.invitations.map((i) => (
          <li key={i.id} className="flex flex-col gap-2 py-4 sm:flex-row sm:items-center">
            <div className="flex min-w-0 flex-1 flex-col">
              <span className="truncate font-medium">{i.email}</span>
              <span className="text-sm text-zinc-600 dark:text-zinc-400">
                {t(`roles.${i.role}`)} ·{" "}
                {i.expired
                  ? t("expired")
                  : t("expires", { date: date.format(new Date(i.expires_at)) })}
              </span>
            </div>
            <SmallButton
              className="self-start px-3 text-sm sm:self-auto"
              onClick={() => onCancel(i.id)}
            >
              {t("cancelInvitation")}
            </SmallButton>
          </li>
        ))}
      </ul>
    </section>
  );
}

/** A compact text button for row actions (the shared Button is full-width on phones). */
function SmallButton({ className, ...props }: React.ComponentProps<"button">) {
  return (
    <button
      type="button"
      className={cn(
        "h-11 shrink-0 rounded-xl px-3 text-sm font-medium hover:bg-black/5 dark:hover:bg-white/10",
        className,
      )}
      {...props}
    />
  );
}
