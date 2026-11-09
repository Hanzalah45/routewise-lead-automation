# Routewise release report

Written 30 October 2026 from the repository at the commit that contains this file. Everything below was run or read in this repository;
nothing is assumed. Status words follow the build directive: **Implemented in code**, **Tested locally**, **Verified against live provider**,
**Awaiting credentials**, **Unsupported**, **Not implemented**. **Verified against a live provider so far: Zoom accepts the Server-to-Server OAuth credentials and answers the event-URL validation (31 October 2026); and on 2 November 2026 a call placed from Routewise's dialer reached Zoom, was read back from Zoom's call history, matched to the lead and credited to the person who pressed "Call here". Zoom webhooks have been delivered live (19 signed events on 2 Nov 2026). A call recording was found, downloaded and played in Chrome through Routewise's code (an MP3, 2-3 Nov 2026), and the dialer's ringing, connected and ended messages reached Routewise's page; transcripts, payment, message and alert delivery have not been proven live.**

## Verdict: RESTRICTED

Safe to run as a private pilot for named customers who understand the status words on the Integrations page. **Not ready** to be sold openly,
to take payments, or to be described as connected to Zoom, WhatsApp, Stripe, Slack, a mail service or an AI provider, until the checks in
section 13 are done with real accounts. No blocking defect is known in the code that was tested (section 12).

## 1. Repository and architecture reviewed

`C:\laragon\www\corehives-lead-automation` (Laravel 13, PHP 8.3, own native CRM, 33 local commits, nothing pushed, nothing deployed). Thin
controllers, Form Requests, one Action per operation, Queries for reads, Services for integrations, Gates for roles, a global workspace scope that
fails closed (`BelongsToWorkspace`). Integration status and the rules are written in `docs/CAPABILITY_AUDIT.md` (one row per directive item).

## 2. Features tested

Lead intake and scoring, routing, response clock, manual leads, temperature, record access (own, team, all), deal amounts (integer cents,
Estimated or Confirmed), CRM record access, CSV and Excel import with review, export (all or selected), follow-ups, integrations page, email to
leads, inbound email address, shared inbox and unmatched queue, Zoom Phone events, history and recordings, AI draft replies, handover on a
customer's reply, alert delivery (email, Slack), meetings and `.ics`, Stripe checkout and webhooks, teams and permissions, Content-Security-Policy,
leaver handover, the public website and SEO. Test files: `tests/Feature/*` (41 files).

## 3. Test commands executed

```bash
php artisan test          # whole suite, SQLite in memory
npm run build             # front end builds
composer audit
npm audit --omit=dev
```

Real-browser checks (Playwright driving the installed Chrome against a scratch server and scratch database) were run for each stage; the scripts
are in `C:\laragon\www\corehives-portfolio\tools\check-*.mjs`. They are not part of the repository's suite.

## 4. Tests passed, failed, skipped, blocked

Last full run: **643 tests, 643 passed, 5764 assertions, 0 failed, 0 skipped, 0 errors, 260 seconds.** Nothing was blocked. The browser
scripts passed on their last run (each prints PASS or FAIL per step).

## 5. Coverage

**Not measured.** There is no coverage driver (pcov or Xdebug) installed here, so no percentage is reported.

## 6. Security tests and findings

Tested: signed webhooks (HMAC, replay window, tampering) for lead sources, WhatsApp, Zoom, Stripe and inbound email; Zoom URL-validation oracle
refused; secrets stored encrypted and checked never to appear in pages, audit logs or sessions (Zoom, WhatsApp, Slack, inbound email, Stripe);
CSV formula neutralisation; email header injection stripped; `.ics` injection escaped; xlsx unpacked-size cap and no DOCTYPE or entities; only
`https://hooks.slack.com` and `zoom.us` addresses are fetched with a token; AI drafts guarded against prices, promises and links, lead text sent as
quoted data; nonce-based CSP with no violations in a real browser (14 app pages, 7 public pages) and an injected script confirmed blocked;
`composer audit` and `npm audit --omit=dev` reported **no advisories** at this run. **Not done: an independent penetration test or security audit.**
Accepted trade-off: `style-src` allows inline styles.

