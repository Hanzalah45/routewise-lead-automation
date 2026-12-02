# Routewise: first-day walkthrough as a new, non-technical customer

Date: 12 November 2026. Method: a brand-new person (a dental clinic owner, "Emma Scott") used the product in a real browser from the
public website to answering her first lead, with no knowledge of how it works. Every screen was read for words, layout, errors and
what happens when something is left empty or filled in wrongly. Then the same journey was written as an automated test
(`tests/Feature/UserJourneyTest.php`) so it is checked on every change.

Legend: **FIXED** = changed and tested in this round. **OPEN** = found, not changed yet (with the reason).

## What worked well

- The website says in one sentence what the product does, and "Start free trial" is the obvious button.
- Sign-up says what it will cost (nothing, no card) and each mistake has its own plain message.
- "Check your email" page is clear and offers "Send the link again" and "Use a different account".
- Today shows who is waiting, how long is left, and what to do (Call / Email). A first reply is recorded in two clicks.
- The lead page says in a sentence what to do next, and why the lead belongs to the owner it is with.
- Empty pages (Inbox, Calls, Pipeline) explain themselves instead of showing a blank screen.
- Settings is grouped by what you are trying to do, and Sign out is there.

## Fixed in this round

| # | Where | What a new person experienced | Change |
|---|-------|-------------------------------|--------|
| 1 | First lead | The first lead went to "Sample Owner One" (a made-up person) and the alert email to a made-up address: Emma was told nothing. With no practice leads, a lead would land with nobody at all. | The person who signs up is now the first owner, the backup owner, and the address told when a deadline is missed. |
| 2 | Lead page | After answering, the page said "Alex was answered 1 second before." (before what?) | Now "was answered 1 minute ago." |
| 3 | Lead page, Activity | A first contact made in time had a red warning triangle, like a problem. | Shown as a normal, green message. |
| 4 | Today | A brand-new person saw "Alerts are not going out the way you set them" before setting anything: alarming and confusing. | Now "Some alerts cannot reach anyone yet." with the same link to fix it. |
| 5 | Today | Practice leads looked like real ones, and the way to remove them was at the bottom of Workspace settings. | A note on Today says they are practice leads, that alerts for them go to made-up people, and links straight to "Remove sample data". |
| 6 | Lead sources | The page was only for programmers (signatures, status codes 201/401/403, curl). A clinic owner could not tell how to connect a website form. | A plain-English box on top: the four ways to get leads in, and a ready-to-send note for the web developer with the address filled in. With no source yet it says "Start here". |
| 7 | Team, invitation | With no email service, the invitation link appeared in a message that disappeared after 6 seconds and was shown nowhere else. | The message now stays until it is closed. |
| 8 | Follow-ups | The page opened on "Overdue", which is empty for a new person, so the follow-up she had just planned seemed lost. | Opens on the first tab that has something (Overdue, then Due today, then Upcoming). |
| 9 | Keyboard | No way to skip the menu; Escape did not close the delete question or the people list. | Skip link; Escape closes both and keeps the keyboard where it was. (Earlier round.) |
| 10 | Today on a small screen | Between phone and laptop width clicking a lead only highlighted it; the side panel that opens it is hidden there, so a lead could not be opened. | The lead's name is a real link on every width. |
| 11 | Send test lead | The message was "Test lead accepted (HTTP 201): scored 80, status synced." | "Test lead received. It scored 80, so it is rated hot. It is on your Leads list..." and a plain refusal message. |
| 12 | Onboarding | Time zone was a list of codes (Asia/Karachi) and country had no explanation. | Zones read "Asia / Karachi (UTC+05:00)"; country says it decides how phone numbers are read. |
| 13 | Leads list | An answered lead still wore the "Fast track" tag. | Fast track shows only while waiting; an answered lead shows a green "Answered". |
| 14 | Website home | Claimed "nothing is emailed or posted to Slack yet", which is no longer true. | Now says the chosen people are told by email, and by Slack or WhatsApp where connected. |
| 15 | Integrations | Every card was written for a programmer (Phone number ID, Utility template, OAuth), with no steps and no way to test email. | Each card now starts in plain words: what you get, how it stands right now, numbered steps, and whether you can skip it. The technical text moved under "Technical details". A "Send me a test email" button tells the truth about whether email works. |
| 16 | Words | "Owner" meant three things (the person leads go to, a login role, the person who owns the workspace), and "Owners", "People", "Teams" and "Custom roles" sounded alike. | The page is now "Lead owners" and says in one line how it differs from "People and roles" (and the other way round). The top login role is shown as "Account owner" everywhere (the stored value is unchanged). |
| 17 | Calls | The menu had "Calls" for everyone, but with no phone system the page was empty, called "Scorecards and call rules", and mixed settings with the list. | "Calls" is in the menu (and the phone bar) only when a phone system is connected or calls exist; Settings always lists it. The page is "Calls and call rules" and, with no phone system, says plainly that there is nothing to show and that the Call button on each lead still opens your own phone. |
| 18 | Sign-out | On Today the Sign out button was an icon only, easy to miss for someone new. | The wide menu now has a written "Sign out" row under "Dark mode". On a phone, which has no side menu, it is at the bottom of Settings. |
| 19 | Leads list, medium window | On an ordinary window (about 835 px) the Owner, Temperature and Received columns did not sit under their headers: each row wrapped and cells landed in the wrong place. | Owner and Source are columns only on wide screens; below that they sit under the name ("Owner: Maya Brooks · Website form") and a row never wraps. |
| 20 | Calls | The column headers ran into each other ("CALLRESULT AND LENGTH") and the page scrolled sideways. | The header has room for the round icon and shows only where every column fits; narrower, each call is a card. |
| 21 | Audit log, Deliveries, Coaching | Same: headers and rows out of step, headers overlapping. | Header and rows share one width and scroll sideways together. |
| 22 | All search boxes | The search only worked after pressing Enter, and emptying the box needed Enter again. | Leads, Contacts, Companies and Today search by themselves a moment after typing stops, and again when the box is emptied; the cursor is put back so typing continues. |
| 23 | Leads list | With nothing to show ("No leads match these filters") the "Export" and "Export selected (CSV)" buttons were still there. | Both appear only when there is something to export. |
| 24 | Forms | One mistake was said twice: under the field and again in a message at the top ("Not saved. Email is required."). | The top message is dropped when the field already says it. |
| 25 | Messages | A message floated over the page title and could hide buttons (the long invitation link covered "People and roles"). | Messages are part of the page, at the top, in the flow. |
| 26 | Menu | The sign-out icon was cut off by a long email address. | Written "Sign out" row (see 18); the full email is a tooltip. |
| 27 | Pipeline | A deal card could not be dragged to another column; only its small menu moved it, and the notice did not say which deal moved. | Cards drag between columns (the menu stays for keyboards and phones, and the question before a deal is closed as won or lost still applies). The notice says: Moved "Northbeam Logistics - inbound lead" to Qualified. |
| 28 | Lead owners | The "backup owner" form crashed (500) when sent a list instead of one choice. | Refused with a message. Found by the new sweep below. |
| 29 | Adding a lead twice | The second entry of the same person showed a red error box ("This person already exists...") though nothing failed. | Shown as a plain notice; the same goes for a lead held back for consent. |
| 30 | Forms far down a page | A refused follow-up reloaded the page at the top, with the form far below, so the person did not see what was wrong. | The first field with a problem is scrolled into view and given the cursor, on every page. The follow-up fields now say what is wrong under themselves. |
| 31 | Lead page, medium window | The name, the one-line summary and the chips were squeezed into a narrow strip beside the clock ("Holly / Davis"). | Below the wide layout the header stacks: name, then clock and buttons. |
| 32 | Lead page, medium window | "I already contacted them", the most important action after calling, sat under the whole activity list. | A link under the Call button ("Already contacted? Record it") opens it and puts the cursor in it. |
| 33 | Deal amount | "-500" got "Enter the amount as a number", which is wrong: it is a number. | Says: a positive number, no letters, no minus sign, at most two decimals. |
| 34 | Response time | Errors read "Minutes hot must be at least 1", and the top of the page repeated the sentence already under the field. | "Hot lead deadline (minutes) must be at least 1." once, under the field. The same repeated banner was removed from Alerts and Pipeline stages. |
| 35 | CSV import preview | The preview table was cramped at a medium window. | Column widths fixed so every column is readable. |
| 36 | CSV import: reply clocks | An imported list of past customers got "Reply due in 3 hours" clocks and would have alerted the owners about every row. | Imports are quiet by default: no reply timer, no instant reply, no alerts. A box on the mapping page ("Start the reply timer and tell the owners") turns them on for fresh leads. |
| 37 | CSV import result | "Failed" sounded like the product broke when rows just had missing or invalid details. | Now "Not imported (missing or invalid details)" and "Skipped (already leads)". |
| 38 | Deal page, no amount | "Not set" appeared twice (a big figure and a chip). | One chip: "Amount not set". |
| 39 | Edit deal | The stage hint said "A new deal starts in the first open stage" even when editing; "Reason for losing" showed on a new deal. | Edit says moving to Won or Lost closes the deal; the reason field only shows when editing. |
| 40 | Scoring rules | A wrong value said "Points must be between -100 and 100" without saying which rule. | The rule is named and its field marked; the top says "Fix the rules marked below". |
| 41 | Pipeline stages, medium window | Percent label and arrow buttons wrapped onto extra lines. | Each stage fits on one row. |
| 42 | Today with a search | "Live · updated" wrapped and crowded the counts; "first replies sent today" ignored the search without saying so. | Own line at medium width; label says "(all leads)" while filtering. |
| 43 | Sole owner demoting themselves | Message said "owner" while the role is called "Account owner". | Uses "account owner". |

