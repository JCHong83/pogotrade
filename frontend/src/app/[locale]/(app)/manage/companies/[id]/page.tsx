import type { Metadata } from "next";
import { getTranslations } from "next-intl/server";
import { Suspense } from "react";
import { CompanyDashboard } from "@/components/dashboard/company-dashboard";
import { DynamicMarker } from "@/components/dynamic-marker";
import { Spinner } from "@/components/ui/spinner";
import type { Locale } from "@/i18n/routing";

export async function generateMetadata({
  params,
}: PageProps<"/[locale]/manage/companies/[id]">): Promise<Metadata> {
  const { locale } = await params;
  const t = await getTranslations({ locale: locale as Locale, namespace: "Dashboard" });
  return { title: t("title"), robots: { index: false } };
}

// Client-rendered: the data belongs to the logged-in user.
export default function Page() {
  return (
    <>
      <Suspense fallback={<Spinner />}>
        <CompanyDashboard />
      </Suspense>
      <Suspense>
        <DynamicMarker />
      </Suspense>
    </>
  );
}
