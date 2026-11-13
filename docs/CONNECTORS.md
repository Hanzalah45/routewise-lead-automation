# Your other tools (layer mode)

Routewise stays the place where leads are answered. A business that already lives in HubSpot or Pipedrive, or keeps leads in a Google Sheet, can have
**a copy of every new lead sent there**. Settings > Your other tools (admins and owners only, because it moves customer data out).

## What is copied, and when
- One copy per lead and tool, made a minute after the lead is **saved** (status Saved to CRM). Later edits are not sent; nothing flows back.
- Leads that are held (no consent), spam, duplicates or erased are never copied. A person erased after queueing is skipped.
- "Copy earlier leads" (per tool) queues leads saved before the tool was connected. It needs a tick box, shows the count, and copies at most 500 at a time.
- What a tool receives: name, email, phone, company, job title, country, the message, source, score and temperature, owner name, tags, your own fields, a link back to the lead.
  Never: private notes, calls, internal ids, raw payloads, other customers.

## The three tools
- **HubSpot** (private-app token, scopes: contacts read and write, notes write): finds the contact by email. A person already in HubSpot is **not changed**; a note is added to them.
  A new person is created with standard fields only (no custom property is needed in the client's account). The enquiry goes in as a note.
- **Pipedrive** (personal API token): finds the person by email (reused, not changed), creates a **Lead** in the Leads Inbox and adds a note. No deal is created; the client decides that.
- **Web address**: one signed JSON message per lead to any https address: Zapier, Make, n8n, or a Google Apps Script that adds a row to a Sheet.
  Headers `X-Routewise-Event`, `X-Routewise-Delivery`, `X-Routewise-Signature: sha256=HMAC(body, signing key)`; the body also carries `key` for receivers that cannot read headers (Apps Script).
  The signing key is shown once and can be replaced.

### Google Sheet script
```js
function doPost(e) {
  var d = JSON.parse(e.postData.contents);
  if (d.key !== 'PASTE_YOUR_SIGNING_KEY_HERE') return ContentService.createTextOutput('refused');
  if (d.event !== 'lead.created') return ContentService.createTextOutput('ok');
  var l = d.lead;
  SpreadsheetApp.getActiveSheet().appendRow([l.received_at, l.name, l.email, l.phone, l.company, l.message, l.source, l.tier, l.score, l.routewise_url]);
  return ContentService.createTextOutput('ok');
}
```
Deploy as a Web app, access "Anyone". Apps Script answers a received message with a redirect; Routewise treats that redirect as success only for `script.google.com`.

## Safety
- Details (token, address, signing key) are encrypted at rest and never shown again; the edit page shows only the address's host.
- **Server-side request safety:** only https on 443/8443, no user:password, every address the name resolves to must be public (private, loopback, link-local, carrier-grade NAT, documentation ranges and IPv4-mapped IPv6 are refused).
  Checked when saving **and at every send**; the send is pinned to the checked address (verified against a real server), redirects are not followed, and the answer is never read back beyond its status.
- A copy never blocks or breaks saving a lead: it is queued; a failure to queue is logged and the lead is still saved.
- Up to 5 attempts (waits 1 min, 5 min, 30 min, 2 h, longer if the tool says Retry-After); permanent refusals (bad token, rejected data) stop at once. "What was sent" lists every copy with its status and a "Send again" button for stopped ones.
- At most 5 tools per workspace. Everything is audited; other workspaces cannot see or use a connector.

## Not built
Google Sheets through a Google login (needs an app approved by Google; the Apps Script route needs none), Salesforce/Zoho/Zapier-app listings, updates after the first copy, two-way sync, field mapping.

**Not tested against live HubSpot or Pipedrive accounts** (needs a client's account): tests use faked responses that follow their documented APIs. Test with one real client account before the pilot.

Tests: `tests/Feature/ConnectorsTest.php` (56).
