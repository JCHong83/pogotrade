"use client";

import { useState } from "react";
import { useLocale, useTranslations } from "next-intl";
import { Link } from "@/i18n/navigation";
import { locales } from "@/i18n/routing";
import { languageName } from "@/lib/regions";
import type { StatusMap } from "@/lib/types";
import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Field, TextareaField } from "@/components/ui/field";
import { LanguageTabs, languageState } from "../language-tabs";
import { SaveRow } from "./save-row";

export type TranslatedField = {
  name: string;
  label: string;
  multiline?: boolean;
  maxLength: number;
  /** The text in the source language can't be emptied. */
  required?: boolean;
};

type Props = {
  fields: TranslatedField[];
  sourceLocale: string;
  translations: Record<string, Record<string, string>>;
  status: StatusMap;
  saver: {
    pending: boolean;
    saved: boolean;
    formError?: string;
    fieldError: (name: string) => string | undefined;
  };
  /** Save the given values for one language. */
  onSave: (locale: string, values: Record<string, string>) => Promise<boolean>;
  /** The plan translates saved originals into the other languages (Pro). */
  autoTranslate: boolean;
  /** Where to learn about / get Pro. */
  upgradeHref: string;
};

/**
 * Edit translatable texts language by language. The source language is the
 * original; other languages show the original for reference and can be
 * corrected or handed back to automatic translation.
 */
export function TranslatedForm({
  fields,
  sourceLocale,
  translations,
  status,
  saver,
  onSave,
  autoTranslate,
  upgradeHref,
}: Props) {
  const t = useTranslations("Manage.languages");
  const uiLocale = useLocale();
  const [locale, setLocale] = useState(sourceLocale);
  const names = fields.map((f) => f.name);
  const isSource = locale === sourceLocale;
  const state = languageState(locale, sourceLocale, names, translations, status);
  const sourceName = languageName(sourceLocale, uiLocale);

  const states = Object.fromEntries(
    locales.map((l) => [l, languageState(l, sourceLocale, names, translations, status)]),
  );

  function onSubmit(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    void onSave(locale, Object.fromEntries(names.map((n) => [n, String(form.get(n) ?? "")])));
  }

  return (
    <div className="flex flex-col gap-5">
      <LanguageTabs value={locale} onChange={setLocale} states={states} />

      <Alert>
        {isSource
          ? t(autoTranslate ? "note.source" : "noteFree.source")
          : state === "machine"
            ? t("note.machine", { language: sourceName })
            : state === "edited"
              ? t("note.edited")
              : t(autoTranslate ? "note.missing" : "noteFree.missing", { language: sourceName })}
        {/* Without Pro, point to it where automatic translation would apply. */}
        {!autoTranslate && (isSource || state === "missing") && (
          <>
            {" "}
            <Link href={upgradeHref} className="font-medium underline underline-offset-4">
              {t("seePro")}
            </Link>
          </>
        )}
      </Alert>

      {/* key: reset the inputs when switching language */}
      <form key={locale} onSubmit={onSubmit} className="flex flex-col gap-4" noValidate>
        {fields.map((field) => {
          const props = {
            label: field.label,
            name: field.name,
            maxLength: field.maxLength,
            defaultValue: translations[field.name]?.[locale] ?? "",
            error: saver.fieldError(field.name),
            hint:
              !isSource && translations[field.name]?.[sourceLocale] ? (
                <span>
                  <span className="font-medium">{t("original", { language: sourceName })}: </span>
                  {translations[field.name][sourceLocale]}
                </span>
              ) : undefined,
          };
          return field.multiline ? (
            <TextareaField key={field.name} {...props} />
          ) : (
            <Field key={field.name} {...props} />
          );
        })}
        <SaveRow pending={saver.pending} saved={saver.saved} formError={saver.formError} />
        {!isSource && state === "edited" && autoTranslate && (
          <Button
            type="button"
            variant="ghost"
            disabled={saver.pending}
            onClick={() =>
              void onSave(
                locale,
                Object.fromEntries(
                  names.filter((n) => status[locale]?.[n] === "edited").map((n) => [n, ""]),
                ),
              )
            }
          >
            {t("useAutomatic")}
          </Button>
        )}
      </form>
    </div>
  );
}
