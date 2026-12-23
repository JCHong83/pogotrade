import { useTranslations } from "next-intl";
import { setRequestLocale } from "next-intl/server";
import { use } from "react";
import { Link } from "@/i18n/navigation";
import type { Locale } from "@/i18n/routing";

export default function HomePage({ params }: PageProps<"/[locale]">) {
  const { locale } = use(params);
  setRequestLocale(locale as Locale);
  const t = useTranslations("Home");

  return (
    <section className="mx-auto flex w-full max-w-4xl flex-1 flex-col items-start justify-center gap-6 px-6 py-24">
      <h1 className="text-4xl font-semibold tracking-tight sm:text-5xl">{t("headline")}</h1>
      <p className="max-w-2xl text-lg text-zinc-600 dark:text-zinc-400">{t("subheadline")}</p>
      <Link
        href="/"
        className="bg-foreground text-background rounded-full px-6 py-3 font-medium transition-opacity hover:opacity-85"
      >
        {t("cta")}
      </Link>
    </section>
  );
}
