# Merging duplicate enquiries

Plain words for clients: **"No double entries"**. When the same person sends a second enquiry, intake already links it to the earlier lead as a duplicate (it is not counted in reports and gets no reply clock). Merging turns the two into one lead with one history.

## Where
On a lead's page (`/leads/{lead}/focus`), at the top of the right-hand column:
- On a **duplicate**: "Same person as an earlier lead" with **Open the earlier lead** and **Merge into the earlier lead**.
- On the **earlier lead**: "N later enquiries from the same person" (date and the start of what they wrote), and **Merge into this lead** for all of them.
Anyone who can work leads may merge; viewers see the notice only. A confirm card explains what moves. Every merge can be undone for 30 days (see below).

## What a merge does
- **Moves** the duplicate's history, messages, follow-ups, meetings, calls, queued alerts and tags to the earlier lead.
- **Fills blanks only**: phone, company, job title, country, consent, ad data and your own fields are copied onto the earlier lead only where it has nothing. Nothing the earlier lead has is overwritten.
- **Keeps what they wrote the second time** as a note on the earlier lead ("Second enquiry, received 13 Nov, 13:50: ...").
- Leaves the earlier lead's **owner, score, tier and reply clock** untouched, and adds a "merged" line to its history and one audit-log line.
- Then **removes the empty duplicate row**. Everything happens in one transaction: if any step fails nothing is changed (tested).

## Refused, with the reason
A lead that is not a linked duplicate; an earlier lead you may not read (for example a member who only sees their own leads); an earlier lead that is itself a duplicate or marked spam; leads whose personal data was erased. Merging the same duplicate twice finds nothing (the row is gone).

## Merging two ordinary leads by hand
On any lead that is not a duplicate or spam, the right-hand column has **Same person twice? > Merge another lead into this one**. Search the other lead by name, email or phone, press **Merge into this lead**. This lead stays; the picked lead's history, messages, follow-ups, meetings, calls and tags move here, blanks are filled, what they wrote is kept as a note, and the picked lead's page is removed. Same rules and same refusals as above, plus: a lead cannot be merged into itself, and you can only pick leads you may open.

## Undo (30 days)
Every merge, automatic-duplicate or manual, saves a copy of the removed lead and a list of what moved (table `lead_merges`). Under **Same person twice?** the lead that stayed lists its recent merges with **Undo merge**. Undo brings the removed lead back under its old id with every field as it was, sends its history, messages, follow-ups, meetings, calls, alerts, CRM attempt log and delivery log home, takes back the tags and blank-fills the merge added, and removes the note and "merged" line the merge wrote. Things done on the lead that stayed after the merge (new notes, messages) stay there, and a field someone changed after the merge is not reverted.
- Refused with a reason: already undone, older than 30 days, the lead that stayed is gone or erased, its source was deleted, or the same enquiry was received again since.
- The saved copy holds personal data, so it is deleted after 30 days (`routewise:prune`) and by a privacy erase of the person (Settings > Privacy requests lists it as "Saved copies of merged leads").

## Not built
Merging contacts or companies, near-matches (only exact email or phone, as intake already decides), a "possible duplicates" finder, choosing which lead's fields win.

Tests: `tests/Feature/MergeDuplicateTest.php` (7) and `tests/Feature/MergeAnotherLeadTest.php` (10: manual merge, refusals, viewers and other workspaces, exact undo, undo of a duplicate merge, 30-day limit, privacy erase and prune).
