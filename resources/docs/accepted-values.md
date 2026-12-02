Many fields take an id or one of a few fixed words. This is where to get them.

## Ids from your workspace

| Field | Where it comes from |
|---|---|
| `owner_id` | `GET /owners` |
| `source` (lead filter) | `GET /sources` |
| `stage_id`, `pipeline` | `GET /pipelines` |
| `contact_id`, `company_id` | `GET /contacts`, `GET /companies` |
| Keys of `custom` | `GET /custom-fields` |
| Role of a member | `GET /roles` |
| Team | `GET /teams` |

```bash
curl "{{base}}/owners" \
  -H "Authorization: Bearer $HIZFLOW_TOKEN"
```

## Fixed words

| Field | Values |
|---|---|
| Lead `status` | `received`, `held`, `duplicate`, `spam`, `routed`, `synced`, `retrying`, `dead` (as a filter, also `attention`) |
| Lead `tier` | `hot`, `warm`, `cold`, `spam` |
| `temperature` (set by a person) | `hot`, `warm`, `cold` |
| First contact `channel` | `call`, `whatsapp`, `email`, `meeting` |
| Close `reason` | `customer`, `not_interested`, `no_reply`, `bought_elsewhere`, `wrong_contact`, `other` |
| Follow-up `kind` | `call`, `email`, `whatsapp`, `task` |

Every field that takes fixed words lists them in the [API Reference]({{site}}/docs/reference).

## Countries, dates and money

- Country: the two-letter code, for example `GB`, `AE`, `PK`.
- Date: `2026-12-04`. Date and time: `2026-12-04T10:00:00Z`.
- Amounts: a number with at most two decimals. Answers give amounts as text (`"12500.50"`) so nothing is lost to rounding.
