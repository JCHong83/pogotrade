# Phase 11 — Security check against GDPR (and PIPA)

Status: **analysis done; P1 and P2 (G1–G16) fixed and tested, except the lawyer's parts of G12** (2026-12-24)

This is a technical review of the code and configuration. It is not legal advice: the items marked **(lawyer)** need the lawyer who reviews the legal pages.

## How it was checked

- **Code review** of the backend (models, controllers, jobs, notifications, config, migrations) and the frontend (API client, analytics, Sentry, i18n, legal pages), compared with the privacy policy draft (`frontend/content/legal/privacy.en.md`)
- **Live checks on the dev stack:** response headers and cookies of the API, the CORS default, and how Sentry's PHP SDK (4.40) handles request data with the current config
- **Already covered in the code check (`development-code-check.md`):** IDOR and authorization on every route, rate limits, login brute force
- **Not checked:** production infrastructure (it doesn't exist yet), the frontend's live response headers (taken from `next.config.ts`), and Vercel's and Laravel Cloud's own defaults

## What is already in good shape

- Analytics are cookieless (Plausible), off by default, and send no personal data in events
- Visitor counting stores a daily salted hash for one day only, with no cookie
- Frontend Sentry sends no user info, cookies, headers, bodies or query strings, and has no session replay
- Uploaded images are re-encoded to WebP, which strips EXIF data and GPS location
- Message attachments are only served through an authorized download, always as an attachment
- Contact details of unclaimed listings are revealed on click (against harvesting), rate limited
- Removal requests exist, and removed listings are suppressed on later imports
- Data export and account deletion are self-service. Deletion removes sessions, memberships, claims and invitations, keeps messages without the author, and cancels or releases companies
- Sign-in uses Sanctum sessions:
  - the session cookie is `httponly` and `samesite=lax`
  - CSRF protection is on
  - the session is regenerated on login and invalidated on logout
- Passwords use bcrypt with 12 rounds. Login and "forgot password" answer the same whether or not the account exists
- Email verification links are signed and expire
- Every API route and policy checks company membership and role (see the code check)

## Fixes

Priority:
- **P1** before launch, a legal or security risk
- **P2** before launch, should be done
- **P3** soon after launch

### P1 — before launch — fixed

Each fix has a test: 191 Pest tests and 26 Playwright tests pass. Playwright ran against a production build with analytics switched on.

- [x] **G1. Backend Sentry sent request bodies and SQL values.**
  - `config/sentry.php` sets `max_request_body_size => 'never'`.
  - `bootstrap/app.php` maps every `QueryException` to `App\Support\QueryFailed` (SQL with placeholders, SQLSTATE, connection) before it is logged or reported. The database's own DETAIL line, which can repeat values, is dropped too.
  - `PrivacyReportingTest` sends a real failing request through the exception handler and captures the Sentry event in `before_send`: there is no body, no email and no name, in the event or in the log. Both tests fail without the fix.
- [x] **G2. Private attachment storage.**
  - New `attachments` disk on its own S3 bucket (`ATTACHMENTS_BUCKET`), private and encrypted at rest (AES-256).
  - `/api/health` fails in production while attachments would land on the local disk or in the public media bucket.
  - `deployment.md` sets `MESSAGING_DISK=attachments` and says to block all public access on the bucket.
- [x] **G3. Sessions after a password reset — correction: this was already handled.**
  - Sanctum's `AuthenticateSession` (on through `statefulApi()`) signs out every other session on its next request once the password hash changes. My first probe was wrong: the test kept the signed-in user in memory.
  - `PasswordSessionTest` now proves it as a regression test.
  - The reset also deletes the user's session rows (IP address and browser), which had no use left.
- [x] **G4. Security headers.**
  - **API:** `SecurityHeaders` middleware sends `nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy: no-referrer`, `Permissions-Policy`, HSTS over HTTPS, and on `api/*` a no-script CSP (`default-src 'none'; sandbox`). It also drops `X-Powered-By`.
  - **Website:** `src/lib/security-headers.ts` builds the CSP from the services that are switched on (Plausible, Sentry ingest, Reverb `wss:`), plus `frame-ancestors 'none'`, `nosniff`, `X-Frame-Options`, `Referrer-Policy`, `Permissions-Policy` and HSTS. `poweredByHeader` is off.
  - Scripts and styles keep `'unsafe-inline'`: Next.js inlines its bootstrap scripts, and nonces would make every page dynamic.
  - `e2e/security-headers.spec.ts` checks the headers, and that key pages load with no CSP violation.
  - `deployment.md` asks for `expose_php = Off`.
- [x] **G5. Log retention.** The `daily` channel keeps 30 days by default. `deployment.md` sets `LOG_STACK=daily`, `LOG_DAILY_DAYS=30`, `LOG_LEVEL=warning`, Sentry's EU region and 30-day retention, and `zend.exception_ignore_args = On`.
- [x] **G6. Retention schedule.**
  - The periods live in `config/retention.php`.
  - `php artisan privacy:prune` (daily, `App\Privacy\Retention`):
    - blanks the requester of removal requests 12 months after the decision (company name, outcome and date stay)
    - removes claim messages 12 months after the decision
    - removes report details and resolutions 24 months after closing
    - deletes import error files after 30 days
    - deletes expired database sessions
  - Laravel's `auth:clear-resets` and `queue:prune-failed --hours=720` are also scheduled daily.
  - The privacy policy draft states these periods.
  - `personal_access_tokens` is still an unused table: drop it with G9.
- [x] **G7. Personal data in URLs.**
  - The password-reset link carries only the token; the form asks for the email, as its text already said.
  - Plausible runs in manual mode: page views and events are sent with the path plus `utm_*` tags only (`analyticsUrl()` in `src/lib/analytics.ts`), never the query string.
  - `e2e/analytics.spec.ts` opens a reset link with a token, and checks that the token never reaches Plausible while the campaign tag does.
  - A self-hosted Plausible must use its `script.manual.js`.

### P2 — before launch — fixed

204 Pest tests and 28 Playwright tests pass. Playwright ran against a production build with analytics on.

- [x] **G8. The data export is complete.**
  - It now holds sessions (IP address, browser, last activity), contact requests started, invitations sent, and removal requests sent from the user's address.
  - An `about` block gives what Art. 15(1) asks for: purposes, recipients, retention, source, rights and a link to the privacy policy.
- [x] **G9. Account deletion.**
  - Password-reset tokens for the address are now deleted with the account.
  - Failed jobs are pruned after 30 days (G6).
  - The privacy policy now says what remains for a while: backups (30 days, weekly ones 12 weeks), file versions (30 days), Stripe's payment records, and cached public pages (a few minutes, `cacheLife("minutes")`).
  - No revalidation hook: a few minutes of page cache is acceptable.
- [x] **G10. Change email and password** (Account settings, `AccountSecurityController`).
  - **Email:** needs the current password. The new address waits in `users.pending_email` and becomes the account's address only once the link sent to it is opened. This reuses the verification link, so the address never appears in a URL.
  - The old address gets a notice with the new one masked (`a***@new.example`). Reset tokens for the old address are deleted.
  - The change is refused if someone took the address meanwhile, and a pending change can be cancelled.
  - Instant claims rely on a verified email, and the new address counts as verified only once confirmed, so no extra checks are needed.
  - **Password:** needs the current one. It signs out other devices and deletes their session rows, and sends a notice.
  - **German and Dutch copy:** the new messages use the formal Sie/u, like the existing ones. The website's Dutch sign-in pages already used "je" before this work; that mix is unchanged.
- [x] **G11. Admin panel.**
  - **Second factor:** a code by email at every sign-in, required for all admins (Filament's built-in `EmailAuthentication`). An authenticator app would need two extra packages (`pragmarx/google2fa*`).
  - **Audit log:** `AdminAuditor` records every model the panel creates, changes or deletes: who, when, from which IP, which fields, and the new value of state fields only (no personal data copied). Shown under Operations → Audit log and kept 24 months.
  - **Optional IP limit:** set `ADMIN_ALLOWED_IPS`; other addresses get a 404.
- [~] **G12. Imported data.** Code done; the legal parts are still open.
  - **Done:**
    - Unclaimed imported profiles name their source (`config/imports.php`, linking to `source_url`) and link to the privacy policy ("Why is this company listed?").
    - Imports keep only business mailboxes (`info@`, `vertrieb@`, `biuro@` … in the launch languages). Other addresses are left out, and cleared if an earlier import stored one, unless the source sets `personal_emails` after assessment.
    - Removal requests must be confirmed from the requester's inbox (a link valid 7 days) before they reach the queue. Unconfirmed ones are deleted after 14 days.
  - **Open (lawyer):**
    - the legitimate interest assessment
    - a record per source: licence, terms, robots.txt, personal-data fields
    - whether names of individuals in descriptions need filtering
    - PIPA Art. 20(2) proactive notice
- [x] **G13. Signup reveals existing accounts: risk accepted, and limited.**
  - Hiding it fully isn't possible as the app works now. Even if signup answered the same either way, an attacker could sign up with a password of their own and then try to log in: that works only for a new address.
  - Closing that would mean signups don't sign in, and unverified accounts can't log in. That is a product decision.
  - Instead, signups are now limited to 10 a minute and 50 a day per IP, which makes checking lists of addresses slow.
  - Forgot-password doesn't reveal anything.
- [x] **G14. Password policy.**
  - At most 72 bytes, so bcrypt never cuts silently.
  - Known breached passwords are refused (`uncompromised()`, k-anonymity: only 5 hash characters leave the server; it fails open if the service is down).
  - The breach check is switched by `PASSWORD_BREACH_CHECK`, which is off in tests.
- [x] **G15. CORS.** `config/cors.php` allows only `FRONTEND_URL`. The browser reaches the API through the website's own proxy anyway.
- [x] **G16. Privacy policy matches the app** (`frontend/content/legal/privacy.en.md`, still a draft).
  - **New data categories:** team invitations, requests to us (removal, claim, report), sessions and rate limits, the admin log, language.
  - **Processors:** Redis/Reverb hosting, the private attachment bucket, Meilisearch, Stripe Tax, DeepL API Pro (no retention, texts can name people), Sentry EU, and Plausible without query strings.
  - **Retention:** messages are deleted with either company; the G6 and G9 periods.
  - **Cookies:** next-intl's `NEXT_LOCALE` cookie is off (`localeCookie: false`; every URL carries its language).
  - **Cookies, found while testing:** anonymous visitors got the session and CSRF cookies from the sign-in check on page load and from page-view counts. Now only `/sanctum/csrf-cookie` (before signing in or sending a form) starts a session (`NoCookiesForGuests`), and the view counts are sent without cookies or CSRF. A browser test checks that visitors get no cookies.
  - **Still to fill in:** the `[placeholders]` (operator, providers' names and regions).

### P3 — soon after launch

- [ ] **G17. Attachments:**
  - scan uploads for malware (ClamAV in the queue, or a scanning service) before the other company can download them
  - strip metadata (EXIF and GPS) from JPEG and PNG attachments, or say in the form that files are sent as they are
  - *Art. 32*
- [ ] **G18. Cookie and session hardening.** Name the session cookie `__Host-…`, possible because the cookie is set by the website's own origin with `path=/` and no domain. Set `SESSION_ENCRYPT=true`, so session rows in the database don't hold readable payloads. Consider a shorter idle lifetime for platform admins.
- [ ] **G19. Open-redirect hardening.** `safeRedirect` (`frontend/src/lib/api.ts`) lets `/\evil.com` through. It's harmless today because next-intl prefixes the locale, but it should reject backslashes.
- [ ] **G20. Backups and file versions.**
  - Decide and document how deleted personal data ages out of backups (30 days, 12 weeks) and S3 versions (30 days)
  - Restoring a backup must re-apply deletions made since: keep a list of deleted user and company ids, and re-run it after a restore
  - Encrypt the weekly `pg_dump` copies

## Not code: documents and organisation

- [ ] **Record of processing (Art. 30)**, from the table below, kept in `docs/` and matched with the privacy policy **(lawyer)**
- [ ] **Processor agreements (DPAs)** with: the hosting for the API and the website (Laravel Cloud or Forge's server host, Vercel), AWS (S3, SES if used), the email provider, Stripe, DeepL, Meilisearch Cloud (if used), Sentry, Plausible and the Redis host. Use EU regions wherever offered.
- [ ] **International transfers:**
  - Korea has an EU adequacy decision
  - US providers (Stripe, Vercel, Sentry if not EU, possibly the email provider) need the EU-US Data Privacy Framework or standard contractual clauses
  - fill in the PIPA overseas-transfer table in the privacy policy (recipient, country, data, purpose, retention) **(lawyer)**
- [ ] **Breach response plan** (`docs/security/breach-response.md`):
  - who detects, decides and communicates
  - an incident log
  - notification to the supervisory authority within 72 hours (Art. 33)
  - informing users when the risk is high (Art. 34)
  - PIPA: notify the people affected without delay, and report to the PIPC within the legal deadline when the thresholds apply **(lawyer)**
  - contact templates in English and Korean
- [ ] **Roles:**
  - a data protection contact
  - a DPO if required
  - an EU representative (Art. 27) if the operator isn't established in the EU
  - a Korean domestic agent (PIPA Art. 31-2) if the operator is foreign and meets the thresholds **(lawyer)**
- [ ] **Least privilege in production:**
  - the app's database user can't create roles, and migrations run with a separate user if the host allows it
  - the Meilisearch master key only on the API server
  - access to `/admin`, servers and storage reviewed and listed
  - production secrets only in the hosts' environment settings (checked: no `.env` files are in git)
- [ ] **Handling requests by email:** a short procedure for requests that arrive by email (identify the person, one-month deadline, log the request). For people without an account: removal requests, invitees, data in imported listings.

## Record of processing (draft, as the code works today)

| Processing | Personal data | People | Purpose / legal basis | Stored in | Retention today → proposed |
|---|---|---|---|---|---|
| Accounts | name, email, password hash, language, platform role, sign-up and verification dates | users | providing the service / contract | PostgreSQL `users` | until deletion |
| Sessions, sign-in | session id, IP address, browser, last activity | users | security, staying signed in / contract, legitimate interest | `sessions`, Redis (rate limits) | 2 h idle + garbage collection; minutes |
| Company profiles | business contact details (may name people), texts, logo | company teams, people named | directory / contract, legitimate interest | `companies`, `products`, S3 (public) | until the company is deleted |
| Imported listings | company data, sometimes emails, phones or names of people | businesses, sole traders, staff | public directory / legitimate interest (Art. 14 notice) | `companies` | until claimed or removed; suppression list forever (business data only) |
| Team | membership, role, invitee email, inviter | users, invitees | team management / contract | `company_user`, `company_invitations` | membership: until removed; invitations: expiry + 30 days |
| Claims | claimant, message, decision | users | verifying ownership / legitimate interest | `company_claims` | forever → 12 months after the decision (G6) |
| Messaging | subject, messages, attachments, sender name, read markers | users, people named in messages | communication between companies / contract | `conversations`, `messages`, attachment disk | until either company is deleted |
| Reports | reason, details, reporter, resolution | users | preventing abuse / legitimate interest | `reports` | forever → 24 months after closing (G6) |
| Removal requests | name, email, relationship, reason, language | anyone, often without an account | objection, erasure / legal obligation (Art. 17, 21) | `removal_requests` | forever → 12 months after the decision (G6) |
| Billing | billing contact email, card brand and last 4 digits, invoices at Stripe | company owners | subscriptions / contract, tax law | `companies`, Stripe | until the company is deleted; Stripe: tax retention |
| Visitor counting | daily salted hash of IP + browser (cache only) | visitors | profile statistics / legitimate interest | Redis | until the end of the day |
| Analytics | page URL, referrer, country (no cookies) | visitors | product statistics / legitimate interest | Plausible | Plausible's retention (configure) |
| Error monitoring | stack traces; today also request bodies and SQL values (G1) | users, visitors | security, reliability / legitimate interest | Sentry | Sentry default 90 days → 30 days |
| Logs | request errors, SQL values in exceptions | users | security / legitimate interest | `storage/logs` or the platform | forever → 30 days (G5) |
| Emails | address, language, notification content | users, invitees, removal requesters | notifications / contract | email provider | the provider's log retention (configure) |
| Failed jobs | serialized notifications (names, emails) | users | operations / legitimate interest | `failed_jobs` | forever → 30 days (G6) |
| Password resets | email, token hash | users | account recovery / contract | `password_reset_tokens` | forever → expiry (G6) |
| Machine translation | company texts | people named in texts | Pro feature / contract | DeepL (not kept by DeepL API Pro) | none at DeepL |
