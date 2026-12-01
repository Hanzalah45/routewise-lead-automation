# Tell a teammate about a lead (mentions)

Plain words for clients: **"Tell Mia"**. Write a note on a lead, choose a teammate in the **Tell** box next to **Save note**, and they get an email with your note and a link to the lead.

- Where: the note box on a lead (`/leads/{lead}/focus`). The box only appears when the workspace has another member.
- The note is saved on the lead like any note and the activity line says "Note by Mona · told Mia".
- **Only people who can open the lead are told.** If the workspace limits members to their own leads and the teammate could not open this lead, nothing is saved and nothing is sent, and the message says why ("Ben cannot open this lead... Give the lead to them first, or choose someone else"). A note never tells someone it was "sent" when it was not.
- You cannot tell yourself or someone outside the workspace. Anything but a number in the Tell field is refused.
- The email is queued in the outbox like every other alert (`Settings > Outbox` shows whether it was delivered; the mail service must be set up, see `docs/PILOT-LAUNCH.md`). Personal data erased by a privacy request is erased in these emails too.
- **@name in the text** (1 Dec 2026): writing `@Mia Manager`, or just `@Mia` when only one member has that first name, tells that person too, whatever the case. A name that matches two people (two Mias), half a name (`@Mi`) or an `@` inside an email address tells nobody: it is never guessed. You are never told about your own note. Someone named this way who cannot open the lead is not told, the note is still saved, and the answer names them.
- **Mentions list inside the product**: every person told also gets an item in **Mentions** (menu item, with a count, shown only while something is unread; also under Settings). Opening an item marks it read and goes to the lead; "Mark all as read" clears the list. Only you see your own list.
- Not built: telling several people with the dropdown (use @names instead), mentions on contacts, companies and deals, per-person switches for these emails.

Tests: `tests/Feature/MentionsTest.php` (6 tests) and `tests/Feature/MentionsInboxTest.php` (7 tests: @names, list, read marks, privacy): the email and history line, plain notes unchanged, refusals that save nothing, limited members, signed-in user never changed by the check, and what the page offers.
