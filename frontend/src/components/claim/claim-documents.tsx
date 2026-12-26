"use client";

import { useId, useState } from "react";
import { useParams } from "next/navigation";
import { useTranslations } from "next-intl";
import { Link } from "@/i18n/navigation";
import { api } from "@/lib/api";
import { cn } from "@/lib/cn";
import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Field } from "@/components/ui/field";
import { Spinner } from "@/components/ui/spinner";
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

const ACCEPT = ".pdf,.jpg,.jpeg,.png,.webp";
const MAX_BYTES = 10 * 1024 * 1024;

/** Claiming a company without its own domain: a registry extract and an identity document. */
export function ClaimDocuments() {
  return (
    <RequireAuth verified>
      <DocumentsContent />
    </RequireAuth>
  );
}

function DocumentsContent() {
  const { slug } = useParams<{ slug: string }>();
  const t = useTranslations("Claim");
  const tAuth = useTranslations("Auth");
  const { info, missing } = useClaimInfo(slug);
  const [sent, setSent] = useState(false);
  const [tooBig, setTooBig] = useState<Record<string, boolean>>({});
  const { pending, submit, fieldError, formError } = useFormSubmit();

  if (missing) return <ClaimPage title={t("notFound")} />;
  if (!info) return <Spinner />;
  if (info.member || info.claimed || sent || info.pending) {
    return <ClaimOutcome info={info} sent={sent} />;
  }

  const fileError = (name: string) => (tooBig[name] ? t("documents.tooBig") : fieldError(name));

  return (
    <ClaimPage
      title={t("documents.title", { name: info.company.name })}
      text={t("documents.intro")}
    >
      <CompanySummary company={info.company} />
      {formError && <Alert tone="error">{formError}</Alert>}
      {fieldError("company") && <Alert tone="error">{fieldError("company")}</Alert>}

      <form
        className="flex flex-col gap-4"
        noValidate
        onSubmit={(event) => {
          event.preventDefault();
          if (Object.values(tooBig).some(Boolean)) return;
          const body = new FormData(event.currentTarget);
          void submit(async () => {
            await api(`/claims/${encodeURIComponent(slug)}/documents`, { method: "POST", body });
            track("Claim", { method: "documents" });
            setSent(true);
          }, tAuth("errors.generic"));
        }}
      >
        <ClaimantFields fieldError={fieldError} />
        <div className="grid gap-4 sm:grid-cols-2">
          <Field
            label={t("documents.vatNumber")}
            name="vat_number"
            required
            maxLength={32}
            hint={t("documents.vatNumberHint")}
            error={fieldError("vat_number")}
          />
          <Field
            label={t("documents.registrationNumber")}
            name="registration_number"
            required
            maxLength={64}
            hint={t("documents.registrationNumberHint")}
            error={fieldError("registration_number")}
          />
        </div>
        <FileField
          label={t("documents.registrationDocument")}
          hint={t("documents.registrationDocumentHint")}
          name="registration_document"
          error={fileError("registration_document")}
          onPick={(file) =>
            setTooBig((s) => ({ ...s, registration_document: (file?.size ?? 0) > MAX_BYTES }))
          }
        />
        <FileField
          label={t("documents.idDocument")}
          hint={t("documents.idDocumentHint")}
          name="id_document"
          error={fileError("id_document")}
          onPick={(file) =>
            setTooBig((s) => ({ ...s, id_document: (file?.size ?? 0) > MAX_BYTES }))
          }
        />
        <p className="text-sm text-zinc-600 dark:text-zinc-400">{t("documents.privacy")}</p>
        <Button type="submit" loading={pending} className="sm:self-start">
          {t("documents.submit")}
        </Button>
      </form>

      <Link
        href={`/claim/${encodeURIComponent(slug)}`}
        className="text-sm font-medium underline underline-offset-4"
      >
        {t("documents.back")}
      </Link>
    </ClaimPage>
  );
}

function FileField({
  label,
  hint,
  name,
  error,
  onPick,
}: {
  label: string;
  hint: string;
  name: string;
  error?: string;
  onPick: (file: File | undefined) => void;
}) {
  const id = useId();

  return (
    <div className="flex flex-col gap-1.5">
      <label htmlFor={id} className="text-sm font-medium">
        {label}
      </label>
      <input
        id={id}
        name={name}
        type="file"
        accept={ACCEPT}
        required
        aria-invalid={error ? true : undefined}
        aria-describedby={`${id}-help`}
        onChange={(e) => onPick(e.target.files?.[0])}
        className={cn(
          "rounded-xl border border-dashed p-3 text-sm file:mr-3 file:rounded-lg file:border-0 file:bg-zinc-100 file:px-3 file:py-2 file:font-medium dark:file:bg-zinc-800",
          error ? "border-red-500" : "border-black/20 dark:border-white/25",
        )}
      />
      <p
        id={`${id}-help`}
        className={cn(
          "text-sm",
          error ? "text-red-600 dark:text-red-400" : "text-zinc-600 dark:text-zinc-400",
        )}
      >
        {error ?? hint}
      </p>
    </div>
  );
}
