import type { Metadata } from "next";
import { getTranslations } from "next-intl/server";
import Markdown from "react-markdown";
import { Alert } from "@/components/ui/alert";
import type { Locale } from "@/i18n/routing";
import { getLegal, type LegalDocument } from "@/lib/legal";
import { alternates, openGraph } from "@/lib/site";

export async function legalMetadata(doc: LegalDocument, locale: string): Promise<Metadata> {
  const t = await getTranslations({ locale: locale as Locale, namespace: "Legal" });
  return {
    title: t(doc),
    alternates: alternates(locale, `/${doc}`),
    openGraph: openGraph(locale, { title: t(doc) }),
  };
}

export async function LegalPage({ doc, locale }: { doc: LegalDocument; locale: string }) {
  const t = await getTranslations({ locale: locale as Locale, namespace: "Legal" });
  const legal = await getLegal(doc, locale);

  return (
    <article className="mx-auto flex w-full max-w-3xl flex-col gap-4 px-4 py-8 sm:px-6 sm:py-14">
      {legal.draft && <Alert tone="error">{t("draft")}</Alert>}
      {legal.locale !== locale && <Alert>{t("englishOnly")}</Alert>}
      <div
        lang={legal.locale}
        className="flex flex-col gap-4 leading-relaxed text-zinc-800 dark:text-zinc-200 [&_a]:underline [&_h1]:text-2xl [&_h1]:font-semibold [&_h1]:tracking-tight sm:[&_h1]:text-3xl [&_h2]:mt-4 [&_h2]:text-lg [&_h2]:font-semibold [&_li]:ml-5 [&_li]:list-disc [&_ul]:flex [&_ul]:flex-col [&_ul]:gap-1"
      >
        <Markdown>{legal.markdown}</Markdown>
      </div>
    </article>
  );
}
