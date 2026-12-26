"use client";

import { useCallback, useEffect, useLayoutEffect, useRef, useState } from "react";
import { useLocale, useTranslations } from "next-intl";
import { api } from "@/lib/api";
import { cn } from "@/lib/cn";
import { realtimeEnabled, type TypingSignal } from "@/lib/realtime";
import type { ChatMessage, ChatRoom as Room, ConversationDetail } from "@/lib/types";
import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Spinner } from "@/components/ui/spinner";
import { useAuth } from "@/components/auth/auth-provider";
import { useFormSubmit } from "@/components/auth/use-form";
import { AttachmentInput, formatSize } from "./attachment-input";

type Page = { data: ChatMessage[]; meta: { has_older: boolean } };

/** Live events of a conversation, which the open room listens to. */
export type RoomEvent =
  | { type: "message"; message: ChatMessage }
  | {
      type: "translated";
      message_id: number;
      room_id: number;
      locale: string;
      source_locale: string | null;
      body?: string;
    }
  | { type: "typing"; signal: TypingSignal & { room_id: number } };

export type RoomEvents = {
  emit: (event: RoomEvent) => void;
  subscribe: (listener: (event: RoomEvent) => void) => () => void;
};

export function createRoomEvents(): RoomEvents {
  const listeners = new Set<(event: RoomEvent) => void>();
  return {
    emit: (event) => listeners.forEach((listener) => listener(event)),
    subscribe: (listener) => {
      listeners.add(listener);
      return () => void listeners.delete(listener);
    },
  };
}

/** Typing signals are sent at most this often, and shown this long. */
const TYPING_EVERY_MS = 2500;
const TYPING_SHOWN_MS = 4000;

/** One room: its messages (in pages), live updates, translations and the composer. */
export function ChatRoom({
  thread,
  room,
  events,
  onTyping,
}: {
  thread: ConversationDetail;
  room: Room;
  events: RoomEvents;
  onTyping: (signal: TypingSignal & { room_id: number }) => void;
}) {
  const t = useTranslations("Inbox");
  const base = `/conversations/${thread.id}/rooms/${room.id}`;
  const [messages, setMessages] = useState<ChatMessage[] | null>(null);
  const [hasOlder, setHasOlder] = useState(false);
  const [loadingOlder, setLoadingOlder] = useState(false);
  const [typing, setTyping] = useState<TypingSignal | null>(null);
  const typingTimer = useRef<ReturnType<typeof setTimeout>>(undefined);
  const scroller = useRef<HTMLDivElement>(null);
  // Keep the view pinned to the bottom unless the reader scrolled up.
  const pinned = useRef(true);
  const keepOffset = useRef<number | null>(null);

  const load = useCallback(() => {
    api<Page>(`${base}/messages`).then(({ data, meta }) => {
      setMessages((current) =>
        merge(
          data,
          (current ?? []).filter((m) => m.pending),
        ),
      );
      setHasOlder(meta.has_older);
    });
  }, [base]);

  useEffect(load, [load]);

  // Without live updates, look for new messages now and then.
  useEffect(() => {
    if (realtimeEnabled) return;
    const timer = setInterval(load, 10_000);
    return () => clearInterval(timer);
  }, [load]);

  // Live events: new messages, translations and typing signals for this room.
  const sideId = thread.side.id;
  const locale = thread.translation.locale;
  useEffect(() => {
    const fetchOne = (messageId: number) =>
      api<{ data: ChatMessage }>(`/conversations/${thread.id}/messages/${messageId}`).then(
        ({ data }) => setMessages((current) => merge(current ?? [], [data])),
      );

    const stopTyping = () => {
      clearTimeout(typingTimer.current);
      setTyping(null);
    };

    const unsubscribe = events.subscribe((event) => {
      if (event.type === "message") {
        const { message } = event;
        if (message.room_id !== room.id) return;
        setMessages((current) => merge(current ?? [], [message]));
        if (message.company_id !== sideId) {
          stopTyping();
          void api(`${base}/read`, { method: "POST" }).catch(() => {});
        }
      } else if (event.type === "translated") {
        if (event.room_id !== room.id || event.locale !== locale) return;
        if (event.body === undefined) {
          void fetchOne(event.message_id); // too big to push
          return;
        }
        const translation = { locale: event.locale, body: event.body };
        setMessages((current) =>
          (current ?? []).map((m) =>
            m.id === event.message_id
              ? { ...m, source_locale: event.source_locale, translation }
              : m,
          ),
        );
      } else if (event.signal.room_id === room.id && event.signal.company_id !== sideId) {
        setTyping(event.signal);
        clearTimeout(typingTimer.current);
        typingTimer.current = setTimeout(() => setTyping(null), TYPING_SHOWN_MS);
      }
    });

    return () => {
      unsubscribe();
      clearTimeout(typingTimer.current);
    };
  }, [events, room.id, sideId, locale, base, thread.id]);

  // Scroll: stay at the bottom for new messages; keep the place when older ones load above.
  useLayoutEffect(() => {
    const el = scroller.current;
    if (!el) return;
    if (keepOffset.current !== null) {
      el.scrollTop = el.scrollHeight - keepOffset.current;
      keepOffset.current = null;
    } else if (pinned.current) {
      el.scrollTop = el.scrollHeight;
    }
  }, [messages, typing]);

  function loadOlder() {
    const first = messages?.find((m) => !m.pending);
    if (!first || !scroller.current) return;
    setLoadingOlder(true);
    keepOffset.current = scroller.current.scrollHeight - scroller.current.scrollTop;
    api<Page>(`${base}/messages?before=${first.id}`)
      .then(({ data, meta }) => {
        setMessages((current) => merge(current ?? [], data));
        setHasOlder(meta.has_older);
      })
      .finally(() => setLoadingOlder(false));
  }

  return (
    <div className="flex min-h-0 flex-1 flex-col">
      <div
        ref={scroller}
        onScroll={(e) => {
          const el = e.currentTarget;
          pinned.current = el.scrollHeight - el.scrollTop - el.clientHeight < 80;
        }}
        className="flex min-h-0 flex-1 flex-col gap-2 overflow-y-auto px-3 py-4 sm:px-5"
      >
        {messages === null ? (
          <Spinner />
        ) : (
          <>
            {hasOlder && (
              <button
                type="button"
                onClick={loadOlder}
                disabled={loadingOlder}
                className="self-center rounded-full border border-black/10 px-4 py-1.5 text-xs font-medium dark:border-white/15"
              >
                {loadingOlder ? "…" : t("chat.loadOlder")}
              </button>
            )}
            {messages.length === 0 && (
              <p className="m-auto text-sm text-zinc-500">{t("chat.emptyRoom")}</p>
            )}
            {messages.map((message, i) => (
              <Bubble
                key={message.id}
                thread={thread}
                message={message}
                // Group consecutive messages by the same person, as chat apps do.
                first={
                  i === 0 ||
                  messages[i - 1].company_id !== message.company_id ||
                  messages[i - 1].author !== message.author
                }
              />
            ))}
          </>
        )}
      </div>

      <p className="h-5 px-5 text-xs text-zinc-500" aria-live="polite">
        {typing ? t("chat.typing", { name: typing.name }) : ""}
      </p>

      {thread.can_write && (
        <Composer
          thread={thread}
          room={room}
          onTyping={onTyping}
          onPending={(message) => {
            pinned.current = true;
            setMessages((current) => [...(current ?? []), message]);
          }}
          onSent={(temp, message) =>
            setMessages((current) =>
              merge(
                (current ?? []).filter((m) => m.id !== temp),
                [message],
              ),
            )
          }
          onFailed={(temp) =>
            setMessages((current) => (current ?? []).filter((m) => m.id !== temp))
          }
        />
      )}
    </div>
  );
}

