# Monday report (module #2, built 13 Nov 2026)

Page: Settings > "Monday report (missed leads)" (`/reports/missed-leads`, 7, 14 or 30 days). Email: `report:monday`, run every hour, sends only on
Monday 08:00 to 11:59 in the workspace's own time, once a week, to the owners and admins, and says nothing in a week with nothing to report.

## The five states (every lead in exactly one, so the numbers add up)
| State | Meaning |
|---|---|
| Answered in time | a person recorded first contact before the deadline |
| Answered late | a person recorded first contact after the deadline |
| Waiting, past the deadline | nobody has made first contact and the deadline has passed (or it escalated twice) |
| Waiting, still in time | nobody yet, deadline not passed |
| No deadline running | for example a lead typed in by hand |

Spam, duplicates and leads without consent are never counted. Only leads the signed-in person may see are counted.

## Honesty rules
- First contact is only ever recorded by a person (a call, a message, an email they sent). The automatic first reply is not first contact.
- Money is the estimated value written on open deals that nobody touched for 14 days, per currency, never converted, and never called lost revenue.
- "Contacted, then nothing": first contact was made, then no open follow-up, no meeting coming up, nothing recorded for 3 days, and the deal (if any) is not already won or lost.
- "Handed on, then answered": leads escalated to someone else after a missed deadline that have since had first contact.

## Known limits
- "Typical wait" is the middle value of the leads that were contacted; with a few leads it moves a lot.
- Out-of-hours leads follow the workspace's reply-deadline rules; the report does not add its own business-hours logic.
- The owners' own corrections of a wrong "contacted" claim (with an audit trail) are not built yet.
