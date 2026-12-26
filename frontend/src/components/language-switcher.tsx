"use client";

import { useLocale, useTranslations } from "next-intl";
import { Suspense, useTransition } from "react";
import { useSearchParams } from "next/navigation";
import { usePathname, useRouter } from "@/i18n/navigation";
import { type Locale, locales } from "@/i18n/routing";
import { api } from "@/lib/api";
import { cn } from "@/lib/cn";
import { useAuth } from "./auth/auth-provider";

// Each language is shown in its own name, so users can always find theirs.
const languageNames: Record<Locale, string> = {
  en: "English",
  ko: "한국어",
  ja: "日本語",
  th: "ไทย",
  fil: "Filipino",
  it: "Italiano",
  de: "Deutsch",
  fr: "Français",
  es: "Español",
  pt: "Português",
  nl: "Nederlands",
  pl: "Polski",
};

type Props = { fullWidth?: boolean };

// Reads the query string, so it renders inside Suspense (required with cacheComponents).
export function LanguageSwitcher(props: Props) {
  return (
    <Suspense fallback={<div className={props.fullWidth ? "h-12 w-full" : "h-10 w-24"} />}>
      <LanguageSelect {...props} />
    </Suspense>
  );
}

function LanguageSelect({ fullWidth = false }: Props) {
  const t = useTranslations("LanguageSwitcher");
  const locale = useLocale();
  const router = useRouter();
  const pathname = usePathname();
  const searchParams = useSearchParams();
  const { user, setUser } = useAuth();
  const [isPending, startTransition] = useTransition();

  function change(next: Locale) {
    // Keep the query string (e.g. reset-password tokens) when switching language.
    const query = Object.fromEntries(searchParams.entries());
    startTransition(() => router.replace({ pathname, query }, { locale: next }));

    // Logged-in users also get their emails in the new language.
    if (user && user.locale !== next) {
      api<{ data: typeof user }>("/user", { method: "PATCH", body: { locale: next } })
        .then(({ data }) => setUser(data))
        .catch(() => {});
    }
  }

  return (
    <label className={cn("flex flex-col gap-1.5", fullWidth && "w-full")}>
      <span className={cn("text-sm font-medium", !fullWidth && "sr-only")}>{t("label")}</span>
      <select
        value={locale}
        disabled={isPending}
        onChange={(event) => change(event.target.value as Locale)}
        className={cn(
          "rounded-xl border border-black/15 bg-transparent dark:border-white/20",
          fullWidth ? "h-12 w-full px-4 text-base" : "h-10 px-2 text-sm",
        )}
      >
        {locales.map((l) => (
          <option key={l} value={l}>
            {languageNames[l]}
          </option>
        ))}
      </select>
    </label>
  );
}
