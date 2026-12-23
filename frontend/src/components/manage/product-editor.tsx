"use client";

import { useCallback, useEffect, useRef, useState } from "react";
import { useTranslations } from "next-intl";
import { useParams } from "next/navigation";
import { Link, useRouter } from "@/i18n/navigation";
import { api, ApiError } from "@/lib/api";
import type { EditableCompany, EditableProduct } from "@/lib/types";
import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { SelectField } from "@/components/ui/field";
import { RemoteImage } from "@/components/ui/remote-image";
import { Spinner } from "@/components/ui/spinner";
import { RequireAuth } from "@/components/auth/guards";
import { useOptions, upgradeHref } from "./options";
import { TranslatedForm } from "./sections/translated-form";
import { useSaver } from "./use-saver";
import { useTaxonomy } from "./use-taxonomy";

export function ProductEditor() {
  return (
    <RequireAuth verified>
      <Editor />
    </RequireAuth>
  );
}

function Editor() {
  const t = useTranslations("Manage");
  const { id, productId } = useParams<{ id: string; productId: string }>();
  const router = useRouter();
  const taxonomy = useTaxonomy();
  const options = useOptions(taxonomy);
  const [company, setCompany] = useState<EditableCompany | null>(null);
  const [product, setProduct] = useState<EditableProduct | null>(null);
  const [error, setError] = useState<string | null>(null);
  const fileInput = useRef<HTMLInputElement>(null);

  const load = useCallback(async () => {
    try {
      const [c, p] = await Promise.all([
        api<{ data: EditableCompany }>(`/manage/companies/${id}`),
        api<{ data: EditableProduct }>(`/manage/products/${productId}`),
      ]);
      setCompany(c.data);
      setProduct(p.data);
    } catch (e) {
      setError(e instanceof ApiError && e.status === 403 ? t("noAccess") : t("loadError"));
    }
  }, [id, productId, t]);

  useEffect(() => {
    // eslint-disable-next-line react-hooks/set-state-in-effect -- initial load
    void load();
  }, [load]);

  const texts = useSaver<EditableProduct>(setProduct, company?.slug);
  const details = useSaver<EditableProduct>(setProduct, company?.slug);
  const images = useSaver<EditableProduct>(setProduct, company?.slug);
  const remove = useSaver<unknown>(() => {}, company?.slug);

  if (error) {
    return (
      <div className="mx-auto w-full max-w-3xl px-4 py-8">
        <Alert tone="error">{error}</Alert>
      </div>
    );
  }
  if (!company || !product || !taxonomy) return <Spinner />;

  const canEdit = company.role === "owner" || company.role === "admin";
  const backHref = `/manage/companies/${company.id}/edit?section=products`;

  async function saveTexts(locale: string, values: Record<string, string>) {
    const ok = await texts.save(`/manage/products/${product!.id}`, "PATCH", { locale, ...values });
    if (ok && locale === company!.source_locale && company!.features.translation) {
      setTimeout(async () => {
        const { data } = await api<{ data: EditableProduct }>(`/manage/products/${product!.id}`);
        setProduct(data);
      }, 3000);
    }
    return ok;
  }

  function uploadImages(files: FileList) {
    // One request per image, in sequence.
    void (async () => {
      for (const file of Array.from(files)) {
        const body = new FormData();
        body.append("image", file);
        if (!(await images.save(`/manage/products/${product!.id}/images`, "POST", body))) break;
      }
    })();
  }

  return (
    <div className="mx-auto flex w-full max-w-3xl flex-col gap-8 px-4 py-6 sm:px-6 sm:py-10">
      <div className="flex flex-col gap-2">
        <Link href={backHref} className="self-start py-2 text-sm underline underline-offset-4">
          ← {company.name}
        </Link>
        <h1 className="text-2xl font-semibold tracking-tight sm:text-3xl">
          {product.translations.name[company.source_locale]}
        </h1>
      </div>

      <fieldset disabled={!canEdit} className="flex min-w-0 flex-col gap-10">
        <section className="flex flex-col gap-3">
          <h2 className="text-lg font-semibold">{t("products.images")}</h2>
          <ul className="grid grid-cols-2 gap-3 sm:grid-cols-3">
            {product.images.map((image) => (
              <li
                key={image.id}
                className="relative overflow-hidden rounded-xl bg-black/5 dark:bg-white/10"
              >
                <RemoteImage
                  src={image.thumb}
                  alt=""
                  className="aspect-[4/3] w-full object-cover"
                />
                <button
                  type="button"
                  onClick={() => void images.save(`/manage/product-images/${image.id}`, "DELETE")}
                  className="absolute top-2 right-2 flex size-10 items-center justify-center rounded-full bg-black/60 text-white"
                  aria-label={t("products.removeImage")}
                >
                  ✕
                </button>
              </li>
            ))}
          </ul>
          <Button
            type="button"
            variant="secondary"
            loading={images.pending}
            onClick={() => fileInput.current?.click()}
            className="sm:self-start"
          >
            {t("products.addImages")}
          </Button>
          <input
            ref={fileInput}
            type="file"
            accept="image/jpeg,image/png,image/webp"
            multiple
            className="hidden"
            onChange={(e) => {
              if (e.target.files?.length) uploadImages(e.target.files);
              e.target.value = "";
            }}
          />
          <p className="text-sm text-zinc-600 dark:text-zinc-400">{t("products.imagesHint")}</p>
          {(images.fieldError("image") || images.formError) && (
            <Alert tone="error">{images.fieldError("image") ?? images.formError}</Alert>
          )}
        </section>

        <section className="flex flex-col gap-3">
          <h2 className="text-lg font-semibold">{t("products.texts")}</h2>
          <TranslatedForm
            fields={[
              { name: "name", label: t("fields.productName"), maxLength: 120, required: true },
              {
                name: "description",
                label: t("fields.productDescription"),
                multiline: true,
                maxLength: 5000,
              },
            ]}
            sourceLocale={company.source_locale}
            translations={product.translations}
            status={product.translation_status}
            saver={texts}
            onSave={saveTexts}
            autoTranslate={company.features.translation}
            upgradeHref={upgradeHref(company)}
          />
        </section>

        <form
          className="flex flex-col gap-4"
          onSubmit={(event) => {
            event.preventDefault();
            const form = new FormData(event.currentTarget);
            void details.save(`/manage/products/${product.id}`, "PATCH", {
              sector: form.get("sector") || null,
            });
          }}
        >
          <SelectField
            label={t("fields.productSector")}
            name="sector"
            options={options.sectors}
            defaultValue={product.sector ?? ""}
            error={details.fieldError("sector")}
          />
          <Button
            type="submit"
            variant="secondary"
            loading={details.pending}
            className="sm:self-start"
          >
            {details.saved ? t("saved") : t("save")}
          </Button>
        </form>

        <section className="flex flex-col gap-3 border-t border-black/10 pt-6 dark:border-white/10">
          <Button
            type="button"
            variant="ghost"
            className="text-red-700 sm:self-start dark:text-red-400"
            loading={remove.pending}
            onClick={async () => {
              if (!window.confirm(t("products.confirmDelete"))) return;
              if (await remove.save(`/manage/products/${product.id}`, "DELETE"))
                router.replace(backHref);
            }}
          >
            {t("products.delete")}
          </Button>
        </section>
      </fieldset>
    </div>
  );
}
