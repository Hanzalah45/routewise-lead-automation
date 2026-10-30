# Routewise: quality, security and release status

Honest status of what has been built and verified. Nothing here is claimed without a test or a stated reason. Last full run: **547 tests, all passing** (see `docs/RELEASE_REPORT.md`; the Stage 12 commit alone has a syntax slip fixed in the next commit) (see "How to re-check" at the end for the exact command).

## What exists today

| Area | State |
|---|---|
| Lead intake | Signed webhooks, normalisation, duplicates, scoring with explanations, routing, first-response clock with escalation |
| Built-in CRM | Contacts, companies, deals on a pipeline board, notes/calls/meetings/tasks, CSV import and export, pipeline settings, pipeline report |
| Automations | Rule-based, run inside the CRM only, recorded, idempotent, loop-safe |
| Multi-tenancy | Workspaces, five roles, invitations, audit log, signup with email verification, onboarding, 14-day trial without a card |
| Plans and limits | Backend-enforced limits, read-only after expiry, operator-granted plans. A Stripe provider is built and tested with faked Stripe only; **nothing can be bought until an operator switches it on and verifies it** |
| Public website | Redesign built (editorial look, real product plates, Platform page); to be finished and measured last |
| Integrations | WhatsApp, Zoom Phone, inbound email, Slack, Stripe and AI providers are built and tested with faked services; **none has been run on a live account**. Connect screens exist on the Integrations page; see `docs/RELEASE_REPORT.md` |

## Code structure

| Layer | Where | Rule |
|---|---|---|
| Routes | `routes/web/{site,guest,account,workspace}.php`, `routes/api.php` | Grouped by who may reach them; role gates (`can:act`, `can:manage`) sit on the route |
| Controllers | `app/Http/Controllers` (`Crm`, `Auth`, `Site`) | HTTP only: read the request, call one action or service, return a view or redirect |
| Form Requests | `app/Http/Requests/*` | All validation and input normalisation; workspace-scoped rules for every foreign id |
| Actions | `app/Actions/{Auth,Team,Workspaces,Leads,Crm,Automation,Billing,Sources,Site}` | One business operation each, with its rules, transaction and audit entry |
| Queries | `app/Queries` | Read models: lists, deal board, pipeline report, audit trail |
| Services | `app/Services/*` | Pipeline, scoring, CRM gateways (native, mock, outside), SLA, messaging, onboarding, automation, billing |
| Models | `app/Models` | Persistence, relations, small invariants. Tenant models use `BelongsToWorkspace` |
| Exceptions | `RuleViolation`, `LimitReached` | Expected refusals render themselves: a message back, or 422 for JSON |

## Tenant isolation design

- Every customer-data model uses `BelongsToWorkspace`: a global scope filters by the current workspace and **fails closed**
  (no workspace means no rows). Creating or moving a row into another workspace is refused.
- The workspace comes from the signed-in person's active membership, resolved before route-model binding, so another
  customer's id answers 404.
- Webhooks, the WhatsApp webhook and the Mock CRM API find their workspace from what the caller proves (source secret,
  connected phone number id, workspace id header), then run inside it.
- CRM records use public uuids in URLs; every foreign id in a form is validated against the current workspace.
- Background commands iterate workspaces; billing records are platform-level on purpose and reachable only by operators.

## Verified by automated tests

`TenantIsolationTest`, `TeamAccessTest`, `AccountLifecycleTest` (tenancy, roles, invitations, signup, trial, reset, login);
`NativeCrmTest` and `CrmTransferAndPipelineTest` (intake into the CRM, no duplicates, CRUD, validation, board totals, activities,
CSV safety and atomic refusal, pipeline settings, roles, cross-workspace isolation, forged ids); `AutomationTest` (triggers,
conditions, actions, idempotency, loop safety, failure isolation, management, limits); `PipelineReportTest` (value, forecast
buckets, win rate, sources, owners, stalled deals, isolation); `BillingEntitlementsTest` (limits at every enforcement point,
read-only expiry, granting, provider fallback); `MarketingSiteTest` (pages, metadata, links, anchors, images, nav, form, claims).
Dependency audits (`composer audit`, `npm audit --omit=dev`) found no known advisories at the last run.

