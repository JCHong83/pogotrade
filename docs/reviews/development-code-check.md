# Phase 11 — Development code check

Status: **first pass done; must-fix (1–7) and should-fix (8–20) items fixed and tested** (2026-12-23)

## Baseline

- `make test`: 163 Pest tests pass (893 assertions); `pnpm i18n:check` (502 keys) and `tsc` clean
- `make lint`: Pint, Larastan, ESLint, Prettier clean
- `composer audit`: only the ignored `PKSA-fzw3-cjhk-3239` (openspout). Still blocked: Filament 5.12.7 (latest) requires `openspout ^4.23`. Keep the ignore and re-check later
- `pnpm audit`: no known vulnerabilities
- Outdated: minor updates for `tailwindcss` / `@tailwindcss/turbopack` 4.3.5 and `laravel-echo` 2.6.4. Major versions (TypeScript 7, `@types/node` 26, Pest 5, PHPUnit 13) are deferred until after launch
- Not run yet: `make e2e`, Lighthouse, load test after the initial import

## Findings

### Must fix before launch — fixed

Each fix has a Pest test. 173 tests pass.

1. **Admin "delete company" skipped `CompanyRemover`.** Fixed: the Filament delete action now goes through `CompanyRemover`, so the subscription is cancelled and the images are removed.
2. **Released imported listings kept charging for Pro.** Fixed: account deletion cancels their subscription (`CompanyRemover::cancelSubscription`). It also drops the Stripe customer and payment method, so whoever claims the listing next doesn't see the previous owner's invoices.
3. **Foreign keys had no indexes.** Fixed: migration `2026_12_23_200000_index_foreign_keys` indexes every single-column foreign key. Messages get `(conversation_id, id)` and product images get `(product_id, position)`. Rollback and re-migrate were checked.
4. **Server-rendered pages shared one rate-limit bucket.** Fixed: public reads use the named limiter `public-read` (120 a minute per IP). The Next.js server sends `X-Frontend-Key` (`FRONTEND_API_KEY` in both apps), which lifts the limit. Taxonomy, plans, home, sitemaps and the company and product pages had no limit before and now use it too.
5. **The login throttle could be bypassed by forging the IP.** Fixed:
   - a second limit counts failures per email regardless of IP (20 per 15 minutes)
   - `POST /login` is limited to 30 a minute per IP
   - `deployment.md` explains when `TRUSTED_PROXIES=*` is safe
6. **DeepL costs.** Fixed:
   - Machine translations store a fingerprint of their source text (new `translation_sources` column), and `TranslateFields` skips translations that are up to date. "Translate everything", a re-subscription or a repeated job no longer pays twice
   - `/translate` is limited to 3 an hour
   - text edits share an `edit` budget of 60 a minute
   - products are capped at `plans.max_products` (200, abuse protection), and the plan's `products` limit is now enforced, which it wasn't before
7. **Stripe webhooks weren't idempotent.** Fixed: each event id is acted on once (cache, 4 days). If handling fails, the id is forgotten so that Stripe's retry is handled.

**Found while fixing (pre-existing):** every plain `throttle:max,minutes` shared one counter per user (or per IP for guests) across all routes, because Laravel's key doesn't include the route. Page-view beacons used up the password-reset and signup budget, and sending messages used up the budget for export and claims. Fixed by giving each throttle its own name (`throttle:5,1,export`), and covered by a test.

**Deploy:** set the same `FRONTEND_API_KEY` in the API and on Vercel, then run the two new migrations.

### Should fix — fixed

Each fix has a Pest test. 182 tests pass.

8. **Unlimited companies per user.** Fixed: a user can create a company only while they belong to fewer than `plans.max_companies_per_user` (10). Contact requests are also limited per person across all their companies (`plans.max_daily_requests_per_user`, 100 a day).
9. **Invitation resend spam.** Fixed: the same invitation can be emailed again only after 10 minutes (`TeamService::RESEND_AFTER_MINUTES`).
10. **Removal reported though nothing was removed.** Fixed: `Removals::approve` returns false for a listing claimed in the meantime. Nothing is decided or emailed, and the admin sees a warning.
11. **Orphaned attachment files.** Fixed: `CompanyRemover` deletes the attachment folders of the company's conversations.
12. **Jobs failing on deleted models.** Fixed: `#[DeleteWhenMissingModels]` on `TranslateFields` and every queued notification that carries a model.
13. **`after_commit`.** Fixed: `true` on every queue connection. Work dispatched in a rolled-back transaction is never queued.
14. **Two active threads per pair.** Fixed: a partial unique index on the normalized pair while a thread is pending or open. A simultaneous second request gets the usual "already in touch" answer.
15. **User in both companies.** Fixed: the API refuses a contact request to a company the user is also in, as the frontend already did.
16. **Claim search full scan.** Fixed: a `pg_trgm` GIN index on the names of unclaimed companies. With 200,000 rows the planner uses a bitmap index scan.
17. **Inbox badge loaded every thread.** Fixed: `Conversation::countsFor` counts in SQL.
18. **`/api/health` unthrottled.** Fixed: 60 a minute per IP.
19. **No integer cap on `position`.** Fixed in the first batch: `max:10000`.
20. **Admin user delete bypassed `AccountService`.** Fixed: the Filament delete action uses `AccountService::delete`, so sessions and invitations to the user's email go too.

**Deploy:** four new migrations in total (foreign-key indexes, `translation_sources`, one active thread per pair, trigram index). The trigram migration runs `CREATE EXTENSION IF NOT EXISTS pg_trgm`.

### Minor / notes

- `safeRedirect` allows `/\evil.com`. It is currently harmless because next-intl prefixes the locale, but it is worth hardening.
- When Reverb is configured but unreachable, the inbox neither updates live nor falls back to polling.
- The directory makes 4 Meilisearch calls per page (results plus 3 facet groups). Meilisearch multi-search would do it in one round trip.
- Imports can't clear a field: empty values are dropped, so the old value stays. Document this in `imports.md` or handle it.
- The admin form allows company names up to 255 characters, the API up to 120.
- Security headers (CSP, frame, referrer, HSTS) are not set in `next.config.ts`. This item belongs to the security check.

## Still to do in this part

- Test gaps: Pest for every endpoint and policy (plan.feature 402 on `/translate`, team role matrix, billing owner-only, suspended companies), and Playwright for contact and messaging, claiming, invitations, and checkout in Stripe test mode
- Line-by-line pass over the frontend components (the API client, guards, realtime and SSR data loading are reviewed)
- Performance: production build size, Lighthouse on mobile, API timings with a realistic import volume
- `make test`, `make lint` and `make e2e` on staging