## 7. Cross-tenant isolation

`TenantIsolationTest` plus a cross-workspace case in the tests for Zoom, inbound email, Stripe, meetings, teams, calls and CRM records: another
workspace's key, secret or id answers 404 or 401, and nothing is stored in the wrong workspace. All pass.

## 8. Billing and subscription

`BillingEntitlementsTest` (limits enforced at every entry point, read-only expiry, operator grant) and `StripeBillingTest` (16 tests): signature
scheme, idempotent events, checkout, paid period from the invoice, failed payment (past due, alert, plan kept to period end), plan change, cancel at
period end, deleted subscription, expiry of canceled and past-due plans, portal, no second subscription, key never shown. **Stripe itself was never
called**: responses and webhooks were faked and signed locally.

## 9. Integrations and webhook reliability

Idempotency by event or message id (Zoom, Stripe, inbound email, WhatsApp); retries for Slack (three tries then failed); Stripe invoice-before-checkout
ordering answered with retry; history sync reruns safely; one timeline entry per call; ambiguous or unknown senders and numbers are parked for a
person, never attached by guessing. All against faked services.

## 10. Performance findings

**Not measured.** No load test, no profiling of large workspaces, no production Core Web Vitals. Known design limits: imports above 500 rows need a
queue worker; the scheduler needs `schedule:work` or a cron entry; lists are paginated; the sqlite test database is not a performance proxy.

## 11. Defects found and fixed in this build (examples)

Timeline entry for an answered call written before its direction was known (fixed: written on the element report); Stripe invoice that arrives
before its checkout would be lost (fixed: retry); canceled and past-due plans would never expire (fixed); WhatsApp messages from unknown numbers were
dropped silently (fixed: parked); a PHP syntax slip in the calendar status text shipped in the Stage 12 commit because the suite was not rerun
after that edit (fixed in the next commit; the suite has since been run on every change); XML stream reading skipped alternate rows and shared
strings (found by test, fixed); a shared throttle key made the Slack test hit 429 (limits raised). The full list is in `docs/QUALITY.md`.

## 12. Remaining known defects and risks

- Everything in section 13 is unproven against the real service; a provider's real payload may differ from its documentation.
- Zoom live monitoring is **Unsupported** (not in the event feed); WhatsApp group alerts are **Unsupported** (Cloud API).
- Call transcripts, AI call summaries, scorecards, coaching notes, call outcomes, callback follow-ups and the call report (Stage 16) are tested
  locally only. The Zoom transcript endpoint and its scope are unconfirmed, and a summary needs an AI key set by the operator.