/** Adds or replaces messages by id, oldest first (a live event can arrive before the send returns). */
function merge(current: ChatMessage[], incoming: ChatMessage[]): ChatMessage[] {
  const byId = new Map(current.map((m) => [m.id, m]));
  for (const message of incoming) {
    const existing = byId.get(message.id);
    // Keep a translation the list already has when the incoming copy has none yet.
    byId.set(
      message.id,
      existing && !message.translation
        ? {
            ...message,
            translation: existing.translation,
            source_locale: existing.source_locale ?? message.source_locale,
          }
        : message,
    );
  }
  return [...byId.values()].sort((a, b) => {
    if (a.pending !== b.pending) return a.pending ? 1 : -1; // pending ones stay last
    return a.pending ? b.id - a.id : a.id - b.id; // temp ids are negative
  });
}

function Bubble({
  thread,
  message,
  first,
}: {
  thread: ConversationDetail;
  message: ChatMessage;
  first: boolean;
}) {
  const t = useTranslations("Inbox");
  const locale = useLocale();
  const [original, setOriginal] = useState(false);
  const mine = message.company_id === thread.side.id;
  const translated = message.translation && !mine ? message.translation : null;
  const language = message.source_locale
    ? new Intl.DisplayNames([locale], { type: "language" }).of(message.source_locale)
    : null;

  return (
    <div className={cn("flex flex-col", mine ? "items-end" : "items-start", first && "mt-2")}>
      {first && !mine && message.author && (
        <span className="mb-0.5 px-1 text-xs font-medium text-zinc-500">{message.author}</span>
      )}
      <div
        className={cn(
          "flex max-w-[85%] flex-col gap-1.5 rounded-2xl px-3.5 py-2 sm:max-w-[70%]",
          mine
            ? "rounded-br-md bg-blue-600 text-white"
            : "rounded-bl-md bg-black/5 dark:bg-white/10",
          message.pending && "opacity-60",
        )}
      >
        {message.body && (
          <p className="break-words whitespace-pre-line">
            {translated && !original ? translated.body : message.body}
          </p>
        )}
        {message.attachments.length > 0 && (
          <ul className="flex flex-col gap-1">
            {message.attachments.map((a) => (
              <li key={a.id}>
                <a
                  href={`/api/v1/conversations/${thread.id}/attachments/${a.id}`}
                  className="flex items-center gap-2 text-sm underline"
                >
                  📎 <span className="truncate">{a.name}</span>
                  <span className="shrink-0 opacity-70">{formatSize(a.size)}</span>
                </a>
              </li>
            ))}
          </ul>
        )}
        <span className={cn("self-end text-[11px]", mine ? "text-white/75" : "text-zinc-500")}>
          {message.pending
            ? t("chat.sending")
            : new Intl.DateTimeFormat(locale, { timeStyle: "short" }).format(new Date(message.at))}
        </span>
      </div>
      {translated && (
        <button
          type="button"
          onClick={() => setOriginal((v) => !v)}
          className="mt-0.5 px-1 text-[11px] text-zinc-500 hover:underline"
        >
          {original
            ? t("chat.showTranslation")
            : language
              ? t("chat.translatedFrom", { language })
              : t("chat.translated")}
        </button>
      )}
    </div>
  );
}

