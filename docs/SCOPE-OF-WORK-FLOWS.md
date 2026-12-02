# Scope of work, flow by flow, with examples

Last updated: 27 Nov 2026. Product working name in the code: Routewise (new name chosen: HizFlow, rename still to do).
Companion file: `docs/PROJECT-SCOPE-AND-TODO.md` (what is done, what is left). This file explains **what the product does, step by step**.

How to read it: each flow says what starts it, what the system does, what a person sees, and a short example. The example business is made up
(a dental clinic with three staff: Olivia, Ryan and Sara, and a manager). Example names and times are for explanation only.
Numbers marked "default" can be changed in Settings. Where something is not built or not proven on a live account, the flow says so.

---

## Flow 1. A new enquiry arrives (intake)

**Starts when:** someone fills in the website form, answers a Facebook or Instagram lead ad, a Google Ads lead form, an n8n or other tool sends a webhook,
a person types a lead in by hand, or a spreadsheet is imported.

**What the system does:**
1. The request must be signed (HMAC-SHA256 plus a timestamp). A request older than 5 minutes (default) is refused, so nobody can replay it.
   Limits: 120 requests a minute per source, 64 KB per request.
2. The data is checked and tidied: name, email, phone (with country code), company, message, source, and campaign details (utm, click ids, ad, page).
3. The same request sent twice is recognised (idempotency) and creates one lead.
4. If the same person is already known (same email or phone), the new request is **linked to the earlier lead** instead of creating a second one.
5. Every attempt, accepted or refused, is written to the delivery log with the reason.

**What a person sees:** the lead appears on Today with a countdown. A refused request shows in Deliveries with the reason ("wrong secret", "old timestamp").

**Example:** On Monday 10:00, Mrs Williams fills in the clinic's website form: "Tooth pain, can I come in today?" The form posts to Routewise. The lead is created
with source "Website form" and the page she came from.

**Not proven yet:** Meta and Google Ads intake is built from their documents and tested with fake signed payloads, not on a live account.

---

## Flow 2. How promising is it, and how fast must we reply (scoring and deadline)

**Starts when:** a lead is created.

**What the system does:**
1. Rules give points: a company email address, a senior job title, buying words in the message (for example "pricing", "appointment", "emergency", "today", "call me").
   Spam words and disposable email domains lower or block the score. Every rule that fired is shown on the lead.
2. Score 70 or more is **hot**, 35 or more is **warm**, the rest are **cold**. Spam is held and not routed.
3. The tier sets the reply deadline (defaults): hot 5 minutes, warm 30 minutes, cold 4 hours. A lead that shows buying intent and high urgency gets a
   5-minute fast track whatever its score.
4. If business hours are on, the clock only runs inside them; closed days (holidays) are skipped.

A person can also set their own hot, warm or cold choice. It is kept apart from the calculated score, with who, when and why, and a re-score never overwrites it.

**What a person sees:** a score, a tier (hot, warm, cold), the rules that fired, and a deadline time.

**Example:** Mrs Williams's message has "pain" and "today". The system marks it hot with high urgency. Deadline: 10:05.

---

## Flow 3. Who gets it (routing)

**Starts when:** a lead has been scored.

**What the system does:** it picks one lead owner, in this order:
1. Owners who cover the lead's country.
2. The right customer type (large or small).
3. The owner with the fewest leads today. Each owner has a daily limit.
Anyone who is **paused**, **away until a date**, or **full** is skipped. If nobody fits, the lead goes to the **backup owner**. If there is no backup owner, it stays
unassigned and the manager address is told.
The reason is written on the lead ("Given to Olivia: covers PK, fewest leads today").

**What a person sees:** the owner's name and the reason on the lead page. The Assignment page lets an admin type a country and see who would get it.

**Example:** Olivia has 2 leads today, Ryan has 4, Sara is away until Friday. Olivia gets Mrs Williams's lead.

---

## Flow 4. The owner is told, and the customer gets an instant reply

**Starts when:** the lead has an owner.

**What the system does:**
1. The owner is alerted (email by default; Slack and WhatsApp when connected). Alerts follow each person's own settings (quiet hours, which alerts). A deadline alert is never held back.
2. If WhatsApp is connected, and the customer agreed to be messaged, an instant reply template goes to the customer. The conversation is saved on the lead.
   Until WhatsApp is connected live, the messages are only recorded and shown, nothing is sent (simulated mode).
