import { useTranslations } from "next-intl";
import { Link } from "@/i18n/navigation";
import { LanguageSwitcher } from "./language-switcher";

export function Header() {
  const t = useTranslations("Header");

  return (
    <header className="border-b border-black/10 dark:border-white/10">
      <div className="mx-auto flex h-16 w-full max-w-6xl items-center justify-between gap-6 px-6">
        <Link href="/" className="text-lg font-semibold">
          Pogo Trade
        </Link>
        <nav className="flex items-center gap-5 text-sm">
          <Link href="/">{t("companies")}</Link>
          <Link href="/">{t("pricing")}</Link>
          <Link href="/">{t("login")}</Link>
          <Link href="/" className="bg-foreground text-background rounded-full px-4 py-2">
            {t("signup")}
          </Link>
          <LanguageSwitcher />
        </nav>
      </div>
    </header>
  );
}
