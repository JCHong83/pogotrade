import { getTranslations } from "next-intl/server";
import { CompanyCardView } from "@/components/directory/company-card-view";
import type { Locale } from "@/i18n/routing";
import type { DirectoryCompany } from "@/lib/types";

export async function CompanyCard({
  company,
  locale,
}: {
  company: DirectoryCompany;
  locale: string;
}) {
  const t = await getTranslations({ locale: locale as Locale, namespace: "Directory" });
  const tCompany = await getTranslations({ locale: locale as Locale, namespace: "Company" });

  return (
    <CompanyCardView
      company={company}
      locale={locale}
      labels={{
        verified: tCompany("verified"),
        employees: (size) => tCompany("employees", { size }),
        productCount: (count) => t("productCount", { count }),
      }}
    />
  );
}
