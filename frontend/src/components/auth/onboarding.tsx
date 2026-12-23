"use client";

import { useTranslations } from "next-intl";
import { RequireAuth } from "./guards";
import { useAuth } from "./auth-provider";

export function Onboarding() {
  return (
    <RequireAuth verified>
      <OnboardingContent />
    </RequireAuth>
  );
}

// The two paths into the platform. Creating and joining companies arrives in Phase 3.
function OnboardingContent() {
  const t = useTranslations("Onboarding");
  const { user } = useAuth();

  const options = [
    { key: "create", title: t("createTitle"), text: t("createText") },
    { key: "join", title: t("joinTitle"), text: t("joinText") },
  ];

  return (
    <section className="mx-auto flex w-full max-w-3xl flex-col gap-6 px-4 py-8 sm:px-6 sm:py-16">
      <div className="flex flex-col gap-2">
        <h1 className="text-2xl font-semibold tracking-tight sm:text-3xl">
          {t("welcome", { name: user?.name ?? "" })}
        </h1>
        <p className="text-zinc-600 dark:text-zinc-400">{t("subtitle")}</p>
      </div>
      <ul className="grid gap-4 sm:grid-cols-2">
        {options.map((option) => (
          <li
            key={option.key}
            className="flex flex-col gap-2 rounded-2xl border border-black/10 p-5 dark:border-white/15"
          >
            <div className="flex items-start justify-between gap-3">
              <h2 className="text-lg font-semibold">{option.title}</h2>
              <span className="shrink-0 rounded-full bg-black/5 px-2.5 py-1 text-xs dark:bg-white/10">
                {t("soon")}
              </span>
            </div>
            <p className="text-sm text-zinc-600 dark:text-zinc-400">{option.text}</p>
          </li>
        ))}
      </ul>
    </section>
  );
}
