"use client";

import { useLocale, useTranslations } from "next-intl";
import { useEffect, useState } from "react";
import { RequireAuth } from "@/components/auth/guards";
import { useAuth } from "@/components/auth/auth-provider";
import { useFormSubmit } from "@/components/auth/use-form";
import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Field } from "@/components/ui/field";
import { Link } from "@/i18n/navigation";
import { api, type User } from "@/lib/api";

type CompanyRef = { id: number; name: string };
type DeletionPreview = { blocking: CompanyRef[]; deleted: CompanyRef[]; released: CompanyRef[] };

export function AccountSettings() {
  return (
    <RequireAuth>
      <div className="mx-auto flex w-full max-w-2xl flex-col gap-6 px-4 py-8 sm:px-6 sm:py-14">
        <Settings />
      </div>
    </RequireAuth>
  );
}

function Settings() {
  const t = useTranslations("Account");

  return (
    <>
      <div className="flex flex-col gap-1">
        <Link
          href="/onboarding"
          className="self-start text-sm text-zinc-600 hover:underline dark:text-zinc-400"
        >
          ← {t("back")}
        </Link>
        <h1 className="text-2xl font-semibold tracking-tight sm:text-3xl">{t("title")}</h1>
      </div>
      <Profile />
      <Email />
      <ChangePassword />
      <Export />
      <Delete />
    </>
  );
}

function Section({ title, children }: { title: string; children: React.ReactNode }) {
  return (
    <section className="flex flex-col gap-4 rounded-2xl border border-black/10 p-4 sm:p-6 dark:border-white/15">
      <h2 className="text-lg font-semibold">{title}</h2>
      {children}
    </section>
  );
}

function Profile() {
  const t = useTranslations("Account");
  const tAuth = useTranslations("Auth");
  const { user, setUser } = useAuth();
  const { pending, submit, fieldError, formError } = useFormSubmit();
  const [saved, setSaved] = useState(false);

  return (
    <Section title={t("profile")}>
      <form
        className="flex flex-col gap-4"
        onSubmit={(e) => {
          e.preventDefault();
          const name = String(new FormData(e.currentTarget).get("name") ?? "");
          setSaved(false);
          void submit(async () => {
            const { data } = await api<{ data: User }>("/user", {
              method: "PATCH",
              body: { name },
            });
            setUser(data);
            setSaved(true);
          }, tAuth("errors.generic"));
        }}
      >
        {formError && <Alert tone="error">{formError}</Alert>}
        {saved && <Alert tone="success">{t("saved")}</Alert>}
        <Field
          label={t("name")}
          name="name"
          defaultValue={user?.name}
          required
          error={fieldError("name")}
        />
        <p className="text-sm text-zinc-600 dark:text-zinc-400">{t("languageHint")}</p>
        <Button type="submit" loading={pending} className="sm:self-start">
          {t("save")}
        </Button>
      </form>
    </Section>
  );
}

function Email() {
  const t = useTranslations("Account");
  const tAuth = useTranslations("Auth");
  const { user, setUser } = useAuth();
  const { pending, submit, fieldError, formError } = useFormSubmit();

  return (
    <Section title={t("email")}>
      <p className="text-sm text-zinc-600 dark:text-zinc-400">
        {t("emailCurrent", { email: user?.email ?? "" })}
      </p>
      {user?.pending_email ? (
        <>
          <Alert>{t("emailPending", { email: user.pending_email })}</Alert>
          <Button
            variant="secondary"
            loading={pending}
            className="sm:self-start"
            onClick={() =>
              void submit(async () => {
                const { data } = await api<{ data: User }>("/user/email", { method: "DELETE" });
                setUser(data);
              }, tAuth("errors.generic"))
            }
          >
            {t("emailCancel")}
          </Button>
        </>
      ) : (
        <form
          className="flex flex-col gap-4"
          onSubmit={(e) => {
            e.preventDefault();
            const form = new FormData(e.currentTarget);
            void submit(async () => {
              const { data } = await api<{ data: User }>("/user/email", {
                method: "PUT",
                body: { email: form.get("email"), password: form.get("password") },
              });
              setUser(data);
            }, tAuth("errors.generic"));
          }}
        >
          {formError && <Alert tone="error">{formError}</Alert>}
          <Field
            label={t("newEmail")}
            name="email"
            type="email"
            autoComplete="email"
            required
            error={fieldError("email")}
          />
          <Field
            label={t("currentPassword")}
            name="password"
            type="password"
            autoComplete="current-password"
            required
            error={fieldError("password")}
          />
          <Button type="submit" variant="secondary" loading={pending} className="sm:self-start">
            {t("emailChange")}
          </Button>
        </form>
      )}
    </Section>
  );
}

