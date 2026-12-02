# HizFlow API

A REST API for a workspace's own tools, and for the platform operator.

- **Documentation site:** `/docs` (guides) and `/docs/reference` (every endpoint). Guides are Markdown files in `resources/docs/`; the reference is made from the OpenAPI description and the routes.
- **Interactive reference (Swagger UI):** `/api/docs`. Press **Authorize**, paste a token, then **Try it out** on any endpoint: it calls the server for real.
- **Machine-readable description (OpenAPI 3.0.3):** `/api/openapi.json`. Import it into Postman, Insomnia, Zapier, a code generator.
- **Base address:** `https://<your-server>/api/v1`

## 1. Get a token

Owners and admins: **Settings > API tokens > Make token**. Choose *Read only* or *Read and change*, and how long it lasts. The token (`hz_...`) is shown once; only a hash of it is stored.

A token **acts as the person who made it** and never does more than their role. If they lose the role or leave the workspace, the token loses access too. Revoke a token there at any time.

Send it with every request:

```bash
curl -H "Authorization: Bearer hz_your_token" https://your-server/api/v1/me
```

## 2. Rules for every request

| Topic | Behaviour |
|---|---|
| Format | JSON in and out. Send `Content-Type: application/json` with a body. |
| Times | ISO 8601 (`2026-12-04T10:00:00Z`). A time without a zone is read in the workspace's time zone. |
| Ids | Leads, contacts, companies, deals, follow-ups and meetings use a public id (UUID). Owners and sources use numbers. |
| Pages | Lists answer `{"data": [...], "meta": {"page", "per_page", "total", "last_page"}}`. Use `?page=` and `?per_page=` (1 to 100, default 25). |
| Single items | `{"data": {...}}`. Creating answers `201`. |
| Limit | 120 requests a minute per token. Sending email or WhatsApp is limited to 20 a minute. `429` carries `Retry-After`. |
| Visibility | The same rules as on screen. A member limited to their own leads gets `404` for the others. |

## 3. Errors

Every error has one shape:

```json
{ "error": { "code": "validation_failed", "message": "Some fields are not valid.", "fields": { "email": ["Enter an email address or a phone number."] } } }
```

| Status | `code` | Meaning |
|---|---|---|
| 401 | `unauthenticated` | No token, wrong token, revoked, expired, or its person left. |
| 402 | `workspace_read_only` / `limit_reached` | Trial or plan ended, or a plan limit is reached. |
| 403 | `forbidden` / `token_read_only` / `workspace_suspended` | Role or token does not allow it, or the workspace is suspended. |
| 404 | `not_found` | Does not exist, or is not yours to see. |
| 422 | `validation_failed` / `refused` | A field is wrong, or a business rule said no (the message says why). |
| 429 | `too_many_requests` | Slow down. |

## 4. Examples

Add an enquiry (it is scored, given an owner and a reply deadline like any other):

```bash
curl -X POST https://your-server/api/v1/leads \
  -H "Authorization: Bearer hz_your_token" -H "Content-Type: application/json" \
  -d '{"name":"Amelia Brooks","email":"amelia@example.com","message":"Quote for a consultation today","consent":true}'
```

Hot leads still waiting for a first reply:

```bash
curl -H "Authorization: Bearer hz_your_token" "https://your-server/api/v1/leads?tier=hot&sla=open"
```

Record that somebody called (stops the reply clock):

```bash
curl -X POST https://your-server/api/v1/leads/LEAD_ID/contacted \
  -H "Authorization: Bearer hz_your_token" -H "Content-Type: application/json" -d '{"channel":"call"}'
```

JavaScript:

```js
const res = await fetch('https://your-server/api/v1/leads?per_page=50', { headers: { Authorization: `Bearer ${process.env.HIZFLOW_TOKEN}` } });
const { data, meta } = await res.json();
```

PHP:

```php
$res = Http::withToken(env('HIZFLOW_TOKEN'))->get('https://your-server/api/v1/leads');
```

Never put a token in a web page or a mobile app that other people can read.

## 4b. What is covered

142 operations. The Swagger page lists every one with its fields.

| Group | What you can do |
|---|---|
| Leads | List and filter, add, history, messages, assign, temperature, contacted, notes, close, reopen, spam, rescore, email, WhatsApp, tags, file names |
| Follow-ups and meetings | List, plan, complete, cancel |
| Contacts, companies, deals | List, create, update, delete to trash and restore, activities and tasks, tags, custom fields; deal board and stage moves |
| Pipelines | List, board, create, rename, delete, stages |
| Owners, sources, scoring | Lead owners; sources (a secret is returned only when made or rotated); rules and "try a lead" |
| Settings | Response times, saved replies, do-not-contact, custom fields, roles, teams, booking and review settings, plan and usage, audit log |
| Team | Members and invitations |
| Automations | List, create, update, on/off, delete, run history |
| Calls, inbox, search, mentions | List calls, record an outcome, attach to a lead; threads waiting for a reply; global search; mentions |
| Reports | Dashboard figures, sources, pipeline, calls |
| Super admin | Section 6 |

**Not in the API** (use the screens): file upload and download, CSV import and export, call recordings, transcripts and scoring, connecting outside services (they hold credentials), privacy erase, billing checkout, and account security (password, two-factor).

When email is not set up on the server, an invitation made through the API answers `email_sent: false`; the invite link is never returned, so send it from **Settings > People** instead.

## 5. Sending enquiries in (no API token needed)

These existing endpoints are separate and have their own protection:

| Endpoint | For | Protection |
|---|---|---|
| `POST /api/v1/webhooks/{source}` | Your server, n8n, Zapier | HMAC-SHA256 signature with the source's secret |
| `POST /api/v1/forms/{slug}` | The website form on your own site | Allowed websites, trap field, rate limit |
| `POST /api/v1/google-ads/{slug}` | Google Ads lead forms | The source's Google key |
| `GET/POST /api/v1/meta/leads`, `/whatsapp/webhook`, `/zoom/webhook/{key}`, `/email/inbound/{key}`, `/billing/stripe/webhook` | Those services | Each service's own signature or key |

## 6. Super admin API

Only the platform operator. Tokens are made on `/superadmin/api-tokens`. These endpoints show companies, their people, plans and usage. They never return a company's leads, contacts, messages or notes.

`GET /admin/overview`, `GET /admin/workspaces`, `GET /admin/workspaces/{id}`, `GET /admin/admins`, `POST /admin/workspaces/{id}/plan`, `/suspend`, `/activate`.

## 7. For developers of HizFlow

- Routes: `routes/api/workspace-*.php` and `routes/api/platform.php`.
- Controllers: `app/Http/Controllers/Api/V1`. Reuse the app's Actions and Queries; never copy a rule.
- What leaves the system: `app/Http/Api/Present*.php` (only listed fields).
- Description: `app/Http/Api/OpenApi/parts/*.php`. `ApiSpecTest` fails if a route and the description disagree, so update both together.
