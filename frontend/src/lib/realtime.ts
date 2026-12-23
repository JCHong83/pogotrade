"use client";

// Live inbox updates over Laravel Reverb (Pusher protocol). Optional: without the
// NEXT_PUBLIC_REVERB_* settings, callers fall back to polling.

import Echo from "laravel-echo";
import Pusher, { type ChannelAuthorizationCallback } from "pusher-js";
import { useEffect, useRef } from "react";

const KEY = process.env.NEXT_PUBLIC_REVERB_APP_KEY;

let echo: Echo<"reverb"> | null = null;

function readCookie(name: string) {
  const match = document.cookie.split("; ").find((c) => c.startsWith(`${name}=`));
  return match ? decodeURIComponent(match.split("=").slice(1).join("=")) : "";
}

function connection(): Echo<"reverb"> | null {
  if (!KEY || typeof window === "undefined") return null;
  if (echo) return echo;

  const scheme = process.env.NEXT_PUBLIC_REVERB_SCHEME ?? "http";
  const port = Number(process.env.NEXT_PUBLIC_REVERB_PORT ?? (scheme === "https" ? 443 : 80));

  echo = new Echo({
    broadcaster: "reverb",
    Pusher,
    key: KEY,
    wsHost: process.env.NEXT_PUBLIC_REVERB_HOST ?? window.location.hostname,
    wsPort: port,
    wssPort: port,
    forceTLS: scheme === "https",
    enabledTransports: ["ws", "wss"],
    // Private channels are authorized by the API with the session cookie (same origin).
    authorizer: (channel: { name: string }) => ({
      authorize: (socketId: string, callback: ChannelAuthorizationCallback) => {
        fetch("/api/broadcasting/auth", {
          method: "POST",
          credentials: "include",
          headers: {
            Accept: "application/json",
            "Content-Type": "application/json",
            "X-XSRF-TOKEN": readCookie("XSRF-TOKEN"),
          },
          body: JSON.stringify({ socket_id: socketId, channel_name: channel.name }),
        })
          .then(async (response) => {
            if (!response.ok) throw new Error(`Channel auth failed: ${response.status}`);
            callback(null, await response.json());
          })
          .catch((error: Error) => callback(error, null));
      },
    }),
  });
  return echo;
}

/** True when live updates are configured; otherwise poll. */
export const realtimeEnabled = Boolean(KEY);

/**
 * Calls `onUpdate(conversationId)` whenever a thread of one of these companies
 * changes. Without live updates, calls it every 30 seconds instead.
 */
export function useConversationUpdates(
  companyIds: number[],
  onUpdate: (conversationId: number | null) => void,
) {
  const handler = useRef(onUpdate);
  useEffect(() => {
    handler.current = onUpdate;
  });

  const key = companyIds.join(",");

  useEffect(() => {
    const ids = key ? key.split(",").map(Number) : [];
    if (!ids.length) return;

    const echo = connection();
    if (!echo) {
      const timer = setInterval(() => handler.current(null), 30_000);
      return () => clearInterval(timer);
    }

    for (const id of ids) {
      echo
        .private(`company.${id}`)
        .listen(".conversation.updated", (event: { conversation_id: number }) =>
          handler.current(event.conversation_id),
        );
    }
    return () => {
      for (const id of ids) echo.leave(`company.${id}`);
    };
  }, [key]);
}
