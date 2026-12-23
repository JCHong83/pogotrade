"use client";

import { useState } from "react";
import { useTranslations } from "next-intl";
import { api, ApiError } from "@/lib/api";
import { refreshCompanyPages } from "@/lib/actions";

/** Sends a change to the API and tracks pending / saved / error state for one form section. */
export function useSaver<T>(onSaved: (data: T) => void, companySlug?: string) {
  const t = useTranslations("Auth.errors");
  const [pending, setPending] = useState(false);
  const [saved, setSaved] = useState(false);
  const [error, setError] = useState<ApiError | null>(null);

  async function save(path: string, method: string, body?: unknown) {
    setPending(true);
    setSaved(false);
    setError(null);
    try {
      const response = await api<{ data: T } | undefined>(path, { method, body });
      if (response) onSaved(response.data);
      setSaved(true);
      // Public pages are cached; refresh them so the change shows right away.
      if (companySlug) void refreshCompanyPages(companySlug);
      return true;
    } catch (e) {
      setError(e instanceof ApiError ? e : new ApiError(0, t("generic")));
      return false;
    } finally {
      setPending(false);
    }
  }

  const hasFieldErrors = !!error && Object.keys(error.errors).length > 0;

  return {
    save,
    pending,
    saved,
    fieldError: (name: string) => error?.field(name),
    formError: error && !hasFieldErrors ? error.message : undefined,
    reset: () => setSaved(false),
  };
}
