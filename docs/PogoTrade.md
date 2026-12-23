# Pogo Trade

Pogo Trade is a web app for companies in Korea and Europe that need to gain visibility and contact potential customer and partners. The mission is to offer visibility to all companies, small and big, ease of lead search through a clean database, lower cold outreach barries through ease of communication.

### Concept (updated December 2026)

- **A large directory from day one.** Publicly available company data is collected and imported, so every country and sector has a deep list of companies before any company signs up.
- **The directory is public and free:** browsing company profiles, search and filters need no account and no subscription.
- **Companies claim their profile.** When a company signs up, it finds the profile already built from public data, takes it over and continues from there (corrects the details, adds its products). Claiming and maintaining a profile is free.
- **Subscriptions are for advanced features**, chosen when a company needs them: automatic translation of the profile into all languages, AI search, AI real-time translated chat, and others to be defined.

### Structure

The platform is structured like this:

- Landing page

- Companies list page with search and filtering functionality

- Company page > Products page > Contact page

- Claim page (take over an imported company profile)

- Company editing page

- Company dashboard

- Admin Dashboard

- Login/Signup page

- Pricing and Subscription page

### Tech Stack

The tech stack is:

- Next JS - TypeScript

- Custom Backend

## Build Plan

### Architecture Overview

```
┌──────────────────────────┐        REST / JSON         ┌──────────────────────────────┐
│  Frontend — Next.js (TS) │  ───────────────────────▶  │  Backend — Laravel (API)     │
│  - SSR/SSG public pages  │  ◀───────────────────────  │  - Sanctum auth              │
│  - App pages (dashboard) │      WebSocket (Reverb)    │  - Cashier (subscriptions)   │
│  - i18n: 9 locales       │                            │  - Scout (search)            │
└──────────────────────────┘                            │  - Queues / Mail / Notifs    │
                                                        │  - Filament (admin panel)    │
                                                        └──────────────┬───────────────┘
                                                                       │
                     ┌──────────────┬──────────────┬───────────────────┼──────────────┐
                     ▼              ▼              ▼                   ▼              ▼
                PostgreSQL       Redis        Meilisearch        S3 storage     Payment provider
               (main data)   (cache/queues)  (company search)  (logos, images)   (Stripe)       
```

- **Frontend:** Next.js App Router, TypeScript, Tailwind, `next-intl` for localized routing (`/en`, `/ko`, `/it`, `/de`, `/fr`, `/es`, `/pt`, `/nl`, `/pl`).
- **Backend:** Laravel as a pure JSON API (no Blade views except the admin panel).
- **Translation:** DeepL API (supports all 9 languages) for machine-translating company content.
- **Types:** generate TypeScript types from the API (OpenAPI spec via Scribe or Scramble) so frontend and backend stay in sync.

### Core Data Model

- **User** — name, email, password, locale, role (`member`, `company_admin`, `platform_admin`)
- **Company** — name, slug, country (KR / EU country), industry, size, description, logo, website, verified flag, visibility status, source locale
  - Translatable fields (tagline, description, product texts) stored per locale as JSON columns (`spatie/laravel-translatable`), each marked as *original*, *machine-translated* or *edited by company*. Company names are not translated.
  - Origin: *registered* (created by its team) or *imported* (public sources: import source + external id, source URL, import date); `claimed_at` once a team owns it; normalized website domain and registration number for matching duplicates
- **CompanyClaim** — a user's request to take over an imported profile: instant (verified email on the company's domain) or reviewed by the team
- **CompanyMember** — user ↔ company, role within company
- **Product** — company, name, description, category, images, tags
- **Category / Industry / Tag** — taxonomy used for filtering
- **Conversation / Message** — company-to-company contact threads
- **ContactRequest** — first-contact message from the Contact page (before a thread is accepted)
- **Subscription / Plan** — tier, limits (e.g. contacts per month, products listed, featured placement)
- **ProfileView / Event** — analytics for the company dashboard

---

### Phase 0 — Foundations (Week 1)

