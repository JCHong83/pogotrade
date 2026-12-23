"use client";

import { useTranslations } from "next-intl";
import { cn } from "@/lib/cn";
import type { BillingInterval } from "@/lib/types";

/** Monthly / yearly billing, as a two-option segmented control. */
export function IntervalSwitch({
  value,
  onChange,
}: {
  value: BillingInterval;
  onChange: (value: BillingInterval) => void;
}) {
  const t = useTranslations("Pricing");

  return (
    <div
      role="radiogroup"
      aria-label={t("interval")}
      className="flex self-start rounded-xl border border-black/15 p-1 dark:border-white/20"
    >
      {(["month", "year"] as const).map((option) => (
        <button
          key={option}
          type="button"
          role="radio"
          aria-checked={value === option}
          onClick={() => onChange(option)}
          className={cn(
            "flex h-10 items-center gap-2 rounded-lg px-4 text-sm font-medium transition",
            value === option ? "bg-foreground text-background" : "text-zinc-600 dark:text-zinc-400",
          )}
        >
          {t(`intervals.${option}`)}
          {option === "year" && (
            <span className={cn("text-xs", value === option ? "opacity-80" : "text-zinc-500")}>
              {t("twoMonthsFree")}
            </span>
          )}
        </button>
      ))}
    </div>
  );
}
