These are done on the screens, not through the API.

| What | Why |
|---|---|
| Uploading and downloading files | Files stay behind a signed-in person |
| CSV import and export | Use the import and export screens |
| Call recordings, transcripts and call scoring | Sensitive audio and text |
| Connecting outside services | Their passwords and keys are typed by a person |
| Erasing a person's data (privacy requests) | Cannot be undone, so a person confirms it |
| Paying for a plan | Handled by the checkout page |
| Passwords and two-factor sign-in | A person's own account |

## Other things to know

- There are no outgoing webhooks from the API itself. To learn about new leads, read `GET /leads?from=` on a schedule, or connect your tools under **Settings > Your other tools**.
- If email is not set up on the server, an invitation made through the API answers `email_sent: false`. The invitation link is never returned; send it from **Settings > People and roles**.
