# Project scope, what is done, what is left

Last updated: 27 Nov 2026. Product working name in the code: **Routewise**. New name chosen by the owner: **HizFlow** (hizflow.com; the rename in the code and site is still to do, see section 7).

How to read this file: `[x]` = built and covered by tests, `[ ]` = not done. Statuses come from `docs/MODULE-CHECKLIST.md` (13 Nov 2026), `docs/CRM-FEATURE-MATRIX.md`, `docs/NEXT-STEPS.md` and the work done up to 17 Nov 2026. They were read from those documents, not re-tested screen by screen today. "Built" never means "run on a live vendor account" unless it says so.

## 1. What the product is

Lead-response software with a built-in CRM for small service businesses (clinics, home services, salons, property agents) in the USA, UK, UAE and Pakistan.
Every new enquiry gets an owner and a reply deadline. If nobody replies in time, it moves to the next person. The reason for every step is kept.

Stack: Laravel 13, PHP 8.3, Blade, Bootstrap 5 + SCSS (public website), Tailwind + Alpine (in-app screens), Vite, vanilla JS.

## 2. Summary

| Area | Status |
|---|---|
| Core: intake, scoring, routing, reply clocks, escalation, audit | Done |
| Built-in CRM (contacts, companies, deals, pipeline, tasks, import/export) | Done |
| Conversations (WhatsApp, email), logging, templates, alerts | Done (WhatsApp and email not run on live accounts) |
| Follow-up, forced next step, chase | Done |
| Reports (Monday report, pipeline, sources, calls) | Done |
| Privacy, trash, roles, 2FA, backups, billing | Done (Stripe not run live) |
| Public marketing website | Done (home redesigned; inner pages partly on the older layout) |
| Live-account tests, real SMS line, calendar sync, rename, legal facts | **Not done** |

## 3. Modules that are done

### A. Getting leads in
- [x] Website request form / widget, allowed websites, thank-you page, code snippet
- [x] Signed webhook intake (HMAC-SHA256 + timestamp, replay window, size and rate limits, idempotency, delivery log)
- [x] Manual entry, CSV import (column matching), CSV and Excel export
- [x] Meta (Facebook and Instagram) lead ads, built from Meta's docs and tested with signed fake payloads
- [x] Google Ads lead forms, built and tested with fake payloads
- [x] Lead source and ad tracking (utm, click ids, campaign, ad, form, page) shown on the lead
- [x] Two ready n8n workflows (form and Typeform), run in a real n8n
- [x] Connection watch: alert the same day when a form, WhatsApp or email stops sending

### B. Speed and ownership (the core)
- [x] Live reply clock and deadline on every lead
- [x] Business hours and closed days
- [x] Round robin with capacity limits, routing by region, segment and load
- [x] Escalation and automatic reassignment on a missed deadline
- [x] Handover of a person's leads (away or paused owner), bulk "give selected to someone"
- [x] Today queue
- [x] Explainable scoring rules with a live simulator
- [x] Duplicate detection at intake, and merge into the earlier lead

### C. Conversations
- [x] WhatsApp inbox (Cloud API) and email inbox (inbound address)
- [x] Automatic logging of calls, WhatsApp and email with honest sent / delivered / read / not-sent labels
- [x] Saved replies (text and email), filled with name, owner and business
- [x] Internal notes, and "tell a teammate" (mentions) on a note
- [x] Staff alerts (email, WhatsApp), each person's own quiet hours (Settings > My alerts)
- [x] Slack alerts (a channel message for hot leads and missed deadlines, with a "send a test message" button)
- [x] Zoom Phone: calls reported to the lead, a dialer inside the app (off by default), recordings played through the app for managers only, transcripts and AI call summaries.
  Recording is off until a country policy exists. Built and tested with faked Zoom and AI responses; awaiting real Zoom credentials
- [x] Call review: a manager marks a call reviewed with a note, queues for unreviewed, unmatched and missed calls, scorecards and **coaching notes** for a lead owner (Coaching page)
- [x] AI help, always labelled and never sent by itself: "Suggest a draft" on the email and WhatsApp boxes (a person reads and sends it), and optional AI lead qualification
  (the default reader is rule-based and labelled "not AI"; OpenAI or Anthropic can be switched on). No AI provider has ever been called live
