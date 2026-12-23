import Script from "next/script";

/**
 * Plausible: cookieless and without personal data, so no consent banner is
 * needed. Off unless NEXT_PUBLIC_PLAUSIBLE_DOMAIN is set; set
 * NEXT_PUBLIC_PLAUSIBLE_SRC for a self-hosted instance.
 */
export function Analytics() {
  const domain = process.env.NEXT_PUBLIC_PLAUSIBLE_DOMAIN;
  if (!domain) return null;
  const src = process.env.NEXT_PUBLIC_PLAUSIBLE_SRC ?? "https://plausible.io/js/script.js";

  return (
    <>
      <Script defer data-domain={domain} src={src} strategy="afterInteractive" />
      {/* Queues events sent before the script has loaded. */}
      <Script id="plausible-queue" strategy="afterInteractive">
        {
          "window.plausible = window.plausible || function () { (window.plausible.q = window.plausible.q || []).push(arguments) }"
        }
      </Script>
    </>
  );
}
