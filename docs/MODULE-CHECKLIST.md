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
| Website request form or widget | Jobber "Take Requests Online", Housecall Pro websites and online booking, ServiceM8 "Simple Online Enquiry" add-on, Pabau booking widget (all verified) | **PLAN #1** |
| Meta (Facebook and Instagram) Lead Ads | Claimed by all three assistants; not on the six vendor pages | **PLAN #1** |
| Google Ads lead forms, Google Local Services | Housecall Pro "Google Local Services", Workiz "Reserve with Google" (verified) | **PLAN #1** (Local Services through email parsing first) |
| Marketplace leads (Angi, Thumbtack, Yelp) | Workiz integrations (verified) | LATER (email parsing, no direct APIs yet) |
| AI reading lead details out of emails | Workiz "AI Leads Capture" (verified) | LATER, part of email-parse in #1 |
| WhatsApp click-to-chat ad capture | Claimed (UAE) | **PLAN #1** |
| Lead source and ad tracking (which ad or channel) | Workiz "Ad & Source Tracking", Housecall Pro lead-source tracking, Cliniko channel comparison (verified) | **PARTIAL**: a sources report exists, no ad or click id captured; add in #1 |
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
| Saved reply templates (text and email) | Jobber "Professional Text & Email Templates" (verified) | **MISSING**, add to #4 |
| Automatic logging of every call, WhatsApp, email | Workiz built-in phone and messages (verified) | **PARTIAL**, **PLAN #3** |
| Voice-note transcription | idea from Gemini | LATER |
| Instagram or Telegram inbox | Kommo (claimed) | LATER / NO |
| Internal notes on a lead | all | **BUILT** |
| Staff alerts (email, WhatsApp) | Jobber push notifications (verified) | **BUILT**; push through a PWA LATER |

## D. Follow-up and automation
| Module | Who has it | Routewise |
|---|---|---|
| Follow-up tasks and reminders | all | **BUILT** |
| Forced next action on every open lead | not seen | **PLAN #4** |
| Automated follow-ups: quote, job, invoice | Jobber (all three, verified) | **PLAN #4** (human-sent, stops on reply) |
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
| Owner leakage report with honest states | not seen | **PLAN #2** |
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
| Integration health monitor | not seen | **PLAN #1** |
| Consent, opt-out, retention, deletion | | **PARTIAL** (WhatsApp STOP, held leads); data deletion and full export **CHECK** |
| QuickBooks, Xero | Jobber, Housecall Pro, ServiceM8 (verified) | **NO** |
| Demo mode and sample data | | **BUILT** |

## What this check added to the plan
Saved reply templates (small, with #4), ad and click id capture (with #1), appointment reminders (with #9), holidays in business hours (check),
data deletion and full export (check), multi-location (check), extra automation triggers (later), attachments on a lead (later).
Missed-call text-back is NOT listed on the official Workiz or Housecall Pro pages; only third-party blogs say they have it, so it is not proven that buyers expect it.
