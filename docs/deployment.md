# Deployment

Production runs as two apps:

- **API** (`backend/`, Laravel): Laravel Cloud, or Forge on a server of your own. Also serves the admin dashboard at `/admin` and the Stripe webhook.
- **Website** (`frontend/`, Next.js): Vercel.

The browser only talks to the website. Next.js forwards `/api/*` and `/sanctum/*` to the API, so the sign-in cookies belong to the website's own domain and CORS isn't needed. Example domains below: `sogdan.com` (website) and `api.sogdan.com` (API).

## Services the API needs

| Service | Purpose | Production choice |
|---|---|---|
| PostgreSQL 17 | all data | managed database with daily backups and point-in-time recovery |
| Redis | cache, queue, rate limits | managed Redis (data can be lost without harm) |
| Meilisearch | directory search | Meilisearch Cloud, or self-hosted; rebuilt from the database with `php artisan scout:import` |
| S3-compatible storage | logos and product images (public bucket); message attachments (separate private bucket, encrypted) | AWS S3 in an EU region, versioning on with old versions expiring after 30 days |
| Email (SMTP or API) | verification, messages, billing | Postmark, Amazon SES or similar; SPF, DKIM and DMARC set up for the sending domain |
| Reverb | live inbox updates | `php artisan reverb:start` as a daemon (Laravel Cloud: WebSockets add-on) |
| Stripe | Pro subscriptions | see `backend/.env.example` |
| DeepL | machine translation (Pro) | DeepL API Pro key (texts deleted after translation, as the privacy policy says) |
| Anthropic | AI search (Pro) | Claude Console organization and API key; see Go-live steps 4 |
| Sentry | error monitoring | one project for the API, one for the website |

## API: environment

Start from `backend/.env.example`. Production values to change:

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://api.sogdan.com
FRONTEND_URL=https://sogdan.com

SANCTUM_STATEFUL_DOMAINS=sogdan.com,www.sogdan.com
SESSION_DOMAIN=null          # cookies stay on the domain that set them
SESSION_SECURE_COOKIE=true

TRUSTED_PROXIES=*            # "*" only if the API is reachable solely through the load balancer, else its IPs:
                             # a trusted X-Forwarded-For decides the IP behind every rate limit (config/trustedproxy.php)
FRONTEND_API_KEY=…           # `openssl rand -hex 32`; same value on Vercel (server-rendered pages skip the per-IP limit)

FILESYSTEM_DISK=s3           # plus AWS_* (bucket, region, AWS_URL for public files)
MEDIA_DISK=s3                # logos and product images: the public bucket
MESSAGING_DISK=attachments   # message attachments: a second, private bucket (never AWS_BUCKET)
ATTACHMENTS_BUCKET=…         # block all public access; /api/health fails until this is set

LOG_STACK=daily              # or the platform's log drain; either way keep logs 30 days
LOG_DAILY_DAYS=30            # what the privacy policy promises
LOG_LEVEL=warning

