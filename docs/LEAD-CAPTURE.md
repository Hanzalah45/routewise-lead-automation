# Lead capture: how leads get in

Module #1 of the build order (13 Nov 2026). Every way a lead can arrive, what guards it, and what is proven.

| Way in | Address | Who proves it is genuine | Status |
|---|---|---|---|
| Signed webhook (any tool, Zapier, a developer) | `POST /api/v1/webhooks/{source}` | HMAC signature with the source's secret | built earlier |
| Website form | `POST /api/v1/forms/{source}` (also `GET /f/{source}/thanks`) | none: guarded by the allowed-websites list, a hidden trap field, a rate limit (6 a minute per visitor, 120 per form), a 20 KB size limit | **built and tested** |
| Google Ads lead form | `POST /api/v1/google-ads/{source}` | `google_key`, made from the source's secret, so rotating the secret changes it | built from Google's webhook documentation, tested with fake payloads |
| Facebook and Instagram lead ads | `GET/POST /api/v1/meta/leads` | Meta's `X-Hub-Signature-256` with the app secret; the Page id says whose lead it is | built from Meta's documentation, tested with signed fake notices |
| Manual entry, CSV import | in the app | signed-in person | built earlier |

**Not yet run against live accounts:** Google Ads and Meta. To go live: Google Ads needs the address and key pasted into the lead form's "Webhook integration"
(Lead delivery). Meta needs one Meta app for the whole platform, with the webhook subscribed to the Page `leadgen` field, `ROUTEWISE_META_APP_SECRET` and
`ROUTEWISE_META_VERIFY_TOKEN` set on the server (they fall back to the WhatsApp values when it is the same app), and each customer pasting a Page access token
that may read leads. Meta app review for lead retrieval may be needed before real customers can connect; check Meta's current rules.
Meta's first fetch happens while its notice is answered; if Meta is busy the retry job (`FetchMetaLead`) needs a queue worker.

## What every accepted lead carries
Name, email, phone, company, message (any extra form answers are added as lines so none is lost), consent, and "Where it came from": ad or site (utm_source),
kind of traffic, campaign, search words, ad version, Google click id, Facebook click id, campaign id, ad id, form id, the page the form was on, and the referrer.
Shown on the lead page. Only these known keys are kept, each cut to 300 characters.

## Connection watch
Each source shows one state on the Lead sources page, and admins see problems on Today and by email (at most one email per source every 3 days):
- **Not working**: its latest accepted-or-refused attempts after the last good lead failed for a reason that needs the owner: expired Facebook token, plan limit, trial ended, leads arriving with no email or phone.
- **Quiet**: it brought at least 6 leads in the 4 weeks before, and none for 72 hours.
- **Notice only** (never an alarm, never an email): a wrong key or a wrong website was refused. Anyone on the internet can cause that, so it must not be able to frighten an owner.
- Paused and "waiting for the first lead" are shown but are not problems.
Run by `sources:watch` every hour.

## Honest limits
- A source with fewer than 6 leads a month never counts as "quiet".
- Overnight and weekends count like any other time for "quiet" (72 hours covers a weekend).
- The form cannot tell a human from a clever robot beyond the trap field and the rate limit; spam scoring still applies to what gets in.
- Marketplaces (Angi, Thumbtack, Yelp, Bayut, Zillow), Instagram DMs and WhatsApp click-to-chat ad attribution are not built.
