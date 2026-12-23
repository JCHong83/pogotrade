import type * as Sentry from "@sentry/nextjs";

type Options = Parameters<typeof Sentry.init>[0];

/**
 * What all three Sentry configs share. Errors and traces only: no cookies,
 * headers, request bodies (messages!) or query strings, and no user data, so
 * reports stay free of personal data (see the privacy policy).
 */
export const sentryOptions: Options = {
  dsn: process.env.NEXT_PUBLIC_SENTRY_DSN,
  enabled: !!process.env.NEXT_PUBLIC_SENTRY_DSN,
  tracesSampleRate: process.env.NODE_ENV === "production" ? 0.1 : 1.0,
  dataCollection: {
    userInfo: false,
    cookies: false,
    httpHeaders: false,
    httpBodies: [],
    urlQueryParams: false,
  },
};
