/** Conversion events counted in Plausible (no-op when analytics are off). Never pass personal data. */
export type AnalyticsEvent =
  "Signup" | "Company created" | "Claim" | "Contact request" | "Checkout";

type Plausible = (event: string, options?: { u?: string; props?: Record<string, string> }) => void;

/**
 * The page address Plausible receives: the path, plus campaign tags (utm_*)
 * only. Query strings can carry tokens or personal data (e.g. a reset link),
 * so they never leave the browser.
 */
export function analyticsUrl(location: Location = window.location): string {
  const campaign = new URLSearchParams();
  new URLSearchParams(location.search).forEach((value, key) => {
    if (key.startsWith("utm_")) campaign.append(key, value);
  });
  const query = campaign.toString();
  return `${location.origin}${location.pathname}${query ? `?${query}` : ""}`;
}

function plausible(): Plausible | undefined {
  return (globalThis as { plausible?: Plausible }).plausible;
}

/** Only rendered when analytics are on: queues until Plausible's script has loaded. */
export function trackPageview() {
  const w = globalThis as { plausible?: Plausible & { q?: unknown[] } };
  w.plausible ??= Object.assign(
    function queue(...args: unknown[]) {
      (w.plausible!.q ??= []).push(args);
    } as Plausible,
    { q: [] as unknown[] },
  );
  w.plausible("pageview", { u: analyticsUrl() });
}

export function track(event: AnalyticsEvent, props?: Record<string, string>) {
  plausible()?.(event, { u: analyticsUrl(), ...(props ? { props } : {}) });
}
