"use client";

import { useEffect, useRef, useState } from "react";
import { useTranslations } from "next-intl";
import { useSearchParams } from "next/navigation";
import { Alert } from "@/components/ui/alert";
import { Spinner } from "@/components/ui/spinner";
import { api } from "@/lib/api";

/** Opened from the email sent with a removal request: confirms it through the signed API link. */
export function ConfirmRemoval() {
  const t = useTranslations("Removal");
  const params = useSearchParams();
  const id = params.get("id");
  const expires = params.get("expires");
  const signature = params.get("signature");
  const complete = Boolean(id && expires && signature);
  const [result, setResult] = useState<{ ok: boolean; message?: string } | null>(null);
  const state = complete ? result : { ok: false };
  const started = useRef(false);

  useEffect(() => {
    if (started.current || !id || !expires || !signature) return; // once, also in strict mode
    started.current = true;
    const query = new URLSearchParams({ expires, signature });
    api<{ message: string }>(`/removal-requests/${encodeURIComponent(id)}/confirm?${query}`)
      .then(({ message }) => setResult({ ok: true, message }))
      .catch(() => setResult({ ok: false }));
  }, [id, expires, signature]);

  return (
    <>
      <h1 className="text-2xl font-semibold tracking-tight sm:text-3xl">{t("confirmTitle")}</h1>
      {state === null ? (
        <Spinner />
      ) : state.ok ? (
        <Alert tone="success">{state.message}</Alert>
      ) : (
        <Alert tone="error">{t("confirmInvalid")}</Alert>
      )}
    </>
  );
}
