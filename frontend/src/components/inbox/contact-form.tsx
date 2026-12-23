"use client";

import { useEffect, useState } from "react";
import { useParams } from "next/navigation";
import { useTranslations } from "next-intl";
import { Link, useRouter } from "@/i18n/navigation";
import { api, ApiError } from "@/lib/api";
import { CONTACT_PURPOSES } from "@/lib/types";
import { Alert } from "@/components/ui/alert";
import { Button, buttonClass } from "@/components/ui/button";
import { Field, SelectField, TextareaField } from "@/components/ui/field";
import { Spinner } from "@/components/ui/spinner";
import { RequireAuth } from "@/components/auth/guards";
import { useFormSubmit } from "@/components/auth/use-form";
import { AttachmentInput } from "./attachment-input";
import { track } from "@/lib/analytics";

type ContactInfo = {
  company: { slug: string; name: string; claimed: boolean };
  member: boolean;
  from: { id: number; name: string; published: boolean; existing: number | null }[];
};

export function ContactForm() {
  return (
    <RequireAuth verified>
      <ContactContent />
    </RequireAuth>
  );
}

function ContactContent() {
  const { slug } = useParams<{ slug: string }>();
  const t = useTranslations("Contact");
  const tAuth = useTranslations("Auth");
  const router = useRouter();
  const [info, setInfo] = useState<ContactInfo | null>(null);
  const [missing, setMissing] = useState(false);
  const [fromId, setFromId] = useState<number | null>(null);
  const [files, setFiles] = useState<File[]>([]);
  const [existing, setExisting] = useState<number | null>(null);
  const { pending, submit, fieldError, formError } = useFormSubmit();

  useEffect(() => {
    api<{ data: ContactInfo }>(`/companies/${encodeURIComponent(slug)}/contact`)
      .then(({ data }) => {
        setInfo(data);
        setFromId(data.from.find((c) => c.published)?.id ?? data.from[0]?.id ?? null);
      })
      .catch((e) => e instanceof ApiError && e.status === 404 && setMissing(true));
  }, [slug]);

  if (missing) return <Shell title={t("notFound")} />;
  if (!info) return <Spinner />;

  const back = (
    <Link href={`/companies/${slug}`} className="text-sm font-medium underline underline-offset-4">
      ← {info.company.name}
    </Link>
  );

  if (info.member) {
    return <Shell title={t("ownCompany")}>{back}</Shell>;
  }
  if (!info.company.claimed) {
    return (
      <Shell title={t("title", { name: info.company.name })} text={t("unclaimed")}>
        {back}
      </Shell>
    );
  }
  if (!info.from.length) {
    return (
      <Shell title={t("title", { name: info.company.name })} text={t("needCompany")}>
        <Link href="/onboarding" className={buttonClass("primary", "sm:self-start")}>
          {t("needCompanyAction")}
        </Link>
        {back}
      </Shell>
    );
  }

  const from = info.from.find((c) => c.id === fromId) ?? info.from[0];
  const threadId = existing ?? from.existing;

  function onSubmit(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    const body = new FormData();
    body.set("from_company_id", String(from.id));
    for (const key of ["purpose", "subject", "message"]) body.set(key, String(form.get(key) ?? ""));
    files.forEach((file, i) => body.set(`attachments[${i}]`, file));

    void submit(async () => {
      try {
        const { data } = await api<{ data: { id: number } }>(
          `/companies/${encodeURIComponent(slug)}/contact`,
          { method: "POST", body },
        );
        track("Contact request");
        router.push(`/inbox/${data.id}`);
      } catch (e) {
        const id = e instanceof ApiError ? Number(e.field("conversation_id")) : NaN;
        if (id) setExisting(id);
        throw e;
      }
    }, tAuth("errors.generic"));
  }

  return (
    <Shell title={t("title", { name: info.company.name })} text={t("intro")}>
      {back}
      {info.from.length > 1 && (
        <SelectField
          label={t("from")}
          name="from"
          value={String(from.id)}
          onChange={(e) => setFromId(Number(e.target.value))}
          options={info.from.map((c) => ({ value: String(c.id), label: c.name }))}
        />
      )}

      {threadId ? (
        <div className="flex flex-col gap-3">
          <Alert>{t("existing")}</Alert>
          <Link href={`/inbox/${threadId}`} className={buttonClass("primary", "sm:self-start")}>
            {t("openExisting")}
          </Link>
        </div>
      ) : !from.published ? (
        <div className="flex flex-col gap-3">
          <Alert>{t("publishFirst")}</Alert>
          <Link
            href={`/manage/companies/${from.id}/edit`}
            className={buttonClass("primary", "sm:self-start")}
          >
            {t("publishAction")}
          </Link>
        </div>
      ) : (
        <form onSubmit={onSubmit} className="flex flex-col gap-4" noValidate>
          {formError && <Alert tone="error">{formError}</Alert>}
          {fieldError("from_company_id") && (
            <Alert tone="error">{fieldError("from_company_id")}</Alert>
          )}
          <SelectField
            label={t("purpose")}
            name="purpose"
            required
            placeholder={t("choose")}
            options={CONTACT_PURPOSES.map((p) => ({ value: p, label: t(`purposes.${p}`) }))}
            error={fieldError("purpose")}
          />
          <Field
            label={t("subject")}
            name="subject"
            required
            maxLength={150}
            error={fieldError("subject")}
          />
          <TextareaField
            label={t("message")}
            name="message"
            required
            maxLength={5000}
            hint={t("messageHint")}
            error={fieldError("message")}
          />
          <AttachmentInput files={files} onChange={setFiles} error={fieldError("attachments.0")} />
          <Button type="submit" loading={pending} className="sm:self-start">
            {t("send")}
          </Button>
          <p className="text-xs text-zinc-500 dark:text-zinc-400">{t("privacy")}</p>
        </form>
      )}
    </Shell>
  );
}

function Shell({
  title,
  text,
  children,
}: {
  title: string;
  text?: string;
  children?: React.ReactNode;
}) {
  return (
    <section className="mx-auto flex w-full max-w-xl flex-col gap-5 px-4 py-8 sm:px-6 sm:py-12">
      <div className="flex flex-col gap-2">
        <h1 className="text-2xl font-semibold tracking-tight sm:text-3xl">{title}</h1>
        {text && <p className="text-zinc-600 dark:text-zinc-400">{text}</p>}
      </div>
      {children}
    </section>
  );
}
