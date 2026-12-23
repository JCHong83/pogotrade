"use client";

import { createContext, useCallback, useContext, useEffect, useMemo, useState } from "react";
import { api, ApiError, type User } from "@/lib/api";

type Status = "loading" | "authenticated" | "guest";

type AuthContextValue = {
  user: User | null;
  status: Status;
  setUser: (user: User | null) => void;
  refresh: () => Promise<User | null>;
  logout: () => Promise<void>;
};

const AuthContext = createContext<AuthContextValue | null>(null);

export function AuthProvider({ children }: { children: React.ReactNode }) {
  const [user, setUser] = useState<User | null>(null);
  const [status, setStatus] = useState<Status>("loading");

  const refresh = useCallback(async () => {
    try {
      const { data } = await api<{ data: User }>("/user");
      setUser(data);
      setStatus("authenticated");
      return data;
    } catch (error) {
      if (!(error instanceof ApiError) || error.status !== 401) console.error(error);
      setUser(null);
      setStatus("guest");
      return null;
    }
  }, []);

  useEffect(() => {
    // Initial session check; state is set once the request resolves.
    // eslint-disable-next-line react-hooks/set-state-in-effect
    void refresh();
  }, [refresh]);

  const value = useMemo<AuthContextValue>(
    () => ({
      user,
      status,
      setUser: (next) => {
        setUser(next);
        setStatus(next ? "authenticated" : "guest");
      },
      refresh,
      logout: async () => {
        await api("/logout", { method: "POST" });
        setUser(null);
        setStatus("guest");
      },
    }),
    [user, status, refresh],
  );

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
}

export function useAuth() {
  const context = useContext(AuthContext);
  if (!context) throw new Error("useAuth must be used inside <AuthProvider>");
  return context;
}
