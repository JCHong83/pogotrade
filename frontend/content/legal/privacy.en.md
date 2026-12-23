<!-- draft -->

# Privacy Policy

_Last updated: [date]_

This policy explains what personal data Pogo Trade processes, why, and what rights you have. It covers the EU General Data Protection Regulation (GDPR) and the Korean Personal Information Protection Act (PIPA).

## 1. Who is responsible

[Operator legal name], [address], [email] is the controller.
Data protection officer / 개인정보 보호책임자: [name, contact].
[EU representative (Art. 27 GDPR) / Korean domestic agent (PIPA Art. 31-2), if required.]

## 2. What we process

**Your account.** Name, email address, password (stored only as a hash), language and the companies you belong to, plus your sign-in sessions (IP address, browser, time of last activity). _Purpose:_ providing the Service and keeping your account secure. _Basis:_ contract (Art. 6(1)(b) GDPR).

**Team invitations.** When a company invites someone to its team, we store the invited email address (the person may not have an account yet) and send them one email. _Basis:_ legitimate interest of the inviting company (Art. 6(1)(f)).

**Company profiles.** Company details, texts, logos and products entered by the company's team. Business contact details may include names of people. _Basis:_ contract, and our legitimate interest in running a public directory (Art. 6(1)(f)).

**Profiles from public sources.** We compile some profiles from public business registers and directories ([list of sources]). These contain business data; where they include a person's name or contact details, we process them on the basis of our legitimate interest in a business directory (Art. 6(1)(f); notice under Art. 14 GDPR). You can object and ask for removal using "Remove this listing" on the profile.

**Messages.** Contact requests, messages and attachments between companies. They're visible to the teams of both companies. _Basis:_ contract.

**Requests to us.** Requests to take over a company profile (with an optional message), reports of misuse (reason and details), and requests to remove a listing. Removal requests can come from people without an account: we store their name, email address, relationship to the company and reason, and use them only to handle and answer the request. _Basis:_ legal obligation for objections and erasure requests (Art. 6(1)(c), Art. 17, 21 GDPR); legitimate interest in a safe service for reports.

**Billing.** For paid plans, Stripe processes payment details; we receive the billing name, address, VAT number and the last digits of the card. _Basis:_ contract and legal obligations (tax records).

**Visits.** To show companies how often their profile is viewed, we count visits without cookies: a hash of the IP address and browser, with a salt that changes daily, is kept for one day only to avoid double counting. If enabled, we use Plausible Analytics, which works without cookies and doesn't store personal data. _Basis:_ legitimate interest.

**Security logs.** Technical logs and error reports (Sentry, EU region), kept for 30 days. To limit abuse (for example repeated sign-in attempts), we count requests per IP address and per email address for a few minutes up to a day. Error reports don't contain form contents or passwords. Changes made by our staff in the admin dashboard are logged (who changed what, with their IP address) for 24 months. _Basis:_ legitimate interest in a secure service.

**Your language.** We store the language you use, to show the Service and send emails in it. Machine translation of company texts doesn't involve personal data about you.

## 3. Cookies

We only use cookies that are needed for the Service to work: a session cookie for signing in and a security (CSRF) token, both set once you sign in or submit a form. No language, advertising or tracking cookies.

## 4. Who receives data

Service providers that process data on our behalf:

- Hosting of the API, database, cache and live messaging (Redis, Reverb): [Laravel Cloud / server provider, region]
- Hosting of the website: [Vercel, region]
- File storage (logos, product images, message attachments in a separate private, encrypted bucket): Amazon Web Services, [EU region]
- Search: Meilisearch ([Meilisearch Cloud, region] / self-hosted with the API), for company profiles only
- Email delivery: [provider name, region]
- Payments and VAT calculation: Stripe (including Stripe Tax)
- Machine translation of company texts: DeepL API Pro, which doesn't keep the texts after translating them. Company texts can contain the names of people named in a profile; no account data is sent.
- Error monitoring: Sentry (EU region)
- Analytics: Plausible (EU, if enabled); it receives page paths without query strings

Other companies on the Service see what you publish and the messages you exchange with them.

## 5. International transfers

The Service connects companies in Korea and the EU, so data is transferred between them. The European Commission has recognised Korea as providing an adequate level of protection. Transfers to other countries (e.g. the USA) rely on the EU-US Data Privacy Framework or standard contractual clauses. Under PIPA, overseas transfers are listed here: [table: recipient, country, data, purpose, retention].

## 6. How long we keep data

- Account data: until you delete your account.
- Messages: until either company in the conversation is deleted; then the whole conversation, with its attachments, is deleted. After you delete your account, messages you sent stay with your company's conversations, without your name.
- Billing records: as long as tax law requires ([10] years).
- Logs and error reports: 30 days.
- Requests to remove a listing: the requester's name, email address and reason are deleted 12 months after the decision; the company name, the outcome and the date are kept as proof that the request was handled.
- Requests to take over a company profile: the message is deleted 12 months after the decision.
- Reports of misuse: the details are deleted 24 months after the report was closed.
- Sign-in sessions (including IP address and browser): deleted when they expire, when you change or reset your password, or when you delete your account. Password-reset links expire after 60 minutes and are deleted daily.
- Team invitations: deleted when accepted, withdrawn or expired.
- Failed background tasks (which can include names and email addresses): 30 days.
- Admin dashboard log: 24 months.

When you delete your account, it is deleted from the live system at once. Copies remain for a limited time in places we can't edit: database backups (up to 30 days, weekly backups up to 12 weeks), earlier versions of stored files (30 days), Stripe's records of past payments (as long as tax law requires), and public pages cached by the website (a few minutes).

## 7. Your rights

You have the right to access, correct and delete your data, to restrict or object to processing, and to data portability. In your account settings you can change your name, email address and password, download a copy of your data, and delete your account. If a profile compiled from public sources names you, we tell you on request which source the data came from. You can also contact us at [email]. You may lodge a complaint with a supervisory authority, in Korea with the Personal Information Protection Commission (PIPC).

## 8. Changes

We'll update this policy when our processing changes and tell account holders about important changes.
