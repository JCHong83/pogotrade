"use client";

import { useEffect, useState } from "react";
import { useLocale } from "next-intl";
import { api } from "@/lib/api";
import type { Taxonomy } from "@/lib/types";

const cache = new Map<string, Promise<Taxonomy>>();

/** Sector labels etc. in the current language (fetched once per language). */
export function useTaxonomy() {
  const locale = useLocale();
  const [taxonomy, setTaxonomy] = useState<Taxonomy | null>(null);

  useEffect(() => {
    if (!cache.has(locale)) cache.set(locale, api<Taxonomy>("/taxonomy"));
    let active = true;
    cache.get(locale)!.then((t) => active && setTaxonomy(t));
    return () => {
      active = false;
    };
  }, [locale]);

  return taxonomy;
}