- [x] A person's own hot, warm or cold choice kept apart from the calculated score, with who, when and why

### D. Follow-up
- [x] Follow-up tasks and reminders
- [x] Forced next step: close a lead with a reason, "no next step" warning, daily owner email
- [x] Chase: planned reminders that stop by themselves when the customer replies
- [x] Rule-based automations (3 triggers, 4 actions)

### E. Booking and calendar
- [x] Online booking page, reminders, no-show follow-up (`docs/BOOKING-PAGE.md`)
- [x] After a no-show: a "new time" email draft with the booking link, written into the email box for a person to read and send
- [x] Meetings, and a private calendar subscription address per person
- [x] Installable phone app (web app with an offline page)

### F. Built-in CRM and money
- [x] Contacts, companies, deals, pipeline board, tasks, deal amounts, renamable stages, win and loss reasons
- [x] Pipeline report with a weighted view
- [x] Layer mode: push leads to the client's own HubSpot, Pipedrive, Google Sheet or a generic webhook (`docs/CONNECTORS.md`)
- [x] Plans, 14-day trial, Stripe billing (our own subscription only)
- [x] Review requests (one press writes a draft; a person sends it)

### G. Reporting
- [x] Monday report (missed, late, still waiting, with proof) and weekly email
- [x] Sources report, calls report, pipeline report
- [x] Reply speed check from an uploaded file

### H. Data, privacy, security, platform
- [x] Tags, saved filters, one search box
- [x] Your own fields (up to 15)
- [x] 30-day trash with undo
- [x] Delete or export one person's data on request
- [x] Roles, custom roles, audit log, 2FA, tenant isolation, security headers
- [x] Encrypted nightly backup and restore drill (runs once the operator sets a passphrase)
- [x] Demo mode with sample data, user manual, right-to-left layout
- [x] Health page and integration status

### I. Public website
- [x] Home page redesigned (headline "Every enquiry gets an owner and a deadline"), pricing with a free trial and a founding pilot, FAQ
- [x] Founder note (approved by the owner on 17 Nov 2026), photo, "From the team"
- [x] Config-driven honesty: customer logos, quotes and the founder note appear only when real and approved
- [x] Legal pages as drafts, SEO basics, sitemap, structured data
- [x] No invented numbers, logos or reviews (enforced by tests)

## 4. Modules that are partly done

- [x] Automation builder: "lead replied" and "no reply after N hours" triggers - built 1 Dec 2026
- [ ] Call tracking numbers (with the two-way SMS line)
- [ ] AI call insights (Zoom summaries exist, nothing more)
- [x] Consent, opt-out and do-not-contact for leads - do-not-contact list built 1 Dec 2026 (Settings > Do not contact; WhatsApp STOP also works)
- [x] Calendar view of meetings and tasks - month grid built 1 Dec 2026 (/calendar)
- [ ] Two-way email sync with a person's own mailbox (inbound address only)
- [x] Win rate by source - deals won, lost and win rate in the Source report, 1 Dec 2026
- [ ] Support channel and the onboarding call for clients (operating task)

## 5. To do: product

Order is a proposal; the owner decides.

