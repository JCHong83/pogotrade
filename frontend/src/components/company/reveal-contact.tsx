"use client";

import { useState } from "react";
import { useTranslations } from "next-intl";
import { buttonClass } from "@/components/ui/button";
import { Link } from "@/i18n/navigation";
import type { ContactDetails } from "@/lib/types";

const telHref = (phone: string) => `tel:${phone.replace(/[^\d+]/g, "")}`;

/**
 * Contact details, fetched when asked for rather than printed in the page, so
 * crawlers can't harvest them. Email and phone are for everyone; the address
 * and the people in charge only for members of Pro companies.
 */
export function RevealContact({ slug }: { slug: string }) {
  const t = useTranslations("Company");
  const [details, setDetails] = useState<ContactDetails | null>(null);
  const [state, setState] = useState<"idle" | "loading" | "error">("idle");

  if (details) {
    return (
      <div className="flex flex-col gap-4">
        {(details.email || details.phone || details.address) && (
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
                <a href={telHref(details.phone)} className="font-medium underline">
                  📞 {details.phone}
                </a>
              </li>
            )}
            {details.address && (
              <li>📍 {[details.address, details.city].filter(Boolean).join(", ")}</li>
            )}
          </ul>
        )}
        {details.contacts.length > 0 && (
          <div className="flex flex-col gap-2">
            <h3 className="text-sm font-semibold">{t("contactPeople")}</h3>
            <ul className="grid gap-3 sm:grid-cols-2">
              {details.contacts.map((person, i) => (
                <li
                  key={i}
                  className="flex flex-col gap-1 rounded-xl border border-black/10 p-3 text-sm dark:border-white/15"
                >
                  <span className="font-medium">{person.name}</span>
                  {person.role && (
                    <span className="text-zinc-600 dark:text-zinc-400">{person.role}</span>
                  )}
                  {person.email && (
                    <a href={`mailto:${person.email}`} className="break-all underline">
                      ✉️ {person.email}
                    </a>
                  )}
                  {person.phone && (
                    <a href={telHref(person.phone)} className="underline">
                      📞 {person.phone}
                    </a>
                  )}
                </li>
              ))}
            </ul>
          </div>
        )}
        {details.locked && (
          <p className="text-sm text-zinc-600 dark:text-zinc-400">
            {t.rich("contactLocked", {
              link: (chunks) => (
                <Link href="/pricing" className="font-medium underline">
                  {chunks}
                </Link>
              ),
            })}
          </p>
        )}
      </div>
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
              { headers: { Accept: "application/json" }, cache: "no-store" },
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
