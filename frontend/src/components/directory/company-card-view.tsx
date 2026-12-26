import { CompanyLogo } from "@/components/company/company-logo";
import { Badge } from "@/components/ui/badge";
import { Link } from "@/i18n/navigation";
import { countryName, flag } from "@/lib/regions";
import type { DirectoryCompany } from "@/lib/types";

export type CompanyCardLabels = {
  verified: string;
  employees: (size: string) => string;
  productCount: (count: number) => string;
};

/** The card's markup, shared by the server card and the client one (AI search results). */
export function CompanyCardView({
  company,
  locale,
  labels,
}: {
  company: DirectoryCompany;
  locale: string;
  labels: CompanyCardLabels;
}) {
  return (
    <Link
      href={`/companies/${company.slug}`}
      className="group flex h-full flex-col gap-3 rounded-2xl border border-black/10 p-4 transition hover:shadow-md dark:border-white/15"
    >
      <div className="flex items-start gap-3">
        <CompanyLogo logo={company.logo} name={company.name} className="size-12 rounded-xl" />
        <div className="flex min-w-0 flex-1 flex-col gap-0.5">
          <h3 className="font-semibold break-words group-hover:underline">{company.name}</h3>
          <p className="truncate text-sm text-zinc-600 dark:text-zinc-400">
            {flag(company.country)}{" "}
            {[company.city, countryName(company.country, locale)].filter(Boolean).join(", ")}
          </p>
        </div>
      </div>
      {company.tagline && (
        <p className="line-clamp-2 text-sm text-zinc-700 dark:text-zinc-300">{company.tagline}</p>
      )}
      <div className="mt-auto flex flex-wrap gap-1.5">
        {company.verified && <Badge tone="success">✓ {labels.verified}</Badge>}
        <Badge>{company.sector.label}</Badge>
        {company.size && <Badge>{labels.employees(company.size)}</Badge>}
        {company.products_count > 0 && <Badge>{labels.productCount(company.products_count)}</Badge>}
      </div>
    </Link>
  );
}
