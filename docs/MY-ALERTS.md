# My alerts: each person's own say over their emails

Where: **Settings > My alerts** (every role, each person edits only their own). Plain words for clients: **"Quiet hours"** and **"Which emails I want"**.

## What a person can set
- **Quiet hours** (from, until, in the workspace's time zone; may run past midnight, for example 22:00 to 07:00). Courtesy emails that come due in that window wait and go out when it ends. A waiting email is left exactly as it was: it is not a failed try and it is shown as pending on the Outbox page.
- **Three switches** (all on by default): a new lead is given to me; a teammate tells me about a lead; my daily "no next step" reminder. A switched-off email is **skipped with the reason written on it** ("Mia Manager switched this kind of email off in their alert settings"), never silently dropped.

## What is never touched (the page says so)
Anything without a courtesy kind: a missed first reply, "still unanswered", the Monday report, the safety-net alert to the manager address when a lead has nobody to take it, test alerts. These are what stops a customer being missed, so no personal setting can hold them back or switch them off. This is deliberate: accountability is the product.

## How it works
- Each queued email gets a `kind`: `arrived`, `mention`, `nudge`, or empty (urgent). Only the first three obey settings. New kinds must be added on purpose in `AlertPreference::KINDS`.
- The check runs at the moment of sending (`OutboxDelivery` via `AlertPreferenceCheck`), so settings changed after an email was queued still apply. It matches the recipient address to a login in this workspace (ignoring case). Owners without a login have no settings page and get everything.
- Settings belong to one workspace: the same person in two workspaces sets each separately.
- Slack and WhatsApp alerts are not affected (WhatsApp already has its own consent and daily limit).

## Holidays and closed days
Already built earlier: Settings > Response time lets a workspace mark closed days, which do not count towards a reply deadline, and a person can be marked away so they get no new leads (`tests/Feature/AwayAndClosedDaysTest.php`).

## Tests
`tests/Feature/AlertPreferencesTest.php` (10): every role may edit their own, times checked and both-or-neither, the window across midnight and within a day, courtesy emails waiting and then sent, urgent rows never held or muted even with everything off, switched-off kinds skipped with a reason, people without settings or a login, other workspaces ignored, address case, and where the kinds come from.
