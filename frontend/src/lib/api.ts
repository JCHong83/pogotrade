// Client-side API helper for the Laravel backend (Sanctum SPA cookie auth).

export type FieldErrors = Record<string, string[]>;

export class ApiError extends Error {
  constructor(
    public status: number,
    message: string,
    public errors: FieldErrors = {},
    /** The full response body, for endpoints that send more than a message. */
    public body: Record<string, unknown> = {},
  ) {
    super(message);
  }

  /** First error message for a field, if any. */
  field(name: string): string | undefined {
    return this.errors[name]?.[0];
  }
}

export type User = {
  id: number;
  name: string;
  email: string;
  email_verified: boolean;
  /** A new address waiting for the link sent to it to be opened. */
  pending_email: string | null;
  locale: string;
  role: "member" | "platform_admin";
  /** Whether AI search works for this person (a member of a Pro company), and searches left this month. */
  ai_search: { available: boolean; remaining: number | null };
  created_at: string;
};

const MUTATING = ["POST", "PUT", "PATCH", "DELETE"];

function readCookie(name: string): string | undefined {
  const match = document.cookie.split("; ").find((c) => c.startsWith(`${name}=`));
  return match ? decodeURIComponent(match.split("=").slice(1).join("=")) : undefined;
}

async function ensureCsrfCookie() {
  if (!readCookie("XSRF-TOKEN")) {
    await fetch("/sanctum/csrf-cookie", { credentials: "include" });
  }
}

type Options = { method?: string; body?: unknown | FormData };

export async function api<T = unknown>(path: string, { method = "GET", body }: Options = {}) {
  if (MUTATING.includes(method)) await ensureCsrfCookie();

  const send = () =>
    fetch(`/api/v1${path}`, {
      method,
      credentials: "include",
      headers: {
        Accept: "application/json",
        // FormData (file uploads) sets its own multipart Content-Type.
        ...(body instanceof FormData ? {} : { "Content-Type": "application/json" }),
        // The page's <html lang> is the active locale; the API answers in it.
        "Accept-Language": document.documentElement.lang || "en",
        ...(MUTATING.includes(method) ? { "X-XSRF-TOKEN": readCookie("XSRF-TOKEN") ?? "" } : {}),
      },
      body: body === undefined ? undefined : body instanceof FormData ? body : JSON.stringify(body),
    });

  let response = await send();

  // CSRF token expired (e.g. session rotated): refresh it once and retry.
  if (response.status === 419) {
    await fetch("/sanctum/csrf-cookie", { credentials: "include" });
    response = await send();
  }

  if (response.status === 204) return undefined as T;

  const data = await response.json().catch(() => ({}));

  if (!response.ok) {
    throw new ApiError(response.status, data.message ?? response.statusText, data.errors, data);
  }

  return data as T;
}

/** Only allow in-app relative redirects (blocks //evil.com and absolute URLs). */
export function safeRedirect(path: string | null | undefined, fallback: string) {
  return path && path.startsWith("/") && !path.startsWith("//") ? path : fallback;
}
