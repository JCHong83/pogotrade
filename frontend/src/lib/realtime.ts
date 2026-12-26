"use client";

// Live inbox updates over Laravel Reverb (Pusher protocol). Optional: without the
// NEXT_PUBLIC_REVERB_* settings, callers fall back to polling.

import Echo from "laravel-echo";
import Pusher, { type ChannelAuthorizationCallback } from "pusher-js";
import { useCallback, useEffect, useRef } from "react";
import type { ChatMessage, ChatRoom } from "@/lib/types";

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

export type TypingSignal = { name: string; company_id: number };

type ChatHandlers = {
  /** A new message: with its content, or only ids (message_id, room_id) when it was too big to push. */
  onMessage: (event: { message?: ChatMessage; message_id?: number; room_id?: number }) => void;
  onTranslated: (event: {
    message_id: number;
    room_id: number;
    locale: string;
    source_locale: string | null;
    body?: string;
  }) => void;
  onRoom: (room: ChatRoom) => void;
  onTyping: (signal: TypingSignal & { room_id: number }) => void;
};

/**
 * The live chat of one conversation: messages, translations, room changes and
 * typing signals. Returns a function that tells the other side "I'm typing"
 * (no-op without live updates; the caller then polls).
 */
export function useChatChannel(conversationId: number | null, handlers: ChatHandlers) {
  const current = useRef(handlers);
  useEffect(() => {
    current.current = handlers;
  });

  useEffect(() => {
    const echo = connection();
    if (!echo || conversationId === null) return;
    const name = `conversation.${conversationId}`;
    echo
      .private(name)
      .listen(".message.sent", (e: Parameters<ChatHandlers["onMessage"]>[0]) =>
        current.current.onMessage(e),
      )
      .listen(".message.translated", (e: Parameters<ChatHandlers["onTranslated"]>[0]) =>
        current.current.onTranslated(e),
      )
      .listen(".room.updated", (e: { room: ChatRoom }) => current.current.onRoom(e.room))
      .listenForWhisper("typing", (e: TypingSignal & { room_id: number }) =>
        current.current.onTyping(e),
      );
    return () => echo.leave(name);
  }, [conversationId]);

  return useCallback(
    (signal: TypingSignal & { room_id: number }) => {
      const echo = connection();
      if (!echo || conversationId === null) return;
      echo.private(`conversation.${conversationId}`).whisper("typing", signal);
    },
    [conversationId],
  );
}
