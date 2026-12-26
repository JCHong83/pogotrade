import type { Metadata } from "next";
import { getTranslations, setRequestLocale } from "next-intl/server";
import { Suspense } from "react";
import { ConfirmClaimEmail } from "@/components/claim/confirm-claim-email";
import { Spinner } from "@/components/ui/spinner";
import type { Locale } from "@/i18n/routing";

export async function generateMetadata({
  params,
}: PageProps<"/[locale]/confirm-claim-email">): Promise<Metadata> {
  const { locale } = await params;
  const t = await getTranslations({ locale: locale as Locale, namespace: "Claim" });
  return { title: t("confirmEmail.title"), robots: { index: false } };
}

export default async function Page({ params }: PageProps<"/[locale]/confirm-claim-email">) {
  const { locale } = await params;
  setRequestLocale(locale as Locale);

  return (
    <section className="mx-auto flex w-full max-w-2xl flex-col gap-6 px-4 py-8 sm:px-6 sm:py-14">
      <Suspense fallback={<Spinner />}>
        <ConfirmClaimEmail />
      </Suspense>
    </section>
  );
}