ADMIN_ALLOWED_IPS=           # optional: office/VPN ranges for /admin
PASSWORD_BREACH_CHECK=true   # default; new passwords are checked against Have I Been Pwned (k-anonymity)
MEILISEARCH_HOST=…  MEILISEARCH_KEY=…   # a search key with the rights Scout needs
MAIL_MAILER=…  MAIL_FROM_ADDRESS=hello@sogdan.com
REVERB_HOST=ws.sogdan.com  REVERB_PORT=443  REVERB_SCHEME=https
STRIPE_KEY=…  STRIPE_SECRET=…  STRIPE_WEBHOOK_SECRET=…  STRIPE_PRICE_PRO_MONTHLY=…  STRIPE_PRICE_PRO_YEARLY=…
TRANSLATION_DRIVER=deepl  DEEPL_KEY=…
AI_SEARCH_DRIVER=claude  ANTHROPIC_API_KEY=…  AI_SEARCH_MODEL=claude-haiku-5-5
SENTRY_LARAVEL_DSN=…  SENTRY_TRACES_SAMPLE_RATE=0.1   # EU region (*.ingest.de.sentry.io); set data retention to 30 days
```

PHP settings: `expose_php = Off`, and keep `zend.exception_ignore_args = On` (the production default), so stack traces in logs don't carry function arguments.

## API: processes

| Process | Command | Notes |
|---|---|---|
| Web | PHP-FPM / Octane | document root `public/` |
| Queue worker | `php artisan queue:work --tries=3 --max-time=3600` | at least one; restart on every deploy (`php artisan queue:restart`) |
| Scheduler | `* * * * * php artisan schedule:run` | heartbeats for `/api/health`, cleanup |
| WebSockets | `php artisan reverb:start` | behind TLS on port 443 |

## API: deploy script

```sh
composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan optimize            # config, routes, views, events
php artisan filament:optimize   # admin panel components and icons
php artisan scout:sync-index-settings
php artisan queue:restart
php artisan reverb:restart
```

After the first deploy: `php artisan scout:import "App\Models\Company"`, then make your account a platform admin (Admin → Users, or `role = 'platform_admin'` in the database).

The admin panel asks every admin for a code sent by email at each sign-in; an admin's first sign-in sets it up. To also limit it to your office or VPN, set `ADMIN_ALLOWED_IPS` (IPs or CIDR ranges, comma separated): other addresses get a 404. Everything admins change is recorded under Operations → Audit log, kept 24 months.

## Website (Vercel)

- Root directory: `frontend`. Framework: Next.js. Install: `pnpm install`.
- Environment variables (production and preview):

```dotenv
BACKEND_URL=https://api.sogdan.com
FRONTEND_API_KEY=…           # same value as the API's; server-only, never NEXT_PUBLIC_
NEXT_PUBLIC_SITE_URL=https://sogdan.com
NEXT_PUBLIC_REVERB_APP_KEY=…  NEXT_PUBLIC_REVERB_HOST=ws.sogdan.com  NEXT_PUBLIC_REVERB_PORT=443  NEXT_PUBLIC_REVERB_SCHEME=https
NEXT_PUBLIC_PLAUSIBLE_DOMAIN=sogdan.com
NEXT_PUBLIC_SENTRY_DSN=…  SENTRY_AUTH_TOKEN=…  SENTRY_ORG=…  SENTRY_PROJECT=…
```

- Preview deployments must not be indexed: set `NEXT_PUBLIC_SITE_URL` to the production origin only for production, and add the `X-Robots-Tag: noindex` header on preview domains (Vercel: Deployment Protection, or a header rule).

## Monitoring

- **Uptime:** check `https://api.sogdan.com/api/health` every minute; it answers 503 naming the failing part (database, cache, search, scheduler, queue). Also check `https://sogdan.com/en` so the website itself is covered. Any uptime service works (Better Stack, UptimeRobot, Oh Dear…).
- **Errors:** Sentry, with alerts for new issues. Both apps send no personal data: no user details, cookies, headers or request bodies.
- **Stripe:** watch webhook failures in the Stripe dashboard.

## Backups

| What | How | Keep |
|---|---|---|
| Database | the provider's daily snapshots plus point-in-time recovery; a weekly `pg_dump` copied to separate storage in another region | 30 days / 12 weeks |
| Files (S3) | bucket versioning, and replication to a second EU region | 30 days of old versions |
| Search index | not backed up: rebuilt from the database (`make reindex`) | — |
| Redis | not backed up: cache and queue only | — |

Restore the database into a staging environment once before launch, and after that every quarter, to make sure the backups work.

## Go-live steps

In order, staging before production. Sections above give the details.

### 1. Business basics

- [ ] The operating company chosen: its legal name, address, registration number and VAT ID go into the legal texts, and the Stripe and Anthropic accounts are opened under it
- [ ] Domain registered, with mailboxes for general contact, privacy requests, reports of illegal content and the DSA single point of contact

### 2. Legal texts (`frontend/content/legal/`)

- [ ] Placeholders in [square brackets] filled in: company details, dates, governing law and court, the Korean privacy officer, hosting providers and regions, the EU supervisory authority
- [ ] Reviewed by a lawyer, then `<!-- draft -->` removed. Open points for the review:
  - the legal basis for transfers to Singapore, Hong Kong, the Philippines and Thailand (section 5 is still blank), and those countries' own laws (Japan's APPI, Thailand's PDPA, the Philippines' Data Privacy Act)
  - whether unclaimed profiles from business registers show street addresses (many Singapore companies are registered at home addresses; hiding them for register imports is the cautious choice)
  - Anthropic's retention for AI search, once step 4 settles it
- [ ] Professional translations added
- [ ] Data processing agreements accepted with every provider the privacy policy lists

### 3. Hosting and services (EU regions)

