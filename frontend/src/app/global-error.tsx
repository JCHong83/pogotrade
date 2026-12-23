"use client";

import * as Sentry from "@sentry/nextjs";
import { useEffect } from "react";

// Last resort when the root layout itself fails: reported, with a plain page
// (no layout, so no translations; English).
export default function GlobalError({ error }: { error: Error & { digest?: string } }) {
  useEffect(() => {
    Sentry.captureException(error);
  }, [error]);

  return (
    <html lang="en">
      <body
        style={{ fontFamily: "system-ui, sans-serif", padding: "3rem 1.5rem", textAlign: "center" }}
      >
        <h1>Something went wrong</h1>
        <p>Please reload the page or try again in a few minutes.</p>
      </body>
    </html>
  );
}
