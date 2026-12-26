// Directory search state <-> URL. The URL is the single source of truth, so every
// filtered view has a shareable (and, for simple views, indexable) address.

export type DirectorySort = "" | "name" | "newest";

export type DirectoryParams = {
  q: string;
  country: string[];
  sector: string[];
  size: string[];
  verified: boolean;
  sort: DirectorySort;
  page: number;
  /** AI search (Pro): the words are a description, answered with one list of companies. */
  ai: boolean;
};

type RawParams = Record<string, string | string[] | undefined>;

const list = (value: string | string[] | undefined) =>
  [...new Set((Array.isArray(value) ? value : value ? [value] : []).filter(Boolean))].sort();

const first = (value: string | string[] | undefined) =>
  (Array.isArray(value) ? value[0] : value) ?? "";

export function parseDirectoryParams(raw: RawParams): DirectoryParams {
  const sort = first(raw.sort);
  const page = Number.parseInt(first(raw.page), 10);
  const ai = first(raw.ai) === "1";
  return {
    // AI search takes a longer description.
    q: first(raw.q)
      .trim()
      .slice(0, ai ? 500 : 120),
    country: list(raw.country).map((c) => c.toUpperCase()),
    sector: list(raw.sector),
    size: list(raw.size),
    verified: first(raw.verified) === "1",
    sort: sort === "name" || sort === "newest" ? sort : "",
    page: Number.isFinite(page) && page > 1 ? page : 1,
    ai,
  };
}

/** Query string for the page URL (repeated keys: ?country=DE&country=IT). */
export function directoryQuery(params: Partial<DirectoryParams>): string {
  const search = new URLSearchParams();
  if (params.q) search.set("q", params.q);
  if (params.ai) search.set("ai", "1");
  for (const key of ["country", "sector", "size"] as const) {
    for (const value of params[key] ?? []) search.append(key, value);
  }
  if (params.verified) search.set("verified", "1");
  if (params.sort) search.set("sort", params.sort);
  if (params.page && params.page > 1) search.set("page", String(params.page));
  return search.toString();
}

export function directoryHref(params: Partial<DirectoryParams>) {
  const query = directoryQuery(params);
  return query ? `/companies?${query}` : "/companies";
}

/** Number of active filters (not counting the search words). */
export function activeFilterCount(params: DirectoryParams) {
  return (
    params.country.length + params.sector.length + params.size.length + (params.verified ? 1 : 0)
  );
}

/**
 * Simple views (at most one country and one sector, nothing else) are landing
 * pages worth indexing; free-text searches and combinations are not.
 */
export function isIndexableView(params: DirectoryParams) {
  return (
    !params.q &&
    !params.ai &&
    !params.size.length &&
    !params.verified &&
    !params.sort &&
    params.country.length <= 1 &&
    params.sector.length <= 1
  );
}
