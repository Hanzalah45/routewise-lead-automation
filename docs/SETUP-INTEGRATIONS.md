# Integrations: what the platform operator sets, and what each company sets

Companies connect their own accounts in the app (public guide: `/docs/connect-your-tools`). The operator only sets what is shared.

## Operator (server environment)

| For | Variables | Needed? |
|---|---|---|
| Account emails (confirm, reset, invitations) and the default for everything else | `MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS` | **Yes** |
| One shared Meta app (companies then need no Meta app of their own) | `ROUTEWISE_META_APP_SECRET`, `ROUTEWISE_META_VERIFY_TOKEN`, `ROUTEWISE_WHATSAPP_APP_SECRET`, `ROUTEWISE_WHATSAPP_VERIFY_TOKEN` | Optional |
| Sending WhatsApp for real | `ROUTEWISE_MESSAGING_DRIVER=cloud` | For WhatsApp |
| A shared AI key | `ROUTEWISE_AI_DRIVER`, `ROUTEWISE_OPENAI_KEY` or `ROUTEWISE_ANTHROPIC_KEY` | Optional |
| Selling plans | `ROUTEWISE_BILLING_PROVIDER=stripe`, `STRIPE_SECRET`, `STRIPE_WEBHOOK_SECRET`, `STRIPE_PRICE_*` | To charge |

A queue worker and the scheduler must run (see `docs/OPERATIONS.md`).

## Company (in the app, stored encrypted per workspace)

Own SMTP account, own Meta app, WhatsApp number and token, Facebook Page token, Google Ads lead form, Slack webhook, Zoom app, HubSpot / Pipedrive / web address, own AI key.

A company's own setting wins over the operator's for email and AI. Meta: both addresses work side by side.

## Not built

- "Connect with Facebook / WhatsApp" button (Meta Embedded Signup). Needs the operator's Meta app with business verification, the Tech Provider process and app review.
- "Connect with Google / Microsoft" for mailboxes and calendars (needs OAuth apps and, for Google mail scopes, a security assessment).
- SMS and a phone line (needs a provider such as Twilio).

## Not proven live

WhatsApp, Meta lead ads, Google Ads, a company's own SMTP account, AI keys and Stripe have been tested with fake answers only.

## Security notes

- A company's SMTP server must be a public host name on port 465, 587 or 2525, with TLS required; it is re-checked before every send. (The name is resolved again by the mail library at connect time, so a hostile DNS change between the check and the connection is not fully excluded.)
- Own-Meta-app addresses carry a random 32-character key and accept only that workspace's app secret and only that workspace's numbers and Pages.
