import { getTranslations } from "next-intl/server";
import type { Locale } from "@/i18n/routing";
import { languageName } from "@/lib/regions";

/** Tells readers a text was translated automatically, and from which language. */
export async function MachineNote({ locale, source }: { locale: string; source: string }) {
  const t = await getTranslations({ locale: locale as Locale, namespace: "Company" });
  return (
    <p className="text-xs text-zinc-500 dark:text-zinc-400">
      {t("machineTranslated", { language: languageName(source, locale) })}
    </p>
  );
}
