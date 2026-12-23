import type { Metadata } from "next";
import { getTranslations, setRequestLocale } from "next-intl/server";
import { Suspense } from "react";
import { ConfirmRemoval } from "@/components/company/confirm-removal";
import { Spinner } from "@/components/ui/spinner";
import type { Locale } from "@/i18n/routing";

export async function generateMetadata({
  params,
}: PageProps<"/[locale]/confirm-removal">): Promise<Metadata> {
  const { locale } = await params;
  const t = await getTranslations({ locale: locale as Locale, namespace: "Removal" });
  return { title: t("confirmTitle"), robots: { index: false } };
}

export default async function Page({ params }: PageProps<"/[locale]/confirm-removal">) {
  const { locale } = await params;
  setRequestLocale(locale as Locale);

  return (
    <section className="mx-auto flex w-full max-w-2xl flex-col gap-6 px-4 py-8 sm:px-6 sm:py-14">
      <Suspense fallback={<Spinner />}>
        <ConfirmRemoval />
      </Suspense>
    </section>
  );
}
