# Zero-based QA round (13 Nov 2026)

The whole portal was tested again from nothing: a fresh empty database, a brand-new visitor signing up, every screen and role, plus four independent read-only code reviews (leads and lifecycle; CRM and data; messaging, booking and alerts; accounts, roles and tenancy). This page lists what was found, what was fixed and what is still open.

## How it was tested
| Layer | What |
|---|---|
| Fresh install | New SQLite database, `migrate`, server on its own port. Sign-up with bad and good input, email verification link from the mail log, onboarding, first lead source, website form switched on |
| Public form | 10 submissions: normal, phone only, no consent, repeat person, robot field, no contact details, script tags in name and message, Urdu text, bad email, a 30,000 character message. Rate limit seen working |
| Lead work | Today, lead page, record contact, note, tag, follow-up (past, empty, valid), close, reopen, list, filters, CSV export with formula-looking names, manual add with bad input |
| Every route | `RouteSweepTest`: every GET page as guest and as owner, admin, manager, member and viewer (about 500 requests): no server error, nothing private open to a guest, no other workspace's record readable |
| Phone width | Key pages at 375 px (overflow, clipped buttons) |
| Code review | Four reviewers, each read-only, reported only what they confirmed in code. Every claim was re-checked before fixing |
| Automated tests | 1,279 before the fixes, 1,297 after (all pass) |

## Found and fixed

### Serious (wrong results or data crossing between businesses)
1. **Local phone numbers were read as US numbers.** A Pakistani "0321 7654321" was stored as +1 321 7654321, so calls and WhatsApp links went to the wrong country. Numbers without a country code are now read in the lead's country, else the workspace's country (all 136 countries of the sign-up list now have a dialling code).
2. **A lead with only a phone number could not be saved to the built-in CRM** ("no email address"). Clinics and WhatsApp businesses mostly have only a phone. The CRM now keeps such a person, matched by phone. Contact import accepts phone-only rows too.
3. **An unsent WhatsApp message stopped the reply clock and said "Message sent."** (found independently by two reviewers). Without a connected WhatsApp the message is only recorded; now it is shown as "recorded but not delivered" and does not count as first contact, like email.
4. **A person who wrote again after their lead was closed was buried as a "duplicate"** of the finished lead: never routed, no clock, nobody told. Only open leads are duplicates now. When the earlier lead is still open, its owner is told "wrote again".
5. **Erasing a person in one business blanked other businesses' alert rows** that happened to use the same email. Now scoped to the workspace.
6. **Erasure left personal data behind**: the phone number inside the score explanation, staff-typed temperature reasons, outcomes of finished follow-ups and meetings, the person's name in create/update/restore audit entries, copies in connector error text. All cleared.
7. **The dashboard counted every business's CRM sync attempts** (it showed other tenants' volume). Now only this workspace's.
8. **Handing a late lead to another person erased the breach**, and "assigning" to the same person reset the clock. The breach stays on the record; a new person gets a fresh window only when the owner really changes.
9. **Reopening a never-answered lead raised an instant false breach.** Reopening now starts a fresh window.

### Reliability and abuse
10. Scheduler could be starved: ended trials with old leftovers filled the 25-slot list every minute so real customers got no escalations, reminders or alerts. The list now holds only workspaces that can be worked on, longest-waiting first. Every-minute jobs no longer keep a 24-hour lock after a crash (10 minutes).
11. Booking reminder was marked done before it was sent (a failure meant no reminder ever). Now marked only after the email is handed over.
12. The last bookable day ignored existing bookings (overbooking). Fixed.
13. Marking a lead as spam left its reminders running and its clock showing. Now cancelled.
14. Provider webhooks (Meta, WhatsApp, Stripe) shared one 120-per-minute bucket across all customers; now a much larger ceiling because they are signed.
15. Public abuse: spam and repeats no longer use up the monthly lead allowance; at most 6 booking emails per person per day; at most 200 automatic WhatsApp replies per workspace per day.
16. A plain "STOP" on WhatsApp now withdraws consent, cancels planned reminders and tells the owner.
17. A connector copy could be sent twice (the claim was not exclusive). Pipedrive retries could create duplicate Leads. Both fixed.
18. Reassigning a lead overwrote what the team edited on the CRM contact and could resurrect a deleted contact. Only the owner changes now.
19. CSV export put an apostrophe in front of every international phone number and broke re-import. Phone-like text is left alone; real formulas are still neutralised.
20. Import could probe or change leads a limited member cannot see. Scoped to what they may read.
21. Assigning to a paused owner, handing over closed leads, and escalation leaving reminders with the old owner were fixed.
22. Dates inside lead history and the "wrote again" block showed UTC while the rest of the page showed the workspace's time. Fixed.
23. Production safety: the demo reset command and demo seeder (public password) now refuse to run on a production server; the mock CRM route is closed unless a private token is set; the session cookie is secure by default in production; email change checks the address the way it is saved; Stripe events that name nobody are ignored.