- [ ] API: Laravel Cloud (or Forge) with managed PostgreSQL 17, Redis, the WebSockets add-on (Reverb), a queue worker and the scheduler
- [ ] Website: Vercel, root directory `frontend`
- [ ] Meilisearch Cloud
- [ ] S3: a public bucket for media and a private, encrypted one for attachments
- [ ] Email provider, with SPF, DKIM and DMARC on the sending domain
- [ ] Sentry (two projects, EU region, 30-day retention); Plausible if wanted

### 4. API keys

- [ ] **DeepL:** API Pro plan; `TRANSLATION_DRIVER=deepl`, `DEEPL_KEY`
- [ ] **Anthropic:** a Claude Console organization under the operating company, with billing and a monthly spend limit. An API key from a workspace kept for production, stored only in the platform's environment settings; `AI_SEARCH_DRIVER=claude`, `ANTHROPIC_API_KEY`, `AI_SEARCH_MODEL=claude-haiku-5-5`
- [ ] **Anthropic retention:** zero data retention is not a setting; ask Anthropic for it (Haiku 5.5 works under it). Until it is approved the standard retention applies, and the privacy policy must say so (placeholder in section 5)

An AI search with Haiku 5.5 costs a small fraction of a cent (estimate: about 2,000 input and 300 output tokens), so a company using its 300 monthly searches costs about €0.10.

### 5. Stripe

- [ ] Account activated for live payments (business verification)
- [ ] Product "Pro" with two EUR prices: €29 a month and €290 a year (as in terms 6.1)
- [ ] Stripe Tax left off: under the regime forfettario no VAT is charged (terms 6.2, pricing page). Checkout still collects customers' VAT IDs for the invoices. Revisit with the accountant before revenue nears €100,000 a year
- [ ] Customer portal set up: payment method, plan switch, cancellation, invoices
- [ ] Webhook to `https://api.sogdan.com/stripe/webhook` with `customer.subscription.*`, `customer.updated`, `customer.deleted`, `invoice.payment_action_required`, `invoice.payment_succeeded`, `invoice.payment_failed`
- [ ] `STRIPE_KEY`, `STRIPE_SECRET`, `STRIPE_WEBHOOK_SECRET`, `STRIPE_PRICE_PRO_MONTHLY`, `STRIPE_PRICE_PRO_YEARLY`: test mode on staging, live mode only in production

### 6. Deploy to staging

- [ ] Environment filled in for both apps (see above); easy to miss: `APP_ENV=production`, `APP_DEBUG=false`, the same `FRONTEND_API_KEY` on both, `ATTACHMENTS_BUCKET`, `LOG_DAILY_DAYS=30`
- [ ] Deploy script run; `/api/health` answers 200
- [ ] Directory imported. The import files are not in git (`backend/storage/app/private/imports/`, see `docs/imports.md`): copy them to the server and run `php artisan companies:import <file> --source=<key>`, Wikidata first, because the register imports match existing companies by website:

  | Files | `--source` |
  |---|---|
  | `wikidata-companies.jsonl`, `it-furniture-wikidata.jsonl`, `jp-wikidata.jsonl`, `sg-wikidata.jsonl`, `hk-wikidata.jsonl`, `th-wikidata.jsonl`, `ph-wikidata.jsonl` | `wikidata` |
  | `fr-sirene.jsonl` | `sirene` |
  | `no-brreg.jsonl` | `brreg` |
  | `fi-prh.jsonl` | `prh` |
  | `sg-acra.jsonl` | `acra` |

  Then `php artisan scout:import "App\Models\Company"`, and spot-check profiles from each source. The local sample companies and test accounts are not carried over.
- [ ] Your account made a platform admin

### 7. Test on staging

- [ ] Sign-up and verification email, password reset
- [ ] Claiming a company, by domain email and with documents
- [ ] Upgrade with a Stripe test card, cancel in the portal; the webhook deliveries succeed in Stripe
- [ ] AI search with the real Anthropic key (its first live call), and DeepL translation
- [ ] Chat: live updates, attachments, the translator
- [ ] Admin panel, including its emailed sign-in code
- [ ] `make e2e` passing against staging (`E2E_BASE_URL=https://staging… E2E_MAILPIT_URL=…`, with a mail catcher on staging)

### 8. Monitoring and backups

- [ ] Uptime checks and alerts active
- [ ] A test error from each app seen in Sentry
- [ ] A database backup restored once

### 9. Launch

- [ ] Production set up like staging, with the live Stripe keys
- [ ] DNS: the website domain to Vercel, the API domain to the API platform
- [ ] `https://sogdan.com/sitemap.xml` submitted to Google Search Console
- [ ] Sentry and Stripe webhook failures watched during the first days
