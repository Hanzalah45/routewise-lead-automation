# Privacy requests: show, download or erase one person's data

For when someone asks a business "what do you hold about me?" or "delete it" (GDPR and UK GDPR in the UK and EU, CCPA in California, similar laws elsewhere).
Where: **Settings > Privacy requests** (`/settings/privacy`). Admins and owners only.
Not legal advice. Have a lawyer confirm the wording the business promises its customers (for example "we answer within 30 days").

## How a request is handled
1. Type the person's **email address or phone number** (with the country code; spaces and dashes do not matter). The page shows what is held: leads, contacts, messages, history, follow-ups, meetings, calls, notes, linked deals, unmatched messages, demo CRM contacts and copies in the trash.
2. **Download their data** gives a JSON file with everything held about them (no internal ids). Send it to the person through a channel you trust. The file is not stored.
3. **Erase their data** asks for a reference (optional: a ticket number or the date they asked; never their details) and for the word ERASE to be typed. It cannot be undone.

## What erasing does
| Held in | Result |
|---|---|
| Lead | Row stays as "Erased person" so counts, reply times and reports stay true. Name, email, phone, company, job title, what they wrote, original form data, AI notes, errors and click ids / page addresses are removed. Campaign-level ad data (utm, campaign, ad, form id) is kept. The lead is closed with reason "Personal data erased on request": its reply clock stops, follow-ups are cancelled, nobody is told to contact them, and it cannot be reopened. |
| Messages, history lines | Text removed ("[erased]" / "Details erased."); direction, channel, status and times kept. The inbound sender name becomes "Erased person". |
| Follow-ups, meetings | Notes, location and title removed; times kept. |
| Calls | Their number, transcript, summary, review notes and recording reference removed; length and times kept. |
| Alerts and messages sent | Recipient, subject and body removed. |
| Contacts | Deleted, with the notes written only on them. Deals linked to them stay as "Deal (details erased)" without the notes. |
| Demo CRM contacts, unmatched messages | Deleted. |
| Trash copies of a deleted contact | Deleted, so a restore cannot bring them back. |
| Audit trail | Names written there when a record was deleted become "[erased]". The request itself is logged with a short **reference code** (a one-way fingerprint) and the optional reference, never the email or phone. |

A team member's own address is refused here (remove them on the People page). Everything happens in one transaction: all of it or none.

## What it cannot reach (say so to the person and in the privacy text)
- Encrypted **backups**: they hold the data until they age out (`HIZFLOW_BACKUP_KEEP` nights). Tell the person the retention period.
- Systems outside HizFlow: a CRM the business connected (the page warns when one is connected), the WhatsApp, email, SMS or phone provider, Meta or Google ad platforms, recordings kept by a phone provider.
- Free text a colleague typed about the person somewhere else (for example inside a deal's name or a note on another record). Search for it.
- Anything the business exported or emailed to itself earlier.

## Also related
- Deleted contacts, companies and deals sit in the **30-day trash** (Settings > Trash). Personal data stays there up to 30 days unless erased here.
- A staff member's own account data: Account > download my data / delete my account.

## Tests
`tests/Feature/PrivacyRequestsTest.php` covers input handling (emails, phone formats, junk), who may use it, finding, the download, erasing in every table, other people and other workspaces untouched, a waiting lead stopping its clock, reopening refused, and the audit trail keeping no personal details.


## Consent log, retention and the legal pages
- **Consent log:** every lead that arrives with a yes or no to being contacted, every later change of that answer, and every do-not-contact entry is written to `consent_logs` (who: a one-way fingerprint of the email or phone, never the address; what: granted or withdrawn; where from; when). It survives an erasure on purpose, as proof, because it identifies nobody. A person's data export includes their consent history.
- **Retention of closed leads:** set `HIZFLOW_LEAD_RETENTION_DAYS` (minimum 30) and `privacy:purge-stale-leads` (daily, 04:30) erases the personal data of leads closed longer ago than that. The lead row stays so reports keep their counts. Leave it empty to keep leads. `php artisan privacy:purge-stale-leads --dry-run` shows what would be erased. Each run is written to the audit log.
- **Sub-processors and terms:** `/subprocessors` lists hosting and email (from the legal facts) plus anything in `config('site.subprocessors')`. `/dpa/download` serves the data processing terms as a file. Both stay marked as drafts until a lawyer has reviewed them.
