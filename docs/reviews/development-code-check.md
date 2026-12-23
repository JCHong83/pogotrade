# Phase 11 — Development code check

Status: **first pass done; must-fix items 1–7 fixed and tested** (2026-12-23)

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

### Should fix

8. **Unlimited companies per user.** The spam limit (20 requests a day) applies per company, and `POST /manage/companies` only has `throttle:10,1`, so one account can create companies to multiply its quota. Fix: cap companies per user, or count requests per user too.
9. **Invitation resend can be used to send spam.** Re-inviting the same address resends the email each time (20 a minute). The company name in the email is user-controlled, so this works as a spam relay. Fix: a resend cooldown per invitation.
10. **A removal is reported even when nothing was removed.** `Removals::approve` emails "removed" even if the company was claimed in the meantime and so not deleted. Fix: reject or report that case.
11. **Attachment files are orphaned.** Deleting a company, which cascades to its conversations and messages, leaves the `conversations/{id}` files on the private disk. This is also a GDPR erasure item.
12. **Queued jobs and notifications fail when their model is gone.** `TranslateFields` and the notifications serialize models, so a deleted company or conversation throws `ModelNotFoundException` and fills `failed_jobs`. The job's "deleted meanwhile" check never runs. Fix: `$deleteWhenMissingModels = true`.
13. **`after_commit` is false on every queue connection.** `Removals::approve` and `ClaimService::approve` notify from inside or around transactions. Fix: set `after_commit => true` to rule out jobs running before the commit.
14. **Two active threads between the same pair are possible.** Two concurrent contact requests can both pass `Conversation::activeBetween`. Fix: a partial unique index on the pair while the thread is pending or open (normalized least/greatest), or a lock.
15. **A user in both companies of a thread can't answer as the recipient.** `Conversation::sideOf` always returns the initiator, so such a user can open a request from A to B but never accept it as B.
16. **Claim search is a full table scan.** `ClaimController::search` uses `name ilike '%q%'`, which scans every company once the directory is imported. Fix: use Meilisearch (filter `claimed = false`) or a `pg_trgm` index.
17. **The inbox badge reloads every open thread.** `Conversation::countsFor` loads every open thread of every company of the user on each poll (every 30 s without Reverb). Fix: count in SQL.
18. **`/api/health` is public and unthrottled**, and it calls Meilisearch over HTTP on every request. Fix: add a throttle.
19. **No integer caps.** `products.position` has no `max` (`ProductController::update`), so values above 2³¹ give a 500.
20. **The admin user delete bypasses `AccountService`.** `Filament/Users/Pages/EditUser.php` leaves sessions and pending invitations to the user's email behind.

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
