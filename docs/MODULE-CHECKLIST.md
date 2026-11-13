# Module checklist: every module we know of, who has it, and what Routewise does about it

Made 13 Nov 2026 so that no module is silently missed. "Verified" means read on the vendor's own page on that date
(Jobber, Housecall Pro, Workiz, ServiceM8, Pabau, Cliniko). "Claimed" means a third-party blog or an AI assistant said so and it is not confirmed.
Routewise status was checked in the code, not in every browser screen.

Status words: **BUILT**, **PARTIAL**, **PLAN #n** (n = place in build order v3), **LATER**, **NO** (a different product), **CHECK** (verify before the first pilot).

Build order v3: 1 lead capture + integration health, 2 leakage report, 3 WhatsApp/email logging, 4 forced next action + follow-up,
5 custom fields + bulk reassign, 6 two-way SMS + real phone line, 7 missed-call text-back, 8 review request, 9 booking + no-show, 10 duplicate merge.

## A. Getting leads in
| Module | Who has it | Routewise |
|---|---|---|
| Website request form or widget | Jobber "Take Requests Online", Housecall Pro websites and online booking, ServiceM8 "Simple Online Enquiry" add-on, Pabau booking widget (all verified) | **BUILT** (13 Nov: public form, allowed websites, thank-you page, code snippet) |
| Meta (Facebook and Instagram) Lead Ads | Claimed by all three assistants; not on the six vendor pages | **BUILT** (13 Nov), not yet run on a live Meta account |
| Google Ads lead forms, Google Local Services | Housecall Pro "Google Local Services", Workiz "Reserve with Google" (verified) | **BUILT** for Google Ads lead forms (not yet live); Local Services through email parsing LATER |
| Marketplace leads (Angi, Thumbtack, Yelp) | Workiz integrations (verified) | LATER (email parsing, no direct APIs yet) |
| AI reading lead details out of emails | Workiz "AI Leads Capture" (verified) | LATER, part of email-parse in #1 |
| WhatsApp click-to-chat ad capture | Claimed (UAE) | **PLAN** (not built yet) |
| Lead source and ad tracking (which ad or channel) | Workiz "Ad & Source Tracking", Housecall Pro lead-source tracking, Cliniko channel comparison (verified) | **BUILT** (13 Nov): utm, click ids, campaign, ad, form and page are kept on every lead and shown on the lead page |
| Call tracking numbers and call recordings | Workiz "Call Recordings & Tags", Housecall Pro "call tracking" (verified) | **PARTIAL**: Zoom calls, recording off until a country policy exists; tracking numbers with #6 |
| Manual entry, CSV import, CSV export | all | **BUILT** |
| Webhook in | all | **BUILT** |
| Zapier, Google Sheets | Jobber, Workiz (Zapier, verified) | LATER |

## B. Speed and ownership (our core)
| Module | Who has it | Routewise |
|---|---|---|
| Instant first reply | AI receptionists: Jobber "Receptionist" (calls and texts, $29 a month add-on), Housecall Pro "CSR AI", Workiz "AI Answering" (verified) | **BUILT** (template reply, WhatsApp and email); AI answering is NO for now |
| Live reply clocks and deadlines per lead | not seen on any of the six | **BUILT** (our difference) |
| Business hours rules, holidays | not seen | **BUILT** hours; holidays **CHECK** |
| Round-robin with capacity limits | Pipedrive has no capacity limit (claimed) | **BUILT** |
| Escalation and auto-reassign on a missed deadline | not seen | **BUILT** |
| Handover of a person's leads, away or paused owner | not seen | **BUILT**; one-click bulk reassign from a list **PLAN #5** |
| Today queue | not seen | **BUILT** |

