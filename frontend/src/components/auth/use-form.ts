"use client";

import { useState } from "react";
import { ApiError } from "@/lib/api";

/** Tracks submit state and maps API validation errors to fields. */
export function useFormSubmit() {
  const [pending, setPending] = useState(false);
  const [error, setError] = useState<ApiError | null>(null);

  async function submit(action: () => Promise<void>, fallbackMessage: string) {
    setPending(true);
    setError(null);
    try {
      await action();
    } catch (e) {
      setError(e instanceof ApiError ? e : new ApiError(0, fallbackMessage));
    } finally {
      setPending(false);
    }
  }

  const hasFieldErrors = !!error && Object.keys(error.errors).length > 0;

  return {
    pending,
    submit,
    fieldError: (name: string) => error?.field(name),
    /** A general error to show above the form, when it isn't tied to a field. */
    formError: error && !hasFieldErrors ? error.message : undefined,
  };
}
