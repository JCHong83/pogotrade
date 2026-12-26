import type { Metadata } from "next";
import { getTranslations } from "next-intl/server";
import { Suspense } from "react";
import { PricingTable } from "@/components/billing/pricing-table";
import { Spinner } from "@/components/ui/spinner";
import type { Locale } from "@/i18n/routing";
import { alternates, openGraph } from "@/lib/site";
import { getPlans, orDefer } from "@/lib/server-api";

export async function generateMetadata({
  params,
}: PageProps<"/[locale]/pricing">): Promise<Metadata> {
  const { locale } = await params;
  const t = await getTranslations({ locale: locale as Locale, namespace: "Pricing" });
  return {
    title: t("title"),
    description: t("subtitle"),
    alternates: alternates(locale, "/pricing"),
    openGraph: openGraph(locale, { title: t("title"), description: t("subtitle") }),
  };
}

export default function PricingPage(props: PageProps<"/[locale]/pricing">) {
  return (
    <Suspense fallback={<Spinner />}>
      <Pricing {...props} />
    </Suspense>
  );
}

/** Public plan comparison: the directory and a claimed profile are free; Pro adds advanced features. */
async function Pricing({ params }: PageProps<"/[locale]/pricing">) {
  const { locale } = await params;
  const t = await getTranslations({ locale: locale as Locale, namespace: "Pricing" });
  const plans = await orDefer(getPlans(locale));

  return (
    <section className="mx-auto flex w-full max-w-5xl flex-col gap-8 px-4 py-8 sm:px-6 sm:py-16">
      <div className="flex max-w-2xl flex-col gap-3">
        <h1 className="text-3xl font-semibold tracking-tight sm:text-4xl">{t("title")}</h1>
        <p className="text-base text-zinc-600 sm:text-lg dark:text-zinc-400">{t("subtitle")}</p>
      </div>
      <PricingTable plans={plans} />
      <ul className="flex flex-col gap-2 text-sm text-zinc-600 dark:text-zinc-400">
        <li>{t("notes.vat")}</li>
        <li>{t("notes.cancel")}</li>
        <li>{t("notes.free")}</li>
      </ul>
    </section>
  );
}
