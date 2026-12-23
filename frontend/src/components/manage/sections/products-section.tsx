"use client";

import { useLocale, useTranslations } from "next-intl";
import { Link, useRouter } from "@/i18n/navigation";
import type { EditableCompany, EditableProduct } from "@/lib/types";
import { Field, TextareaField } from "@/components/ui/field";
import { RemoteImage } from "@/components/ui/remote-image";
import { useSaver } from "../use-saver";
import { SaveRow } from "./save-row";

type Props = { company: EditableCompany; onChange: (c: EditableCompany) => void };

export function productName(product: EditableProduct, locale: string, sourceLocale: string) {
  return product.translations.name[locale] || product.translations.name[sourceLocale] || "—";
}

export function ProductsSection({ company }: Props) {
  const t = useTranslations("Manage");
  const locale = useLocale();
  const router = useRouter();
  const products = company.products ?? [];
  const { save, pending, saved, fieldError, formError } = useSaver<EditableProduct>((product) =>
    router.push(`/manage/companies/${company.id}/products/${product.id}`),
  );

  function onSubmit(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    void save(`/manage/companies/${company.id}/products`, "POST", {
      name: form.get("name"),
      description: String(form.get("description") ?? "").trim() || null,
    });
  }

  return (
    <div className="flex flex-col gap-8">
      {products.length > 0 ? (
        <ul className="grid gap-3 sm:grid-cols-2">
          {products.map((product) => (
            <li key={product.id}>
              <Link
                href={`/manage/companies/${company.id}/products/${product.id}`}
                className="flex items-center gap-3 rounded-2xl border border-black/10 p-3 transition hover:bg-black/[.03] dark:border-white/15 dark:hover:bg-white/5"
              >
                <div className="size-16 shrink-0 overflow-hidden rounded-xl bg-black/5 dark:bg-white/10">
                  {product.images[0] && (
                    <RemoteImage
                      src={product.images[0].thumb}
                      alt=""
                      className="size-full object-cover"
                    />
                  )}
                </div>
                <span className="font-medium">
                  {productName(product, locale, company.source_locale)}
                </span>
              </Link>
            </li>
          ))}
        </ul>
      ) : (
        <p className="text-zinc-600 dark:text-zinc-400">{t("products.empty")}</p>
      )}

      <form
        onSubmit={onSubmit}
        className="flex flex-col gap-4 rounded-2xl border border-dashed border-black/20 p-4 sm:p-6 dark:border-white/20"
        noValidate
      >
        <h2 className="text-lg font-semibold">{t("products.add")}</h2>
        <p className="text-sm text-zinc-600 dark:text-zinc-400">
          {t("products.addHint", {
            language:
              new Intl.DisplayNames([locale], { type: "language" }).of(company.source_locale) ?? "",
          })}
        </p>
        <Field
          label={t("fields.productName")}
          name="name"
          maxLength={120}
          error={fieldError("name")}
        />
        <TextareaField
          label={t("fields.productDescription")}
          name="description"
          maxLength={5000}
          error={fieldError("description")}
        />
        <SaveRow pending={pending} saved={saved} formError={formError} />
      </form>
    </div>
  );
}