function ChangePassword() {
  const t = useTranslations("Account");
  const tAuth = useTranslations("Auth");
  const { pending, submit, fieldError, formError } = useFormSubmit();
  const [saved, setSaved] = useState(false);

  return (
    <Section title={t("passwordTitle")}>
      <form
        className="flex flex-col gap-4"
        onSubmit={(e) => {
          e.preventDefault();
          const formElement = e.currentTarget;
          const form = new FormData(formElement);
          setSaved(false);
          void submit(async () => {
            await api("/user/password", {
              method: "PUT",
              body: {
                current_password: form.get("current_password"),
                password: form.get("password"),
                password_confirmation: form.get("password_confirmation"),
              },
            });
            formElement.reset();
            setSaved(true);
          }, tAuth("errors.generic"));
        }}
      >
        {formError && <Alert tone="error">{formError}</Alert>}
        {saved && <Alert tone="success">{t("passwordChanged")}</Alert>}
        <Field
          label={t("currentPassword")}
          name="current_password"
          type="password"
          autoComplete="current-password"
          required
          error={fieldError("current_password")}
        />
        <Field
          label={t("newPassword")}
          name="password"
          type="password"
          autoComplete="new-password"
          required
          hint={tAuth("fields.passwordHint")}
          error={fieldError("password")}
        />
        <Field
          label={t("confirmPassword")}
          name="password_confirmation"
          type="password"
          autoComplete="new-password"
          required
        />
        <Button type="submit" variant="secondary" loading={pending} className="sm:self-start">
          {t("passwordChange")}
        </Button>
      </form>
    </Section>
  );
}

function Export() {
  const t = useTranslations("Account");
  const tAuth = useTranslations("Auth");
  const [pending, setPending] = useState(false);
  const [error, setError] = useState<string | null>(null);

  async function download() {
    setPending(true);
    setError(null);
    try {
      const data = await api<unknown>("/user/export");
      const blob = new Blob([JSON.stringify(data, null, 2)], { type: "application/json" });
      const url = URL.createObjectURL(blob);
      const a = document.createElement("a");
      a.href = url;
      a.download = `pogo-trade-data-${new Date().toISOString().slice(0, 10)}.json`;
      a.click();
      URL.revokeObjectURL(url);
    } catch {
      setError(tAuth("errors.generic"));
    } finally {
      setPending(false);
    }
  }

  return (
    <Section title={t("exportTitle")}>
      <p className="text-sm text-zinc-600 dark:text-zinc-400">{t("exportText")}</p>
      {error && <Alert tone="error">{error}</Alert>}
      <Button variant="secondary" loading={pending} onClick={download} className="sm:self-start">
        {t("exportAction")}
      </Button>
    </Section>
  );
}

function Delete() {
  const t = useTranslations("Account");
  const tAuth = useTranslations("Auth");
  const locale = useLocale();
  const { pending, submit, fieldError, formError } = useFormSubmit();
  const [preview, setPreview] = useState<DeletionPreview | null>(null);
  const [open, setOpen] = useState(false);

  useEffect(() => {
    if (!open) return;
    api<{ data: DeletionPreview }>("/user/deletion")
      .then(({ data }) => setPreview(data))
      .catch(() => setPreview({ blocking: [], deleted: [], released: [] }));
  }, [open]);

  return (
    <Section title={t("deleteTitle")}>
      <p className="text-sm text-zinc-600 dark:text-zinc-400">{t("deleteText")}</p>
      {!open ? (
        <Button variant="secondary" onClick={() => setOpen(true)} className="sm:self-start">
          {t("deleteStart")}
        </Button>
      ) : !preview ? null : preview.blocking.length > 0 ? (
        <Alert tone="error">
          <p>{t("deleteBlocked")}</p>
          <ul className="mt-2 flex flex-col gap-1">
            {preview.blocking.map((c) => (
              <li key={c.id}>
                <Link href={`/manage/companies/${c.id}/team`} className="underline">
                  {c.name}
                </Link>
              </li>
            ))}
          </ul>
        </Alert>
      ) : (
        <form
          className="flex flex-col gap-4"
          onSubmit={(e) => {
            e.preventDefault();
            const password = String(new FormData(e.currentTarget).get("password") ?? "");
            void submit(async () => {
              await api("/user", { method: "DELETE", body: { password } });
              // A full load on purpose: drops everything held for the deleted account
              // (live connection, cached pages) and leaves before this page's login
              // guard sends the now signed-out visitor to the login page.
              // eslint-disable-next-line @next/next/no-location-assign-relative-destination
              window.location.assign(`/${locale}`);
            }, tAuth("errors.generic"));
          }}
        >
          {preview.deleted.length > 0 && (
            <Alert tone="error">
              {t("deleteCompanies", { names: preview.deleted.map((c) => c.name).join(", ") })}
            </Alert>
          )}
          {preview.released.length > 0 && (
            <Alert>
              {t("releaseCompanies", { names: preview.released.map((c) => c.name).join(", ") })}
            </Alert>
          )}
          {formError && <Alert tone="error">{formError}</Alert>}
          <Field
            label={t("password")}
            name="password"
            type="password"
            autoComplete="current-password"
            required
            error={fieldError("password")}
          />
          <Button type="submit" variant="danger" loading={pending} className="sm:self-start">
            {t("deleteConfirm")}
          </Button>
        </form>
      )}
    </Section>
  );
}
