"use client";

import { useCallback, useEffect, useState } from "react";
import { useParams, useSearchParams } from "next/navigation";
import { useTranslations } from "next-intl";
import { Link, usePathname, useRouter } from "@/i18n/navigation";
import { api, ApiError } from "@/lib/api";
import { cn } from "@/lib/cn";
import { useChatChannel, useConversationUpdates } from "@/lib/realtime";
import type { ChatMessage, ChatRoom as ChatRoomType, ConversationDetail } from "@/lib/types";
import { CompanyLogo } from "@/components/company/company-logo";
import { Alert } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { SelectField, TextareaField } from "@/components/ui/field";
import { Spinner } from "@/components/ui/spinner";
import { RequireAuth } from "@/components/auth/guards";
import { useFormSubmit } from "@/components/auth/use-form";
import { ChatRoom, createRoomEvents } from "./chat-room";

export function Conversation() {
  return (
    <RequireAuth verified>
      <ConversationContent />
    </RequireAuth>
  );
}

function ConversationContent() {
  const { id } = useParams<{ id: string }>();
  const t = useTranslations("Inbox");
  const tContact = useTranslations("Contact");
  const router = useRouter();
  const pathname = usePathname();
  const search = useSearchParams();
  const [thread, setThread] = useState<ConversationDetail | null>(null);
  const [missing, setMissing] = useState(false);
  const [events] = useState(createRoomEvents);

  const load = useCallback(() => {
    api<{ data: ConversationDetail }>(`/conversations/${id}`)
      .then(({ data }) => setThread(data))
      .catch((e) => e instanceof ApiError && e.status === 404 && setMissing(true));
  }, [id]);

  useEffect(load, [load]);

  // Accepting, declining and new rooms show up in the company's inbox channel.
  useConversationUpdates(thread ? [thread.side.id] : [], (changed) => {
    if (changed === Number(id) && thread?.status !== "open") load();
  });

  const requested = Number(search.get("room"));
  const room =
    thread?.rooms.find((r) => r.id === requested) ??
    thread?.rooms.find((r) => r.unread) ??
    [...(thread?.rooms ?? [])].sort((a, b) =>
      (b.last_message_at ?? "").localeCompare(a.last_message_at ?? ""),
    )[0] ??
    null;
  const roomId = room?.id ?? null;

  const whisper = useChatChannel(thread ? thread.id : null, {
    onMessage: (event) => {
      if (event.message) {
        events.emit({ type: "message", message: event.message });
      } else if (event.message_id) {
        // Too big to push: fetch it.
        api<{ data: ChatMessage }>(`/conversations/${id}/messages/${event.message_id}`).then(
          ({ data }) => events.emit({ type: "message", message: data }),
        );
      }
      // Other rooms: show them as unread, with the latest message. A full event
      // carries its room in the message; an oversized one only has the ids.
      const target = event.message?.room_id ?? event.room_id;
      setThread(
        (current) =>
          current && {
            ...current,
            rooms: current.rooms.map((r) =>
              r.id === target
                ? {
                    ...r,
                    unread: r.id !== roomId && event.message?.company_id !== current.side.id,
                    last_message_at: event.message?.at ?? new Date().toISOString(),
                    last_message: event.message
                      ? { excerpt: event.message.body, company_id: event.message.company_id }
                      : r.last_message,
                  }
                : r,
            ),
          },
      );
    },
    onTranslated: (event) => events.emit({ type: "translated", ...event }),
    onRoom: (updated) =>
      setThread((current) => {
        if (!current) return current;
        const exists = current.rooms.some((r) => r.id === updated.id);
        return {
          ...current,
          rooms: exists
            ? current.rooms.map((r) => (r.id === updated.id ? { ...r, ...updated } : r))
            : [...current.rooms, { ...updated, unread: false }],
        };
      }),
    onTyping: (signal) => events.emit({ type: "typing", signal }),
  });

  function openRoom(next: number) {
    const query = new URLSearchParams(search.toString());
    query.set("room", String(next));
    router.replace(`${pathname}?${query}`, { scroll: false });
    setThread(
      (current) =>
        current && {
          ...current,
          rooms: current.rooms.map((r) => (r.id === next ? { ...r, unread: false } : r)),
        },
    );
  }

  if (missing) {
    return (
      <section className="mx-auto w-full max-w-3xl px-4 py-10">
        <p>{t("notFound")}</p>
        <Link href="/inbox" className="underline">
          {t("back")}
        </Link>
      </section>
    );
  }
  if (!thread || !room) return <Spinner />;

  return (
    // Fills the screen under the top bar, like a chat app.
    <section className="mx-auto flex h-[calc(100dvh-3.5rem)] w-full max-w-6xl flex-col md:h-[calc(100dvh-4rem)] md:px-6 md:py-4">
      <header className="flex items-center gap-3 border-b border-black/10 px-4 py-3 dark:border-white/15">
        <Link
          href={`/inbox?company=${thread.side.id}`}
          aria-label={t("back")}
          className="-ml-1 rounded-full px-2 py-1 text-lg hover:bg-black/5 dark:hover:bg-white/10"
        >
          ←
        </Link>
        <CompanyLogo
          logo={thread.company.logo}
          name={thread.company.name}
          className="size-10 rounded-xl"
        />
        <div className="flex min-w-0 flex-1 flex-col">
          {thread.company.published ? (
            <Link
              href={`/companies/${thread.company.slug}`}
              className="truncate font-semibold hover:underline"
            >
              {thread.company.name}
            </Link>
          ) : (
            <span className="truncate font-semibold">{thread.company.name}</span>
          )}
          <div className="flex flex-wrap items-center gap-1.5 text-xs text-zinc-500">
            <span>{tContact(`purposes.${thread.purpose}`)}</span>
            {thread.status !== "open" && (
              <Badge tone={thread.status === "declined" ? "warning" : undefined}>
                {t(`status.${thread.status}`)}
              </Badge>
            )}
          </div>
        </div>
      </header>

      <div className="flex min-h-0 flex-1 flex-col md:flex-row md:rounded-b-2xl md:border md:border-t-0 md:border-black/10 md:dark:border-white/15">
        <RoomList
          thread={thread}
          active={room.id}
          onOpen={openRoom}
          onCreated={(r) => {
            setThread((current) =>
              current && !current.rooms.some((x) => x.id === r.id)
                ? { ...current, rooms: [...current.rooms, r] }
                : current,
            );
            openRoom(r.id);
          }}
        />

        <div className="flex min-h-0 min-w-0 flex-1 flex-col">
          <RoomHeader thread={thread} room={room} />
          <ChatRoom key={room.id} thread={thread} room={room} events={events} onTyping={whisper} />

          <div className="flex flex-col gap-3 px-3 pb-3 empty:hidden sm:px-5">
            {thread.can_answer && <AnswerBar id={thread.id} onDone={load} />}
            {thread.status === "pending" && !thread.incoming && <Alert>{t("waiting")}</Alert>}
            {thread.status === "pending" && thread.incoming && !thread.can_answer && (
              <Alert>{t("waitingForManager")}</Alert>
            )}
            {thread.status === "declined" && (
              <Alert>{thread.incoming ? t("declinedByYou") : t("declinedByThem")}</Alert>
            )}
          </div>
          <div className="px-3 pb-2 sm:px-5">
            <ReportLink id={thread.id} onDone={load} />
          </div>
        </div>
      </div>
    </section>
  );
}

