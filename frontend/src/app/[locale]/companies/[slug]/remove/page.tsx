import type { Metadata } from "next";
import { notFound } from "next/navigation";
import { getTranslations } from "next-intl/server";
import { Suspense } from "react";
import { RemovalForm } from "@/components/company/removal-form";
import { Spinner } from "@/components/ui/spinner";
import { Link } from "@/i18n/navigation";
import type { Locale } from "@/i18n/routing";
import { getCompany } from "@/lib/server-api";

type Props = PageProps<"/[locale]/companies/[slug]/remove">;

export async function generateMetadata({ params }: Props): Promise<Metadata> {
  const { locale } = await params;
  const t = await getTranslations({ locale: locale as Locale, namespace: "Removal" });
  return { title: t("title"), robots: { index: false } };
}

export default function Page(props: Props) {
  return (
    <Suspense fallback={<Spinner />}>
      <Removal {...props} />
    </Suspense>
  );
}

async function Removal({ params }: Props) {
  const { locale, slug } = await params;
  const company = await getCompany(slug, locale);
  if (!company) notFound();
  const t = await getTranslations({ locale: locale as Locale, namespace: "Removal" });

  return (
    <section className="mx-auto flex w-full max-w-2xl flex-col gap-6 px-4 py-8 sm:px-6 sm:py-14">
      <Link href={`/companies/${slug}`} className="self-start text-sm underline underline-offset-4">
        ← {company.name}
      </Link>
      <div className="flex flex-col gap-2">
        <h1 className="text-2xl font-semibold tracking-tight sm:text-3xl">
          {t("heading", { company: company.name })}
        </h1>
        <p className="text-zinc-600 dark:text-zinc-400">
          {company.claimed ? t("claimedText") : t("intro")}
        </p>
      </div>
      {company.claimed ? null : <RemovalForm slug={slug} />}
    </section>
  );
}
