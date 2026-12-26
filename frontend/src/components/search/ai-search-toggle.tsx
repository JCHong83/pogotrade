"use client";

import { useTranslations } from "next-intl";
import { useAuth } from "@/components/auth/auth-provider";
import { Link } from "@/i18n/navigation";
import { cn } from "@/lib/cn";

export function RobotIcon({ className }: { className?: string }) {
  return (
    <svg
      viewBox="0 0 24 24"
      fill="none"
      stroke="currentColor"
      strokeWidth={1.8}
      strokeLinecap="round"
      strokeLinejoin="round"
      aria-hidden
      className={cn("size-5", className)}
    >
      <path d="M12 3v3" />
      <circle cx="12" cy="2.5" r="0.5" fill="currentColor" />
      <rect x="4" y="6" width="16" height="13" rx="3.5" />
      <circle cx="9" cy="12" r="1.3" fill="currentColor" stroke="none" />
      <circle cx="15" cy="12" r="1.3" fill="currentColor" stroke="none" />
      <path d="M9.5 15.5h5" />
      <path d="M2 11v3M22 11v3" />
    </svg>
  );
}

/** Whether the signed-in person may use AI search (null while the session loads). */
export function useAiSearchAvailable(): boolean | null {
  const { user, status } = useAuth();
  if (status === "loading") return null;
  return user?.ai_search.available ?? false;
}

/**
 * The switch next to the Search button. Everyone sees it; it only turns on for
 * members of a Pro company, others get a link to the plans instead.
 */
export function AiSearchToggle({
  on,
  onChange,
  className,
}: {
  on: boolean;
  onChange: (on: boolean) => void;
  className?: string;
}) {
  const t = useTranslations("AiSearch");
  const available = useAiSearchAvailable();
  const locked = available === false;

  return (
    <div className={cn("flex shrink-0 items-center gap-2", className)}>
      <button
        type="button"
        role="switch"
        aria-checked={on}
        aria-label={t("toggleLabel")}
        title={locked ? t("proOnly") : t("toggleLabel")}
        disabled={available !== true}
        onClick={() => onChange(!on)}
        className="group flex h-12 items-center gap-2 rounded-xl px-1 text-sm font-medium disabled:cursor-not-allowed"
      >
        <span
          className={cn(
            "relative inline-flex h-6 w-11 shrink-0 rounded-full transition-colors",
            on ? "bg-blue-600" : "bg-black/20 dark:bg-white/25",
            locked && "opacity-50",
          )}
        >
          <span
            className={cn(
              "absolute top-0.5 left-0.5 size-5 rounded-full bg-white shadow transition-transform",
              on && "translate-x-5",
            )}
          />
        </span>
        <span className={cn(locked && "text-zinc-500")}>{t("toggle")}</span>
      </button>
      {locked && (
        <Link
          href="/pricing"
          title={t("proOnly")}
          className="rounded-full bg-amber-500/15 px-2 py-0.5 text-xs font-semibold text-amber-800 hover:underline dark:text-amber-300"
        >
          {t("pro")}
        </Link>
      )}
    </div>
  );
}

/** The submit button: "Search", or "AI search" with the robot when the switch is on. */
export function SearchSubmit({
  ai,
  label,
  className,
}: {
  ai: boolean;
  label: string;
  className?: string;
}) {
  const t = useTranslations("AiSearch");
  return (
    <button
      type="submit"
      className={cn(
        "inline-flex h-12 shrink-0 items-center justify-center gap-2 rounded-xl px-5 font-medium transition hover:opacity-85",
        ai
          ? "bg-gradient-to-r from-blue-600 to-violet-600 text-white"
          : "bg-foreground text-background",
        className,
      )}
    >
      {ai && <RobotIcon />}
      {ai ? t("action") : label}
    </button>
  );
}