/** The rooms of the conversation: a column on large screens, a scrolling row on phones. */
function RoomList({
  thread,
  active,
  onOpen,
  onCreated,
}: {
  thread: ConversationDetail;
  active: number;
  onOpen: (id: number) => void;
  onCreated: (room: ChatRoomType) => void;
}) {
  const t = useTranslations("Inbox");
  const tAuth = useTranslations("Auth");
  const [adding, setAdding] = useState(false);
  const { pending, submit, fieldError, formError } = useFormSubmit();

  return (
    <nav
      aria-label={t("chat.rooms")}
      className="flex shrink-0 flex-col border-b border-black/10 md:w-64 md:border-r md:border-b-0 dark:border-white/15"
    >
      <p className="hidden px-4 pt-4 pb-2 text-xs font-semibold tracking-wide text-zinc-500 uppercase md:block">
        {t("chat.rooms")}
      </p>
      <ul className="flex gap-1 overflow-x-auto px-3 py-2 md:flex-col md:overflow-y-auto md:py-0">
        {thread.rooms.map((r) => (
          <li key={r.id} className="shrink-0 md:shrink">
            <button
              type="button"
              onClick={() => onOpen(r.id)}
              aria-current={r.id === active ? "page" : undefined}
              className={cn(
                "flex w-full items-center gap-2 rounded-xl px-3 py-2 text-left text-sm",
                r.id === active
                  ? "bg-blue-600/10 font-semibold text-blue-700 dark:bg-blue-400/15 dark:text-blue-300"
                  : "hover:bg-black/5 dark:hover:bg-white/10",
              )}
            >
              <span aria-hidden className="text-zinc-400">
                #
              </span>
              <span className="flex min-w-0 flex-1 flex-col">
                <span className="truncate">{r.title}</span>
                {r.last_message?.excerpt && (
                  <span className="hidden truncate text-xs font-normal text-zinc-500 md:block">
                    {r.last_message.excerpt}
                  </span>
                )}
              </span>
              {r.unread && (
                <span className="size-2 shrink-0 rounded-full bg-blue-600">
                  <span className="sr-only">{t("unread")}</span>
                </span>
              )}
            </button>
          </li>
        ))}
        {thread.can_write && !adding && (
          <li className="shrink-0 md:shrink">
            <button
              type="button"
              onClick={() => setAdding(true)}
              className="w-full rounded-xl px-3 py-2 text-left text-sm text-zinc-600 hover:bg-black/5 dark:text-zinc-400 dark:hover:bg-white/10"
            >
              + {t("chat.newRoom")}
            </button>
          </li>
        )}
      </ul>
      {adding && (
        <form
          className="flex flex-col gap-2 px-3 pb-3"
          onSubmit={(e) => {
            e.preventDefault();
            const title = String(new FormData(e.currentTarget).get("title") ?? "").trim();
            if (!title) return;
            void submit(async () => {
              const { data } = await api<{ data: ChatRoomType }>(
                `/conversations/${thread.id}/rooms`,
                {
                  method: "POST",
                  body: { title },
                },
              );
              setAdding(false);
              onCreated(data);
            }, tAuth("errors.generic"));
          }}
        >
          <input
            name="title"
            autoFocus
            maxLength={100}
            placeholder={t("chat.newRoomPlaceholder")}
            aria-label={t("chat.newRoom")}
            className="h-10 rounded-xl border border-black/15 bg-transparent px-3 text-sm outline-none focus:ring-2 focus:ring-blue-600/20 dark:border-white/20"
          />
          {(fieldError("title") || formError) && (
            <p className="text-xs text-red-600 dark:text-red-400">
              {fieldError("title") ?? formError}
            </p>
          )}
          <div className="flex gap-2">
            <Button type="submit" loading={pending} className="h-9 px-3 text-sm max-sm:w-auto">
              {t("chat.create")}
            </Button>
            <Button
              type="button"
              variant="ghost"
              className="h-9 px-3 text-sm max-sm:w-auto"
              onClick={() => setAdding(false)}
            >
              {t("cancel")}
            </Button>
          </div>
        </form>
      )}
    </nav>
  );
}

