// Fails if any locale file is missing keys that exist in en.json (or has extra keys).
import { readFileSync, readdirSync } from "node:fs";
import { join } from "node:path";

const dir = join(import.meta.dirname, "..", "messages");
const flatten = (obj, prefix = "") =>
  Object.entries(obj).flatMap(([k, v]) =>
    typeof v === "object" && v !== null ? flatten(v, `${prefix}${k}.`) : [`${prefix}${k}`],
  );
const load = (file) => new Set(flatten(JSON.parse(readFileSync(join(dir, file), "utf8"))));

const base = load("en.json");
let failed = false;

for (const file of readdirSync(dir).filter((f) => f.endsWith(".json") && f !== "en.json")) {
  const keys = load(file);
  const missing = [...base].filter((k) => !keys.has(k));
  const extra = [...keys].filter((k) => !base.has(k));
  if (missing.length || extra.length) {
    failed = true;
    if (missing.length) console.error(`${file}: missing ${missing.join(", ")}`);
    if (extra.length) console.error(`${file}: extra ${extra.join(", ")}`);
  }
}

if (failed) process.exit(1);
console.log(`All locale files match en.json (${base.size} keys).`);