3. The same alert is never sent twice. An invalid address is skipped and reported. If alerts cannot be delivered, Today says so at the top and the Outbox lists each one.

**Example:** 10:00:20, Olivia gets an email: "New hot lead: Mrs Williams. Reply by 10:05."

---

## Flow 5. The owner replies in time (the happy path)

**Starts when:** the owner contacts the customer.

**What the person does:** opens the lead from Today, presses Call or Email (or contacts them in their own way), then presses **I already contacted them**,
chooses how (call, WhatsApp, email, meeting), adds a short note, and saves.

**What the system does:** the clock stops. The lead is marked "answered in time" and the response time is stored for the reports. Calls, WhatsApp messages and
emails sent through the product are logged on the lead by themselves, with honest labels: sent, delivered, read, or not sent.

**Then:** the owner plans a **next step** (what, when, a note). It becomes a follow-up reminder.

**Example:** 10:03, Olivia calls Mrs Williams and books her for 3 pm. She presses "I already contacted them" at 10:04. Response time: 4 minutes. The lead leaves the Today queue.

---

## Flow 6. The owner does NOT reply in time: the lead moves to the next person (escalation)

This is the main promise of the product.

**Starts when:** the deadline passes and nobody has recorded first contact.

**What the system does (first missed deadline):**
1. The lead is marked **breached**.
2. If "move to the next best owner" is on (it is on by default), the router picks another owner, never the one who just missed it, and the lead is **reassigned**.
   The CRM owner is updated too.
3. The previous owner, the new owner and the manager address are told, as set in Settings, Alerts.
4. The new owner gets a shorter window (default 15 minutes).
5. The timeline records who had it, who missed it, who has it now, and why.

**Example:** Olivia is with a patient and misses the 10:05 deadline. At 10:05 the lead moves to Ryan (fewest leads among those free). Ryan gets: "Escalated lead for you:
Mrs Williams. Please respond within 15 minutes." Olivia and the manager are told. The lead page shows: "10:05 Deadline missed by Olivia. Reassigned to Ryan. Reason: next best owner."
Ryan calls at 10:12 and records the contact. His response time counts from the original arrival (12 minutes), so the report stays honest.

**If reassigning is switched off:** the lead stays with the same person, who gets more minutes, and the manager is told "not reassigned".
**If nobody else is free:** the lead stays where it is and the alert says "no other owner is available".

---

## Flow 7. Nobody answers even after the move (second deadline)

**Starts when:** the second deadline passes (default 15 minutes after the reassignment).

**What the system does:** the manager address is alerted again and the **clock stops**. Nothing is moved a second time (so a lead cannot bounce around forever).
The lead stays visible as "late, no first contact" in Today and the Monday report until someone answers or closes it.

**Example:** Ryan also misses. At 10:20 the manager gets: "Still no answer: Mrs Williams. Nobody has made contact." The manager calls her.

---

## Flow 8. Nobody is available at all

**Cases and what happens:**
- Every owner is paused, away or full: the lead goes to the **backup owner**.
- There is no backup owner: the lead stays unassigned, the manager address is told, and the lead page says how to fix it (choose a backup owner under Lead owners).
- It arrives outside business hours: the clock starts when the next working period begins.
- The owner is on holiday: set "Away until"; they get no new leads until that date. Their open leads can be handed to someone else in one click (bulk "Give selected to someone").

---

## Flow 9. No next step planned (nothing is forgotten after first contact)

**Starts when:** first contact was made, the lead is open, and nothing is planned.

**What the system does:**
1. The lead page says "No next step is planned".
2. Every morning (08:00 to 11:59 in the workspace time) each active owner who is not away gets one email listing their own leads with no next step (up to 10, with links).
   Nothing is sent when there is nothing to say; never a second email the same day.
3. A lead counts as "no next step" when: first contact was made, it is not closed, no open follow-up, no meeting coming up, nothing recorded for 3 days, and its deal is not already won or lost.
4. A follow-up that stays open 60 minutes (default) after it is due tells the manager.

**Chase (if the customer goes quiet):** one press plans a few reminders (tomorrow, in 3 and 7 days, or 1, 2, 4 days) at 09:00 workspace time, by call, WhatsApp or email.
The product sends nothing by itself; it reminds the owner. When the customer replies on WhatsApp or email, every still-open reminder of that chase is cancelled and the timeline says so.