/** The open room's title (renamable) and its translator switch. */
function RoomHeader({ thread, room }: { thread: ConversationDetail; room: ChatRoomType }) {
  const t = useTranslations("Inbox");
  const [editing, setEditing] = useState(false);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const { translation } = thread;
  const base = `/conversations/${thread.id}/rooms/${room.id}`;

  function update(body: Record<string, unknown>) {
    setBusy(true);
    setError(null);
    // The change comes back to every open screen as a live room update.
    return api(base, { method: "PATCH", body })
      .catch((e) => setError(e instanceof ApiError ? e.message : t("chat.failed")))
      .finally(() => setBusy(false));
  }

  return (
    <div className="flex flex-col gap-1 border-b border-black/10 px-3 py-2 sm:px-5 dark:border-white/15">
      <div className="flex flex-wrap items-center gap-2">
        {editing ? (
          <form
            className="flex flex-1 items-center gap-2"
            onSubmit={(e) => {
              e.preventDefault();
              const title = String(new FormData(e.currentTarget).get("title") ?? "").trim();
              if (title && title !== room.title) void update({ title });
              setEditing(false);
            }}
          >
            <input
              name="title"
              defaultValue={room.title}
              autoFocus
              maxLength={100}
              aria-label={t("chat.rename")}
              className="h-9 min-w-0 flex-1 rounded-lg border border-black/15 bg-transparent px-2 text-sm outline-none dark:border-white/20"
            />
            <Button type="submit" className="h-9 px-3 text-sm max-sm:w-auto">
              {t("chat.save")}
            </Button>
          </form>
        ) : (
          <h1 className="flex min-w-0 flex-1 items-center gap-1.5 font-semibold">
            <span aria-hidden className="text-zinc-400">
              #
            </span>
            <span className="truncate">{room.title}</span>
            {thread.can_write && (
              <button
                type="button"
                onClick={() => setEditing(true)}
                className="rounded px-1.5 text-xs font-normal text-zinc-500 hover:bg-black/5 dark:hover:bg-white/10"
              >
                {t("chat.rename")}
              </button>
            )}
          </h1>
        )}

        {thread.can_write && (
          <label
            className={cn(
              "flex items-center gap-2 rounded-full border border-black/10 py-1 pr-3 pl-1 text-sm dark:border-white/15",
              !translation.available && "opacity-60",
            )}
            title={translatorHint(t, translation)}
          >
            <input
              type="checkbox"
              role="switch"
              checked={room.translation_enabled && translation.available}
              disabled={!translation.available || busy}
              onChange={(e) => void update({ translation: e.target.checked })}
              className="peer sr-only"
            />
            <span
              aria-hidden
              className="relative h-5 w-9 rounded-full bg-black/15 transition peer-checked:bg-blue-600 peer-focus-visible:ring-2 peer-focus-visible:ring-blue-600/40 after:absolute after:top-0.5 after:left-0.5 after:size-4 after:rounded-full after:bg-white after:transition peer-checked:after:translate-x-4 dark:bg-white/20"
            />
            <span>{t("chat.translator")}</span>
            {!translation.own_plan && (
              <span className="rounded bg-blue-600 px-1.5 text-[10px] font-semibold text-white">
                PRO
              </span>
            )}
          </label>
        )}
      </div>
      {thread.can_write && !translation.available && (
        <p className="text-xs text-zinc-500">
          {translatorHint(t, translation)}{" "}
          {!translation.own_plan && (
            <Link href="/pricing" className="font-medium underline underline-offset-2">
              {t("chat.seePlans")}
            </Link>
          )}
        </p>
      )}
      {translation.available && translation.limit_reached && room.translation_enabled && (
        <p className="text-xs text-amber-700 dark:text-amber-400">{t("chat.limitReached")}</p>
      )}
      {error && <p className="text-xs text-red-600 dark:text-red-400">{error}</p>}
    </div>
  );
}

