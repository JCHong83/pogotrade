"use client";

import { useEffect, useRef, useState } from "react";
import { useTranslations } from "next-intl";
import { useSearchParams } from "next/navigation";
import { Alert } from "@/components/ui/alert";
import { Spinner } from "@/components/ui/spinner";
import { api, ApiError } from "@/lib/api";

/**
 * Opened from the email the team sends to a claimant's company address:
 * confirms it through the signed API link, which approves the claim.
 * Whoever reads that inbox opens it, so no sign-in is needed.
 */
export function ConfirmClaimEmail() {
  const t = useTranslations("Claim.confirmEmail");
  const params = useSearchParams();
  const id = params.get("id");
  const hash = params.get("hash");
  const expires = params.get("expires");
  const signature = params.get("signature");
  const complete = Boolean(id && hash && expires && signature);
  const [result, setResult] = useState<{ ok: boolean; message?: string } | null>(null);
  const state = complete ? result : { ok: false };
  const started = useRef(false);

  useEffect(() => {
    if (started.current || !id || !hash || !expires || !signature) return; // once, also in strict mode
    started.current = true;
    const query = new URLSearchParams({ expires, hash, signature });
    api<{ message: string }>(`/claim-emails/${encodeURIComponent(id)}/confirm?${query}`)
      .then(({ message }) => setResult({ ok: true, message }))
      // A decided claim answers with a reason; a bad or expired link with none.
      .catch((e) =>
        setResult({ ok: false, message: e instanceof ApiError ? e.field("claim") : undefined }),
      );
  }, [id, hash, expires, signature]);

  return (
    <>
      <h1 className="text-2xl font-semibold tracking-tight sm:text-3xl">{t("title")}</h1>
      {state === null ? (
        <Spinner />
      ) : state.ok ? (
        <Alert tone="success">{state.message}</Alert>
      ) : (
        <Alert tone="error">{state.message ?? t("invalid")}</Alert>
      )}
    </>
  );
}
