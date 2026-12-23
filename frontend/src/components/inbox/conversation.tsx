"use client";

import { useCallback, useEffect, useRef, useState } from "react";
import { useParams } from "next/navigation";
import { useLocale, useTranslations } from "next-intl";
import { Link } from "@/i18n/navigation";
import { api, ApiError } from "@/lib/api";
import { cn } from "@/lib/cn";
import { useConversationUpdates } from "@/lib/realtime";
import type { ConversationDetail } from "@/lib/types";
import { CompanyLogo } from "@/components/company/company-logo";
import { Alert } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { SelectField, TextareaField } from "@/components/ui/field";
import { Spinner } from "@/components/ui/spinner";
import { RequireAuth } from "@/components/auth/guards";
import { useFormSubmit } from "@/components/auth/use-form";
import { AttachmentInput, formatSize } from "./attachment-input";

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
  const [thread, setThread] = useState<ConversationDetail | null>(null);
  const [missing, setMissing] = useState(false);
  const bottom = useRef<HTMLDivElement>(null);

  const load = useCallback(() => {
    api<{ data: ConversationDetail }>(`/conversations/${id}`)
      .then(({ data }) => setThread(data))
      .catch((e) => e instanceof ApiError && e.status === 404 && setMissing(true));
  }, [id]);

  useEffect(load, [load]);
  useConversationUpdates(thread ? [thread.side.id] : [], (changed) => {
    if (changed === null || changed === Number(id)) load();
  });

  const messageCount = thread?.messages.length ?? 0;
  useEffect(() => {
    bottom.current?.scrollIntoView({ block: "end" });
  }, [messageCount]);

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
  if (!thread) return <Spinner />;

  return (
    <section className="mx-auto flex w-full max-w-3xl flex-1 flex-col gap-4 px-4 py-4 sm:px-6 sm:py-8">
      <Link
        href={`/inbox?company=${thread.side.id}`}
        className="text-sm font-medium underline-offset-4 hover:underline"
      >
        ← {t("back")}
      </Link>

      <header className="flex items-start gap-3 border-b border-black/10 pb-4 dark:border-white/15">
        <CompanyLogo
          logo={thread.company.logo}
          name={thread.company.name}
          className="size-12 rounded-xl"
        />
        <div className="flex min-w-0 flex-1 flex-col gap-1">
          {thread.company.published ? (
            <Link
              href={`/companies/${thread.company.slug}`}
              className="font-semibold hover:underline"
            >
              {thread.company.name}
            </Link>
          ) : (
            <span className="font-semibold">{thread.company.name}</span>
          )}
          <h1 className="text-lg leading-snug">{thread.subject}</h1>
          <div className="flex flex-wrap gap-1.5">
            <Badge>{tContact(`purposes.${thread.purpose}`)}</Badge>
            {thread.status !== "open" && (
              <Badge tone={thread.status === "declined" ? "warning" : undefined}>
                {t(`status.${thread.status}`)}
              </Badge>
            )}
          </div>
        </div>
      </header>

      <ol className="flex flex-col gap-3">
        {thread.messages.map((message) => (
          <li
            key={message.id}
            className={cn("flex", message.mine ? "justify-end" : "justify-start")}
          >
            <MessageBubble threadId={thread.id} message={message} />
          </li>
        ))}
      </ol>
      <div ref={bottom} />

      {thread.can_answer && <AnswerBar id={thread.id} onDone={load} />}
      {thread.status === "pending" && !thread.incoming && <Alert>{t("waiting")}</Alert>}
      {thread.status === "pending" && thread.incoming && !thread.can_answer && (
        <Alert>{t("waitingForManager")}</Alert>
      )}
      {thread.status === "declined" && (
        <Alert>{thread.incoming ? t("declinedByYou") : t("declinedByThem")}</Alert>
      )}
      {thread.can_write && <Composer id={thread.id} onSent={load} />}

      <ReportLink id={thread.id} onDone={load} />
    </section>
  );
}

function MessageBubble({
  threadId,
  message,
}: {
  threadId: number;
  message: ConversationDetail["messages"][number];
}) {
  const locale = useLocale();
  return (
    <div
      className={cn(
        "flex max-w-[85%] flex-col gap-2 rounded-2xl px-4 py-3",
        message.mine
          ? "bg-foreground text-background rounded-br-md"
          : "rounded-bl-md bg-black/5 dark:bg-white/10",
      )}
    >
      {message.body && <p className="break-words whitespace-pre-line">{message.body}</p>}
      {message.attachments.length > 0 && (
        <ul className="flex flex-col gap-1">
          {message.attachments.map((a) => (
            <li key={a.id}>
              <a
                href={`/api/v1/conversations/${threadId}/attachments/${a.id}`}
                className="flex items-center gap-2 text-sm underline"
              >
                📎 <span className="truncate">{a.name}</span>
                <span className="shrink-0 opacity-70">{formatSize(a.size)}</span>
              </a>
            </li>
          ))}
        </ul>
      )}
      <span className="text-xs opacity-70">
        {[
          message.author,
          new Intl.DateTimeFormat(locale, { dateStyle: "short", timeStyle: "short" }).format(
            new Date(message.at),
          ),
        ]
          .filter(Boolean)
          .join(" · ")}
      </span>
    </div>
  );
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

function Composer({ id, onSent }: { id: number; onSent: () => void }) {
  const t = useTranslations("Inbox");
  const tAuth = useTranslations("Auth");
  const [body, setBody] = useState("");
  const [files, setFiles] = useState<File[]>([]);
  const { pending, submit, fieldError, formError } = useFormSubmit();

  function send() {
    if (!body.trim() && !files.length) return;
    const data = new FormData();
    data.set("body", body);
    files.forEach((file, i) => data.set(`attachments[${i}]`, file));
    void submit(async () => {
      await api(`/conversations/${id}/messages`, { method: "POST", body: data });
      setBody("");
      setFiles([]);
      onSent();
    }, tAuth("errors.generic"));
  }

  return (
    <form
      className="sticky bottom-0 flex flex-col gap-2 border-t border-black/10 bg-[var(--background)] py-3 dark:border-white/15"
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
          value={body}
          onChange={(e) => setBody(e.target.value)}
          onKeyDown={(e) => {
            // Ctrl/⌘ + Enter sends; Enter alone adds a line (messages are often long).
            if (e.key === "Enter" && (e.metaKey || e.ctrlKey)) {
              e.preventDefault();
              send();
            }
          }}
          rows={2}
          maxLength={5000}
          placeholder={t("writePlaceholder")}
          aria-label={t("writePlaceholder")}
          className="focus:ring-foreground/20 max-h-48 min-h-11 flex-1 resize-y rounded-xl border border-black/15 bg-transparent px-3 py-2.5 text-base outline-none focus:ring-2 dark:border-white/20"
        />
        <Button type="submit" loading={pending} className="w-auto shrink-0 px-4">
          {t("send")}
        </Button>
      </div>
      {files.length > 0 && (
        <AttachmentInput files={files} onChange={setFiles} error={fieldError("attachments.0")} />
      )}
    </form>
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