## C. Conversations
| Module | Who has it | Routewise |
|---|---|---|
| WhatsApp inbox and email inbox | Kommo (WhatsApp, Instagram, Telegram; claimed) | **BUILT** (email needs an inbound address) |
| Two-way SMS | Jobber "Two-Way Text Messaging", ServiceM8 SMS in every plan, Cliniko, Pabau (verified) | **PLAN #6** (needed in US and UK) |
| Saved reply templates (text and email) | Jobber "Professional Text & Email Templates" (verified) | **BUILT** (13 Nov 2026, see L1) |
| Automatic logging of every call, WhatsApp, email | Workiz built-in phone and messages (verified) | **BUILT** (13 Nov, `docs/MESSAGE-LOGGING.md`): honest sent/delivered/read/not-sent labels, team email copied by BCC; a person's own-phone WhatsApp cannot be seen |
| Voice-note transcription | idea from Gemini | LATER |
| Instagram or Telegram inbox | Kommo (claimed) | LATER / NO |
| Internal notes on a lead | all | **BUILT** |
| Staff alerts (email, WhatsApp) | Jobber push notifications (verified) | **BUILT**; push through a PWA LATER |

## D. Follow-up and automation
| Module | Who has it | Routewise |
|---|---|---|
| Follow-up tasks and reminders | all | **BUILT** |
| Forced next action on every open lead | not seen | **BUILT** (13 Nov, `docs/NEXT-STEPS.md`): close with a reason, gap warning, daily owner email |
| Automated follow-ups: quote, job, invoice | Jobber (all three, verified) | **BUILT** as a human-sent "chase" of reminders that stops when the customer replies (13 Nov) |
| Automation builder | Workiz "Automations" (verified) | **PARTIAL**: 3 triggers, 4 actions; add "lead replied" and "no reply after N hours" triggers LATER |
| Missed-call text-back | official Workiz and Housecall Pro pages do NOT list it; third-party blogs claim it | **PLAN #7** (needs #6) |
| Appointment reminders (SMS, email) | Jobber, Pabau, Cliniko, ServiceM8 (verified) | **PLAN #9** |
| Waitlist, no-show recovery | Pabau "Waitlist", "Cancellation & no-show policies" (verified) | **PLAN #9** |

## E. Booking and scheduling
| Module | Who has it | Routewise |
|---|---|---|
| Online booking page | Jobber, Housecall Pro, ServiceM8, Pabau, Cliniko (verified) | **PLAN #9**, lightweight |
| Meetings inside the product | | **BUILT** (calendar file download only) |
| Two-way Google Calendar | Workiz (verified) | only with #9 |
| Job scheduling, dispatch, routing, GPS, on-my-way texts | Jobber, Housecall Pro, Workiz, ServiceM8 (verified) | **NO** (field-service software) |

## F. Money
| Module | Who has it | Routewise |
|---|---|---|
| Deal value and pipeline | all | **BUILT** (one pipeline) |
| Quotes and estimates with approval | Jobber, Housecall Pro, Workiz, ServiceM8, Pabau (verified) | **NO** (integrate later) |
| Invoicing, card payments, deposits, tap to pay | all six | **NO** (Stripe only for our own subscription); deposits LATER |
| Consumer financing, payroll, expense cards, job costing | Jobber, Housecall Pro, Workiz, ServiceM8 (verified) | **NO** |
| Recurring service plans, memberships, packages, gift cards | Housecall Pro, Workiz, Pabau (verified) | **NO** |

## G. Reputation and marketing
| Module | Who has it | Routewise |
|---|---|---|
| Review requests after a job | Jobber add-on, Housecall Pro, Pabau surveys (verified) | **PLAN #8** |
| Email or SMS campaigns, referrals, postcards, website builder | Jobber (Marketing Suite $99 a month), Housecall Pro, Pabau (verified) | **NO** (we do not do mass marketing) |
| Customer portal | Jobber client hub, Housecall Pro, Workiz, Pabau (verified) | **NO** for now |

## H. Reporting
| Module | Who has it | Routewise |
|---|---|---|
| Owner leakage report with honest states | not seen | **BUILT** (13 Nov: "Monday report" page at Settings, and a weekly email on Monday morning in the workspace time) |
| Calls report, sources report, pipeline report | Housecall Pro dashboards, Cliniko channel reports (verified) | **BUILT** |
| AI call insights | Housecall Pro "Analyst AI", Workiz "AI Call Insights" (verified) | **PARTIAL** (Zoom call summaries) |
| Job profitability, financial reports | Jobber, Housecall Pro | **NO** |
| Reply speed check from a file | not seen | **BUILT** |