## Still open

Severity: **High** blocks or misleads a new customer; **Medium** slows them down; **Low** polish.

| # | Sev. | Where | Problem | Why it is not changed yet / suggested change |
|---|------|-------|---------|----------------------------------------------|
| A | High | Email | No email is sent anywhere until a real mail service is connected: verification, password reset and invitations all depend on it. A real new customer would be stuck at "Check your email". | Needs the owner's mail account (SendGrid, Mailgun, SES or SMTP). Nothing to change in code. |
| C | High | Website (public pages) | Still no mention of WhatsApp alerts, custom roles or the alert chain, and heavy jargon (signed request, tier, escalation, intake). (The one false claim was corrected, see 14.) | The website redesign and its SEO text are the last item in the plan and need the owner's approval. |
| E | Medium | Integrations | Operator details ("Mail service: log") are now only under "Technical details", but still shown to the customer. In a hosted product the customer should not see how the server is set up. | Decide who manages email: Routewise (hide this) or the customer (explain it). |
| L | Low | Config | The default manager address in the server config is the made-up manager@routewise.test. New workspaces now save their owner's own address, so only a server with no workspace setting is affected. | Listed in `.env.example` as `ROUTEWISE_MANAGER_EMAIL`; set a real address in the server environment before launch. An empty value falls back to the made-up one, which the tests rely on. |
| M | Low | Plans | Prices shown (49 and 129 USD a month) are drafts, and the refund rule is only an idea. | Owner decision. |

