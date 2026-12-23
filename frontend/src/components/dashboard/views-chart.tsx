"use client";

import { useState } from "react";
import { useLocale, useTranslations } from "next-intl";
import { cn } from "@/lib/cn";
import type { DailyStats } from "@/lib/types";

// One series (profile views per day): series slot 1 of the chart palette, no legend.
const BAR = "bg-[#257de0] dark:bg-[#338ced]";

const parseDay = (date: string) => new Date(`${date}T00:00:00`);

/** Profile views per day as thin bars, with a tooltip per day and a table view. */
export function ViewsChart({ days }: { days: DailyStats[] }) {
  const t = useTranslations("Dashboard");
  const locale = useLocale();
  const [active, setActive] = useState<number | null>(null);
  const [table, setTable] = useState(false);

  const max = Math.max(1, ...days.map((d) => d.profile_views));
  const number = new Intl.NumberFormat(locale);
  const short = new Intl.DateTimeFormat(locale, { day: "numeric", month: "short" });
  const long = new Intl.DateTimeFormat(locale, { dateStyle: "medium" });
  const hovered = active !== null ? days[active] : null;

  return (
    <div className="flex flex-col gap-3">
      <div className="flex items-baseline justify-between gap-3">
        <h3 className="text-sm font-medium">{t("chartTitle", { days: days.length })}</h3>
        <button
          type="button"
          onClick={() => setTable((v) => !v)}
          className="text-sm text-zinc-600 underline underline-offset-4 dark:text-zinc-400"
        >
          {table ? t("showChart") : t("showTable")}
        </button>
      </div>

      {table ? (
        <div className="max-h-72 overflow-y-auto rounded-xl border border-black/10 dark:border-white/15">
          <table className="w-full text-sm">
            <thead className="bg-background sticky top-0 text-left text-zinc-600 dark:text-zinc-400">
              <tr>
                <th className="px-3 py-2 font-medium">{t("date")}</th>
                <th className="px-3 py-2 text-right font-medium">{t("tiles.profile_views")}</th>
                <th className="px-3 py-2 text-right font-medium">
                  {t("tiles.search_appearances")}
                </th>
              </tr>
            </thead>
            <tbody className="divide-y divide-black/5 dark:divide-white/10">
              {[...days].reverse().map((d) => (
                <tr key={d.date}>
                  <td className="px-3 py-2">{long.format(parseDay(d.date))}</td>
                  <td className="px-3 py-2 text-right tabular-nums">
                    {number.format(d.profile_views)}
                  </td>
                  <td className="px-3 py-2 text-right tabular-nums">
                    {number.format(d.search_appearances)}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      ) : (
        <div className="relative pt-6">
          {/* Tooltip for the hovered day, above the plot. */}
          <div
            className={cn(
              "pointer-events-none absolute top-0 left-0 text-xs text-zinc-600 dark:text-zinc-400",
              !hovered && "invisible",
            )}
            aria-hidden
          >
            {hovered && (
              <>
                <span className="text-foreground font-semibold tabular-nums">
                  {number.format(hovered.profile_views)}
                </span>{" "}
                {t("viewsOn", { date: long.format(parseDay(hovered.date)) })}
              </>
            )}
          </div>

          <div className="relative h-32 border-b border-black/15 sm:h-40 dark:border-white/20">
            {/* Recessive gridline and label at the top value. */}
            <div className="absolute inset-x-0 top-0 border-t border-dashed border-black/10 dark:border-white/10" />
            <span className="bg-background absolute top-0 right-0 -translate-y-1/2 pl-1 text-xs text-zinc-500 tabular-nums">
              {number.format(max)}
            </span>

            <div
              className="absolute inset-0 flex items-end gap-[2px]"
              role="img"
              aria-label={t("chartLabel", {
                total: number.format(days.reduce((s, d) => s + d.profile_views, 0)),
                days: days.length,
              })}
              onMouseLeave={() => setActive(null)}
            >
              {days.map((d, i) => (
                // The whole column is the hit target, not just the bar.
                <div
                  key={d.date}
                  className="flex h-full min-w-0 flex-1 items-end"
                  onMouseEnter={() => setActive(i)}
                  onTouchStart={() => setActive(i)}
                >
                  <div
                    className={cn(
                      "w-full rounded-t-[4px] transition-opacity",
                      BAR,
                      active !== null && active !== i && "opacity-40",
                    )}
                    style={{
                      height: d.profile_views ? `${(d.profile_views / max) * 100}%` : 0,
                    }}
                  />
                </div>
              ))}
            </div>
          </div>

          <div className="mt-1.5 flex justify-between text-xs text-zinc-500">
            <span>{days[0] && short.format(parseDay(days[0].date))}</span>
            <span>{t("today")}</span>
          </div>
        </div>
      )}
    </div>
  );
}
