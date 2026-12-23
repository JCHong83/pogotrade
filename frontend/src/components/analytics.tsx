import { Suspense } from "react";
import Script from "next/script";
import { AnalyticsPageviews } from "./analytics-pageviews";

/**
 * Plausible: cookieless and without personal data, so no consent banner is
 * needed. Off unless NEXT_PUBLIC_PLAUSIBLE_DOMAIN is set.
 *
 * The script runs in manual mode: page views and events are sent by us with
 * the path only (src/lib/analytics.ts), never the full address with its query
 * string. A self-hosted NEXT_PUBLIC_PLAUSIBLE_SRC must also be the
 * `script.manual.js` variant.
 */
export function Analytics() {
  const domain = process.env.NEXT_PUBLIC_PLAUSIBLE_DOMAIN;
  if (!domain) return null;
  const src = process.env.NEXT_PUBLIC_PLAUSIBLE_SRC ?? "https://plausible.io/js/script.manual.js";

  return (
    <>
      <Script defer data-domain={domain} src={src} strategy="afterInteractive" />
      {/* Queues page views and events sent before the script has loaded. */}
      <Script id="plausible-queue" strategy="afterInteractive">
        {
          "window.plausible = window.plausible || function () { (window.plausible.q = window.plausible.q || []).push(arguments) }"
        }
      </Script>
      {/* Reads the path, which is only known at request time: keep it out of prerendering. */}
      <Suspense fallback={null}>
        <AnalyticsPageviews />
      </Suspense>
    </>
  );
}
