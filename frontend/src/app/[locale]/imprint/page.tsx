import { setRequestLocale } from "next-intl/server";
import { LegalPage, legalMetadata } from "@/components/legal-page";
import type { Locale } from "@/i18n/routing";

export async function generateMetadata({ params }: PageProps<"/[locale]/imprint">) {
  return legalMetadata("imprint", (await params).locale);
}

export default async function Page({ params }: PageProps<"/[locale]/imprint">) {
  const { locale } = await params;
  setRequestLocale(locale as Locale);
  return <LegalPage doc="imprint" locale={locale} />;
}
