# Merging duplicate enquiries

Plain words for clients: **"No double entries"**. When the same person sends a second enquiry, intake already links it to the earlier lead as a duplicate (it is not counted in reports and gets no reply clock). Merging turns the two into one lead with one history.

## Where
On a lead's page (`/leads/{lead}/focus`), at the top of the right-hand column:
- On a **duplicate**: "Same person as an earlier lead" with **Open the earlier lead** and **Merge into the earlier lead**.
- On the **earlier lead**: "N later enquiries from the same person" (date and the start of what they wrote), and **Merge into this lead** for all of them.
Anyone who can work leads may merge; viewers see the notice only. A confirm card says it cannot be undone.

## What a merge does
- **Moves** the duplicate's history, messages, follow-ups, meetings, calls, queued alerts and tags to the earlier lead.
- **Fills blanks only**: phone, company, job title, country, consent, ad data and your own fields are copied onto the earlier lead only where it has nothing. Nothing the earlier lead has is overwritten.
- **Keeps what they wrote the second time** as a note on the earlier lead ("Second enquiry, received 13 Nov, 13:50: ...").
- Leaves the earlier lead's **owner, score, tier and reply clock** untouched, and adds a "merged" line to its history and one audit-log line.
- Then **removes the empty duplicate row**. Everything happens in one transaction: if any step fails nothing is changed (tested).

## Refused, with the reason
A lead that is not a linked duplicate; an earlier lead you may not read (for example a member who only sees their own leads); an earlier lead that is itself a duplicate or marked spam; leads whose personal data was erased. Merging the same duplicate twice finds nothing (the row is gone).

## Not built
Merging two normal leads by hand (only intake-linked duplicates), merging contacts or companies, undoing a merge, near-matches (only exact email or phone, as intake already decides), a "possible duplicates" finder.

Tests: `tests/Feature/MergeDuplicateTest.php` (7), including a forced failure that proves the rollback.