- A Zoom Phone dialer inside Routewise (Stage 17, Zoom's Smart Embed) exists but is unproven: its message names come from Zoom's guide, it needs
  the Smart Embed app installed with this site's address approved in Zoom, and it was tested only against a stand-in for Zoom's frame.
- Not implemented: Gmail or Outlook mailbox sync, calendar sync, invitations sent to leads, AI-made call scores, a full Zoom user to Routewise
  user mapping (a press of "Call here" only credits the next call to that person), per-user notification preferences, SMS, invoices inside Routewise, tax handling, refunds, custom roles, `.xls` import,
  business-hours or holiday aware reminders, self-service data export and deletion. Two-factor sign-in now exists (Stage 19, below) but is not enforced for anyone and has no QR code.
- The Stage 12 commit alone does not pass the suite (syntax slip); the next commit does. Do not deploy from that single commit.
- Legal review (terms, privacy, recording consent, email rules) and an entity and payment account decision belong to the owner.

## 13. External services that could not be verified

| Service | What exists | Needed from the owner to verify |
|---|---|---|
| Zoom Phone | signed events, history sync, recording playback (faked). **Live on 31 Oct 2026: Zoom accepted the Server-to-Server OAuth credentials (token issued), and Zoom's "Validate" of the event notification URL answered Validated through a temporary public tunnel (the endpoint challenge was answered correctly). Call history was refused with 403 "Zoom Phone has not been enabled for this account" until Zoom Phone was bought; on 2 Nov 2026 it answered with 8 calls, six of them placed from Routewise and matched to the lead. Recordings were not produced (automatic call recording is off in the owner's Zoom account); webhooks arrived live and a recording was downloaded; transcripts and summaries are still unproven.** | A Zoom Phone subscription on the Zoom account, a public https address for Event Subscriptions (Routewise runs locally), then "Read the last 7 days now" to confirm the call-history scope |
| WhatsApp Cloud API | send and webhook (faked) | Meta business account, phone number id, token, app secret and verify token |
| Stripe | checkout, webhooks, portal (faked) | Stripe account, `STRIPE_SECRET`, `STRIPE_WEBHOOK_SECRET`, two price ids, `ROUTEWISE_BILLING_PROVIDER=stripe` |
| Outgoing mail | SMTP via Laravel mailer (fake mailer, local SMTP sink) | An SMTP account and a sender domain with SPF and DKIM |
| Inbound email | signed JSON endpoint | A mail service with inbound parsing, or n8n, posting signed JSON |
| Slack | incoming webhook | A Slack incoming webhook URL |
| AI provider | draft replies and message reading (faked) | `ROUTEWISE_AI_DRIVER` and an Anthropic or OpenAI key set by the operator (revoke the old leaked OpenAI key first); also needed for call summaries |
| Google or Microsoft calendar and mailbox | Not implemented | OAuth app registrations |
| Search Console, production Core Web Vitals, screen reader pass | Not done | A deployed site and the owner's account |

## 14. Evidence for the important claims

| Claim | Evidence |
|---|---|
| 577 tests pass | `php artisan test` output at this commit |
| Secrets are not shown or logged | assertions in `ZoomCallsTest`, `ZoomApiTest`, `InboxNotificationsTest`, `StripeBillingTest`, `IntegrationsPageTest` |
| CSP works in a real browser | `check-csp.mjs`: no violations on 14 + 7 pages; injected script did not run |
| Tenants are isolated | `TenantIsolationTest` and cross-workspace cases in the tests above |
| An answered call is never first contact | `ZoomCallsTest::test_an_answered_call_never_counts_as_first_contact_by_itself` |
| Drafts are never sent | `AiDraftHandoverTest` (no mail, no message row, no first contact) |
| Nothing was pushed or deployed | `git log` is local; no remote operation was run |
| No advisories | `composer audit`, `npm audit --omit=dev` at this run |

## 15. Ready, restricted or blocked

**Restricted.** Ready for a private pilot with named customers and the status vocabulary shown. Blocked from open sale and from taking payments
until Stripe is verified with a real account, the legal documents are reviewed, and the integrations a customer relies on have each been run once
against their real account. Each integration can be verified independently, in any order, as the credentials arrive.

## Environment variables introduced across the stages

`ROUTEWISE_CSP` (enforce, report or off), `ROUTEWISE_MEETING_REMINDER` (minutes, default 60), `ROUTEWISE_FOLLOWUP_GRACE` (minutes, default 60),
`ROUTEWISE_BILLING_PROVIDER`, `STRIPE_SECRET`, `STRIPE_WEBHOOK_SECRET`, `STRIPE_PRICE_STARTER`, `STRIPE_PRICE_GROWTH`, `STRIPE_API_URL`
(testing only), `ROUTEWISE_AI_DRIVER`, `ROUTEWISE_ANTHROPIC_KEY`, `ROUTEWISE_OPENAI_KEY` (and the model, transcription model and URL variants). Per-workspace Zoom, WhatsApp,
Slack and inbound-email secrets are entered on the Integrations page and stored encrypted, not in the environment.

## Run it

```bash
composer install && npm install && npm run build
cp .env.example .env && php artisan key:generate && php artisan migrate
php artisan serve                    # the app
php artisan schedule:work            # reminders, alerts, Zoom sync, expiry (or a cron entry running schedule:run every minute)
php artisan queue:work               # large imports
php artisan test                     # the suite
```
