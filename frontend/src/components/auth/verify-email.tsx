"use client";

import { useEffect, useRef, useState } from "react";
import { useTranslations } from "next-intl";
import { useSearchParams } from "next/navigation";
import { Link, useRouter } from "@/i18n/navigation";
import { api, ApiError } from "@/lib/api";
import { Alert } from "@/components/ui/alert";
import { Button, buttonClass } from "@/components/ui/button";
import { Spinner } from "@/components/ui/spinner";
import { AuthHeading } from "./auth-heading";
import { useAuth } from "./auth-provider";
import { RequireAuth } from "./guards";

/**
 * Two modes: opened from the email link (has id/hash/expires/signature in the URL)
 * it confirms the address; otherwise it tells a logged-in user to check their inbox.
 */
export function VerifyEmail() {
  const params = useSearchParams();
  const id = params.get("id");
  const hash = params.get("hash");
  const expires = params.get("expires");
  const signature = params.get("signature");

  if (id && hash && expires && signature) {
    return (
      <ConfirmFromLink
        path={`/email/verify/${id}/${hash}?expires=${expires}&signature=${signature}`}
      />
    );
  }

  return (
    <RequireAuth>
      <CheckInbox />
    </RequireAuth>
  );
}

function ConfirmFromLink({ path }: { path: string }) {
  const t = useTranslations("Auth");
  const { user, refresh } = useAuth();
  const [state, setState] = useState<"pending" | "success" | "error">("pending");
  const started = useRef(false);

  useEffect(() => {
    if (started.current) return; // avoid a double call in React strict mode
    started.current = true;
    api(path)
      .then(() => {
        setState("success");
        void refresh();
      })
      .catch(() => setState("error"));
  }, [path, refresh]);

  if (state === "pending") return <Spinner />;

  return (
    <>
      <AuthHeading title={t("VerifyEmail.title")} />
      {state === "success" ? (
        <>
          <Alert tone="success">{t("VerifyEmail.success")}</Alert>
          <Link
            href={user ? "/onboarding" : "/login"}
            className={buttonClass("primary", "sm:w-full")}
          >
            {t("VerifyEmail.continue")}
          </Link>
        </>
      ) : (
        <>
          <Alert tone="error">{t("VerifyEmail.invalid")}</Alert>
          <Link
            href={user ? "/verify-email" : "/login"}
            className={buttonClass("primary", "sm:w-full")}
          >
            {user ? t("VerifyEmail.resend") : t("Login.submit")}
          </Link>
        </>
      )}
    </>
  );
}

function CheckInbox() {
  const t = useTranslations("Auth");
  const router = useRouter();
  const { user, logout } = useAuth();
  const [message, setMessage] = useState<{ tone: "success" | "error"; text: string } | null>(null);
  const [pending, setPending] = useState(false);

  useEffect(() => {
    if (user?.email_verified) router.replace("/onboarding");
  }, [user, router]);

  async function resend() {
    setPending(true);
    try {
      const { message: text } = await api<{ message: string }>("/email/verification-notification", {
        method: "POST",
      });
      setMessage({ tone: "success", text });
    } catch (e) {
      setMessage({ tone: "error", text: e instanceof ApiError ? e.message : t("errors.generic") });
    } finally {
      setPending(false);
    }
  }

  return (
    <>
      <AuthHeading
        title={t("VerifyEmail.checkInboxTitle")}
        subtitle={t.rich("VerifyEmail.checkInbox", {
          email: () => <strong className="text-foreground">{user?.email}</strong>,
        })}
      />
      {message && <Alert tone={message.tone}>{message.text}</Alert>}
      <div className="flex flex-col gap-3">
        <Button onClick={resend} loading={pending} className="sm:w-full">
          {t("VerifyEmail.resend")}
        </Button>
        <Button
          variant="ghost"
          className="sm:w-full"
          onClick={async () => {
            await logout();
            router.replace("/login");
          }}
        >
          {t("logout")}
        </Button>
      </div>
    </>
  );
}
