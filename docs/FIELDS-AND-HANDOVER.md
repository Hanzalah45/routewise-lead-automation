# Your own fields, and giving leads to someone in one click

Plain words for clients: **"Your own fields"** (add the details your business needs) and **"Hand over in one click"** (move many leads to one person at once).

## Your own fields
- **Settings > Your own fields** (admins and owners). Add up to 15. Kinds: text (200 characters), number (digits and one decimal point; `1,250.5` and `12,5` are understood), date (a real date, `2026-12-31`), one of a list (2 to 20 options, up to 40 characters each) and yes or no. A field can be renamed and a list's options edited, but its kind never changes: add a new field instead.
- Every lead then shows a **Details** block (on the lead page, under Tags). Anyone who can work the lead fills it in; viewers read it. A mistake saves nothing, shows the message under the field and keeps what was typed. Empty clears a value.
- The history line says **which** fields changed ("Mona updated: Postcode, Budget"), never the values.
- The lead **export** gets one column per field (`custom: Budget`). Names that look like spreadsheet formulas are made safe.
- Deleting a field **clears its value from every lead** (the page says how many) so no data is left behind.
- Privacy requests cover fields: a download includes them under "details", an erase clears them.
- Values are stored on the lead as one JSON object keyed by the field's id (`leads.custom`), so adding a field never changes the leads table.
- Not built: filtering the Leads list by a field, required fields, fields on contacts, companies and deals, fields in the CSV import mapping, field order other than creation order.

## Give leads to someone (bulk hand-over)
- On the **Leads** list tick leads, press **Give selected to someone…**. A page lists them with their current owner; you choose the person (or "Nobody"), add an optional reason, and press the button. Nothing changes before that.
- **A person must be chosen on purpose.** An empty choice is an error, never "unassign". (Found in testing: before this rule an empty choice quietly unassigned three leads.)
- Each lead goes through the same action as a single reassignment: a history line with who and why, an email to the new owner, a restarted reply window and the CRM update. **Closed leads are left alone** and leads already theirs are counted, not touched. Up to 100 at a time; only leads the person may read are ever touched.
- Who may: managers, admins and owners always; a member only when the workspace allows members to reassign (the same switch as for one lead). Viewers never.
- One audit-log line records the move (who, to whom, how many), without lead details.

Tests: `tests/Feature/BulkAssignAndFieldsTest.php` (13).
