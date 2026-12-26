import { useLocale, useTranslations } from "next-intl";
import { Link } from "@/i18n/navigation";
import { directoryHref } from "@/lib/directory";
import { Logo } from "@/components/logo";
import { countryName } from "@/lib/regions";

// The operator, with the VAT number Italian law requires on the home page (DPR 633/72, art. 35).
const OPERATOR = "Hong Jae Chol · P.IVA IT11620740966";

const COUNTRIES = ["KR", "JP", "SG", "HK", "TH", "PH", "DE", "FR", "IT", "ES", "NL", "PL", "PT"];

// Site links, and the main country directories (useful to visitors and search engines alike).
export function Footer() {
  const t = useTranslations("Footer");
  const locale = useLocale();

  return (
    <footer className="border-t border-black/10 dark:border-white/10">
      <div className="mx-auto grid w-full max-w-6xl gap-8 px-4 py-10 text-sm sm:grid-cols-3 sm:px-6">
        <div className="flex flex-col gap-2">
          <p className="flex items-center gap-2 text-base font-semibold">
            <Logo className="size-6" />
            Sogdan
          </p>
          <p className="text-zinc-600 dark:text-zinc-400">{t("tagline")}</p>
        </div>
        <nav aria-label={t("site")} className="flex flex-col gap-2">
          <p className="font-medium">{t("site")}</p>
          <Link href="/companies" className="text-zinc-600 hover:underline dark:text-zinc-400">
            {t("directory")}
          </Link>
          <Link href="/pricing" className="text-zinc-600 hover:underline dark:text-zinc-400">
            {t("pricing")}
          </Link>
          <Link href="/signup" className="text-zinc-600 hover:underline dark:text-zinc-400">
            {t("signup")}
          </Link>
        </nav>
        <nav aria-label={t("countries")} className="flex flex-col gap-2">
          <p className="font-medium">{t("countries")}</p>
          <ul className="grid grid-cols-2 gap-2">
            {COUNTRIES.map((code) => (
              <li key={code}>
                <Link
                  href={directoryHref({ country: [code] })}
                  className="text-zinc-600 hover:underline dark:text-zinc-400"
                >
                  {countryName(code, locale)}
                </Link>
              </li>
            ))}
          </ul>
        </nav>
      </div>
      <div className="mx-auto flex w-full max-w-6xl flex-wrap gap-x-5 gap-y-2 px-4 pb-8 text-xs text-zinc-500 sm:px-6">
        <span>© Sogdan</span>
        <span>{OPERATOR}</span>
        <Link href="/terms" className="hover:underline">
          {t("terms")}
        </Link>
        <Link href="/privacy" className="hover:underline">
          {t("privacy")}
        </Link>
        <Link href="/imprint" className="hover:underline">
          {t("imprint")}
        </Link>
      </div>
    </footer>
  );
}
