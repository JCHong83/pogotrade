import type { NextConfig } from "next";
import { withSentryConfig } from "@sentry/nextjs/config";
import createNextIntlPlugin from "next-intl/plugin";
import { locales } from "./src/i18n/routing";
import { securityHeaders } from "./src/lib/security-headers";

const withNextIntl = createNextIntlPlugin("./src/i18n/request.ts");

const backendUrl = process.env.BACKEND_URL ?? "http://localhost:8000";
// The admin dashboard (Filament) is served by Laravel. BACKEND_URL can be an internal
// address in production, so the public one can be set apart.
const adminUrl = (process.env.ADMIN_URL ?? `${backendUrl}/admin`).replace(/\/$/, "");

const nextConfig: NextConfig = {
  cacheComponents: true,
  poweredByHeader: false,
  async headers() {
    return [{ source: "/:path*", headers: securityHeaders }];
  },
  // Legal texts are read from disk at request time (src/lib/legal.ts).
  outputFileTracingIncludes: { "/[locale]/*": ["./content/legal/**"] },
  partialPrefetching: true,
  // /admin on the website (with or without a language) goes to the admin sign-in,
  // instead of the not-found page. Not permanent, so the address can still change.
  async redirects() {
    const locale = `:locale(${locales.join("|")})`;
    return ["/admin", "/admin/:path*", `/${locale}/admin`, `/${locale}/admin/:path*`].map(
      (source) => ({
        source,
        destination: source.endsWith(":path*") ? `${adminUrl}/:path*` : adminUrl,
        permanent: false,
      }),
    );
  },
  turbopack: {
    rules: {
      "*.css": {
        loaders: ["@tailwindcss/turbopack"],
        as: "*.css",
      },
    },
  },
  // The browser talks to Laravel through the frontend's own origin, so Sanctum's
  // session and CSRF cookies are first-party and no CORS setup is needed.
  async rewrites() {
    return [
      { source: "/api/:path*", destination: `${backendUrl}/api/:path*` },
      { source: "/sanctum/:path*", destination: `${backendUrl}/sanctum/:path*` },
    ];
  },
};

const config = withNextIntl(nextConfig);

// Sentry: source maps are uploaded at build time when SENTRY_AUTH_TOKEN,
// SENTRY_ORG and SENTRY_PROJECT are set, so production stack traces are readable.
export default withSentryConfig(config, {
  org: process.env.SENTRY_ORG,
  project: process.env.SENTRY_PROJECT,
  authToken: process.env.SENTRY_AUTH_TOKEN,
  silent: !process.env.CI,
});
