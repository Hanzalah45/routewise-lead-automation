# Next steps: close a lead, chase that stops on reply, daily nudge (module #4, 13 Nov 2026)

Goal: after first contact, "nothing planned" must always mean a gap, never "it is finished", and nobody who already answered gets chased.

## Close a lead with a reason
On the lead page: "Close this lead" with a reason (Became a customer, Not interested, Tried several times with no reply, Went to someone else, Wrong number or not a
real enquiry, Another reason) and an optional note (300 characters). Closing:
- cancels the lead's open follow-ups (kept in the history, with the reason),
- stops reply-clock escalation and alerts, takes the lead off Today and out of the "no next step" lists and the Monday report's waiting counts,
- is shown in the Monday report as "Closed without a reply" when nobody had made first contact, so the totals still add up.
"Reopen this lead" (the main button on a closed lead) brings it back; follow-ups cancelled by the close stay cancelled, so a new next step has to be planned.
A closed lead cannot be given a follow-up until it is reopened.

## Chase them if they go quiet
Plans a few follow-up REMINDERS in one go: tomorrow, in 3 and 7 days (or 1, 2, 4 days, or tomorrow only), each at 09:00 in the workspace time, for the chosen way
(call, WhatsApp message or email). Routewise sends nothing; it reminds the owner. One chase at a time per lead. When the customer replies on WhatsApp or by
email, every still-open reminder of the chase is cancelled by itself and the timeline says "{name} replied on WhatsApp, so 3 planned chase reminders were
cancelled. Answer them now." Reminders already done stay done; follow-ups a person planned by hand are never touched; a message that failed to send, or one
from a team member, never stops a chase.

## The nudges
- The lead page says "No next step is planned" when first contact was made, the lead is open and nothing is planned.
- Every morning (08:00 to 11:59 workspace time, `leads:next-steps`, hourly) each active owner who is not away gets one email listing their own leads with no next
  step (up to 10 with links, and a link to the full "No next action" list). Nothing is sent when there is nothing to say; a second email the same day is never sent.
- "No next step" means: first contact made, lead not closed, no open follow-up, no meeting coming up, nothing recorded for 3 days, and its deal is not already won
  or lost. The Monday report and the email use the same definition (`App\Queries\NoNextStep`).

## Not built
Auto-sending the chase messages (deliberately: a person sends), stopping a chase when a Zoom call connects, a lead owner nudge for leads nobody owns, and
closing many leads at once.
