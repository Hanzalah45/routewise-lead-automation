# Routewise capability audit

Audit of the code and the running app against the master build directive. Status words follow the directive:
**Implemented in code**, **Tested locally**, **Verified against live provider**, **Awaiting credentials or account setup**,
**Unsupported by current provider or account**, **Not implemented**.

Nothing here has been verified against a live external provider. Everything marked "tested locally" ran against this
app, a local database, fake mailers or faked provider responses.

Audit date: 2026-10-30. Baseline commit: `634d08f`. Suite at baseline: 324 tests passing.

## 1. Lead intake, scoring, routing, response clock

| Capability | Status | Evidence |
|---|---|---|
| Signed webhook intake (HMAC, 5 minute window, replay answer) | Tested locally | Real signed requests sent to the running app: valid 201, wrong secret / stale / unsigned 401. |
| Duplicate detection (email or phone) | Tested locally | Same phone sent twice: second lead linked as duplicate, not doubled. |
| Scoring rules, tiers (hot 70, warm 35), fired rules stored | Tested locally | Seen on a real lead record and the Scoring screen. |
| Routing by region, segment, daily capacity, reason stored | Tested locally | Reason text stored on the lead. |
| Response clock, fast track, escalation, "reassign when another owner has capacity" | Tested locally | `sla:check` run on a backdated lead: breached, level 1. The reassignment branch itself is covered by unit tests only. |
| Escalation alerts to managers and owners | **Not implemented as delivery.** Written to `outbox_messages` only. Nothing is emailed or posted to Slack. |
| Instant first reply | Implemented in code; WhatsApp only; never sent (no connected account); recorded as simulated. Default switch is ON. |

## 2. CRM

| Capability | Status |
|---|---|
| Contacts, companies, deals, pipeline board, tasks/activities | Tested locally |
| Contacts CSV import (atomic) and export | Tested locally. **Leads have no import or export.** |
| Pipeline report (open, weighted, forecast by month, win rate, sources, owners, stalled) | Tested locally. Weighted view uses the workspace's own stage probabilities. |
| Rule-based automations | Tested locally |
| Lead timeline (`lead_events`) | Implemented in code, shown on the lead page. Covers intake, score, route, SLA, CRM sync, messages. No call, email or follow-up events exist yet. |

## 3. Gaps against the directive (found by reading the code)

