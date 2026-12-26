import type { Metadata } from "next";
import { Inter, Noto_Sans_JP, Noto_Sans_KR, Noto_Sans_Thai } from "next/font/google";
import { notFound } from "next/navigation";
import { NextIntlClientProvider } from "next-intl";
import { getTranslations, setRequestLocale } from "next-intl/server";
import { Analytics } from "@/components/analytics";
import { AuthProvider } from "@/components/auth/auth-provider";
import { Footer } from "@/components/footer";
import { Header } from "@/components/header";
import { themeScript } from "@/lib/theme";
import { isLocale, locales } from "@/i18n/routing";
import { openGraph, SITE_URL } from "@/lib/site";
import "./globals.css";

// Latin-ext covers Polish, Portuguese, Filipino, etc. Korean, Japanese and Thai
// are loaded on demand, only when a page shows those characters.
const inter = Inter({ variable: "--font-inter", subsets: ["latin", "latin-ext"] });
const notoSansKr = Noto_Sans_KR({ variable: "--font-noto-kr", preload: false });
const notoSansJp = Noto_Sans_JP({ variable: "--font-noto-jp", preload: false });
const notoSansThai = Noto_Sans_Thai({ variable: "--font-noto-thai", preload: false });

export function generateStaticParams() {
  return locales.map((locale) => ({ locale }));
}

export async function generateMetadata({ params }: LayoutProps<"/[locale]">): Promise<Metadata> {
  const { locale } = await params;
  if (!isLocale(locale)) return {};
  const t = await getTranslations({ locale, namespace: "Metadata" });

  // No alternates here: each public page declares its own canonical URL and
  // hreflang links (lib/site.ts), so they never point to another page.
  return {
    metadataBase: new URL(SITE_URL),
    title: { default: t("title"), template: `%s · ${t("title")}` },
    description: t("description"),
    openGraph: openGraph(locale),
    twitter: { card: "summary_large_image" },
  };
}

export default async function LocaleLayout({ children, params }: LayoutProps<"/[locale]">) {
  const { locale } = await params;
  if (!isLocale(locale)) notFound();
  setRequestLocale(locale);

  return (
    // suppressHydrationWarning: the theme script sets data-theme before React hydrates.
    <html
      lang={locale}
      className={`${inter.variable} ${notoSansKr.variable} ${notoSansJp.variable} ${notoSansThai.variable} h-full antialiased`}
      suppressHydrationWarning
    >
      <head>
        {/* Runs while the page is parsed, so the saved theme shows from the first paint. */}
        <script dangerouslySetInnerHTML={{ __html: themeScript }} />
      </head>
      <body className="flex min-h-full flex-col">
        <NextIntlClientProvider>
          <AuthProvider>
            <Header />
            <main className="flex flex-1 flex-col">{children}</main>
            <Footer />
          </AuthProvider>
        </NextIntlClientProvider>
        <Analytics />
      </body>
    </html>
  );
}