- [ ] Legal check of collecting and publishing public company data in Korea (PIPA) and the EU (GDPR): business data is fine, but contact details of named people or sole traders are personal data (lawful basis, Art. 14 notice, removal requests). Respect sites' terms and robots.txt.
- [ ] List of data sources per country (business registries, chambers of commerce, trade-fair exhibitor lists, association directories) and their licences
- [x] Decide which features are paid (directory, profiles and claiming stay free; see Phase 7)
- [ ] Finalize scope of MVP vs. later features
- [ ] Confirm Stripe account setup (EU entity, card payments from KR and EU customers)
- [ ] Lock launch languages: English (default/fallback), Korean, Italian, German, French, Spanish, Portuguese, Dutch, Polish
- [ ] Glossary of key terms (industries, categories, UI wording) to keep translations consistent
- [ ] Wireframes for all pages listed in *Structure*
- [x] Define subscription tiers and what each unlocks (Free and Pro, see Phase 7)

### Phase 1 — Project Setup (Week 1–2)

- [x] Monorepo: `/frontend` (Next.js) and `/backend` (Laravel)
- [x] Docker Compose for local dev: PostgreSQL, Redis, Meilisearch, Mailpit
- [x] Linting / formatting: ESLint + Prettier (FE), Pint + Larastan (BE)
- [x] CI pipeline: lint, type-check, tests on every PR
- [ ] Environments: local, staging, production
- [x] i18n scaffolding in Next.js: locale routing, language switcher, browser-language detection
- [ ] Translation workflow for UI strings: JSON message files per locale, managed in a translation tool (e.g. Crowdin / Tolgee / Lokalise), CI check for missing keys
- [x] Backend localization: API errors, validation messages and emails in all 9 languages
- [ ] Locale-aware formatting: dates, numbers, currency (EUR / KRW)
- [x] Fonts: Inter (Latin + Latin-extended for Polish/Portuguese) and Noto Sans KR
- [ ] Layout tested with long German strings (once real pages exist)

### Phase 2 — Authentication & Accounts (Week 2–3)

- [x] **Login / Signup page** (mobile-first, all 9 languages)
  - [x] Email + password signup, email verification (link works on any device)
  - [x] Password reset
  - [ ] Optional: Google / Kakao / Naver login (Laravel Socialite)
- [x] Sanctum SPA auth (cookie-based); the browser reaches the API through Next.js rewrites (same origin, no CORS)
- [x] Platform roles (`member`, `platform_admin`) and `access-admin` gate; company roles come with companies in Phase 3
- [x] Emails sent in the user's language; language switch saved to the account
- [x] Onboarding flow: after signup → verify email → onboarding screen with "create company", "find your company" and invitations to join a company

### Phase 3 — Companies & Products (Week 3–5)

- [x] Migrations + models for Company, Product, ProductImage, company members (owner / admin / member); taxonomy (19 sectors, KR + EU/EEA countries) in config, labels in 9 languages
- [x] CRUD API endpoints with authorization policies (`/api/v1/manage/...`, public `/api/v1/companies/{slug}`)
- [x] Image upload (logo, product images) with resizing to WebP variants, capped at 8 MB and 6000 px; stored on the `MEDIA_DISK` (local `public` in dev; S3 driver installed, bucket + `AWS_*` values to set at deployment)
- [x] URL slugs work for Korean names: Hangul is romanized (`삼성전자` → `samseongjeonja`) and legal-form markers like `(주)` are dropped
- [x] **Company editing page** (mobile-first)
  - [x] Multi-section form: profile, description, contact info, products
  - [x] Company writes in its own language → auto-translated to the other 8 via DeepL (queued job; `fake` driver in dev, set `TRANSLATION_DRIVER=deepl` + `DEEPL_KEY`; edits saved while a translation runs are never overwritten)
  - [x] Per-language tab to review / correct translations; corrected translations are never overwritten, clearing one hands it back to machine translation
  - [ ] Live preview of the public company page (for now: the published page itself)
- [x] **Company page** (public, server-rendered and cached, hreflang alternates, "automatically translated" notes; contact details stay private)
- [x] **Products page** (list on the company page + product detail with swipeable gallery)

### Phase 3b — Company Data Import & Claiming

