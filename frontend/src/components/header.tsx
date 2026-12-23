import { useTranslations } from "next-intl";
import { Suspense } from "react";
import { Link } from "@/i18n/navigation";
import { AuthNav } from "./auth/auth-nav";
import { LanguageSwitcher } from "./language-switcher";
import { MobileMenu } from "./mobile-menu";

// Mobile first: logo + menu button on phones; full navigation from md up.
export function Header() {
  const t = useTranslations("Header");
  const links = [
    { href: "/companies", label: t("companies") },
    { href: "/pricing", label: t("pricing") },
  ] as const;

  return (
    <header className="bg-background/90 sticky top-0 z-40 border-b border-black/10 backdrop-blur dark:border-white/10">
      <div className="mx-auto flex h-14 w-full max-w-6xl items-center justify-between gap-4 px-4 md:h-16 md:px-6">
        <Link href="/" className="text-lg font-semibold">
          Pogo Trade
        </Link>

        <nav className="hidden items-center gap-6 text-sm md:flex">
          {links.map((link) => (
            <Link key={link.href} href={link.href} className="hover:underline">
              {link.label}
            </Link>
          ))}
        </nav>

        <div className="hidden items-center gap-3 md:flex">
          <LanguageSwitcher />
          <AuthNav />
        </div>

        {/* Reads the current path, which is request-time data on dynamic routes. */}
        <Suspense fallback={<div className="size-12 md:hidden" />}>
          <MobileMenu
            openLabel={t("openMenu")}
            closeLabel={t("closeMenu")}
            links={links.map((l) => ({ ...l }))}
          />
        </Suspense>
      </div>
    </header>
  );
}
