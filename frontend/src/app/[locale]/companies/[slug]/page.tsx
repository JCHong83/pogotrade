import type { Metadata } from "next";
import { notFound } from "next/navigation";
import { getTranslations } from "next-intl/server";
import { Suspense } from "react";
import { CompanyLogo } from "@/components/company/company-logo";
import { MachineNote } from "@/components/company/machine-note";
import { JsonLd } from "@/components/json-ld";
import { RevealContact } from "@/components/company/reveal-contact";
import { TrackView } from "@/components/stats/track";
import { Badge } from "@/components/ui/badge";
import { buttonClass } from "@/components/ui/button";
import { RemoteImage } from "@/components/ui/remote-image";
import { Spinner } from "@/components/ui/spinner";
import { Link } from "@/i18n/navigation";
import type { Locale } from "@/i18n/routing";
import { countryName, flag } from "@/lib/regions";
import { getCompany } from "@/lib/server-api";
import { absolute, alternates, openGraph } from "@/lib/site";

export async function generateMetadata({
  params,
}: PageProps<"/[locale]/companies/[slug]">): Promise<Metadata> {
  const { locale, slug } = await params;
  const company = await getCompany(slug, locale);
  if (!company) return {};

  const description = company.tagline ?? company.description?.slice(0, 160);

  return {
    title: company.name,
    description,
    alternates: alternates(locale, `/companies/${slug}`),
    openGraph: openGraph(locale, {
      title: company.name,
      description,
      // Without a logo, the site's own image (opengraph-image.tsx) is used.
      ...(company.logo ? { images: [company.logo.lg] } : {}),
    }),
  };
}

export default function CompanyPage(props: PageProps<"/[locale]/companies/[slug]">) {
  return (
    <Suspense fallback={<Spinner />}>
      <CompanyProfile {...props} />
    </Suspense>
  );
}