## I. Data and customization
| Module | Who has it | Routewise |
|---|---|---|
| Custom fields | Workiz "Custom Job & Client Fields" (verified) | **PLAN #5** |
| Tags | common | LATER |
| More than one pipeline | common | LATER |
| Duplicate detection, merge | Pabau, HubSpot | **PARTIAL** (flagged at intake), merge **PLAN #10** |
| Files, photos on a record | Cliniko, ServiceM8, Pabau (verified) | LATER (attachments on a lead) |
| Intake and consent forms (clinical) | Pabau, ServiceM8 forms (verified) | **NO** |
| Clinical notes, prescriptions, labs, injection plotting | Pabau, Cliniko (verified) | **NO** (EHR territory) |
| Inventory, purchase orders, commissions, timesheets, staff payouts | Workiz, Pabau, Jobber (verified) | **NO** |
| Multi-location | Workiz, Pabau, Cliniko (verified) | **CHECK**, LATER |

## J. Team, security, platform
| Module | Who has it | Routewise |
|---|---|---|
| Roles, custom roles, audit log, 2FA | Jobber permissions, Pabau permissions (verified) | **BUILT** |
| Phone app | Jobber, Housecall Pro, Pabau GO, ServiceM8 (iOS and Android) | mobile web **BUILT**, PWA LATER |
| Plans, trial, Stripe billing | all | **BUILT** |
| Honest pricing, no contract | ServiceM8 shows five plans from $0 to $349, "no contracts" (verified) | to adopt (policy, not a module) |
| Right-to-left, other languages | Pabau multi-language (not checked) | RTL **BUILT**, translations LATER |
| Integration health monitor | not seen | **BUILT** (13 Nov, "Connection watch": page, Today, email) |
| Consent, opt-out, retention, deletion | | **PARTIAL** (WhatsApp STOP, held leads); data deletion and full export **CHECK** |
| QuickBooks, Xero | Jobber, Housecall Pro, ServiceM8 (verified) | **NO** |
| Demo mode and sample data | | **BUILT** |

