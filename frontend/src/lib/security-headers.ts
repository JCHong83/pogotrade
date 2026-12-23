// Security headers for every page of the website (used by next.config.ts).
// The Content-Security-Policy allows only this site plus the services that are
// switched on by their environment variables: Plausible, Sentry and Reverb.

const dev = process.env.NODE_ENV !== "production";

function origin(url: string | undefined): string | null {
  if (!url) return null;
  try {
    return new URL(url).origin;
  } catch {
    return null;
  }
}

function contentSecurityPolicy(): string {
  const plausible = process.env.NEXT_PUBLIC_PLAUSIBLE_DOMAIN
    ? origin(process.env.NEXT_PUBLIC_PLAUSIBLE_SRC ?? "https://plausible.io/js/script.js")
    : null;
  // Sentry's DSN is https://<key>@<ingest host>/<project>: the browser reports to that host.
  const sentry = origin(process.env.NEXT_PUBLIC_SENTRY_DSN?.replace(/\/\/[^@]+@/, "//"));
  const reverbHost = process.env.NEXT_PUBLIC_REVERB_HOST;
  const reverb =
    process.env.NEXT_PUBLIC_REVERB_APP_KEY && reverbHost
      ? `${process.env.NEXT_PUBLIC_REVERB_SCHEME === "https" ? "wss" : "ws"}://${reverbHost}${
          process.env.NEXT_PUBLIC_REVERB_PORT ? `:${process.env.NEXT_PUBLIC_REVERB_PORT}` : ""
        }`
      : null;

  const directives: Record<string, (string | null)[]> = {
    "default-src": ["'self'"],
    // Next.js inlines its bootstrap scripts; nonces would make every page dynamic.
    // React development mode also needs eval.
    "script-src": ["'self'", "'unsafe-inline'", dev ? "'unsafe-eval'" : null, plausible],
    "style-src": ["'self'", "'unsafe-inline'"],
    // Logos and product photos come from the media bucket or its CDN.
    "img-src": ["'self'", "data:", "blob:", "https:", dev ? "http:" : null],
    "font-src": ["'self'", "data:"],
    "connect-src": ["'self'", plausible, sentry, reverb, dev ? "ws:" : null],
    "frame-src": ["'none'"],
    "frame-ancestors": ["'none'"],
    "object-src": ["'none'"],
    "base-uri": ["'self'"],
    "form-action": ["'self'"],
    "worker-src": ["'self'", "blob:"],
  };

  const policy = Object.entries(directives).map(
    ([name, values]) => `${name} ${values.filter(Boolean).join(" ")}`,
  );
  if (!dev) policy.push("upgrade-insecure-requests");
  return policy.join("; ");
}

export const securityHeaders = [
  { key: "Content-Security-Policy", value: contentSecurityPolicy() },
  { key: "X-Content-Type-Options", value: "nosniff" },
  { key: "X-Frame-Options", value: "DENY" },
  { key: "Referrer-Policy", value: "strict-origin-when-cross-origin" },
  { key: "Permissions-Policy", value: "camera=(), microphone=(), geolocation=()" },
  // Browsers ignore it over plain http (local development).
  { key: "Strict-Transport-Security", value: "max-age=63072000; includeSubDomains" },
];
