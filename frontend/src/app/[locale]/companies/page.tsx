import type { Metadata } from "next";
import { getTranslations } from "next-intl/server";
import { Suspense } from "react";
import { CompanyCard } from "@/components/directory/company-card";
import { TrackAppearances } from "@/components/stats/track";
import {
  DirectoryProvider,
  Filters,
  PendingResults,
  SearchBar,
  SortSelect,
} from "@/components/directory/directory-controls";
import { Pagination } from "@/components/directory/pagination";
import { AiResults } from "@/components/search/ai-results";
import { Alert } from "@/components/ui/alert";
import { Spinner } from "@/components/ui/spinner";
import { Link } from "@/i18n/navigation";
import type { Locale } from "@/i18n/routing";
import {
  directoryHref,
  type DirectoryParams,
  isIndexableView,
  parseDirectoryParams,
} from "@/lib/directory";
import { countryName } from "@/lib/regions";
import { getTaxonomy, searchDirectory } from "@/lib/server-api";
import { alternates, openGraph } from "@/lib/site";
import type { DirectoryResults, Taxonomy } from "@/lib/types";

type Props = PageProps<"/[locale]/companies">;

/** "Electronics companies in Germany", "Companies in Korea", … for simple views. */
async function heading(params: DirectoryParams, locale: string, taxonomy: Taxonomy) {
  const t = await getTranslations({ locale: locale as Locale, namespace: "Directory" });
  const country = params.country.length === 1 ? countryName(params.country[0], locale) : null;
  const sector =
    params.sector.length === 1
      ? taxonomy.sectors.find((s) => s.key === params.sector[0])?.label
      : null;

  if (country && sector) return t("titleSectorCountry", { sector, country });
  if (country) return t("titleCountry", { country });
  if (sector) return t("titleSector", { sector });
  return t("title");
}

export async function generateMetadata({ params, searchParams }: Props): Promise<Metadata> {
  const { locale } = await params;
  const search = parseDirectoryParams(await searchParams);
  const [t, taxonomy] = await Promise.all([
    getTranslations({ locale: locale as Locale, namespace: "Directory" }),
    getTaxonomy(locale),
  ]);
  const indexable = isIndexableView(search);
  // Canonical: the simple view itself (page 1 of it for later pages).
  const path = directoryHref({ country: search.country, sector: search.sector });

  const title = await heading(search, locale, taxonomy);

  return {
    title,
    description: t("description"),
    robots: indexable && search.page === 1 ? undefined : { index: false, follow: true },
    alternates: indexable ? alternates(locale, path) : undefined,
    openGraph: openGraph(locale, { title, description: t("description") }),
  };
}

export default function Page(props: Props) {
  return (
    <Suspense fallback={<Spinner />}>
      <Directory {...props} />
    </Suspense>
  );
}

async function Directory({ params, searchParams }: Props) {
  const { locale } = await params;
  const search = parseDirectoryParams(await searchParams);
  const t = await getTranslations({ locale: locale as Locale, namespace: "Directory" });
  const taxonomy = await getTaxonomy(locale);

  // AI search: the browser asks for the results (they need the signed-in session).
  const ai = search.ai && search.q !== "";

  let results: DirectoryResults | null = null;
  if (!ai) {
    try {
      results = await searchDirectory(search, locale);
    } catch {
      // Search engine unreachable: show the page with a notice rather than an error page.
    }
  }

  return (
    <DirectoryProvider params={search}>
      <section className="mx-auto flex w-full max-w-6xl flex-col gap-6 px-4 py-6 sm:px-6 sm:py-10">
        <div className="flex flex-col gap-2">
          <h1 className="text-2xl font-semibold tracking-tight sm:text-3xl">
            {await heading(search, locale, taxonomy)}
          </h1>
          <p className="text-zinc-600 dark:text-zinc-400">{t("subtitle")}</p>
        </div>

        <SearchBar />

        {ai ? (
          <AiResults q={search.q} locale={locale} />
        ) : (
          <div className="grid gap-6 lg:grid-cols-[15rem_1fr] lg:gap-10">
            <aside>
              <Filters taxonomy={taxonomy} facets={results?.facets ?? null} />
            </aside>

            <div className="flex min-w-0 flex-col gap-4">
              {results ? (
                <>
                  <div className="flex flex-wrap items-center justify-between gap-3">
                    <p className="text-sm font-medium" aria-live="polite">
                      {t("results", { count: results.meta.total })}
                    </p>
                    <SortSelect />
                  </div>

                  <PendingResults>
                    {results.data.length ? (
                      <ul className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                        {results.data.map((company) => (
                          <li key={company.slug}>
                            <CompanyCard company={company} locale={locale} />
                          </li>
                        ))}
                        <TrackAppearances slugs={results.data.map((c) => c.slug)} />
                      </ul>
                    ) : (
                      <div className="flex flex-col items-start gap-2 rounded-2xl border border-dashed border-black/15 p-6 dark:border-white/20">
                        <p className="font-medium">{t("noResults")}</p>
                        <p className="text-sm text-zinc-600 dark:text-zinc-400">
                          {t("noResultsHint")}
                        </p>
                        <Link
                          href="/companies"
                          className="text-sm font-medium underline underline-offset-4"
                        >
                          {t("clearAll")}
                        </Link>
                      </div>
                    )}
                  </PendingResults>

                  <Pagination params={search} lastPage={results.meta.last_page} locale={locale} />
                </>
              ) : (
                <Alert tone="error">{t("unavailable")}</Alert>
              )}
            </div>
          </div>
        )}
      </section>
    </DirectoryProvider>
  );
}
