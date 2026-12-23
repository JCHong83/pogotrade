import { useTranslations } from "next-intl";
import { setRequestLocale } from "next-intl/server";
import { use } from "react";
import { buttonClass } from "@/components/ui/button";
import { Link } from "@/i18n/navigation";
import type { Locale } from "@/i18n/routing";

export default function HomePage({ params }: PageProps<"/[locale]">) {
  const { locale } = use(params);
  setRequestLocale(locale as Locale);
  const t = useTranslations("Home");

  return (
    <section className="mx-auto flex w-full max-w-4xl flex-1 flex-col items-start justify-start gap-5 px-4 py-12 sm:justify-center sm:gap-6 sm:px-6 sm:py-24">
      <h1 className="text-3xl font-semibold tracking-tight sm:text-5xl">{t("headline")}</h1>
      <p className="max-w-2xl text-base text-zinc-600 sm:text-lg dark:text-zinc-400">
        {t("subheadline")}
      </p>
      <Link href="/companies" className={buttonClass("primary")}>
        {t("cta")}
      </Link>
    </section>
  );
}