## Round two: a real window size and brute force

The first round used a wide window. Round two used the size most people actually have (about 835 px, a half-screen) and sent bad input to
every form. New automated checks: `UiRealUseTest` (search without Enter, no empty export, columns, messages, drag and drop) and
`BadInputNeverCrashesTest`, which sends every signed-in form empty, 9,000 characters long, as markup, and as lists where text is expected,
as an owner, a member and a viewer, against real records and missing ones (about 1,400 requests): none may answer 500.

## Round three: everyday scenarios

Walked in a browser on a 835 px window: sign in again after the session ended (it returns to the page that was asked for), a wrong
password, adding a lead (empty, wrong email and phone, valid, the same person twice), a follow-up in the past, a deal with a bad amount,
a contact with an email that exists, a lead owner with bad country codes and capacity 0, the response-time page with bad numbers, a page
that does not exist, and a form sent with a wrong security token. Checked and fine: every message was plain and kept what was typed; a
wrong token or none is not a hole (Laravel 13 accepts only same-origin browser requests and refuses cross-site ones). Left alone on
purpose: "Reason for losing" shows on a new deal form (small, only used for lost deals); the same lead has a quick page and a full page
by design; scoring words lean to software sales ("pricing", "demo"), so a clinic's "I need a check-up, urgent" is scored cold to warm,
which needs scoring presets per kind of business (a product decision).

## Round four: import and people

Walked a CSV import end to end at 835 px (upload, column guess, preview with 3 ready / 1 existing / 2 invalid, result). Found and fixed the
reply-clock problem above. Still open: a name written "Collins, David" is not turned into "David Collins"; the duplicate-contact error does not
link to the existing contact; Won/Lost confirmation while dragging a card and touch dragging are untested. Not yet walked: changing a role,
revoking an invitation, meetings, inbox reply, editing scoring rules and pipeline stages.

## What was not tested

- A real email arriving, WhatsApp and Slack delivery, and live Stripe (no credentials yet).
- Right-to-left text in Arabic or Hebrew (only the layout was mirrored, with English text).
- A real screen reader (keyboard and structure were checked, not spoken output).
- The public website pages other than the home page, pricing, terms and privacy.
- Very large accounts (thousands of leads) in a browser.

## Automated checks that now guard this journey

- `UserJourneyTest`: website, sign-up, email confirmation, setup, source, signed lead, owner told, answer, note, follow-up, alerts, invitation,
  custom role, plan page, export, every settings page, audit log, sign out and back in (86+ assertions).
- `KeyboardAndRtlTest`: skip link, Escape, no fixed left/right styles in the app.
- `AccountLifecycleTest`: first owner, practice leads banner, plain sources page, invitation link.
- The existing suite (all other features), run before every commit.