## Defect and risk register

| # | Finding | Severity | Status |
|---|---|---|---|
| 1 | Invitation page returned a 500 for invalid links (return type) | Medium | Found by test, fixed |
| 2 | Mock CRM API had no tenant boundary once workspaces existed | High | Fixed: workspace id header required |
| 3 | Platform-wide WhatsApp/CRM credentials would have served every customer | High | Fixed: per-workspace encrypted connections |
| 4 | Owner id from another workspace could be assigned (IDOR) | High | Fixed: scoped validation, tested |
| 5 | Mock CRM admin page showed the platform token to every member | Medium | Fixed: internal/demo plans only |
| 6 | Blade treated `@context` as a directive and corrupted JSON-LD | Medium | Fixed: built in PHP |
| 7 | CSV import kept earlier rows when the file was refused part-way | Medium | Found by test, fixed: atomic |
| 8 | Deals board rendered unstyled because the new CSS was not built | Medium | Found by looking at the page, fixed; **tests do not catch missing CSS** |
| 9 | Automation summary read "lead is hot" instead of "lead tier is hot" | Low | Found by test, fixed |
| 10 | No Content-Security-Policy header (other security headers present) | Low | Open |
| 11 | No screen to connect a workspace's own WhatsApp number | Medium | Partly resolved: a connect screen exists (stage 7); the credentials are not checked against Meta and nothing was ever sent through a live number |
| 12 | No payment provider, no checkout, invoices, dunning or tax handling | Medium | Open; see `docs/BILLING.md` |
| 13 | Plan limits for Starter and Growth are placeholders, unpriced and unapproved | Medium | Open |
| 14 | Email delivery depends on the configured mailer; not tested against a real provider | Medium | Open |
| 15 | WhatsApp adapter built from Meta's documentation, never run on a live account | Medium | Open (needs a Meta account) |
| 16 | Adapters for outside CRMs were dormant code, never run on a live account | Low | Resolved: removed. Leads go to Routewise's own CRM; only the demo Mock CRM remains |
| 17 | No self-service data export or account deletion for customers | Medium | Open |
| 18 | Terms and Privacy are drafts, not lawyer-reviewed; legal entity name and address missing | High before launch | Open |
| 19 | Contact-form requests have no admin screen; they arrive by email only if `SITE_CONTACT_EMAIL` is set | Medium | Open |
| 20 | Company name defaults to "CoreHives" (`SITE_COMPANY`); confirm it is right | Low | Open |
| 21 | The `down()` of the tenancy migration is irreversible by design; back up the database before running it in production | Medium | Documented |
| 22 | Automations cannot send messages or call outside systems (by design); there is no visual builder | Low | Accepted |
| 23 | Forecast is a weighted view of the workspace's own probabilities, not a statistical model | Low | Accepted, labelled in the product |
| 24 | Figma work: the file exists but is empty (tool call limit); Canva was not used | Low | Open |
| 25 | Performance (LCP, INP, CLS), screen-reader behaviour and real-device behaviour of the website are not measured | Medium | Open: do last, with SEO |
| 26 | Multi-language support is not built; the interface is English only | Low | Open |

## Release verdict

**RESTRICTED.** Suitable for the live portfolio demo and for trial use with synthetic or non-sensitive data. Not ready for paying
customers or regulated personal data. Before that: a payment provider (needs a person and a provider that accepts the selling
entity), a lawyer's review of the terms and privacy text, customer data export and deletion, live verification of any outside
CRM or WhatsApp connection you intend to sell, a measured performance and accessibility pass, and an external security review.

## How to re-check

```
php artisan test                  # the full automated suite
composer audit && npm audit --omit=dev
npm run build                     # needed for any CSS change: tests do not render CSS
```
