"use client";

import { useTranslations } from "next-intl";
import { Link, useRouter } from "@/i18n/navigation";
import { Button, buttonClass } from "@/components/ui/button";
import { cn } from "@/lib/cn";
import { InboxLink } from "@/components/inbox/inbox-link";
import { useAuth } from "./auth-provider";

/** Login/signup links for guests; account + logout for logged-in users. */
export function AuthNav({ stacked = false }: { stacked?: boolean }) {
  const t = useTranslations("Header");
  const { user, status, logout } = useAuth();
  const router = useRouter();
  // Compact buttons in the desktop header; full-width ones in the mobile menu.
  const size = stacked ? "" : "h-10 px-4 text-sm";

  if (status === "loading") {
    return (
      <div
        className={cn(
          "animate-pulse rounded-xl bg-black/5 dark:bg-white/10",
          stacked ? "h-12" : "h-10 w-40",
        )}
      />
    );
  }

  if (!user) {
    return (
      <>
        <Link href="/login" className={buttonClass("secondary", size)}>
          {t("login")}
        </Link>
        <Link href="/signup" className={buttonClass("primary", size)}>
          {t("signup")}
        </Link>
      </>
    );
  }

  return (
    <>
      {user.email_verified && (
        <InboxLink className={buttonClass("ghost", cn(size, stacked && "justify-start"))} />
      )}
      <Link href="/onboarding" className={buttonClass("secondary", cn(size, "truncate"))}>
        {user.name}
      </Link>
      <Button
        variant="ghost"
        className={size}
        onClick={async () => {
          await logout();
          router.replace("/");
        }}
      >
        {t("logout")}
      </Button>
    </>
  );
}