async function CompanyProfile({ params }: PageProps<"/[locale]/companies/[slug]">) {
  const { locale, slug } = await params;
  const company = await getCompany(slug, locale);
  if (!company) notFound();

  const t = await getTranslations({ locale: locale as Locale, namespace: "Company" });
  const host = company.website ? new URL(company.website).host.replace(/^www\./, "") : null;

  const facts = [
    `${flag(company.country)} ${[company.city, countryName(company.country, locale)].filter(Boolean).join(", ")}`,
    company.sector.label,
    company.size && t("employees", { size: company.size }),
    company.founded_year && t("founded", { year: company.founded_year }),
  ].filter(Boolean) as string[];

  const url = absolute(`/${locale}/companies/${slug}`);
  const country = countryName(company.country, locale);
  const tDirectory = await getTranslations({ locale: locale as Locale, namespace: "Directory" });

  return (
    <article className="mx-auto flex w-full max-w-5xl flex-col gap-10 px-4 py-6 sm:px-6 sm:py-12">
      <JsonLd
        data={[
          {
            "@context": "https://schema.org",
            "@type": "Organization",
            "@id": url,
            name: company.name,
            url,
            ...(company.description || company.tagline
              ? { description: company.description ?? company.tagline }
              : {}),
            ...(company.logo ? { logo: company.logo.lg } : {}),
            ...(company.website ? { sameAs: [company.website] } : {}),
            ...(company.founded_year ? { foundingDate: String(company.founded_year) } : {}),
            address: {
              "@type": "PostalAddress",
              addressCountry: company.country,
              ...(company.city ? { addressLocality: company.city } : {}),
              ...(company.address ? { streetAddress: company.address } : {}),
            },
            ...(company.products.length
              ? {
                  makesOffer: company.products.map((p) => ({
                    "@type": "Offer",
                    itemOffered: {
                      "@type": "Product",
                      name: p.name,
                      url: `${url}/products/${p.slug}`,
                    },
                  })),
                }
              : {}),
          },
          {
            "@context": "https://schema.org",
            "@type": "BreadcrumbList",
            itemListElement: [
              { name: tDirectory("title"), path: "/companies" },
              {
                name: tDirectory("titleCountry", { country }),
                path: `/companies?country=${company.country}`,
              },
              { name: company.name, path: `/companies/${slug}` },
            ].map((item, i) => ({
              "@type": "ListItem",
              position: i + 1,
              name: item.name,
              item: absolute(`/${locale}${item.path}`),
            })),
          },
        ]}
      />
      <header className="flex flex-col gap-5">
        <div className="flex items-start gap-4">
          <CompanyLogo
            logo={company.logo}
            name={company.name}
            className="size-16 text-2xl sm:size-24 sm:text-3xl"
          />
          <div className="flex min-w-0 flex-col gap-1.5">
            <div className="flex flex-wrap items-center gap-2">
              <h1 className="text-2xl font-semibold tracking-tight break-words sm:text-4xl">
                {company.name}
              </h1>
              {company.verified && <Badge tone="success">✓ {t("verified")}</Badge>}
            </div>
            {company.tagline && (
              <p className="text-base text-zinc-600 sm:text-lg dark:text-zinc-400">
                {company.tagline}
              </p>
            )}
          </div>
        </div>

        <ul className="flex flex-wrap gap-2">
          {facts.map((fact) => (
            <li key={fact}>
              <Badge className="px-3 py-1.5 text-sm font-normal">{fact}</Badge>
            </li>
          ))}
        </ul>

        {company.website && (
          <a
            href={company.website}
            target="_blank"
            rel="noopener nofollow"
            className={buttonClass("secondary", "sm:self-start")}
          >
            {host} ↗
          </a>
        )}
      </header>

      {company.description && (
        <section className="flex flex-col gap-3">
          <h2 className="text-xl font-semibold">{t("about")}</h2>
          <div className="max-w-3xl leading-relaxed whitespace-pre-line text-zinc-800 dark:text-zinc-200">
            {company.description}
          </div>
          {company.machine_translated.description && (
            <MachineNote locale={locale} source={company.source_locale} />
          )}
        </section>
      )}

      <section className="flex flex-col gap-3">
        <h2 className="text-xl font-semibold">{t("contactTitle")}</h2>
        {company.claimed ? (
          <div className="flex flex-col gap-2">
            <Link
              href={`/companies/${company.slug}/contact`}
              className={buttonClass("primary", "sm:self-start")}
            >
              {t("sendMessage")}
            </Link>
            <p className="text-sm text-zinc-600 dark:text-zinc-400">{t("sendMessageHint")}</p>
          </div>
        ) : (
          <p className="max-w-3xl text-sm text-zinc-600 dark:text-zinc-400">
            {company.address || company.has_contact_details
              ? t("contactUnclaimed")
              : t("contactUnclaimedNone")}
          </p>
        )}
        {company.address && (
          <p className="max-w-3xl">
            📍 {[company.address, company.city].filter(Boolean).join(", ")}
          </p>
        )}
        {company.has_contact_details && <RevealContact slug={company.slug} />}
      </section>

      <section className="flex flex-col gap-4">
        <h2 className="text-xl font-semibold">
          {t("products", { count: company.products.length })}
        </h2>
        {company.products.length === 0 ? (
          <p className="text-zinc-600 dark:text-zinc-400">{t("noProducts")}</p>
        ) : (
          <ul className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            {company.products.map((product) => (
              <li key={product.slug}>
                <Link
                  href={`/companies/${company.slug}/products/${product.slug}`}
                  className="group flex h-full flex-col overflow-hidden rounded-2xl border border-black/10 transition hover:shadow-md dark:border-white/15"
                >
                  <div className="aspect-[4/3] bg-black/5 dark:bg-white/10">
                    {product.images[0] && (
                      <RemoteImage
                        src={product.images[0].thumb}
                        alt={product.name}
                        className="size-full object-cover"
                      />
                    )}
                  </div>
                  <div className="flex flex-col gap-1 p-4">
                    <h3 className="font-semibold group-hover:underline">{product.name}</h3>
                    {product.description && (
                      <p className="line-clamp-2 text-sm text-zinc-600 dark:text-zinc-400">
                        {product.description}
                      </p>
                    )}
                  </div>
                </Link>
              </li>
            ))}
          </ul>
        )}
      </section>

      {!company.claimed && (
        <aside className="flex flex-col gap-3 rounded-2xl border border-black/10 bg-black/[.03] p-5 sm:flex-row sm:items-center sm:gap-6 dark:border-white/15 dark:bg-white/5">
          <div className="flex flex-1 flex-col gap-1">
            <h2 className="font-semibold">{t("claimTitle")}</h2>
            <p className="text-sm text-zinc-600 dark:text-zinc-400">{t("claimText")}</p>
          </div>
          <Link href={`/claim/${company.slug}`} className={buttonClass("secondary", "shrink-0")}>
            {t("claimAction")}
          </Link>
        </aside>
      )}
      {company.source && (
        <p className="text-sm text-zinc-600 dark:text-zinc-400">
          {t("sourceLabel")}{" "}
          {company.source.url ? (
            <a
              href={company.source.url}
              rel="nofollow noopener noreferrer"
              target="_blank"
              className="underline underline-offset-4"
            >
              {company.source.name}
            </a>
          ) : (
            company.source.name
          )}
          {" · "}
          <Link href="/privacy" className="underline underline-offset-4">
            {t("whyListed")}
          </Link>
        </p>
      )}
      {!company.claimed && (
        <p className="text-sm text-zinc-600 dark:text-zinc-400">
          {t("removalNote")}{" "}
          <Link href={`/companies/${company.slug}/remove`} className="underline underline-offset-4">
            {t("removalAction")}
          </Link>
        </p>
      )}
      <TrackView slug={company.slug} />
    </article>
  );
}
