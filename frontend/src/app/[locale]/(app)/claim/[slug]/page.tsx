import type { Metadata } from "next";
import { getTranslations } from "next-intl/server";
import { Suspense } from "react";
import { ClaimFlow } from "@/components/claim/claim-flow";
import { Spinner } from "@/components/ui/spinner";
import type { Locale } from "@/i18n/routing";

export async function generateMetadata({
  params,
}: PageProps<"/[locale]/claim/[slug]">): Promise<Metadata> {
  const { locale } = await params;
  const t = await getTranslations({ locale: locale as Locale, namespace: "Claim" });
  return { title: t("pageTitle"), robots: { index: false } };
}

// Client-rendered: depends on the logged-in user.
export default function Page() {
  return (
    <Suspense fallback={<Spinner />}>
      <ClaimFlow />
    </Suspense>
  );
}
