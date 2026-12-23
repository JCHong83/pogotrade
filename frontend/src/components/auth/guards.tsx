"use client";

import { useEffect } from "react";
import { useRouter, usePathname } from "@/i18n/navigation";
import { Spinner } from "@/components/ui/spinner";
import { useAuth } from "./auth-provider";

/** Renders children only for logged-in users; others go to the login page. */
export function RequireAuth({
  children,
  verified = false,
}: {
  children: React.ReactNode;
  /** Also require a verified email address. */
  verified?: boolean;
}) {
  const { user, status } = useAuth();
  const router = useRouter();
  const pathname = usePathname();
  const needsVerification = verified && user && !user.email_verified;

  useEffect(() => {
    if (status === "guest") {
      router.replace({ pathname: "/login", query: { next: pathname } });
    } else if (needsVerification) {
      router.replace("/verify-email");
    }
  }, [status, needsVerification, router, pathname]);

  if (status !== "authenticated" || needsVerification) return <Spinner />;
  return children;
}

/** Login/signup pages: logged-in users are sent on to the app. */
export function RedirectIfAuthenticated({ children }: { children: React.ReactNode }) {
  const { user, status } = useAuth();
  const router = useRouter();

  useEffect(() => {
    if (user) router.replace(user.email_verified ? "/onboarding" : "/verify-email");
  }, [user, router]);

  if (status !== "guest") return <Spinner />;
  return children;
}
