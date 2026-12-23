"use client";

import { useTranslations } from "next-intl";
import type { EditableCompany } from "@/lib/types";
import { Field, SelectField } from "@/components/ui/field";
import { Spinner } from "@/components/ui/spinner";
import { useOptions } from "../options";
import { useSaver } from "../use-saver";
import { useTaxonomy } from "../use-taxonomy";
import { LogoUploader } from "./logo-uploader";
import { SaveRow } from "./save-row";

type Props = { company: EditableCompany; onChange: (c: EditableCompany) => void };

export function ProfileSection({ company, onChange }: Props) {
  const t = useTranslations("Manage");
  const taxonomy = useTaxonomy();
  const options = useOptions(taxonomy);
  const { save, pending, saved, fieldError, formError } = useSaver(onChange, company.slug);

  if (!taxonomy) return <Spinner />;

  function onSubmit(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    const year = String(form.get("founded_year") ?? "").trim();

    void save(`/manage/companies/${company.id}`, "PATCH", {
      name: form.get("name"),
      country: form.get("country"),
      sector: form.get("sector"),
      size: form.get("size") || null,
      founded_year: year ? Number(year) : null,
      website: String(form.get("website") ?? "").trim() || null,
      city: String(form.get("city") ?? "").trim() || null,
    });
  }

  return (
    <div className="flex flex-col gap-6">
      <LogoUploader company={company} onChange={onChange} />
      <form onSubmit={onSubmit} className="flex flex-col gap-4" noValidate>
        <Field
          label={t("fields.name")}
          name="name"
          defaultValue={company.name}
          error={fieldError("name")}
        />
        <div className="grid gap-4 sm:grid-cols-2">
          <SelectField
            label={t("fields.country")}
            name="country"
            options={options.countries}
            defaultValue={company.country}
            error={fieldError("country")}
          />
          <Field
            label={t("fields.city")}
            name="city"
            defaultValue={company.city ?? ""}
            error={fieldError("city")}
          />
        </div>
        <SelectField
          label={t("fields.sector")}
          name="sector"
          options={options.sectors}
          defaultValue={company.sector}
          error={fieldError("sector")}
        />
        <div className="grid gap-4 sm:grid-cols-2">
          <SelectField
            label={t("fields.size")}
            name="size"
            options={options.sizes}
            placeholder={t("optional")}
            defaultValue={company.size ?? ""}
            error={fieldError("size")}
          />
          <Field
            label={t("fields.foundedYear")}
            name="founded_year"
            inputMode="numeric"
            defaultValue={company.founded_year ?? ""}
            error={fieldError("founded_year")}
          />
        </div>
        <Field
          label={t("fields.website")}
          name="website"
          type="url"
          inputMode="url"
          placeholder="https://"
          defaultValue={company.website ?? ""}
          error={fieldError("website")}
        />
        <SaveRow pending={pending} saved={saved} formError={formError} />
      </form>
    </div>
  );
}
