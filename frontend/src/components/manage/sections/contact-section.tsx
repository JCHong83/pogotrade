"use client";

import { useState } from "react";
import { useTranslations } from "next-intl";
import type { ContactPerson, EditableCompany } from "@/lib/types";
import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Checkbox, Field } from "@/components/ui/field";
import { useSaver } from "../use-saver";
import { SaveRow } from "./save-row";

type Props = { company: EditableCompany; onChange: (c: EditableCompany) => void };

/** As many people in charge as the API accepts (CompanyRules::MAX_CONTACTS). */
const MAX_CONTACTS = 5;

type Row = { key: number; name: string; role: string; email: string; phone: string };

/** Keys that keep each row's inputs in place when another row is removed (never rendered). */
let nextKey = 0;

const toRow = (person?: ContactPerson): Row => ({
  key: nextKey++,
  name: person?.name ?? "",
  role: person?.role ?? "",
  email: person?.email ?? "",
  phone: person?.phone ?? "",
});

export function ContactSection({ company, onChange }: Props) {
  const t = useTranslations("Manage");
  const { save, pending, saved, fieldError, formError } = useSaver(onChange, company.slug);
  const [people, setPeople] = useState<Row[]>(() => (company.contacts ?? []).map(toRow));

  const update = (key: number, field: keyof Omit<Row, "key">, value: string) =>
    setPeople((rows) => rows.map((r) => (r.key === key ? { ...r, [field]: value } : r)));

  function onSubmit(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    const value = (name: string) => String(form.get(name) ?? "").trim() || null;
    const blank = (r: Row) =>
      !r.name.trim() && !r.role.trim() && !r.email.trim() && !r.phone.trim();

    void save(`/manage/companies/${company.id}`, "PATCH", {
      email: value("email"),
      phone: value("phone"),
      address: value("address"),
      show_contact: form.get("show_contact") === "on",
      // Rows left completely empty are dropped rather than rejected.
      contacts: people
        .filter((r) => !blank(r))
        .map((r) => ({
          name: r.name.trim(),
          role: r.role.trim() || null,
          email: r.email.trim() || null,
          phone: r.phone.trim() || null,
        })),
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

      <fieldset className="flex flex-col gap-4 border-t border-black/10 pt-4 dark:border-white/15">
        <legend className="sr-only">{t("contactPeople.title")}</legend>
        <div className="flex flex-col gap-1">
          <h3 className="font-semibold" aria-hidden>
            {t("contactPeople.title")}
          </h3>
          <p className="text-sm text-zinc-600 dark:text-zinc-400">{t("contactPeople.hint")}</p>
        </div>
        {fieldError("contacts") && <Alert tone="error">{fieldError("contacts")}</Alert>}
        {people.map((person, i) => (
          <div
            key={person.key}
            className="flex flex-col gap-3 rounded-xl border border-black/10 p-4 dark:border-white/15"
          >
            <div className="grid gap-3 sm:grid-cols-2">
              <Field
                label={t("contactPeople.name")}
                value={person.name}
                autoComplete="off"
                onChange={(e) => update(person.key, "name", e.target.value)}
                error={fieldError(`contacts.${i}.name`)}
              />
              <Field
                label={t("contactPeople.role")}
                value={person.role}
                autoComplete="off"
                onChange={(e) => update(person.key, "role", e.target.value)}
                error={fieldError(`contacts.${i}.role`)}
              />
              <Field
                label={t("fields.email")}
                type="email"
                inputMode="email"
                autoComplete="off"
                value={person.email}
                onChange={(e) => update(person.key, "email", e.target.value)}
                error={fieldError(`contacts.${i}.email`)}
              />
              <Field
                label={t("fields.phone")}
                type="tel"
                inputMode="tel"
                autoComplete="off"
                value={person.phone}
                onChange={(e) => update(person.key, "phone", e.target.value)}
                error={fieldError(`contacts.${i}.phone`)}
              />
            </div>
            <Button
              type="button"
              variant="ghost"
              className="sm:self-start"
              onClick={() => setPeople((rows) => rows.filter((r) => r.key !== person.key))}
            >
              {t("contactPeople.remove")}
            </Button>
          </div>
        ))}
        {people.length < MAX_CONTACTS && (
          <Button
            type="button"
            variant="secondary"
            className="sm:self-start"
            onClick={() => setPeople((rows) => [...rows, toRow()])}
          >
            {t("contactPeople.add")}
          </Button>
        )}
      </fieldset>

      <SaveRow pending={pending} saved={saved} formError={formError} />
    </form>
  );
}
