"use client";

import { useState } from "react";
import { useLocale, useTranslations } from "next-intl";
import { Link, useRouter } from "@/i18n/navigation";
import { api, ApiError } from "@/lib/api";
import type { EditableCompany } from "@/lib/types";
import { Alert } from "@/components/ui/alert";
import { Button, buttonClass } from "@/components/ui/button";
import { Field, SelectField } from "@/components/ui/field";
import { Spinner } from "@/components/ui/spinner";
import { useFormSubmit } from "@/components/auth/use-form";
import { useOptions } from "./options";
import { useTaxonomy } from "./use-taxonomy";
import { track } from "@/lib/analytics";

export function CreateCompanyForm() {
  const t = useTranslations("Manage");
  const tAuth = useTranslations("Auth");
  const locale = useLocale();
  const router = useRouter();
  const taxonomy = useTaxonomy();
  const options = useOptions(taxonomy);
  const { pending, submit, fieldError, formError } = useFormSubmit();
  // Already listed from public sources: the slug of the profile to claim instead.
  const [existing, setExisting] = useState<string | null>(null);

  if (!taxonomy) return <Spinner />;

  function onSubmit(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = new FormData(event.currentTarget);

    setExisting(null);
    void submit(async () => {
      try {
        const { data } = await api<{ data: EditableCompany }>("/manage/companies", {
          method: "POST",
          body: {
            name: form.get("name"),
            country: form.get("country"),
            sector: form.get("sector"),
            size: form.get("size") || null,
            website: form.get("website") || null,
            source_locale: form.get("source_locale"),
          },
        });
        track("Company created");
        router.replace(`/manage/companies/${data.id}/edit`);
      } catch (e) {
        if (e instanceof ApiError && e.status === 409 && typeof e.body.claim_slug === "string") {
          setExisting(e.body.claim_slug);
          return;
        }
        throw e;
      }
    }, tAuth("errors.generic"));
  }

  return (
    <section className="mx-auto flex w-full max-w-xl flex-col gap-6 px-4 py-8 sm:px-6 sm:py-12">
      <div className="flex flex-col gap-2">
        <h1 className="text-2xl font-semibold tracking-tight sm:text-3xl">{t("create.title")}</h1>
        <p className="text-zinc-600 dark:text-zinc-400">{t("create.subtitle")}</p>
      </div>
      {formError && <Alert tone="error">{formError}</Alert>}
      {existing && (
        <div className="flex flex-col gap-3">
          <Alert>{t("create.alreadyListed")}</Alert>
          <Link href={`/claim/${existing}`} className={buttonClass("primary", "sm:self-start")}>
            {t("create.claimExisting")}
          </Link>
        </div>
      )}
      <form onSubmit={onSubmit} className="flex flex-col gap-4" noValidate>
        <Field
          label={t("fields.name")}
          name="name"
          autoComplete="organization"
          required
          error={fieldError("name")}
        />
        <SelectField
          label={t("fields.country")}
          name="country"
          options={options.countries}
          placeholder={t("choose")}
          required
          error={fieldError("country")}
        />
        <SelectField
          label={t("fields.sector")}
          name="sector"
          options={options.sectors}
          placeholder={t("choose")}
          required
          error={fieldError("sector")}
        />
        <Field
          label={t("fields.website")}
          name="website"
          type="url"
          inputMode="url"
          autoComplete="url"
          placeholder="https://"
          hint={t("create.websiteHint")}
          error={fieldError("website")}
        />
        <SelectField
          label={t("fields.size")}
          name="size"
          options={options.sizes}
          placeholder={t("optional")}
          error={fieldError("size")}
        />
        <SelectField
          label={t("fields.sourceLocale")}
          name="source_locale"
          options={options.languages}
          defaultValue={locale}
          hint={t("fields.sourceLocaleHint")}
          error={fieldError("source_locale")}
        />
        <Button type="submit" loading={pending} className="sm:self-start">
          {t("create.submit")}
        </Button>
      </form>
    </section>
  );
}