- [x] Data model: company origin (registered / imported), import source + external id, source URL, claimed date, website domain, registration number; claim requests
- [x] Import command `companies:import` (JSON Lines, see [imports.md](imports.md)): validates every record, matches re-imports by source id then by website domain, never changes claimed companies, dry-run mode, error report; machine translation optional (`--translate`) because of DeepL cost at scale
- [x] Imported profiles are public at once; the public page shows "Is this your company?" with a link to claim it
- [x] **Claim page**: instant claim with a verified email on the company's own domain (free-mail and social/hosting domains excluded), otherwise a request reviewed by the team (`claims:review` until the admin dashboard); claimant emailed in their language; other open requests declined once claimed
- [x] Onboarding: "Find your company" search before "Create company"; creating a company with the website of an unclaimed listing points to claiming it instead
- [ ] Scraping / collection pipeline per source (separate from this app; outputs the JSON Lines format)
- [ ] Logos for imported companies (download from the source or the website favicon / Open Graph image)
- [x] Removal requests: a public "remove this listing" form on unclaimed profiles (no account needed); the team reviews them in the admin dashboard, the requester is emailed in their language, and a removed listing is suppressed so later imports (same source id or website) don't bring it back (GDPR / PIPA)
- [ ] Invite unclaimed companies to claim their profile (email outreach, with opt-out)

### Phase 4 — Directory, Search & Filtering (Week 5–6) — public and free, no account needed

- [x] Index companies in Meilisearch via Laravel Scout: one document per published company, with its texts in every language and its products' names and categories; re-indexed on edits, product changes, translations and claims; bulk-indexed per batch on import (`make reindex` rebuilds everything)
- [x] Ranking: relevance first, then profile completeness (claimed, description, logo, products…), so claimed and fuller profiles come first
- [x] **Companies list page** (`/companies`, server-rendered, mobile-first: collapsible filters on phones, sidebar on desktop)
  - [x] Full-text search in all 9 languages (localized fields per document, language-aware tokenizing incl. Korean), typo-tolerant
  - [x] Taxonomy translated, so filters display in the user's language
  - [x] Filters: country, sector (matches a company's own sector or its products' categories), company size, verified; counts per option
  - [x] Sorting (best match / recommended, name, newest), pagination, URL-synced filter state
