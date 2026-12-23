import { getTranslations } from "next-intl/server";
import { buttonClass } from "@/components/ui/button";
import { Link } from "@/i18n/navigation";
import type { Locale } from "@/i18n/routing";
import { directoryHref, type DirectoryParams } from "@/lib/directory";

/** Plain links (crawlable), keeping the current search and filters. */
export async function Pagination({
  params,
  lastPage,
  locale,
}: {
  params: DirectoryParams;
  lastPage: number;
  locale: string;
}) {
  if (lastPage <= 1) return null;
  const t = await getTranslations({ locale: locale as Locale, namespace: "Directory" });
  const page = Math.min(params.page, lastPage);

  return (
    <nav aria-label={t("pagination")} className="flex items-center justify-between gap-3">
      {page > 1 ? (
        <Link
          href={directoryHref({ ...params, page: page - 1 })}
          rel="prev"
          className={buttonClass("secondary", "w-auto")}
        >
          ← {t("previous")}
        </Link>
      ) : (
        <span />
      )}
      <span className="text-sm text-zinc-600 dark:text-zinc-400">
        {t("page", { page, pages: lastPage })}
      </span>
      {page < lastPage ? (
        <Link
          href={directoryHref({ ...params, page: page + 1 })}
          rel="next"
          className={buttonClass("secondary", "w-auto")}
        >
          {t("next")} →
        </Link>
      ) : (
        <span />
      )}
    </nav>
  );
}
