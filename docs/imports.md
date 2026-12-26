# Importing companies

Public company data (registries, chambers of commerce, trade-fair lists, websites) is loaded
with an artisan command. Imported profiles are published straight away, without an owner;
the company can claim its profile later and continue from there (see *Claiming* below).

```sh
# Check a file first: validates and counts, saves nothing
make artisan c="companies:import /var/www/backend/storage/app/imports/kr.jsonl --source=kr-registry --dry-run"

# Import
make artisan c="companies:import /var/www/backend/storage/app/imports/kr.jsonl --source=kr-registry"
```

The path is inside the backend container: put files in `backend/storage/app/imports/` (ignored
by git). A sample is in [examples/companies.sample.jsonl](examples/companies.sample.jsonl).

## File format

JSON Lines: one JSON object per line, UTF-8.

| Field | Required | Notes |
|---|---|---|
| `external_id` | yes | The record's id in the source (registry number, URL hash…). Stable across exports. |
| `name` | yes | 2–120 characters, as the company writes it (Hangul is fine). |
| `country` | yes | ISO code: `KR` or a European country listed in `backend/config/taxonomy.php`. |
| `sector` | yes | A sector key from `backend/config/taxonomy.php` (map the source's categories to these before importing). |
| `locale` | no | Language of `tagline` / `description`. Defaults from the country (KR → `ko`, DE/AT/CH → `de`, …; otherwise `en`). |
| `website` | no | `https://` is added when missing. Used to match duplicates and to verify claims. |
| `email`, `phone`, `address` | no | Email and phone are revealed on request (a click, never printed in the page). The address is never shown while the profile is unclaimed. The email's domain can verify a claim. |
| `city`, `size`, `founded_year`, `registration_number` | no | `size`: `1-10`, `11-50`, `51-250`, `251-1000`, `1000+`. |
| `tagline`, `description` | no | Up to 160 / 5000 characters. |
| `source_url` | no | Where the data was found; kept for compliance and removal requests. |

## How records are matched

1. Same `--source` and `external_id` as an earlier import: that company is updated.
2. Otherwise, exactly one company with the same website domain: that company is updated
   (so several sources fill one profile). Shared hosts such as `blog.naver.com` or
   `facebook.com` are never used for matching.
3. Otherwise a new company is created.

Claimed companies are never changed by an import: the company's own team owns its data.

Invalid lines are skipped and listed, with the reason, in `<file>.errors.jsonl`.

## Translation

Imports don't machine-translate by default: public pages show the original text, and DeepL
charges per character, which adds up over many thousands of profiles. Add `--translate` to
queue translations into the other 8 languages (needs `TRANSLATION_DRIVER=deepl`). A profile is
translated anyway as soon as its company claims and edits it.

## Claiming

On every unclaimed profile, and in onboarding ("Find your company"), a signed-in user with a
verified email can claim the company:

- **Instantly** when their email is on the company's own domain (its website, or the listed
  email's domain), e.g. `jane@acme.de` for `acme.de`. Free email providers don't count.
- **Otherwise by review**: they describe their role, and the request waits for the team.
  Until the admin dashboard exists (Phase 8), review from the terminal:

```sh
make artisan c="claims:review"                 # list pending requests
make artisan c="claims:review 12 --approve"    # or --reject; the claimant is emailed
```

Creating a new company with the website of an unclaimed listing is refused with a link to
claim that listing instead, so profiles aren't duplicated.
