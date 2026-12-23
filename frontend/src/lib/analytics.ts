/** Conversion events counted in Plausible (no-op when analytics are off). Never pass personal data. */
export type AnalyticsEvent =
  "Signup" | "Company created" | "Claim" | "Contact request" | "Checkout";

type Plausible = (event: string, options?: { props?: Record<string, string> }) => void;

export function track(event: AnalyticsEvent, props?: Record<string, string>) {
  const plausible = (globalThis as { plausible?: Plausible }).plausible;
  plausible?.(event, props ? { props } : undefined);
}
