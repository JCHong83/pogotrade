import { useId } from "react";
import { cn } from "@/lib/cn";

/**
 * The Sogdan mark, the same drawing as the tab icon (src/app/icon.svg). Decorative:
 * it always sits next to the name. Each copy gets its own gradient id, since the
 * header and the footer show it on the same page.
 */
export function Logo({ className }: { className?: string }) {
  const gradient = useId();

  return (
    <svg viewBox="0 0 64 64" aria-hidden className={cn("size-7 shrink-0", className)}>
      <defs>
        <linearGradient id={gradient} x1="0" y1="0" x2="1" y2="1">
          <stop offset="0" stopColor="#1d4ed8" />
          <stop offset="0.55" stopColor="#2563eb" />
          <stop offset="1" stopColor="#0ea5e9" />
        </linearGradient>
      </defs>
      <rect width="64" height="64" rx="14" fill={`url(#${gradient})`} />
      <path
        d="M44 20.5c-2.6-3-6.6-4.5-11.4-4.5-6.9 0-11.6 3.6-11.6 8.9 0 5.4 4.3 7.4 10.6 8.8 5.2 1.1 7.4 2.1 7.4 4.6 0 2.5-2.6 4.2-6.6 4.2-4 0-7.4-1.6-9.8-4.4"
        fill="none"
        stroke="#fff"
        strokeWidth={6}
        strokeLinecap="round"
        strokeLinejoin="round"
      />
    </svg>
  );
}
