import type { Metadata } from "next";
import { getTranslations, setRequestLocale } from "next-intl/server";
import { Suspense } from "react";
import { CompanyCard } from "@/components/directory/company-card";
import { JsonLd } from "@/components/json-ld";
import { buttonClass } from "@/components/ui/button";
import { Link } from "@/i18n/navigation";
import type { Locale } from "@/i18n/routing";
import { directoryHref } from "@/lib/directory";
import { countryName, flag } from "@/lib/regions";
import { getHome, getTaxonomy, orDefer } from "@/lib/server-api";
import { absolute, alternates, openGraph } from "@/lib/site";

/** Countries offered as shortcuts: Korea and the other Asian markets, then the largest European ones. */
const COUNTRIES = [
  ...["KR", "JP", "SG", "HK", "TH", "PH"],
  ...["DE", "FR", "IT", "ES", "NL", "PL", "PT", "BE", "AT", "SE", "CZ"],
];
/** Sectors offered as shortcuts. */
const SECTORS = [
  "electronics",
  "industrial_machinery",
  "automotive",
  "cosmetics_beauty",
  "agriculture_food",
  "chemicals",
  "fashion_textiles",
  "logistics",
];

export async function generateMetadata({ params }: PageProps<"/[locale]">): Promise<Metadata> {
  const { locale } = await params;
  const t = await getTranslations({ locale: locale as Locale, namespace: "Home" });

  return {
    title: { absolute: t("metaTitle") },
    description: t("metaDescription"),
    alternates: alternates(locale, ""),
    openGraph: openGraph(locale, { title: t("metaTitle"), description: t("metaDescription") }),
  };
}

export default async function HomePage({ params }: PageProps<"/[locale]">) {
  const { locale } = await params;
  setRequestLocale(locale as Locale);
  const t = await getTranslations({ locale: locale as Locale, namespace: "Home" });

  return (
    <div className="flex flex-col">
      <JsonLd
        data={{
          "@context": "https://schema.org",
          "@type": "WebSite",
          name: "Sogdan",
          url: absolute(`/${locale}`),
          inLanguage: locale,
          potentialAction: {
            "@type": "SearchAction",
            target: `${absolute(`/${locale}/companies`)}?q={search_term_string}`,
            "query-input": "required name=search_term_string",
          },
        }}
      />

      {/* Hero */}
      <section className="border-b border-black/10 bg-gradient-to-b from-blue-50/70 to-transparent dark:border-white/10 dark:from-blue-950/30">
        <div className="mx-auto flex w-full max-w-6xl flex-col gap-6 px-4 py-10 sm:px-6 sm:py-20">
          <p className="text-sm font-medium text-blue-700 dark:text-blue-300">{t("eyebrow")}</p>
          <h1 className="max-w-3xl text-3xl font-semibold tracking-tight text-balance sm:text-5xl">
            {t("headline")}
          </h1>
          <p className="max-w-2xl text-base text-zinc-600 sm:text-lg dark:text-zinc-400">
            {t("subheadline")}
          </p>

          <form
            action={`/${locale}/companies`}
            role="search"
            className="flex w-full max-w-2xl flex-col gap-2 sm:flex-row"
          >
            <label htmlFor="home-search" className="sr-only">
              {t("searchLabel")}
            </label>
            <input
              id="home-search"
              name="q"
              type="search"
              placeholder={t("searchPlaceholder")}
              className="h-12 w-full rounded-xl border border-black/15 bg-white px-4 text-base outline-none focus:border-blue-600 focus:ring-2 focus:ring-blue-600/20 dark:border-white/20 dark:bg-zinc-900"
            />
            <button type="submit" className={buttonClass("primary", "sm:shrink-0")}>
              {t("search")}
            </button>
          </form>

          <div className="flex flex-col gap-3 sm:flex-row sm:items-center">
            <Link href="/signup" className={buttonClass("secondary")}>
              {t("ctaSignup")}
            </Link>
            <Suspense fallback={null}>
              <Stats locale={locale} />
            </Suspense>
          </div>
        </div>
      </section>

      {/* Browse by country and sector */}
      <section className="mx-auto flex w-full max-w-6xl flex-col gap-6 px-4 py-10 sm:px-6 sm:py-14">
        <h2 className="text-xl font-semibold tracking-tight sm:text-2xl">{t("browseTitle")}</h2>
        <ul className="flex flex-wrap gap-2">
          {COUNTRIES.map((code) => (
            <li key={code}>
              <Link href={directoryHref({ country: [code] })} className={chip}>
                <span aria-hidden>{flag(code)}</span> {countryName(code, locale)}
              </Link>
            </li>
          ))}
        </ul>
        <Suspense fallback={null}>
          <SectorLinks locale={locale} />
        </Suspense>
      </section>

      <Suspense fallback={null}>
        <Featured locale={locale} />
      </Suspense>

      {/* How it works */}
      <section className="border-y border-black/10 bg-zinc-50 dark:border-white/10 dark:bg-zinc-900/40">
        <div className="mx-auto flex w-full max-w-6xl flex-col gap-6 px-4 py-10 sm:px-6 sm:py-14">
          <h2 className="text-xl font-semibold tracking-tight sm:text-2xl">{t("howTitle")}</h2>
          <ol className="grid gap-4 md:grid-cols-3">
            {(["find", "contact", "languages"] as const).map((step, i) => (
              <li
                key={step}
                className="flex flex-col gap-2 rounded-2xl border border-black/10 bg-white p-5 dark:border-white/15 dark:bg-zinc-950"
              >
                <span className="flex size-8 items-center justify-center rounded-full bg-blue-600 text-sm font-semibold text-white">
                  {i + 1}
                </span>
                <h3 className="font-semibold">{t(`steps.${step}.title`)}</h3>
                <p className="text-sm text-zinc-600 dark:text-zinc-400">
                  {t(`steps.${step}.text`)}
                </p>
              </li>
            ))}
          </ol>
        </div>
      </section>

      {/* For both sides */}
      <section className="mx-auto grid w-full max-w-6xl gap-4 px-4 py-10 sm:px-6 sm:py-14 md:grid-cols-2">
        {(["asia", "europe"] as const).map((side) => (
          <div
            key={side}
            className="flex flex-col gap-3 rounded-2xl border border-black/10 p-5 sm:p-6 dark:border-white/15"
          >
            <h2 className="text-lg font-semibold sm:text-xl">{t(`${side}.title`)}</h2>
            <ul className="flex flex-col gap-2 text-sm text-zinc-600 dark:text-zinc-400">
              {(["one", "two", "three"] as const).map((point) => (
                <li key={point} className="flex gap-2">
                  <span aria-hidden className="text-blue-600 dark:text-blue-400">
                    ✓
                  </span>
                  {t(`${side}.${point}`)}
                </li>
              ))}
            </ul>
          </div>
        ))}
      </section>

      {/* Claim + final call to action */}
      <section className="mx-auto w-full max-w-6xl px-4 pb-12 sm:px-6 sm:pb-20">
        <div className="flex flex-col gap-4 rounded-2xl bg-blue-600 p-6 text-white sm:p-10">
          <h2 className="text-2xl font-semibold tracking-tight sm:text-3xl">{t("claimTitle")}</h2>
          <p className="max-w-2xl text-blue-50">{t("claimText")}</p>
          <div className="flex flex-col gap-3 sm:flex-row">
            <Link
              href="/signup"
              className={`${bannerButton} bg-white text-blue-700 hover:bg-blue-50`}
            >
              {t("ctaSignup")}
            </Link>
            <Link
              href="/pricing"
              className={`${bannerButton} border border-white/40 text-white hover:bg-white/10`}
            >
              {t("seePricing")}
            </Link>
          </div>
        </div>
      </section>
    </div>
  );
}

