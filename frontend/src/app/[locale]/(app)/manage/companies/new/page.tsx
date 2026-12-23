import type { Metadata } from "next";
import { getTranslations } from "next-intl/server";
import { Suspense } from "react";
import { CreateCompanyForm } from "@/components/manage/create-company-form";
import { Spinner } from "@/components/ui/spinner";
import type { Locale } from "@/i18n/routing";

export async function generateMetadata({
  params,
}: PageProps<"/[locale]/manage/companies/new">): Promise<Metadata> {
  const { locale } = await params;
  const t = await getTranslations({ locale: locale as Locale, namespace: "Manage" });
  return { title: t("create.title"), robots: { index: false } };
}

// Client-rendered: the data belongs to the logged-in user.
export default function Page() {
  return (
    <Suspense fallback={<Spinner />}>
      <CreateCompanyForm />
    </Suspense>
  );
}