### Fit for the pilot businesses
24. Sign-up now offers "Home services", "Clinic or healthcare" and "Salon, spa or wellness", and the main goal reads "Answer every enquiry on time".
25. A clinic, salon, trade or property workspace starts with scoring that makes sense for private customers (Gmail is no longer a penalty; job-title and company rules are off) and short reply deadlines (5, 15 and 30 minutes instead of up to 4 hours). Everything stays editable.
26. Customer words such as "emergency", "leak", "appointment", "today", "how much" now count as buying intent.
27. Help texts that said "on the right" now also work on phones and tablets.

## Not fixed (decided, with reason)
| Item | Why left |
|---|---|
| Registration says "an account already exists with this email" | Accepted: it is throttled; making it generic costs usability |
| Lock-out after 8 wrong passwords can be triggered by anyone for 15 minutes | Accepted for now; a per-IP key would let a distributed attack through |
| ~~Two owners leaving at the same moment~~ | **Fixed** 16 Nov: leaving, removing and demoting an owner now run one at a time per workspace, and removing an owner also checks one remains |
| ~~Staff meetings took no booking lock~~ | **Fixed** 16 Nov: planning or moving a staff meeting takes the same lock as the public booking page |
| Pipeline report reads every deal into memory | **Guarded** 16 Nov: reads at most 5,000 open and 5,000 closed deals and says so on the page when a workspace has more. A full SQL rewrite is only needed beyond that. Privacy search only reads one person's records, so it is bounded |
| ~~Restoring a deleted deal after its contact was deleted fails~~ | **Checked** 16 Nov: it already comes back without the contact; now covered by a test |
| ~~Webhook key in the body for Google Apps Script~~ | **Fixed** 16 Nov: the Sheet instructions now say so and advise one key per Sheet |
| ~~Inbound email replay without a message id~~ | **Fixed** 16 Nov: the same words from the same sender on the same day count as one delivery |
| ~~Website form "allowed sites" wording~~ | **Fixed** 16 Nov: the sources page says it is a tidiness setting, not protection |

## Screen pass (16 Nov 2026)
Every app, public and marketing page (about 90 routes) was opened at 375 px in the browser and checked for sideways scrolling, in left-to-right and right-to-left. Key pages were also checked at 835 px, in dark and light, with an automatic text-contrast scan (animations settled).

Found and fixed:
- **Right-to-left pages scrolled sideways** on every public page: the "skip to content" link, and the hidden spam-trap field on the booking page, the contact form and the website-form embed code, were parked far off the left edge. Now hidden in place. Test: `RtlSafetyTest`.
- **Phone numbers and emails read backwards** on the lead page in right-to-left (the formatted number and the email were not isolated). Now always read left to right.

Clean: no sideways scroll, no clipped buttons, no contrast failure on the pages scanned (Today, leads, lead page, dashboard, deals board, inbox, booking, connectors, scoring and public pages).

Still to test by hand: the booking page on a real phone, and the live HubSpot, Pipedrive and email provider flows (they need real accounts).

## New regression tests
`RouteSweepTest` (5), `PhoneCountryAndPhoneOnlyLeadsTest` (8), `ZeroBasedQaFixesTest` (18), plus new cases in the conversation and engage tests. Existing tests that assumed a simulated WhatsApp message counts as contact were corrected to the honest rule.

## Automatic deletion after a workspace ends (16 Nov 2026)
Built: `workspaces:delete-ended` runs daily. A workspace whose trial or paid period ended is marked with an end date, its owners get an email 7 days before day 30, and on day 30 every record of the workspace and the people who belonged only to it are deleted. A ledger row (public id, plan, counts, no personal data) is kept. The demo workspace is never touched. **Deleting is switched off until you set `ROUTEWISE_AUTO_DELETE=true`**; with it off the command only marks, warns and reports what it would delete (`--dry-run` always does that). Tests: `WorkspaceRetentionTest`, `OpenItemsClosedTest`.