- [ ] **Two-way SMS and a real phone line** (build order #6, needed in the USA and UK)
- [ ] **Missed-call text-back** (#7, needs #6; not proven that buyers expect it)
- [ ] WhatsApp click-to-chat ad capture (UAE)
- [ ] Email parsing into a lead (Angi, Thumbtack, Yelp, Google Local Services)
- [ ] Zapier, Make and Google Sheets connectors
- [ ] Two-way Google and Outlook calendar sync (needs the owner's app approval)
- [x] Tags on contacts, companies and deals - built 1 Dec 2026, with a tag filter on the Contacts and Companies lists
- [x] More than one pipeline - built 1 Dec 2026 (up to 5; Settings > Pipeline stages; a board switcher; reports add up all of them)
- [x] Attachments on a lead - built 1 Dec 2026 (private disk, 10 MB a file, 20 a lead)
- [x] Filter the Leads list by a custom field - built 1 Dec 2026
- [x] Custom fields in CSV import - built 1 Dec 2026
- [x] Custom fields on contacts and deals - built 1 Dec 2026 (the same fields as on leads; a lead's answers carry over)
- [x] In-app inbox and `@name` in the text for mentions - built 1 Dec 2026, see docs/MENTIONS.md
- [x] Manual merge of two ordinary leads, undo of a merge (30 days) - built 1 Dec 2026, see docs/MERGE-DUPLICATES.md
- [x] Close many leads at once - built 1 Dec 2026 ("Close selected" on the Leads list)
- [ ] Push notifications for the phone app
- [x] Public Integrations page: Slack is now marked built (1 Dec 2026)
- [ ] Voice-note transcription
- [ ] Translations (right-to-left layout is already done)
- [ ] Multi-location (check what clients need first)
- [ ] Open owner decisions: website chat widget, email open tracking (conflicts with the honest-state rule), an AI assistant that answers customers, a free tier

## 6. To do: tests that need a live account (owner)

None of these have been run against the real service:
- [ ] Meta lead ads on a live Meta account
- [ ] Google Ads lead forms on a live account
- [ ] WhatsApp Cloud API with a real number (needs the owner's Meta business account)
- [ ] HubSpot and Pipedrive connectors against live accounts
- [ ] Email through a real provider (Resend or similar); today it is tested with a fake mailer
- [ ] n8n Cloud (tested in one n8n version on a desktop machine only)
- [ ] Stripe billing in live mode
- [ ] Slack with a real incoming-webhook address
- [ ] Zoom Phone with real credentials (dialer, recordings, transcripts)
- [ ] An AI provider (OpenAI or Anthropic) for qualification, draft replies, transcription and call summaries
- [ ] Twilio or another SMS provider (with #6)

## 7. To do: brand, website, legal, operations

- [x] **Rename Routewise to HizFlow (done 1 Dec 2026 for everything people see).** Change only what people see (site, app screens, emails, manifest, offline page, legal pages, README). Keep internal names (`config('routewise')`, `ROUTEWISE_*` env keys, webhook header names) so integrations and tests do not break. About 1,000 mentions in about 300 files; most are internal.
- [ ] Domain hizflow.com (owner buys; not bought by the assistant). UK IPO and WIPO trademark checks for "HIZFLOW"; USPTO search showed no HIZFLOW or HIZFLO mark on 27 Nov 2026
- [ ] Logo and brand images (`public/brand/routewise-*.png`), social image, favicon
- [ ] Legal facts only the owner can give: legal entity name, registered address, governing law and courts, hosting company and country, email provider, refund rule. Then a lawyer review before the "(draft)" banner is removed (`SITE_LEGAL_FINAL`)
- [ ] USD 49 pilot price confirmed, and what happens on day 61 of the pilot
- [x] Dashboard figures on the home page (76%, 17 min) labelled as an example - 1 Dec 2026
- [x] "Lead" versus "enquiry": the public website says enquiry, the product says lead, with a note in the manual and on the Leads page (1 Dec 2026)
- [x] Inner pages (Platform, Integrations, Security and the rest) share the home page's rounded panels - 1 Dec 2026
- [ ] SEO pass (see `docs/SEO.md`)
- [x] Dark theme for the marketing site - built 1 Dec 2026: a light and a dark theme, a button in the header, follows the system setting until a person chooses
- [ ] A real, non-AI founder photo (replace `public/images/founder/hanzalah.jpg` and `-224.jpg`)
- [ ] Production server, backups passphrase, key rotation, domain mail (owner and operator tasks, see `docs/OPERATIONS.md`)
- [ ] First pilots: after each one, add whatever the client asked for that is not on this list

## 8. Deliberately out of scope

Quotes, invoices and card payments for clients; job scheduling, dispatch and GPS; payroll and job costing; inventory; marketing campaigns, mass or cold email and landing pages; email sequences that send by themselves; clinical notes and intake forms; a lead database or enrichment; custom object types; territories; a marketplace; QuickBooks and Xero; a customer portal; consumer financing.

## 9. Where the details are

`docs/MODULE-CHECKLIST.md` (every module and who has it), `docs/CRM-FEATURE-MATRIX.md` (37 competing products), `docs/CAPABILITY_AUDIT.md`, `docs/RELEASE_REPORT.md`, `docs/QUALITY.md`, `docs/OPERATIONS.md`, `docs/LEGAL-REVIEW.md`, `docs/SEO.md`, `docs/WEBSITE-RESEARCH.md`, `docs/NAME-SHORTLIST.md`.