| Directive item | Finding |
|---|---|
| Manual lead creation (4.1) | **Done in stage 1 (tested locally, driven in a real browser).** New lead form for member and above; goes through the normal pipeline (spam and duplicate checks, score, route, response clock, CRM) from a hidden per-workspace Manual source; no automatic first message goes out; counts against the monthly lead limit. Not yet built: preferred channel, custom fields, separate email and WhatsApp permissions (only one consent tick). |
| Manual Hot/Warm/Cold separate from score (4.2) | **Done in stage 1 (tested locally).** `leads.tier` stays the calculated value; `leads.temperature` is the person's choice with who, when and why, and history on the lead and in the audit log. A re-score never changes it. SLA deadlines still follow the calculated tier (existing rule unchanged). Not yet built: automation or AI suggested temperature, a temperature filter on the list. |
| Lead import and export (4.3, 4.4) | **Done in stage 5 (tested locally, driven in a real browser).** CSV import wizard: upload, column mapping with a first guess, a review that saves nothing, then the run; duplicates inside the file and against existing leads are found and handled by a chosen policy (skip, fill empty fields only, or keep as linked duplicates); every row ends created, updated, skipped or failed and the not-created rows are downloadable with a reason; large files (over 500 rows) run on the queue and need a worker; the plan limit is enforced row by row; reruns do not duplicate. Export to CSV with the list filters plus temperature and dates, for managers, admins and owners only, limited to leads the person may read, without the customer message, audited. **Not built: Excel (.xlsx) files (save as CSV), selecting individual leads to export.** |
| Roles (5.1) | **Stage 2 (tested locally, driven in a real browser).** A workspace setting limits members to their own leads (assigned to their linked owner profile, or entered by them); managers, admins, owners and viewers read all. Enforced on the lead list, lead page (404 for others), every lead action, the dashboard, the lead-based reports, and the delivery and outbox logs (closed to a limited member). New workspaces start limited; workspaces that never saved the setting keep reading everything. **Stage 4 extended this to contacts, companies, deals, the pipeline report, the contact export and import (records a member creates are theirs; a member cannot overwrite or link to records they may not read).** No Teams model, so a manager sees the whole workspace. A viewer is not limited. |
| Owners vs users | **Done in stage 2.** `owners.user_id` links an owner profile to one login (admin only, active member of this workspace, one profile per login). The link is explicit; nothing is guessed from an email address. A limited member who is not linked sees only the leads they entered. |
| Configurable permissions (5.2) | **Not implemented.** Roles map to fixed gates. |
| Assignment history (5.3) | **Improved in stage 2.** A reassignment records previous owner, new owner, actor and an optional reason on the lead timeline (with ids) and in the audit log, queues a note for the new owner (recorded in the outbox, not emailed), and members may only reassign when the workspace allows it. Not yet built: a deactivated-user flow, follow-up ownership transfer. |
| Pipeline amounts (6.1) | **Done in stage 3 (tested locally, driven in a real browser).** A deal's amount is "Not set" until a person enters it (never zero, never copied from a lead message). Each amount is Estimated or Confirmed; a figure saved with no choice is Estimated. Who set it, when and the source are stored, and every change is kept in `deal_amount_changes` and the audit log. Amounts that existed before tracking are marked Estimated with source "unknown". Money maths uses integers and strings only (exact cents, weighted summed exactly and rounded once). Reports show Confirmed, Estimated and Not set apart, per currency, with a separate Won revenue and a documented weighted figure; the board shows a not-set count per stage. Not yet built: currency conversion rules (none: currencies are never combined), a permission limiting who may confirm, amounts on leads rather than deals. |
| Integrations settings page (7) | **Stage 7 (tested locally, driven in a real browser).** `/settings/integrations` lists every connection with one vocabulary (Available, Connected, Setup required, Built not verified, Not built), what each needs, and facts such as the mail service in use and whether the platform webhook secrets are set. WhatsApp credentials (phone number ID, access token, optional template) can be connected and disconnected by admins and owners; the token is stored encrypted, never shown again, never put in the session or audit log, and one phone number belongs to one workspace. Not built: checking the credentials against Meta, OAuth flows, health checks, user/extension mapping. Zoom, Gmail/Outlook and calendars are listed as Not built with their prerequisites. |
| Communication policy settings (8) | Partly. New workspaces start with the automatic first reply OFF (existing workspaces keep their setting); a message is only ever recorded as "recorded", never "sent", until a number is connected; one automatic reply per lead; no automatic message for manual or imported leads; a failed send is not moved to another channel. Not built: channel choice, templates editor, after-hours behaviour, cooldown settings, consent rules beyond the consent flag, human-handover rules (there is no autonomous conversation to hand over). |
| Email integration (9) | **Stage 8 (tested locally, SMTP wire format checked against a local sink).** A person can email a lead from the lead page (subject, plain text). It goes from the platform address with the sender's name, replies go to the sender's own address, subject line breaks are stripped, consent and closed leads are respected. The record says exactly what happened: "Handed to the mail service", "Recorded, not delivered" when the mail service is log, array or null, or "Failed" with the reason; only a message really handed over counts as first contact, and it never switches channel. **Not built: reading or syncing mailboxes (Gmail, Outlook, OAuth), threading, an unmatched inbox, attachments, drafts, delivery receipts, bounce handling. Customer replies are not visible in Routewise. Never sent through a real provider: that needs the operator's SMTP account and a sender domain with SPF and DKIM.** |
| WhatsApp (10) | Built from Meta's documentation and tested with signed fake payloads. No connect screen. Never run on a live number. **Awaiting credentials or account setup** (Meta business account). |
| Zoom Phone (11-13) | **Stage 9 (tested locally, signed events delivered to the real endpoint in a real browser; never run against a live Zoom account: Awaiting credentials).** Admins save a webhook secret token (encrypted, never shown again) and get a per-workspace address for the Zoom app. Signatures follow Zoom's documented v0 HMAC scheme with a 5 minute window, endpoint validation is answered, duplicates are ignored, an unknown key is 404, another Zoom account is refused. Call events become one record per call (ringing, answered, missed, rejected, voicemail, ended, element report with talk time and recording id). A call joins a lead only when exactly one lead has the number; otherwise it waits in an Unmatched queue for a manager. The timeline gets one entry per call, and an answered call is never counted as first contact until a person confirms it. Attempts are numbered with the gap since the previous call. **Stage 9b (tested locally against faked Zoom responses; Awaiting credentials):** Server-to-Server OAuth (account id, client id, client secret stored encrypted, token cached, never shown), a "Check with Zoom" button, hourly and on-demand call history read that fills missed events idempotently, and a "Call in Zoom Phone" link (`zoomphonecall:`, unconfirmed on a real Zoom install) beside the `tel:` link. **Not built: live monitoring (Zoom does not expose it through events).** |
| Recordings, transcripts, AI summaries (12) | **Stage 9b (tested locally against faked Zoom responses; Awaiting credentials).** A recording is played through Routewise for managers only (the Zoom token never reaches the browser, only zoom.us https addresses are fetched, every play is audited). Not built: transcripts and AI summaries (need a transcription provider). |
| Call review and monitoring (13) | **Partly (stage 9, tested locally).** A manager marks a call reviewed with a note that goes on the lead; unreviewed, unmatched and missed queues exist. Not built: scorecards, coaching, live listen/whisper/barge (not offered by the event feed). |
| Follow-up accountability (15) | **Stage 6 (tested locally, driven in a real browser).** A lead carries planned next actions (call, email, WhatsApp, other) with an exact time stored in UTC and shown in the workspace time zone; they can be completed with an outcome, moved with a reason (history kept) or cancelled, and a lead with no next step after a first contact is listed. The scheduler (`followups:check`, every minute, needs `schedule:work` or a cron entry) reminds the owner when one falls due and tells the manager if it is still open after the grace period (60 minutes, `ROUTEWISE_FOLLOWUP_GRACE`); each happens once per follow-up and both are recorded in the outbox, **not sent**. Reassigning a lead hands its open follow-ups to the new owner. Lists respect the member scope. Not built: business-hours and holiday calendars for reminders, retry rules, call dispositions, detecting missed calls or unanswered messages (they need the call and email integrations). |
| AI lead response and handover (16) | **Stage 10 (tested locally with faked provider responses, driven in a real browser; no AI provider has ever been called live).** "Suggest a draft" on the email and WhatsApp forms writes text into the form for a person to read, change and send; every draft is labelled (default "Template (not AI)", or Anthropic/OpenAI when a key is configured by the operator), nothing is sent or stored as a message, and a draft is never first contact. An AI draft that names a price, percentage, promise, legal term, link or phone number is discarded for the template; a provider failure falls back to the template; lead text is sent as quoted untrusted data. Handover is rule-based wording (price, asked for a person, complaint or legal words, request to stop): the lead gets a "Needs a person" banner and list tag, the owner gets a recorded alert, and a request to stop withdraws consent so no channel will send to it. A person sending, or pressing "Mark as handled", clears it. **Not built: an autonomous AI that converses with leads (deliberately: it would need consent rules, business-hours rules and a live provider), per-workspace AI keys, sentiment models.** |
| New-lead alerts (17) | Recorded in the outbox only (a "Slack hot lead" row and an owner email row). Not delivered. |
| Shared inbox (18) | **Not implemented.** |
| Calendar (19) | **Not implemented.** |
| Billing (20) | Plans, limits, trial expiry and read-only mode are enforced. **No payment provider**; nothing can be purchased. |
| CSP header (21) | Not set on this app. |

## 4. Order of work

Following the directive's own priorities, in stages that each end with a green suite and a local commit:

1. **Stage 1 (P0): manual lead creation and manual Hot/Warm/Cold** (done, see section 3).
2. **Amount integrity** (done, see section 3).
3. **Lead import and export** (done, see section 3).
4. **Record-level access** (done for leads and CRM records). Still to do: a Teams model for managers, configurable per-permission roles.
5. **Stage 5 (P0/P1): the timeline as a typed event model** that other channels can write to.
6. **Stage 6 (P1): integrations settings page and communication policy**, with external messaging off by default.
7. **Stage 7 (P1): email** (provider OAuth, threading, unmatched inbox). Needs a real mailbox and credentials.
8. **Later (P2/P3): Zoom Phone, recordings, call review, follow-up accountability, AI handover, calendar.** Each needs external accounts and approvals that cannot be created from this repository.

External dependencies that cannot be resolved from code: Meta business verification and a WhatsApp number; a Zoom
Phone licence and a Zoom developer app with approved scopes; a Google or Microsoft OAuth application; a payment
provider; legal review of terms, privacy, recording consent and email rules.
