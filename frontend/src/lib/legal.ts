import "server-only";
import { readFile } from "node:fs/promises";
import path from "node:path";
import { cacheLife } from "next/cache";
import { defaultLocale } from "@/i18n/routing";

export type LegalDocument = "terms" | "privacy" | "imprint";

const DIR = path.join(process.cwd(), "content/legal");

/**
 * A legal text in the visitor's language, or in English while it has no
 * professional translation (content/legal/README.md).
 */
export async function getLegal(doc: LegalDocument, locale: string) {
  "use cache";
  cacheLife("hours");

  for (const lang of [locale, defaultLocale]) {
    try {
      const text = await readFile(path.join(DIR, `${doc}.${lang}.md`), "utf8");
      const draft = text.startsWith("<!-- draft -->");
      return {
        markdown: draft ? text.replace("<!-- draft -->", "").trimStart() : text,
        locale: lang,
        draft,
      };
    } catch {
      // No file in this language: try English.
    }
  }
  throw new Error(`Missing content/legal/${doc}.${defaultLocale}.md`);
}
