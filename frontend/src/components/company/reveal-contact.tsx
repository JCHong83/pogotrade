"use client";

import { useState } from "react";
import { useTranslations } from "next-intl";
import { buttonClass } from "@/components/ui/button";

/**
 * Email and phone, fetched when asked for rather than printed in the page, so
 * crawlers can't harvest them.
 */
export function RevealContact({ slug }: { slug: string }) {
  const t = useTranslations("Company");
  const [details, setDetails] = useState<{ email: string | null; phone: string | null } | null>(
    null,
  );
  const [state, setState] = useState<"idle" | "loading" | "error">("idle");

  if (details) {
    return (
      <ul className="flex flex-col gap-2">
        {details.email && (
          <li>
            <a href={`mailto:${details.email}`} className="font-medium break-all underline">
              ✉️ {details.email}
            </a>
          </li>
        )}
        {details.phone && (
          <li>
            <a
              href={`tel:${details.phone.replace(/[^\d+]/g, "")}`}
              className="font-medium underline"
            >
              📞 {details.phone}
            </a>
          </li>
        )}
      </ul>
    );
  }

  return (
    <div className="flex flex-col gap-2">
      <button
        type="button"
        disabled={state === "loading"}
        className={buttonClass("secondary", "sm:self-start")}
        onClick={async () => {
          setState("loading");
          try {
            const response = await fetch(
              `/api/v1/companies/${encodeURIComponent(slug)}/contact-details`,
              { headers: { Accept: "application/json" } },
            );
            if (!response.ok) throw new Error(String(response.status));
            setDetails((await response.json()).data);
          } catch {
            setState("error");
          }
        }}
      >
        {t("showContact")}
      </button>
      {state === "error" && (
        <p className="text-sm text-red-700 dark:text-red-400">{t("showContactError")}</p>
      )}
    </div>
  );
}