**Close a lead:** with a reason (became a customer, not interested, tried several times with no reply, went to someone else, wrong number or not a real enquiry, other).
Closing cancels open follow-ups, stops alerts and escalation, and takes the lead off Today. "Reopen this lead" brings it back.

**Example:** Ryan booked Mrs Williams but planned nothing after the visit. Three days later the 09:00 email tells him: "1 lead has no next step". He plans a check-in call.

---

## Flow 10. Conversations (WhatsApp and email)

- **Inbox:** customer replies arrive on the lead's conversation (WhatsApp Cloud API when connected; email through an inbound address). Needs the owner's own Meta business account for WhatsApp.
- **Saved replies:** the owner picks a template; it fills {first_name}, {name}, {my_name}, {business} into the box. It never sends by itself.
- **Notes and mentions:** notes stay on the lead. "Tell" a teammate when saving a note; only people who can open the lead are told.
- **Logging:** nothing to type. A WhatsApp sent from a person's own phone cannot be seen (platform limit), and the product says so.

**Example:** Ryan picks "Appointment confirmed", the box fills with Mrs Williams's first name and the clinic name, he reads it and presses Send.

---

## Flow 10b. Calls, review and coaching (Zoom Phone)

**Starts when:** Zoom Phone is connected and a call happens with a lead (or the owner uses the dialer inside the app, which is off until an admin switches it on).
1. The call is matched to the lead by phone number and logged. Unmatched calls and missed calls go to their own queues.
2. If recording is allowed for the country (it is off until the business sets a policy), managers can play it through the app; the Zoom token never reaches the browser.
3. A transcript and an AI call summary can be added.
4. A manager marks the call **reviewed** with a note (the note also goes on the lead), or scores it on a scorecard and leaves a **coaching note** for that lead owner.
5. The lead owner sees their own coaching notes on the Coaching page and presses "I have read it". Opening the page does not count as read.

**Example:** Ryan's call with Mrs Williams is logged. The manager reviews it: "Good opening, ask about her insurance earlier." Ryan sees the note and confirms.

**Not proven:** built and tested with faked Zoom and AI responses; awaiting real Zoom credentials.

---

## Flow 10c. AI help (optional, always labelled)

- **Suggest a draft:** on the email and WhatsApp boxes, one press writes a draft reply into the box. A person reads, changes and sends it. The product never sends an AI draft by itself.
- **Lead qualification:** by default a rule-based reader labelled "not AI". An admin can switch on OpenAI or Anthropic; the message is treated as untrusted text and a provider failure never blocks a lead.
- No AI provider has been called live yet. Nothing is sent to an AI provider on the public demo.

---

## Flow 11. Built-in CRM

**Starts when:** a lead arrives.

**What the system does:** the lead becomes one contact, one company and one deal, once, with no duplicates. The deal sits on the pipeline board
(New, Qualified, Proposal, Negotiation, Won, Lost; stages can be renamed). Tasks, notes, deal amount, win and loss reasons, tags, saved filters, one search box, your own fields (up to 15),
CSV import with column matching and CSV export all work on this data. A deleted contact, company or deal goes to a 30-day trash with an Undo.

**Layer mode:** a client who keeps HubSpot, Pipedrive or a Google Sheet can have the lead pushed there too.
The push is tried up to 5 times, waiting 30 seconds, 2 minutes, 10 minutes, 30 minutes between tries; after that it goes to a "needs attention" list and a person can press retry.
Built and tested with faked responses; **not yet run on live vendor accounts**.

**Duplicates:** a lead linked at intake can be merged into the earlier lead from its page; nothing is lost and the merge can be rolled back.

---

## Flow 12. Booking, reminders and no-shows

- A public booking page lets a customer pick a time; the meeting is created and the owner reminded (60 minutes before, default).
- Each person has a private calendar subscription address, so meetings show in their own calendar (read-only; two-way Google and Outlook sync is not built).
- A no-show can be followed up with a planned reminder, and one press writes a "pick a new time" email (with the booking link) into the email box. A person reads it and sends it.

---

## Flow 13. After a job: ask for a review

**Starts when:** a deal is won.
**What happens:** one press writes a review request with the business's Google link. The owner reads it and sends it. It counts as asked only if it was really sent,
and the same customer is not asked again for 30 days. No automatic sending, no review monitoring.

