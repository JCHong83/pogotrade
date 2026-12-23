"use client";

import { useEffect } from "react";
// Public pages are cached on the server, so the browser reports what it showed.
// The API counts each visitor once per company and day and ignores crawlers.
// Sent without cookies: counting needs no session (and sets none).

function useReport(path: string, body: unknown, key: string) {
  useEffect(() => {
    if (!key) return;
    fetch(`/api/v1${path}`, {
      method: "POST",
      credentials: "omit",
      headers: { Accept: "application/json", "Content-Type": "application/json" },
      body: JSON.stringify(body),
    }).catch(() => undefined);
    // eslint-disable-next-line react-hooks/exhaustive-deps -- report once per distinct key
  }, [path, key]);
}

/** A company profile was viewed. */
export function TrackView({ slug }: { slug: string }) {
  useReport("/stats/views", { slug }, slug);
  return null;
}

/** Companies shown on a page of directory results. */
export function TrackAppearances({ slugs }: { slugs: string[] }) {
  useReport("/stats/appearances", { slugs }, slugs.join(","));
  return null;
}
