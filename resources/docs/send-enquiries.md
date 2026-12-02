To bring enquiries in from your own server, n8n, Zapier or Make, use the signed webhook of a lead source. It needs **no API token**: each request is signed with that source's secret.

## 1. Make a source

In {{app}} open **Settings > Lead sources** and add a source. You get its address and its secret. Keep the secret on your server.

```text
POST {{base}}/webhooks/{source}
```

## 2. Send the enquiry

The body is a JSON object of at most 64 KB. Send at least an `email` or a `phone`.

| Field | Notes |
|---|---|
| `email`, `phone` | At least one of the two |
| `first_name`, `last_name`, or `name` | |
| `company`, `job_title`, `country` | |
| `message` | Up to 5,000 characters |
| `external_id` | Your own id for this enquiry. A repeat with the same id is not stored twice |

## 3. Sign it

Add the header:

```text
X-Routewise-Signature: t=UNIX_TIME,v1=HEX
```

`HEX` is HMAC-SHA256 of `UNIX_TIME`, a full stop, and the exact body, using the source's secret. A signature older than 5 minutes is refused.

Bash:

```bash
BODY='{"email":"amelia@example.com","first_name":"Amelia","message":"Please call me","external_id":"web-1001"}'
T=$(date +%s)
SIG=$(printf '%s.%s' "$T" "$BODY" | openssl dgst -sha256 -hmac "$SOURCE_SECRET" -r | cut -d' ' -f1)

curl -X POST "{{base}}/webhooks/your-source" \
  -H "Content-Type: application/json" \
  -H "X-Routewise-Signature: t=$T,v1=$SIG" \
  -d "$BODY"
```

JavaScript (Node):

```js
import crypto from 'node:crypto';

const body = JSON.stringify({ email: 'amelia@example.com', external_id: 'web-1001' });
const t = Math.floor(Date.now() / 1000);
const v1 = crypto.createHmac('sha256', process.env.SOURCE_SECRET).update(`${t}.${body}`).digest('hex');

await fetch('{{base}}/webhooks/your-source', {
  method: 'POST',
  headers: { 'Content-Type': 'application/json', 'X-Routewise-Signature': `t=${t},v1=${v1}` },
  body,
});
```

PHP:

```php
$body = json_encode(['email' => 'amelia@example.com', 'external_id' => 'web-1001']);
$t = time();
$v1 = hash_hmac('sha256', "$t.$body", getenv('SOURCE_SECRET'));

Http::withHeaders(['X-Routewise-Signature' => "t=$t,v1=$v1"])
    ->withBody($body, 'application/json')
    ->post('{{base}}/webhooks/your-source');
```

> Sign the exact text you send. If your tool rebuilds the JSON after signing, the signature will not match.

## Answers

| Status | Meaning |
|---|---|
| 201 | Stored. The answer has `id`, `status`, `score`, `tier` and `owner` |
| 200 | A repeat of an `external_id` already stored (`"replay": true`) |
| 401 | `invalid_signature` or `expired` |
| 402 | `workspace_read_only` |
| 403 | The source or the workspace is switched off |
| 404 | `unknown_source` |
| 413 | `payload_too_large` |
| 422 | `invalid_json` or `validation_failed` |
| 429 | Rate limit, or `plan_limit_reached` |

Every request that reaches {{app}}, accepted or refused, is listed under **Settings > Deliveries**.

## Other ways in

The website form of a source, Google Ads lead forms and Meta Lead Ads are set up from **Settings > Lead sources**, which shows what to paste where.
