## 1. Make a token

Sign in to {{app}} as the account owner or an admin and open **Settings > API tokens**. Give the token a name that says where it will be used, choose **Read only** while you are trying things out, and choose how long it lasts.

The token starts with `hz_` and is shown once. Copy it then.

## 2. Keep it in a variable

```bash
export HIZFLOW_TOKEN="hz_paste_your_token_here"
```

On Windows PowerShell:

```powershell
$env:HIZFLOW_TOKEN = "hz_paste_your_token_here"
```

> In PowerShell, call `curl.exe`, not `curl`, and write `$env:HIZFLOW_TOKEN` where the examples say `$HIZFLOW_TOKEN`.

## 3. Check it works

```bash
curl "{{base}}/me" \
  -H "Authorization: Bearer $HIZFLOW_TOKEN"
```

```json
{
  "data": {
    "user": { "name": "Amara Okafor", "email": "amara@example.com", "role": "owner" },
    "workspace": { "id": "9b2f6a1e-4c3d-4f5a-8b7e-2d1c0a9f8e76", "name": "Northwind Clinic", "plan": "growth", "read_only": false },
    "token": { "can_write": false }
  }
}
```

## 4. Read your leads

```bash
curl "{{base}}/leads?per_page=5" \
  -H "Authorization: Bearer $HIZFLOW_TOKEN"
```

The answer is `data` (the leads) and `meta` (which page, and how many there are). See [Pagination]({{site}}/docs/pagination).

## 5. Add a lead

This needs a **Read and change** token.

```bash
curl -X POST "{{base}}/leads" \
  -H "Authorization: Bearer $HIZFLOW_TOKEN" \
  -H "Content-Type: application/json" \
  -d '{"name":"Amelia Brooks","email":"amelia@example.com","message":"Quote for a consultation today","consent":true}'
```

The answer is `201` with the new lead: its `id`, its `score` and `tier`, its `owner` and `first_response_due_at`.

## The same in code

JavaScript:

```js
const response = await fetch('{{base}}/leads?per_page=5', {
  headers: { Authorization: `Bearer ${process.env.HIZFLOW_TOKEN}` },
});
const { data, meta } = await response.json();
```

PHP:

```php
$leads = Http::withToken(env('HIZFLOW_TOKEN'))
    ->get('{{base}}/leads', ['per_page' => 5])
    ->json('data');
```

Python:

```python
import os
import requests

response = requests.get(
    "{{base}}/leads",
    headers={"Authorization": f"Bearer {os.environ['HIZFLOW_TOKEN']}"},
    params={"per_page": 5},
    timeout=30,
)
leads = response.json()["data"]
```

## Next

- [Authentication]({{site}}/docs/authentication): what a token may do.
- [Errors]({{site}}/docs/errors): what to do when something is refused.
- [Work a lead]({{site}}/docs/work-with-leads): the whole path from new to closed.
