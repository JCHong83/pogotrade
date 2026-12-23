import * as Sentry from "@sentry/nextjs";
import { sentryOptions } from "@/lib/sentry";

// Error monitoring in the browser; does nothing until NEXT_PUBLIC_SENTRY_DSN is
// set. No session replay: it would record what visitors do on the page.
Sentry.init(sentryOptions);

export const onRouterTransitionStart = Sentry.captureRouterTransitionStart;