- [x] Indexable directory views per country and sector (`/companies?country=DE&sector=electronics` gets its own title, canonical URL and hreflang; other searches are `noindex`). They are listed in the per-locale sitemaps (Phase 9)
- [ ] Cross-language matching (an Italian-only profile isn't found by a German search): comes with the paid features below, automatic profile translation and AI search
- [ ] Featured / promoted companies slot (tied to subscription, later)

### Phase 5 — Contact & Communication (Week 6–8)

- [x] **Unclaimed companies**: the public profile shows the address, email and phone found on their public website (email and phone revealed on click, so crawlers can't harvest them). That is the only way to reach them for now
- [x] **Claimed companies** choose whether their email and phone appear on the public profile; everyone can message them on the platform
- [x] **Contact page**: structured first-contact form (purpose, subject, message, up to 5 attachments of 10 MB, stored privately and downloadable only by the two companies). The sender writes as one of its companies, which must be published
- [x] Contact request inbox: owners and admins accept or decline; the sender is emailed either way
- [x] Conversations between the two companies after acceptance; one active thread per pair of companies
- [x] Real-time inbox via Laravel Reverb (private channel per company, header badge with unread and requests); falls back to refreshing every 30 seconds
- [x] Email notifications (queued, in each recipient's language): new request, answer, new message (one email per unread streak, not per message)
- [x] Spam & abuse protection: rate limits, 20 new requests per company per day (per plan in `config/plans.php`), report button (reporting a request also declines it; reports go to the admin moderation queue)
- [x] Inbox for team members other than the owner: everyone on the team reads and replies; owners and admins answer requests (Phase 6)
- Communication support for unclaimed companies and message translation are paid features (see below)

### Phase 6 — Company Dashboard (Week 8–9)

- [x] **Company dashboard** (`/manage/companies/{id}`, the company's home; the editor moved to `/edit`)
  - [x] Overview: profile views, search appearances and contact requests over the last 30 days vs. the 30 before, views per day as a chart (with a table view). The browser reports views and directory appearances once a page has loaded (public pages are cached); each visitor counts once per company and day, crawlers and the company's own team are ignored, nothing about visitors is stored and no tracking cookie is set
  - [x] Inbox shortcut and pending requests (live, like the inbox)
  - [x] Profile completeness score with a checklist linking to the editor section to fill in (same score that ranks the directory)
  - [x] Team members management: owners and admins invite by email (14-day invitations, sent in the invitee's language); the invitee accepts on their account home with a verified account on that address. Owners change roles and remove anyone; admins invite and remove plain members; anyone can leave; a company always keeps an owner
  - [x] Current plan and usage limits (free plan only for now; limits live in `config/plans.php`, the daily contact-request limit moved there)
- [x] Behind a proxy or load balancer, configure trusted proxies so the API sees visitors' real IP addresses (visitor counting and rate limits depend on it): `TRUSTED_PROXIES` (Phase 10)

### Phase 7 — Pricing & Subscriptions (Week 9–10)

Plans (decided December 2026): **Free** and **Pro**, €29 a month or €290 a year, in EUR, prices excluding VAT. Limits, features and display prices live in `backend/config/plans.php`; the Stripe price ids in env.

- [x] **Pricing and Subscription page** (`/pricing`, public, 9 languages, monthly/yearly switch): the directory, a claimed profile, products and messaging stay free; Pro adds automatic translation into all 9 languages, 100 instead of 20 contact requests a day, and the coming AI features
- [x] Checkout + billing portal (Laravel Cashier with the company as the Stripe customer; Stripe Checkout and the portal in the owner's language; owners only, on `/manage/companies/{id}/billing`)
- [x] Webhooks (`/stripe/webhook`): activation (owners emailed, profile and products translated at once), renewal (Stripe emails the receipt), cancellation (Pro until the end of the paid period, then free; owners emailed), failed payment (owners emailed; Pro kept while Stripe retries)
- [x] Feature gating by plan: `plan.feature:<feature>` middleware (402 with `upgrade: true`) and `Plan::for($company)`. First gated feature: automatic translation. On the free plan, edits are no longer translated and the outdated machine translations of an edited text are dropped (that language shows the original); existing translations and company-written corrections stay. Platform translation of imported profiles (`--translate`) is not gated
- [x] Invoices / receipts: Stripe invoices with VAT by Stripe Tax (EU reverse charge with a VAT ID collected at checkout), listed on the billing page
- [ ] Stripe account setup: Pro product with monthly and yearly EUR prices (tax behaviour "exclusive"), Stripe Tax and its registrations, customer portal, webhook endpoint, receipt emails (see `backend/.env.example`)
- [ ] Korean tax invoice (세금계산서) if Korean customers need one: Stripe doesn't issue it

### Phase 8 — Admin Dashboard (Week 10–11)

- [x] **Admin dashboard** built with Filament (API at `/admin`, platform admins with a verified email only, English only)
  - [x] Manage users (name, email, platform role, language; admins and a company's only owner can't be deleted), companies (basic details; texts stay the company's own), their products (removal) and team (read-only); taxonomy is a read-only overview with company counts and missing labels, since it lives in config and language files
  - [x] Company verification workflow: verify or remove verification; the owners are emailed in their language
  - [x] Suspension: a suspended company is hidden from the directory and search, can't publish, send requests or write in threads, and its waiting requests are withdrawn; owners are emailed the reason, and see it on their dashboard. Reinstating reverses it
  - [x] Claim review queue (same decisions as `claims:review`, which stays for the terminal) and import runs overview: every `companies:import` run is recorded with its counts, the first 50 invalid records and the error file
  - [x] Moderation queue for reports: the thread as both sides see it; dismiss, resolve with a note, or suspend the reported company (which resolves every open report against it)
  - [x] Subscription overview and revenue metrics: paying companies by interval, past due, cancelling, and estimated MRR from the list prices (before VAT and discounts; Stripe's dashboard has the exact figures)
  - [x] Platform analytics: users, companies (claimed / public), contact requests vs. the previous 30 days, signups and contact requests per day
- [ ] Remove the ignored Composer advisory `PKSA-fzw3-cjhk-3239` once Filament allows openspout 5.16.1 or later

### Phase 9 — Landing Page & Marketing (Week 11–12)

- [x] **Landing page** (all 9 languages): value proposition, search, country and sector shortcuts, featured companies (verified first, then the most complete profiles, alternating Korea and Europe; suspended and draft profiles never), how it works, a section for each side, claim and sign-up calls to action; a site footer with links to the main country directories
- [x] SEO: localized titles and descriptions; each public page declares its own canonical URL and `hreflang` alternates (with `x-default` → English) and private pages are `noindex`; per-locale sitemaps (`/sitemap.xml` indexes `/sitemaps/<locale>.xml` with the home, pricing and every directory view that has companies, and `/sitemaps/<locale>-companies-<n>.xml` with company and product pages, 1,000 companies each, every URL with its language alternates); `robots.txt`; Open Graph and Twitter cards with a site sharing image (company logos and product photos where they exist); JSON-LD: WebSite with search on the home page, Organization and breadcrumbs on company pages, Product on product pages
- [x] Analytics: Plausible (cookieless, so no consent banner needed), off until `NEXT_PUBLIC_PLAUSIBLE_DOMAIN` is set; page views plus conversion events (Signup, Company created, Claim, Contact request, Checkout), never with personal data

### Phase 10 — Launch Readiness (Week 12–13)

- [~] Legal: Terms of Service, Privacy Policy, Imprint pages (`/terms`, `/privacy`, `/imprint`, linked from the footer and the signup form), written as Markdown in `frontend/content/legal/` so lawyers and translators can edit them. English drafts describe what the app actually does (data, processors, cookies, transfers, retention, rights, PIPA items) with [placeholders]; they show a "draft" banner until reviewed. Languages without a professional translation show the English text with a note
  - [ ] Lawyer's review, placeholders filled in, drafts approved
  - [ ] Professional translations into the other 8 languages (`<doc>.<locale>.md`)
- [x] Data export / account deletion (Account settings, `/account`): download everything stored about you as JSON; delete the account with the password. A company is never left without an owner: a sole owner of a team hands over ownership first; companies with no one else are deleted with the account (Stripe subscription cancelled first), imported listings go back to unclaimed. Messages stay with the companies' conversations, without the name. Deleting a company now always cancels its subscription
- [x] Tests: feature tests (Pest) on backend; Playwright end-to-end tests (`make e2e`, on a phone and a desktop) on the landing page, search, directory, company page, SEO tags and sitemaps, legal pages, and an account from signup and email verification to company creation, data download and deletion (cleans up after itself)
- [x] Error monitoring (Sentry, off until a DSN is set; no personal data, no cookies, headers or request bodies, no session replay) and uptime checks: `/api/health` checks database, cache, search, scheduler and queue worker (heartbeats from a new scheduler process), 503 when one fails
- [~] Deployment: guide in `docs/deployment.md` (Laravel Cloud / Forge + Vercel, environment, processes, deploy script, monitoring, backups, launch checklist)
  - [ ] Accounts and infrastructure set up, first deploy, backups restored once
- [ ] Import the initial directory (all target countries and sectors) before public launch

### Phase 11 — Pre-launch Review (Week 13–14)

A full pass over everything built so far, before real companies and their data arrive. Findings are fixed in this phase or written down with a decision; each part ends with a short report in `docs/reviews/`.

**Development code check**

- [ ] Code review of the whole codebase, backend and frontend, phase by phase: correctness, edge cases, error handling, dead code, duplication
- [ ] Authorization on every API route and Filament resource: policies, company membership and roles (owner / admin / member), Pro gating, suspended companies, unverified emails
- [ ] Input validation and limits on every endpoint (lengths, file types and sizes, pagination caps), and rate limits on public and costly endpoints (signup, login, contact, removal requests, translation, export)
- [ ] Database: indexes for the directory, search and inbox queries, N+1 queries, migrations safe to run on production data
- [ ] Queues and scheduled jobs: retries, failures, idempotency (Stripe webhooks, emails, translation, search indexing)
- [ ] Test coverage gaps filled: Pest for every endpoint and policy, Playwright for contact and messaging, claiming, team invitations, checkout and billing portal (Stripe test mode)
- [ ] Dependencies: `composer audit`, `pnpm audit`, outdated packages updated, the ignored Filament advisory re-checked
- [ ] Performance: production build size, Lighthouse on landing, directory and company pages (mobile), API response times under realistic data volume after the initial import
- [ ] `make test`, `make lint` and `make e2e` green on a production-like staging environment

**Manual check of the UI and logic in the browser**

- [ ] Walk every page on a phone (first) and a desktop, in light and dark mode: layout, overflow, long names and texts, empty, loading and error states
- [ ] All 9 languages: untranslated or cut-off text, Korean line breaking, dates, numbers and prices per locale, emails in the recipient's language
- [ ] Each role end to end with separate accounts: visitor, new user, company owner, admin, member, invited user, Pro and Free company, platform admin
- [ ] Key flows by hand: signup and verification, password reset, create / claim / publish a company, products and images, directory search and filters, contact request and conversation (live updates, attachments), team invitations, upgrade, cancel and resume Pro, removal request, data download, account deletion
- [ ] Admin dashboard: verify, suspend and reinstate, reports, claims, removal requests, imports, and what the affected users see afterwards
- [ ] Emails in Mailpit: every notification, its links, language and look in common mail clients
- [ ] Accessibility: keyboard only, screen reader labels, focus, contrast, zoom to 200%
- [ ] SEO in practice: titles, descriptions, social previews, sitemaps, noindex on private pages
- [ ] Every issue found is logged, fixed or deliberately deferred, and re-checked

**Security check against GDPR (and PIPA) rules**

- [ ] Record of processing: every kind of personal data (accounts, company contacts, messages, attachments, removal requests, logs, analytics), its purpose, legal basis, where it is stored and for how long; matched against the privacy policy
- [ ] Data minimisation and retention: delete or anonymise what is no longer needed (expired invitations, closed removal requests, old sessions, logs, failed jobs, backups' age); schedule the cleanups
- [ ] Data subject rights work in practice: access and portability (export complete?), erasure (account deletion removes everything it should, including files, search index, caches, sessions; what remains and why), correction, objection, and handling requests sent by email
- [ ] Imported company data: lawful basis (legitimate interest assessment), only business data, source shown, removal honoured on re-import; PIPA notice for Korean data
- [ ] Processors and transfers: list with DPAs (hosting, database, storage, email, Stripe, DeepL, Meilisearch, Sentry, Plausible), EU regions where possible, transfer safeguards for Korea and the US
- [ ] Security of processing: HTTPS and HSTS, secure cookies, CSRF, security headers (CSP, frame, referrer), password hashing and policy, session expiry, encryption at rest, private files only through signed URLs, secrets out of the repository, least-privilege access to servers, database and admin panel
- [ ] Common attacks tested: access to other companies' data (IDOR), XSS in profiles, messages and Markdown, file upload abuse, account enumeration, brute force, open redirects, SSRF via website URLs
- [ ] No personal data in logs, Sentry, analytics or URLs
- [ ] Breach response: who does what, the 72-hour notification to the authority, informing users; contact for the data protection officer or representative
- [ ] Cookies: only strictly necessary ones, so no consent banner is needed; re-checked if analytics or embeds change

### Paid Features (later in development, to be detailed)

- Automatic multilingual profile: the profile and products machine-translated into all 9 languages, so the company is found and read in every language. The translation pipeline already exists (Phase 3: DeepL job, corrections never overwritten, `--translate` on import); part of Pro since Phase 7
- AI search: natural-language, multilingual lead search across the directory ("cosmetics OEMs in Korea that export to the EU"), also matching profiles written in other languages
- AI real-time translated chat between companies (also replaces a plain "translate message" button)
- Communication support for unclaimed companies: reaching small companies that aren't on the platform (e.g. relaying messages or inviting them on the sender's behalf)
- Further advanced features to define with the first paying companies

### Post-MVP Ideas

- Lead lists / saved searches with alerts
- Company verification badges via business registration lookup
- Additional languages (e.g. Swedish, Czech, Romanian, Japanese)
- Public API for partners
