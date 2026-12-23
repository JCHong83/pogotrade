"use client";

import { useCallback, useEffect, useState } from "react";
import { useTranslations } from "next-intl";
import { Link } from "@/i18n/navigation";
import { api } from "@/lib/api";
import { cn } from "@/lib/cn";
import { useConversationUpdates } from "@/lib/realtime";
import type { InboxCounts } from "@/lib/types";

/** "Inbox" in the header, with the number of unread conversations and open requests. */
export function InboxLink({ className }: { className?: string }) {
  const t = useTranslations("Header");
  const [counts, setCounts] = useState<InboxCounts>({});

  const load = useCallback(() => {
    api<{ data: InboxCounts }>("/conversations/counts")
      .then(({ data }) => setCounts(data))
      .catch(() => undefined);
  }, []);

  useEffect(load, [load]);
  useConversationUpdates(Object.keys(counts).map(Number), load);

  const total = Object.values(counts).reduce((sum, c) => sum + c.unread + c.requests, 0);

  return (
    <Link href="/inbox" className={cn("relative inline-flex items-center gap-2", className)}>
      {t("inbox")}
      {total > 0 && (
        <span className="rounded-full bg-red-600 px-1.5 text-xs leading-5 font-semibold text-white">
          {total > 99 ? "99+" : total}
        </span>
      )}
    </Link>
  );
}
