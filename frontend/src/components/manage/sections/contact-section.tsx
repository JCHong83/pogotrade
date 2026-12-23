"use client";

import { useTranslations } from "next-intl";
import type { EditableCompany } from "@/lib/types";
import { Alert } from "@/components/ui/alert";
import { Checkbox, Field } from "@/components/ui/field";
import { useSaver } from "../use-saver";
import { SaveRow } from "./save-row";

type Props = { company: EditableCompany; onChange: (c: EditableCompany) => void };

export function ContactSection({ company, onChange }: Props) {
  const t = useTranslations("Manage");
  const { save, pending, saved, fieldError, formError } = useSaver(onChange, company.slug);

  function onSubmit(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    const value = (name: string) => String(form.get(name) ?? "").trim() || null;

    void save(`/manage/companies/${company.id}`, "PATCH", {
      email: value("email"),
      phone: value("phone"),
      address: value("address"),
      show_contact: form.get("show_contact") === "on",
    });
  }

  return (
    <form onSubmit={onSubmit} className="flex flex-col gap-4" noValidate>
      <Alert>{t("contactVisibility")}</Alert>
      <Field
        label={t("fields.email")}
        name="email"
        type="email"
        inputMode="email"
        defaultValue={company.email ?? ""}
        error={fieldError("email")}
      />
      <Field
        label={t("fields.phone")}
        name="phone"
        type="tel"
        inputMode="tel"
        defaultValue={company.phone ?? ""}
        error={fieldError("phone")}
      />
      <Field
        label={t("fields.address")}
        name="address"
        autoComplete="street-address"
        defaultValue={company.address ?? ""}
        error={fieldError("address")}
      />
      <Checkbox
        label={t("showContact")}
        name="show_contact"
        defaultChecked={company.show_contact}
      />
      <SaveRow pending={pending} saved={saved} formError={formError} />
    </form>
  );
}
