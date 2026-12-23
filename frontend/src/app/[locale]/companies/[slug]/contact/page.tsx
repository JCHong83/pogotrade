import type { Metadata } from "next";
import { getTranslations } from "next-intl/server";
import { Suspense } from "react";
import { ContactForm } from "@/components/inbox/contact-form";
import { Spinner } from "@/components/ui/spinner";
import type { Locale } from "@/i18n/routing";

export async function generateMetadata({
  params,
}: PageProps<"/[locale]/companies/[slug]/contact">): Promise<Metadata> {
  const { locale } = await params;
  const t = await getTranslations({ locale: locale as Locale, namespace: "Contact" });
  return { title: t("pageTitle"), robots: { index: false } };
}

// Client-rendered: depends on the logged-in user and their companies.
export default function Page() {
  return (
    <Suspense fallback={<Spinner />}>
      <ContactForm />
    </Suspense>
  );
}
