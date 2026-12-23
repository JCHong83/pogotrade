import * as Sentry from "@sentry/nextjs";
import { sentryOptions } from "@/lib/sentry";

Sentry.init({
  ...sentryOptions,
  // Warnings and errors from server logs, next to the errors they belong to.
  integrations: [Sentry.consoleLoggingIntegration({ levels: ["warn", "error"] })],
  _experiments: { agentSetupComplete: true },
});
