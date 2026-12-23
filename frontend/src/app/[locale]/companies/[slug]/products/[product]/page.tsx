import type { Metadata } from "next";
import { notFound } from "next/navigation";
import { getTranslations } from "next-intl/server";
import { Suspense } from "react";
import { MachineNote } from "@/components/company/machine-note";
import { JsonLd } from "@/components/json-ld";
import { Badge } from "@/components/ui/badge";
import { RemoteImage } from "@/components/ui/remote-image";
import { Spinner } from "@/components/ui/spinner";
import { Link } from "@/i18n/navigation";
import type { Locale } from "@/i18n/routing";
import { absolute, alternates, openGraph } from "@/lib/site";
import { getCompany, getProduct } from "@/lib/server-api";

type Props = PageProps<"/[locale]/companies/[slug]/products/[product]">;

export async function generateMetadata({ params }: Props): Promise<Metadata> {
  const { locale, slug, product: productSlug } = await params;
  const product = await getProduct(slug, productSlug, locale);
  if (!product) return {};

  const title = `${product.name} · ${product.company?.name}`;
  const description = product.description?.slice(0, 160);

  return {
    title,
    description,
    alternates: alternates(locale, `/companies/${slug}/products/${productSlug}`),
    openGraph: openGraph(locale, {
      title,
      description,
      ...(product.images[0] ? { images: [product.images[0].large] } : {}),
    }),
  };
}

export default function ProductPage(props: Props) {
  return (
    <Suspense fallback={<Spinner />}>
      <ProductDetails {...props} />
    </Suspense>
  );
}

async function ProductDetails({ params }: Props) {
  const { locale, slug, product: productSlug } = await params;
  const [product, company] = await Promise.all([
    getProduct(slug, productSlug, locale),
    getCompany(slug, locale),
  ]);
  if (!product || !company) notFound();

  const t = await getTranslations({ locale: locale as Locale, namespace: "Company" });

  return (
    <article className="mx-auto flex w-full max-w-5xl flex-col gap-6 px-4 py-6 sm:px-6 sm:py-12 lg:grid lg:grid-cols-2 lg:gap-10">
      <JsonLd
        data={{
          "@context": "https://schema.org",
          "@type": "Product",
          name: product.name,
          url: absolute(`/${locale}/companies/${slug}/products/${productSlug}`),
          ...(product.description ? { description: product.description } : {}),
          ...(product.images.length ? { image: product.images.map((i) => i.large) } : {}),
          ...(product.sector ? { category: product.sector.label } : {}),
          manufacturer: {
            "@type": "Organization",
            name: company.name,
            url: absolute(`/${locale}/companies/${slug}`),
          },
        }}
      />
      <Link
        href={`/companies/${slug}`}
        className="self-start py-2 text-sm underline underline-offset-4 lg:col-span-2"
      >
        ← {company.name}
      </Link>

      {product.images.length > 0 && (
        // Phones: swipe through full-width images. Larger screens: a grid.
        <ul className="-mx-4 flex snap-x snap-mandatory gap-3 overflow-x-auto px-4 sm:mx-0 sm:grid sm:grid-cols-2 sm:px-0 lg:grid-cols-1">
          {product.images.map((image, i) => (
            <li key={image.large} className="w-[85%] shrink-0 snap-center sm:w-auto">
              <RemoteImage
                src={image.large}
                alt={`${product.name} ${i + 1}`}
                className="aspect-[4/3] w-full rounded-2xl bg-black/5 object-cover dark:bg-white/10"
              />
            </li>
          ))}
        </ul>
      )}

      <div className="flex flex-col gap-4">
        <h1 className="text-2xl font-semibold tracking-tight sm:text-4xl">{product.name}</h1>
        {product.sector && <Badge className="self-start">{product.sector.label}</Badge>}
        {product.description && (
          <div className="leading-relaxed whitespace-pre-line text-zinc-800 dark:text-zinc-200">
            {product.description}
          </div>
        )}
        {(product.machine_translated.name || product.machine_translated.description) && (
          <MachineNote locale={locale} source={company.source_locale} />
        )}
        <p className="text-sm text-zinc-600 dark:text-zinc-400">
          {t.rich("byCompany", {
            company: (chunks) => (
              <Link
                href={`/companies/${slug}`}
                className="text-foreground font-medium underline underline-offset-4"
              >
                {chunks}
              </Link>
            ),
            name: company.name,
          })}
        </p>
      </div>
    </article>
  );
}