## K. Small daily-use things (found by walking one lead from arrival to won, and by checking four independent CRM checklists)
Checked against OnePageCRM (33 features), NetHunt (15), GCORS and Salesforce checklists on 13 Nov 2026.
| Module | Why a client cares | Routewise |
|---|---|---|
| Search across everything in one box | "Where is that person?" | **BUILT** (see L2) |
| Saved filters or segments ("hot leads this week") | daily use | **BUILT** (see L2) |
| Trash and undo for deleted records | a delete by mistake | **BUILT** (L3, 13 Nov 2026): 30-day trash with undo for contacts, companies and deals |
| Comments and @mention a teammate on a lead | "Ask Sara to call this one" | **MISSING** (notes only), LATER |
| Each person's own alert settings (quiet hours, which alerts) | staff are not woken at night | **PARTIAL** (owner-level alerts only), **CHECK** |
| Do-not-contact and blocklist for a number or email | a customer who asked to stop | **PARTIAL** (WhatsApp STOP for staff, held leads without consent), **CHECK** for leads |
| Delete or export one person's data on request | privacy law | **BUILT** (see L4) |
| Click-to-call from a record | OnePageCRM, others | **BUILT** (Zoom dialer) |
| Spam handling | | **BUILT** (spam status) |
| Win rate, deal cycle time, stalled deals, lead sources that close | owner questions | **PARTIAL** (pipeline report, sources report); stalled deals belong in the leakage report #2; **CHECK** win rate by source |
| Calendar view of meetings and tasks | "what is today" | **PARTIAL** (lists and a Today queue, no calendar grid), LATER |
| Two-way email sync with the person's own mailbox | OnePageCRM, GCORS | **PARTIAL** (inbox through an inbound address), LATER |
| Push leads to the client's own CRM or sheet ("layer mode") | clients who keep HubSpot or Pipedrive | **PARTIAL**: a generic outbound CRM gateway exists, no ready HubSpot, Pipedrive or Sheets connector; **PLAN after #4** |
| Import from another CRM's export | switching | **BUILT** (CSV or Excel with column matching) |
| Renamable pipeline stages, win or loss reasons | customization floor | **BUILT** |
| Encrypted nightly backup and weekly restore drill | "free regular backups" | **BUILT** (runs once the operator sets a passphrase) |
| Beginner-friendly screens, demo data, user manual | adoption | **BUILT** |
| Vendor support for clients (guide, help channel, onboarding call) | Salesforce, OnePageCRM | **PARTIAL** (user manual, onboarding); a support channel and the setup call are an operating task, **CHECK** |
| Data enrichment (fill in company details) | NetHunt | **NO** (we do not sell a lead database) |
| Email sequences and marketing campaigns | OnePageCRM, NetHunt | **NO** (decision: no mass or cold email); human-sent follow-ups instead (#4) |
| Route planning, bookkeeping, sales quotes | OnePageCRM | **NO** |
| Social posting, AI through an API (MCP) | OnePageCRM, NetHunt | LATER |
| Custom object types | GCORS | **NO** |

## Plain words for clients
Names a client understands, each with one sentence of what it does for them. Use these on the website, in emails and inside the product.
| Module | Name for the client | One sentence |
|---|---|---|
| #1 lead capture | **Every enquiry lands here** | Leads from your website form, Facebook and Instagram ads and Google ads arrive in one list, and you are told if a connection breaks. |
| #1 integration health | **Connection watch** | If your form, WhatsApp or email stops sending leads, you get an alert the same day. |
| #2 leakage report | **Monday report** | Which enquiries were missed, which were answered late, and which are still waiting, with the proof. |
| #3 auto-logging | **Nothing to type** | Calls, WhatsApp and emails are saved on the lead by themselves. |
| #4 forced next action | **Always a next step** | Every open lead has an owner and a date. If the customer replies, the reminders stop. |
| #5 custom fields | **Your own fields** | Add the details your business needs, for example service type or postcode. |
| #5 bulk reassign | **Hand over in one click** | When someone is sick or leaves, move all their leads to another person together. |
| #6 two-way SMS | **Text your customers** | Send and receive normal text messages from the same screen. |
| #7 missed-call text-back | **Missed call, instant message** | If nobody picks up, the caller gets a message at once asking how you can help. |
| #8 review request | **Ask for a review** | After a job is won, one press writes a review request with your Google link. You read it and send it. **BUILT** (13 Nov 2026) |
| #9 booking | **Let them pick a time** | A link where the customer chooses a slot, plus a reminder and a follow-up if they do not show up. **BUILT** (13 Nov 2026), see docs/BOOKING-PAGE.md |
| #10 duplicates | **No double entries** | The same person is recognised and merged. |
| built: reply clocks | **Reply timer** | Every new lead shows how long it has waited and when it becomes late. |
| built: owners and round-robin | **Fair sharing** | New leads go to the next free person, with a limit on how many each can hold. |
| built: escalation | **Late lead alert** | If nobody answers in time, the lead moves to someone else and the manager is told. |
| built: reply speed check | **How fast do you reply?** | Upload a list of old leads and see how long people waited. |

## What this check added to the plan
Saved reply templates (small, with #4), ad and click id capture (with #1), appointment reminders (with #9), holidays in business hours (check),
data deletion and full export (check), multi-location (check), extra automation triggers (later), attachments on a lead (later).
From the daily-use pass (section K): a 30-day trash with undo (small, plan it), data deletion on request (check before the first pilot),
do-not-contact for leads (check), per-person alert settings (check), one global search box (later), saved filters (later), comments and @mentions (later),
and layer mode, pushing leads into the client's own HubSpot, Pipedrive or Sheet (plan after #4).

Honest limit of this list: it holds everything found in six vendor pages, four independent CRM checklists, three assistants' rounds and the code.
No list can prove that nothing is missing. The final test is the first pilots: after each one, add whatever the client asked for that is not here.
Missed-call text-back is NOT listed on the official Workiz or Housecall Pro pages; only third-party blogs say they have it, so it is not proven that buyers expect it.

## L. Parity floor (added 13 Nov 2026 from `docs/CRM-FEATURE-MATRIX.md`)
Features that nearly every one of 37 competing products has, so a buyer will expect them. None is a new product direction; all are small.
Proposed order, after the pilot gate (owner decides). Status words as above.
| # | Feature (client wording) | Who has it | Routewise now | Notes |
|---|---|---|---|---|
| L1 | **Saved replies** (text and email templates) | nearly all | **BUILT** (13 Nov 2026): Settings > Saved replies; a picker next to the email and WhatsApp boxes on a lead; fills {first_name}, {name}, {my_name}, {business}; only fills the form, never sends | tested incl. odd input, viewers, other workspaces; phone, dark and RTL checked |
| L2 | **Tags, saved filters, one search box** | Close, Capsule, Follow Up Boss, Salesmate, LeadSquared | **BUILT** (13 Nov 2026): tags on leads (Settings > Tags), saved views of the Leads list with a Received filter, one Search box in the side menu and at the top on a phone. See docs/TAGS-VIEWS-SEARCH.md | tags on contacts, companies and deals not built |
| L3 | **30-day trash and undo** | Capsule (30 days) | **BUILT** (13 Nov 2026): contacts, companies and deals; Undo button right after a delete, Settings > Trash to bring back or remove for good; nightly prune after 30 days | leads are not deletable (spam status), so not included; personal data stays in the trash up to 30 days, say so in the privacy text; L4 (delete one person on request) must also purge the trash copy |
| L4 | **Delete or export one person's data on request** | privacy laws; Close, Freshsales, Folk | **BUILT** (13 Nov 2026): Settings > Privacy requests, find by email or phone, download JSON, erase (leads kept as "Erased person" so reports stay true), audit fingerprint only. See docs/PRIVACY-REQUESTS.md | backups and outside systems are not reached; business must state backup retention |
| L5 | **Your own fields** and **hand over in one click** | nearly all | **BUILT** (13 Nov 2026): Settings > Your own fields (5 kinds, up to 15, in the lead page, export and privacy requests); "Give selected to someone" on the Leads list. See docs/FIELDS-AND-HANDOVER.md | filter by a field, CSV import mapping, contacts/deals not built |
| L6 | **Comments and @mention a teammate** | Capsule, Folk, Close, monday | **BUILT** for leads (13 Nov 2026): "Tell" a teammate when saving a note; only people who can open the lead are told. See docs/MENTIONS.md | in-app inbox, @name in the text, contacts and deals not built |
| L7 | **Each person's alert settings** (quiet hours, which alerts); holidays in business hours | Jobber, Kommo | **BUILT** (13 Nov 2026): Settings > My alerts (quiet hours + 3 switches, courtesy emails only; deadline alerts never held). Closed days already existed. See docs/MY-ALERTS.md | WhatsApp and Slack alerts not covered |
| L8 | **Calendar sync** (Google, Outlook) and an **installable phone app** (PWA) | most | MISSING / mobile web only | with #9 for sync |
| L9 | **Text your customers** (two-way SMS, real phone line) | Close, Freshsales, Follow Up Boss, Podium, GoHighLevel | **PLAN #6** | Floor in US and UK |
| L10 | **No double entries** (duplicate merge) | HubSpot Pro, Close, Folk, Salesmate | **BUILT** (13 Nov 2026): intake-linked duplicates merge into the earlier lead from the lead page; nothing lost; rollback tested. See docs/MERGE-DUPLICATES.md | manual merge of two normal leads, contacts and undo not built |
| L-review | **Ask for a review** after a won job | Podium, Birdeye, Jobber | **BUILT** (13 Nov 2026): Settings > Reviews, one-press draft, asked only if really sent, 30-day guard. See docs/REVIEW-REQUESTS.md | no automatic asking, no review monitoring or replies |
| L-calendar | **Meetings in your own calendar** | Pipedrive, HubSpot, Close | **BUILT** (13 Nov 2026): private read-only subscription address per person; two-way Google/Outlook sync **LATER** (needs owner app approval). See docs/CALENDAR-AND-APP.md | |
| L-pwa | **Installable phone app** | most CRMs have a native app | **BUILT** (13 Nov 2026) as an installable web app with an offline page; no push, no offline data | native store apps not built |
| L11 | **Layer mode**: push leads into the client's own HubSpot, Pipedrive or Google Sheet | n/a | **BUILT** (13 Nov 2026, see docs/CONNECTORS.md; not yet tested against live vendor accounts) | was PLAN after #4; Zendesk Sell users must move by 31 Aug 2027 |

Open owner decisions from the matrix (not built, not planned): website chat widget, email open tracking (conflicts with the honest-state rule), an AI assistant that answers customers, a free tier.
Deliberately not chased: marketing campaigns, landing pages, automatic email sequences, quotes and invoices, inventory, tickets, projects, custom objects, territories, a marketplace, an ERP suite.