// Like buttonClass, in white on the blue banner.
const bannerButton =
  "inline-flex h-12 w-full items-center justify-center rounded-xl px-5 text-base font-medium transition sm:w-auto";

const chip =
  "inline-flex h-10 items-center gap-1.5 rounded-full border border-black/10 px-4 text-sm hover:border-blue-600 hover:text-blue-700 dark:border-white/15 dark:hover:text-blue-300";

async function Stats({ locale }: { locale: string }) {
  const t = await getTranslations({ locale: locale as Locale, namespace: "Home" });
  let stats;
  try {
    stats = (await orDefer(getHome(locale))).stats;
  } catch {
    return null;
  }
  if (!stats.companies) return null;

  return (
    <p className="text-sm text-zinc-600 dark:text-zinc-400">
      {t("stats", { companies: stats.companies, countries: stats.countries })}
    </p>
  );
}

async function SectorLinks({ locale }: { locale: string }) {
  let taxonomy;
  try {
    taxonomy = await orDefer(getTaxonomy(locale));
  } catch {
    return null; // API unreachable: the country shortcuts above still work.
  }
  const sectors = SECTORS.map((key) => taxonomy.sectors.find((s) => s.key === key)).filter(
    (s) => s !== undefined,
  );

  return (
    <ul className="flex flex-wrap gap-2">
      {sectors.map((sector) => (
        <li key={sector.key}>
          <Link href={directoryHref({ sector: [sector.key] })} className={chip}>
            {sector.label}
          </Link>
        </li>
      ))}
    </ul>
  );
}

async function Featured({ locale }: { locale: string }) {
  const t = await getTranslations({ locale: locale as Locale, namespace: "Home" });
  let featured;
  try {
    featured = (await orDefer(getHome(locale))).featured;
  } catch {
    return null; // API unreachable: the rest of the page still works.
  }
  if (!featured.length) return null;

  return (
    <section className="mx-auto flex w-full max-w-6xl flex-col gap-6 px-4 pb-10 sm:px-6 sm:pb-14">
      <div className="flex items-end justify-between gap-4">
        <h2 className="text-xl font-semibold tracking-tight sm:text-2xl">{t("featuredTitle")}</h2>
        <Link
          href="/companies"
          className="shrink-0 text-sm font-medium text-blue-700 hover:underline dark:text-blue-300"
        >
          {t("cta")} →
        </Link>
      </div>
      <ul className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
        {featured.map((company) => (
          <li key={company.slug}>
            <CompanyCard company={company} locale={locale} />
          </li>
        ))}
      </ul>
    </section>
  );
}
