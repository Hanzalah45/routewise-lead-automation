# Tell a teammate about a lead (mentions)

Plain words for clients: **"Tell Mia"**. Write a note on a lead, choose a teammate in the **Tell** box next to **Save note**, and they get an email with your note and a link to the lead.

- Where: the note box on a lead (`/leads/{lead}/focus`). The box only appears when the workspace has another member.
- The note is saved on the lead like any note and the activity line says "Note by Mona · told Mia".
- **Only people who can open the lead are told.** If the workspace limits members to their own leads and the teammate could not open this lead, nothing is saved and nothing is sent, and the message says why ("Ben cannot open this lead... Give the lead to them first, or choose someone else"). A note never tells someone it was "sent" when it was not.
- You cannot tell yourself or someone outside the workspace. Anything but a number in the Tell field is refused.
- The email is queued in the outbox like every other alert (`Settings > Outbox` shows whether it was delivered; the mail service must be set up, see `docs/PILOT-LAUNCH.md`). Personal data erased by a privacy request is erased in these emails too.
- Not built: typing `@name` inside the text, telling several people at once, mentions on contacts, companies and deals, an in-app "mentioned you" inbox, per-person switches for these emails (planned with alert settings).

Tests: `tests/Feature/MentionsTest.php` (6 tests): the email and history line, plain notes unchanged, refusals that save nothing, limited members, signed-in user never changed by the check, and what the page offers.
