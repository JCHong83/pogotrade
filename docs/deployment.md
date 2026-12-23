# Deployment

Production runs as two apps:

- **API** (`backend/`, Laravel): Laravel Cloud, or Forge on a server of your own. Also serves the admin dashboard at `/admin` and the Stripe webhook.
- **Website** (`frontend/`, Next.js): Vercel.

The browser only talks to the website. Next.js forwards `/api/*` and `/sanctum/*` to the API, so the sign-in cookies belong to the website's own domain and CORS isn't needed. Example domains below: `pogotrade.com` (website) and `api.pogotrade.com` (API).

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
| DeepL | machine translation (Pro) | DeepL API key |
| Sentry | error monitoring | one project for the API, one for the website |

## API: environment

Start from `backend/.env.example`. Production values to change:

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://api.pogotrade.com
FRONTEND_URL=https://pogotrade.com

SANCTUM_STATEFUL_DOMAINS=pogotrade.com,www.pogotrade.com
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
MAIL_MAILER=…  MAIL_FROM_ADDRESS=hello@pogotrade.com
REVERB_HOST=ws.pogotrade.com  REVERB_PORT=443  REVERB_SCHEME=https
STRIPE_KEY=…  STRIPE_SECRET=…  STRIPE_WEBHOOK_SECRET=…  STRIPE_PRICE_PRO_MONTHLY=…  STRIPE_PRICE_PRO_YEARLY=…
DEEPL_KEY=…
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
BACKEND_URL=https://api.pogotrade.com
FRONTEND_API_KEY=…           # same value as the API's; server-only, never NEXT_PUBLIC_
NEXT_PUBLIC_SITE_URL=https://pogotrade.com
NEXT_PUBLIC_REVERB_APP_KEY=…  NEXT_PUBLIC_REVERB_HOST=ws.pogotrade.com  NEXT_PUBLIC_REVERB_PORT=443  NEXT_PUBLIC_REVERB_SCHEME=https
NEXT_PUBLIC_PLAUSIBLE_DOMAIN=pogotrade.com
NEXT_PUBLIC_SENTRY_DSN=…  SENTRY_AUTH_TOKEN=…  SENTRY_ORG=…  SENTRY_PROJECT=…
```

- Preview deployments must not be indexed: set `NEXT_PUBLIC_SITE_URL` to the production origin only for production, and add the `X-Robots-Tag: noindex` header on preview domains (Vercel: Deployment Protection, or a header rule).

## Monitoring

- **Uptime:** check `https://api.pogotrade.com/api/health` every minute; it answers 503 naming the failing part (database, cache, search, scheduler, queue). Also check `https://pogotrade.com/en` so the website itself is covered. Any uptime service works (Better Stack, UptimeRobot, Oh Dear…).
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

## Before launch

- [ ] Legal texts reviewed by a lawyer, placeholders filled in, `<!-- draft -->` removed (`frontend/content/legal/`), and professional translations added
- [ ] Data processing agreements with each processor listed in the privacy policy
- [ ] Initial directory imported (`php artisan companies:import`) and spot-checked
- [ ] Stripe live mode: products, prices, tax registrations, webhook
- [ ] Sentry DSNs set, a test error from each app seen in Sentry
- [ ] Uptime checks and alerts active
- [ ] A database backup restored once
- [ ] `make e2e` passing against staging (`E2E_BASE_URL=https://staging… E2E_MAILPIT_URL=…`, with a mail catcher on staging)
