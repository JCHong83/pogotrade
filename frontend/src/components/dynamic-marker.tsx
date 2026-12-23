import { connection } from "next/server";

/**
 * Marks a page as rendered per request. Pages whose metadata reads URL params
 * (e.g. a company id) render it inside <Suspense> so Next.js doesn't warn that
 * the metadata blocks prefetching.
 */
export async function DynamicMarker() {
  await connection();
  return null;
}
