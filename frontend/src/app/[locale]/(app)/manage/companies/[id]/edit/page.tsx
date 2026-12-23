import type { Metadata } from "next";
import { getTranslations } from "next-intl/server";
import { Suspense } from "react";
import { CompanyEditor } from "@/components/manage/company-editor";
import { DynamicMarker } from "@/components/dynamic-marker";
import { Spinner } from "@/components/ui/spinner";
import type { Locale } from "@/i18n/routing";

export async function generateMetadata({
  params,
}: PageProps<"/[locale]/manage/companies/[id]/edit">): Promise<Metadata> {
  const { locale } = await params;
  const t = await getTranslations({ locale: locale as Locale, namespace: "Manage" });
  return { title: t("editorTitle"), robots: { index: false } };
}

// Client-rendered: the data belongs to the logged-in user.
export default function Page() {
  return (
    <>
      <Suspense fallback={<Spinner />}>
        <CompanyEditor />
      </Suspense>
      <Suspense>
        <DynamicMarker />
      </Suspense>
    </>
  );
}