function translatorHint(
  t: ReturnType<typeof useTranslations<"Inbox">>,
  translation: ConversationDetail["translation"],
): string {
  if (translation.available) return t("chat.translatorOn");
  return translation.own_plan ? t("chat.translatorOtherSide") : t("chat.translatorUpgrade");
}

function AnswerBar({ id, onDone }: { id: number; onDone: () => void }) {
  const t = useTranslations("Inbox");
  const tAuth = useTranslations("Auth");
  const { pending, submit, formError } = useFormSubmit();
  const answer = (action: "accept" | "decline") =>
    void submit(async () => {
      await api(`/conversations/${id}/${action}`, { method: "POST" });
      onDone();
    }, tAuth("errors.generic"));

  return (
    <div className="flex flex-col gap-3 rounded-2xl border border-black/10 p-4 dark:border-white/15">
      <p className="text-sm">{t("answerText")}</p>
      {formError && <Alert tone="error">{formError}</Alert>}
      <div className="flex flex-col gap-2 sm:flex-row">
        <Button loading={pending} onClick={() => answer("accept")}>
          {t("accept")}
        </Button>
        <Button variant="secondary" disabled={pending} onClick={() => answer("decline")}>
          {t("decline")}
        </Button>
      </div>
    </div>
  );
}

function ReportLink({ id, onDone }: { id: number; onDone: () => void }) {
  const t = useTranslations("Inbox");
  const tAuth = useTranslations("Auth");
  const [open, setOpen] = useState(false);
  const [sent, setSent] = useState(false);
  const { pending, submit, fieldError, formError } = useFormSubmit();

  if (sent) return <Alert tone="success">{t("reportSent")}</Alert>;
  if (!open) {
    return (
      <button
        type="button"
        onClick={() => setOpen(true)}
        className="self-start text-xs text-zinc-500 underline-offset-4 hover:underline"
      >
        {t("report")}
      </button>
    );
  }

  return (
    <form
      className="flex flex-col gap-3 rounded-2xl border border-black/10 p-4 dark:border-white/15"
      onSubmit={(e) => {
        e.preventDefault();
        const form = new FormData(e.currentTarget);
        void submit(async () => {
          await api(`/conversations/${id}/report`, {
            method: "POST",
            body: { reason: form.get("reason"), details: form.get("details") || null },
          });
          setSent(true);
          onDone();
        }, tAuth("errors.generic"));
      }}
    >
      <p className="text-sm font-medium">{t("reportTitle")}</p>
      {formError && <Alert tone="error">{formError}</Alert>}
      <SelectField
        label={t("reportReason")}
        name="reason"
        required
        options={(["spam", "fraud", "abuse", "other"] as const).map((r) => ({
          value: r,
          label: t(`reasons.${r}`),
        }))}
        error={fieldError("reason")}
      />
      <TextareaField
        label={t("reportDetails")}
        name="details"
        maxLength={2000}
        className="[&_textarea]:min-h-24"
      />
      <div className="flex gap-2">
        <Button type="submit" loading={pending} className="w-auto">
          {t("reportSend")}
        </Button>
        <Button type="button" variant="ghost" className="w-auto" onClick={() => setOpen(false)}>
          {t("cancel")}
        </Button>
      </div>
    </form>
  );
}
