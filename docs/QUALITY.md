# Routewise: quality, security and release status

Honest status of what has been built and verified. Nothing here is claimed without a test or a stated reason.

## Code structure (how the app is organised)

| Layer | Where | Rule |
|---|---|---|
| Routes | `routes/web/{guest,account,workspace}.php`, `routes/api.php` | Grouped by who may reach them; role gates (`can:act`, `can:manage`) sit on the route |
| Controllers | `app/Http/Controllers` | HTTP only: read the request, call one action/service, return a view or redirect |
| Form Requests | `app/Http/Requests/{Auth,Team,Workspaces,Leads}` | All validation and input normalisation (for example lower-cased emails) |
| Actions | `app/Actions/{Auth,Team,Workspaces,Leads}` | One business operation each, with its rules, transaction and audit entry |
| Queries | `app/Queries` | Read models for list pages (filters, ordering, counts) |
| Services | `app/Services/*` | Reusable domain logic: pipeline, scoring, CRM gateways, SLA, messaging, onboarding |
| Models | `app/Models` | Persistence, relations, small invariants. Tenant models use `BelongsToWorkspace` |
| Exceptions | `App\Exceptions\RuleViolation` | Expected refusals render themselves (redirect back with a message, or 422 for JSON) |

## Tenant isolation design

- Every customer-data model uses `BelongsToWorkspace`: a global scope filters by the current workspace and **fails closed**
  (no workspace means no rows). Creating or moving a row into another workspace is refused.
- The workspace is resolved from the signed-in person's active membership, before route-model binding, so another customer's
  id answers 404 instead of leaking.
- Webhooks, the WhatsApp webhook and the Mock CRM API find their workspace from what the caller proves (source secret, connected
  phone number id, workspace id header), then run inside it.
- Background commands iterate workspaces (`Tenancy::each`).
- Platform credentials (CRM, WhatsApp) apply only to the internal plan. Customers use their own, stored encrypted.

## Verified by automated tests

- 197 pre-existing behaviours kept green after the multi-tenancy refactor (the suite was adapted only where behaviour
  changed by design: per-workspace WhatsApp connection, workspace header on the Mock CRM API).
- `TenantIsolationTest`: empty scope without a workspace, no cross-workspace reads, 404 on every lead action, search and filters,
  cross-workspace owner assignment refused, owner/source/setting isolation, webhook filing, suspended workspace, audit-log scope.
- `TeamAccessTest`: viewer is read-only, member cannot manage, role ceiling, admin cannot touch owners, last-owner protection,
  immediate access revocation, invitation misuse (wrong address, unverified, reused, expired, revoked, unknown, other workspace).
- `AccountLifecycleTest`: signup and verification, weak/duplicate/terms validation, signup switches, verification-link tampering,
  onboarding and the 14-day trial, workspace cap, removable sample data, read-only after the trial, password reset (generic
  answer, single use), login (case-insensitive, one error message, rate limit), security headers.

## Defect and risk register

| # | Finding | Severity | Status |
|---|---|---|---|
| 1 | Invitation page returned a 500 for invalid links (return type) | Medium | Found by test, fixed |
| 2 | Mock CRM API had no tenant boundary once workspaces existed | High | Fixed: workspace id header required, 400 otherwise |
| 3 | Platform-wide WhatsApp/CRM credentials would have served every customer | High | Fixed: per-workspace encrypted connections |
| 4 | Owner id from another workspace could be assigned (IDOR) | High | Fixed: scoped validation, tested |
| 5 | The Mock CRM admin page showed the platform API token to every workspace member | Medium | Fixed: shown only for internal/demo plans |
| 6 | No CSP header yet (other security headers present) | Low | Open |
| 7 | No UI yet to connect a workspace's own CRM/WhatsApp (settings-level only) | Medium | Open, planned |
| 8 | Billing, entitlements and plan limits are not built; after the trial the app is read-only | Medium | Open, by design for now |
| 9 | Email delivery depends on the configured mailer; not tested against a real provider | Medium | Open |
| 10 | WhatsApp adapter built from Meta's docs, never run against a live account | Medium | Open (needs the user's Meta account) |
| 11 | Data-export and account-deletion for customers are not built | Medium | Open |

## Not built yet (so not claimed)

CRM core (contacts, companies, deals, pipelines, import/export), billing and entitlements, workflow studio, AI agents and
Revenue Autopilot, analytics beyond the source report, localisation, CSP.

## Public marketing website

Built in this phase: Home, Features, Solutions, Integrations, Pricing, Security, Resources (3 guides), About, Contact/Demo,
Terms, Privacy and Cookies. Code: `routes/web/site.php`, `app/Http/Controllers/Site`, `app/Site` (page catalog, structured
data), `resources/views/site`, `config/site.php` (plans, integration statuses, resources: the single source of facts).

Verified by `MarketingSiteTest` (19 tests): every page reachable, one h1, unique title, description and canonical on every page,
skip link, labelled form fields, no image without alt, sign-up links point at the real signup and disappear when signup is off,
pricing comes from config and never invents a price, integration statuses come from one source and unverified adapters are
labelled "built", no social-proof phrases, legal pages marked draft, sitemap and robots, valid JSON-LD without ratings, contact
form (validation, consent, storage, team-only email, honeypot, timing check, duplicate suppression, rate limit).
Checked by eye at desktop and 375px width. Not measured: Lighthouse scores, screen-reader testing, real-device testing.

Open items for the site:

| # | Finding | Severity | Status |
|---|---|---|---|
| 12 | Terms and Privacy are plain-language drafts, not lawyer-reviewed; the legal entity name and address are missing | High before launch | Open |
| 13 | Contact requests are stored but there is no admin screen to read them; they arrive by email only if `SITE_CONTACT_EMAIL` is set | Medium | Open |
| 14 | No product screenshots on the site yet (a diagram is used and labelled as one) | Low | Open |
| 15 | No analytics, so no measure of conversion; chosen deliberately (no cookie banner needed) | Low | Accepted |
| 16 | Company name defaults to "CoreHives" (`SITE_COMPANY`); confirm it is right | Low | Open |
| 17 | Found by test: Blade treats `@context` as a directive and corrupted the JSON-LD | Medium | Fixed (built in PHP) |

## Release verdict

**RESTRICTED.** Suitable for the live portfolio demo and for trial use with synthetic or non-sensitive data. Not ready for
paying customers or regulated personal data: billing, data export/deletion, a legal review of the terms and privacy text, and
the open items above come first.
