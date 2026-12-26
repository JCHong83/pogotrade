/** Countries whose full name is too long for menus and chips ("Hong Kong SAR China"). */
const SHORT_NAMES = new Set(["HK"]);

/** Localized country name, from the browser/Node Intl data (no translation files needed). */
export function countryName(code: string, locale: string) {
  try {
    const style = SHORT_NAMES.has(code.toUpperCase()) ? "short" : "long";
    return new Intl.DisplayNames([locale], { type: "region", style }).of(code) ?? code;
  } catch {
    return code;
  }
}

/** Language name in the given UI language, e.g. ("ko", "de") -> "Koreanisch". */
export function languageName(code: string, locale: string) {
  try {
    return new Intl.DisplayNames([locale], { type: "language" }).of(code) ?? code;
  } catch {
    return code;
  }
}

/** Flag emoji from an ISO country code. */
export function flag(code: string) {
  return String.fromCodePoint(...[...code.toUpperCase()].map((c) => 0x1f1a5 + c.charCodeAt(0)));
}

/**
 * Country select options: Korea first, then the other Asian countries, then
 * Europe, each group in alphabetical order for the UI language.
 */
export function countryOptions(regions: { asia: string[]; europe: string[] }, locale: string) {
  const group = (codes: string[]) =>
    codes
      .map((code) => ({ value: code, name: countryName(code, locale) }))
      .sort((a, b) =>
        a.value === "KR" ? -1 : b.value === "KR" ? 1 : a.name.localeCompare(b.name, locale),
      )
      .map(({ value, name }) => ({ value, label: `${flag(value)} ${name}` }));

  return [...group(regions.asia), ...group(regions.europe)];
}
