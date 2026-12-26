"use client";

import { useLayoutEffect, useSyncExternalStore } from "react";
import { useTranslations } from "next-intl";
import { cn } from "@/lib/cn";
import {
  applyTheme,
  followSystemTheme,
  saveTheme,
  savedTheme,
  systemTheme,
  type Theme,
} from "@/lib/theme";

function subscribe(onChange: () => void) {
  const observer = new MutationObserver(onChange);
  observer.observe(document.documentElement, { attributes: true, attributeFilter: ["data-theme"] });
  return () => observer.disconnect();
}

function currentTheme(): Theme | null {
  const value = document.documentElement.getAttribute("data-theme");
  return value === "light" || value === "dark" ? value : null;
}

/** Switches between the light and the dark theme; remembered in this browser. */
export function ThemeToggle({ className }: { className?: string }) {
  const t = useTranslations("Header");
  // The server can't know the theme: null until hydrated, then what <html> says.
  const theme = useSyncExternalStore(subscribe, currentTheme, () => null);

  useLayoutEffect(() => {
    // In development React resets <html> on its strict-mode remount, dropping the
    // attribute the inline script set. Does nothing in production.
    if (!currentTheme()) applyTheme(savedTheme() ?? systemTheme());
    return followSystemTheme();
  }, []);

  const next: Theme = theme === "dark" ? "light" : "dark";
  const label = next === "light" ? t("lightMode") : t("darkMode");

  return (
    <button
      type="button"
      onClick={() => saveTheme(next)}
      aria-label={label}
      title={label}
      className={cn(
        "flex size-10 shrink-0 items-center justify-center rounded-full border border-black/15 hover:bg-black/5 dark:border-white/20 dark:hover:bg-white/10",
        className,
      )}
    >
      <svg
        viewBox="0 0 24 24"
        fill="none"
        stroke="currentColor"
        strokeWidth={1.8}
        strokeLinecap="round"
        strokeLinejoin="round"
        aria-hidden
        className={cn("size-5", theme === null && "invisible")}
      >
        {next === "light" ? (
          // Sun: switch to light
          <>
            <circle cx="12" cy="12" r="4" />
            <path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M4.93 19.07l1.41-1.41M17.66 6.34l1.41-1.41" />
          </>
        ) : (
          // Moon: switch to dark
          <path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z" />
        )}
      </svg>
    </button>
  );
}