---

## Flow 14. The owner's view: are we losing enquiries? (reports)

- **Today:** everyone waiting for a first reply, most urgent first, refreshed about every 20 seconds.
- **Monday report** (a page and a weekly email on Monday morning): enquiries missed, answered late, still waiting, closed without a reply, each with the proof (who, when).
  The totals always add up.
- **Sources, calls and pipeline reports:** which source brings leads that answer and close; calls by person; weighted value of open deals.
- **Reply speed check:** upload a spreadsheet of old leads and see how long people waited.
- **Connection watch:** if a form, WhatsApp or email stops sending leads, an alert goes out the same day.

**Example:** On Monday the owner reads: "Last week 38 enquiries. 31 answered in time, 5 answered late, 2 never answered. Biggest late source: Instagram ads." Each number links to the leads.

---

## Flow 15. People, roles and who sees what

- **Roles:** Account owner, Admin, Manager, Member, Viewer. A member sees only their own leads (or their team's). A workspace always keeps one account owner.
- **Custom roles** (Growth plan and trial): a name, a base role, which leads it reads, and four switches (export, review calls, delete any record, give leads to others). Never admin or owner.
- **Lead owners vs logins:** a lead owner is someone leads are given to; a login is someone who signs in. They can be linked. This is the most confusing part for new users, so the manual explains it first.
- **Invitations:** by email; if email is not connected, the link is shown once and must be copied.
- **Security:** two-step sign-in, a full audit log, every workspace separated from every other.

---

## Flow 16. Privacy, data and safety

- **Delete or export one person's data on request:** find by email or phone, download as JSON, erase. Leads stay as "Erased person" so reports remain true.
  Backups and outside systems are not reached; the business must state its backup retention.
- **Trash:** personal data stays in the trash up to 30 days; a privacy erase also clears the trash copy.
- **Backups:** encrypted nightly backup and a restore drill, once the operator sets a passphrase.
- **Retention:** a workspace whose trial or paid period ended stays readable and exportable for 30 days, owners are warned 7 days before, then data is deleted. Automatic deleting is **off** until the operator switches it on.

---

## Flow 17. Trial, plans and billing

1. A visitor presses Start free trial, gives name, email and a password, confirms the email, and sets up the workspace (business name, country, time zone, kind of business).
2. 14 days free, no card. Optional practice leads are loaded and removed in one click.
3. After 14 days the workspace is **read-only** (nothing is lost).
4. Plans (Starter, Growth) and the founding pilot are shown; prices are drafts until the owner confirms them. Stripe handles payment for the product's own subscription.
   **Not run in live mode yet.** Nothing can be bought today.

---

## Flow 18. The public website

- Home page with the real product screens, pricing (free trial and a founding pilot), FAQ, and a founder note ("From the team").
- Sections for customer logos and quotes appear only when a real, approved entry exists. No invented numbers, logos or reviews.
- Legal pages are drafts until the owner gives the missing facts and a lawyer reviews them.

---

## Flow 19. A first-day walk-through (everything together)

| Time | What happens | Flow |
|---|---|---|
| 09:55 | Clinic signs up, connects the website form, presses Send test lead | 17, 1 |
| 10:00 | Mrs Williams fills in the form: "Tooth pain, today?" | 1 |
| 10:00 | Scored hot (pain, today). Deadline 10:05. Given to Olivia | 2, 3 |
| 10:00 | Olivia is emailed; Mrs Williams gets an instant reply (if WhatsApp is live) | 4 |
| 10:05 | Olivia has not answered. Lead moves to Ryan. Olivia and manager told | 6 |
| 10:12 | Ryan calls, books 3 pm, presses "I already contacted them" | 5 |
| 10:13 | Ryan plans a follow-up for the day after the visit | 9 |
| 15:00 | Visit. Next day Ryan marks the deal won and presses Ask for a review | 11, 13 |
| Monday | Owner reads the Monday report: this lead shows as "answered late, 12 min, escalated once" | 14 |

---

## What is not part of these flows

Two-way SMS and a real phone line, missed-call text-back, two-way calendar sync, email parsing for marketplace leads, Zapier and Make, quotes, invoices, job scheduling and
mass marketing. See `docs/PROJECT-SCOPE-AND-TODO.md`, sections 5 to 8.