let tempIds = 0;

function Composer({
  thread,
  room,
  onTyping,
  onPending,
  onSent,
  onFailed,
}: {
  thread: ConversationDetail;
  room: Room;
  onTyping: (signal: TypingSignal & { room_id: number }) => void;
  onPending: (message: ChatMessage) => void;
  onSent: (tempId: number, message: ChatMessage) => void;
  onFailed: (tempId: number) => void;
}) {
  const t = useTranslations("Inbox");
  const tAuth = useTranslations("Auth");
  const { user } = useAuth();
  const [body, setBody] = useState("");
  const [files, setFiles] = useState<File[]>([]);
  const { submit, fieldError, formError } = useFormSubmit();
  const lastTyping = useRef(0);
  const input = useRef<HTMLTextAreaElement>(null);

  function send() {
    const text = body.trim();
    if (!text && !files.length) return;
    const data = new FormData();
    data.set("body", text);
    files.forEach((file, i) => data.set(`attachments[${i}]`, file));

    // Shown at once; replaced by the stored message when the server answers.
    const temp = -++tempIds;
    onPending({
      id: temp,
      room_id: room.id,
      company_id: thread.side.id,
      author: user?.name ?? null,
      body: text || null,
      source_locale: null,
      translation: null,
      attachments: files.map((f, i) => ({
        id: temp * 100 - i,
        name: f.name,
        size: f.size,
        mime: f.type,
      })),
      at: new Date().toISOString(),
      pending: true,
    });
    setBody("");
    setFiles([]);
    input.current?.focus();

    void submit(async () => {
      try {
        const { data: message } = await api<{ data: ChatMessage }>(
          `/conversations/${thread.id}/rooms/${room.id}/messages`,
          { method: "POST", body: data },
        );
        onSent(temp, message);
      } catch (error) {
        onFailed(temp);
        setBody(text); // give the text back so nothing is lost
        throw error;
      }
    }, tAuth("errors.generic"));
  }

  return (
    <form
      className="flex flex-col gap-2 border-t border-black/10 px-3 py-3 sm:px-5 dark:border-white/15"
      onSubmit={(e) => {
        e.preventDefault();
        send();
      }}
    >
      {(formError || fieldError("body")) && (
        <Alert tone="error">{formError ?? fieldError("body")}</Alert>
      )}
      <div className="flex items-end gap-2">
        <AttachmentInput
          files={[]}
          onChange={(f) => setFiles([...files, ...f].slice(0, 5))}
          compact
        />
        <textarea
          ref={input}
          value={body}
          onChange={(e) => {
            setBody(e.target.value);
            const now = Date.now();
            if (user && now - lastTyping.current > TYPING_EVERY_MS) {
              lastTyping.current = now;
              onTyping({ name: user.name, company_id: thread.side.id, room_id: room.id });
            }
          }}
          onKeyDown={(e) => {
            // Enter sends, Shift + Enter adds a line (as in chat apps).
            if (e.key === "Enter" && !e.shiftKey && !e.nativeEvent.isComposing) {
              e.preventDefault();
              send();
            }
          }}
          rows={1}
          maxLength={5000}
          placeholder={t("chat.placeholder", { room: room.title })}
          aria-label={t("writePlaceholder")}
          className="focus:ring-foreground/20 field-sizing-content max-h-40 min-h-11 w-full min-w-0 flex-1 resize-none rounded-xl border border-black/15 bg-transparent px-3 py-2.5 text-base outline-none focus:ring-2 dark:border-white/20"
        />
        <Button type="submit" className="shrink-0 px-4 max-sm:w-auto">
          {t("send")}
        </Button>
      </div>
      {files.length > 0 && (
        <AttachmentInput files={files} onChange={setFiles} error={fieldError("attachments.0")} />
      )}
    </form>
  );
}
