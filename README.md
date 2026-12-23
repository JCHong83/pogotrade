# Pogo Trade

B2B directory and contact platform connecting companies in Korea and Europe.
Concept and build plan: [docs/PogoTrade.md](docs/PogoTrade.md).

The directory is filled from public company data and is free to browse; companies claim
their imported profile to manage it. Importing and claiming: [docs/imports.md](docs/imports.md).

## Structure

- `frontend/` — Next.js 16 (TypeScript, Tailwind, next-intl)
- `backend/` — Laravel 13 JSON API (PHP 8.4, runs in Docker)
- `compose.yaml` — local services: backend, queue worker, Reverb (WebSockets), PostgreSQL, Redis, Meilisearch, Mailpit

## Requirements

- Docker with the Compose plugin (no local PHP needed)
- Node.js 24 and pnpm

## First run

```sh
make setup          # env file, composer install, app key, migrations, pnpm install
cd frontend && pnpm dev
```

- Frontend: http://localhost:3000 (redirects to the browser's language)
- API: http://localhost:8000/api/v1
- Mailpit (outgoing email): http://localhost:8025
- Meilisearch: http://localhost:7700
- Reverb (live messages): ws://localhost:8080. `frontend/.env.local` needs `NEXT_PUBLIC_REVERB_APP_KEY`
  equal to `REVERB_APP_KEY` in `backend/.env` (see `frontend/.env.example`)

After changing `backend/.env`, restart the long-running workers so they read it:
`docker compose restart queue reverb`.

## Billing (Stripe)

Subscriptions use Laravel Cashier; until `STRIPE_SECRET` and the two Pro price ids are set in
`backend/.env`, the pricing page shows Pro as "coming soon". To try checkout locally, use Stripe
test keys and forward webhooks with the Stripe CLI:
`stripe listen --forward-to localhost:8000/stripe/webhook` (put the printed secret in
`STRIPE_WEBHOOK_SECRET`). Plans and prices: `backend/config/plans.php`.

## Admin dashboard

The platform team's dashboard (Filament) is served by the API at
<http://localhost:8000/admin>; only platform admins with a verified email can sign in. It has
the claim and report review queues, companies (verify, suspend, reinstate), users, import runs
(`companies:import` records each run), subscriptions with estimated recurring revenue, platform
analytics and a read-only taxonomy overview. Staff-facing, so English only.
To make someone a platform admin, set their role in Users (or `role = 'platform_admin'` in the database).

Composer is told to ignore one advisory, `PKSA-fzw3-cjhk-3239` (openspout's spreadsheet readers),
because Filament 5 still requires openspout 4. The panel never reads uploaded spreadsheets; remove
the ignore in `backend/composer.json` once Filament allows openspout 5.16.1 or later.

## SEO and analytics

Set `NEXT_PUBLIC_SITE_URL` in `frontend/.env.local` to the public origin in production: canonical
URLs, `hreflang` links, sitemaps (`/sitemap.xml`) and sharing images are built from it.
Analytics use Plausible and stay off until `NEXT_PUBLIC_PLAUSIBLE_DOMAIN` is set (no cookies, so
no consent banner).

## Privacy and legal

Account settings (`/account`) let people download their data and delete their account.
Unclaimed listings have a "remove this listing" form; requests are reviewed in the admin
dashboard. Legal texts live in `frontend/content/legal/` (see its README): drafts until a
lawyer has reviewed them.

## Deployment and monitoring

See [docs/deployment.md](docs/deployment.md). Uptime monitors check `/api/health` (database,
cache, search, scheduler, queue); errors go to Sentry once `SENTRY_LARAVEL_DSN` and
`NEXT_PUBLIC_SENTRY_DSN` are set. Locally, `make up` also starts the scheduler.

## Development accounts

After `make artisan c="db:seed"` (password `password` for both):

- `admin@pogotrade.test`: platform admin
- `test@example.com`: regular member

Emails (verification, password reset, messages) land in Mailpit.

## Everyday commands

```sh
make up / make down
make check          # database, Redis, Meilisearch, queue → email (see Mailpit)
make reindex        # apply search settings and re-index all companies
make artisan c="migrate"
make composer c="require vendor/package"
make test           # Pest tests + frontend i18n/type checks
make e2e            # Playwright end-to-end tests (stack and frontend running)
make lint           # Pint, Larastan, ESLint, Prettier
```

## Languages

English (default), Korean, Italian, German, French, Spanish, Portuguese, Dutch, Polish.

- Frontend UI strings: `frontend/messages/<locale>.json`. `pnpm i18n:check` fails if any
  locale is missing a key from `en.json` (runs in CI).
- Backend: the API reads `Accept-Language` and answers (errors, validation, emails) in that
  language; translations in `backend/lang/`.
- The locale list lives in `frontend/src/i18n/routing.ts` and `backend/config/app.php`
  (`supported_locales`): keep them in sync.

## Company content translation

Companies write their profile and products in their own language; a queued job translates the
text into the other 8 languages. The driver is set by `TRANSLATION_DRIVER` in `backend/.env`:

- `fake` (development and tests): prefixes the text, e.g. `[DE] …`, with no external calls.
- `deepl`: real translations; also set `DEEPL_KEY` (free-plan keys end in `:fx`).
- `null`: turns machine translation off.

Translations a company corrects by hand are marked `edited` and never overwritten. Uploaded
images are stored as WebP variants on `MEDIA_DISK` (`public` locally; run
`make artisan c="storage:link"` once).
