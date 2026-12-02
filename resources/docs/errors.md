The API uses the usual HTTP status codes, and every error from a token request has the same shape.

## The error shape

```json
{
  "error": {
    "code": "validation_failed",
    "message": "Some fields are not valid.",
    "fields": {
      "email": ["Enter an email address or a phone number."]
    }
  }
}
```

- `code` is a fixed word. Write your program against it.
- `message` is a sentence for a person. It may change.
- `fields` appears when the problem belongs to particular fields.

## Codes

| Status | `code` | What happened | What to do |
|---|---|---|---|
| 401 | `unauthenticated` | No usable token | Check the header and the token |
| 402 | `workspace_read_only` | The trial or plan ended | Choose a plan in {{app}} |
| 402 | `limit_reached` | A plan limit is full | Free some room or change plan |
| 403 | `token_read_only` | The token may only read | Use a Read and change token |
| 403 | `forbidden` | The role does not allow it | Ask an owner or admin |
| 403 | `workspace_suspended` | The workspace is switched off | Contact support |
| 404 | `not_found` | It does not exist, or you may not see it | Check the id |
| 422 | `validation_failed` | A field is missing or wrong | Read `fields` |
| 422 | `refused` | A business rule said no | Show `message` to a person |
| 429 | `too_many_requests` | Over the rate limit | Wait for `Retry-After` seconds |

> A record you may not see answers `404`, not `403`, so a token cannot be used to find out which ids exist.

## Handling errors in code

```js
const response = await fetch(url, options);
if (!response.ok) {
  const { error } = await response.json().catch(() => ({ error: { code: 'unknown', message: response.statusText } }));
  if (response.status === 429) {
    const seconds = Number(response.headers.get('Retry-After') || 60);
    // wait, then try again
  }
  throw new Error(`${response.status} ${error.code}: ${error.message}`);
}
```

## Retrying safely

Retry on `429`, and on `5xx` or a lost connection **for `GET` only**. A `POST` that timed out may have worked: read the record before sending it again. For incoming enquiries, the [signed webhook]({{site}}/docs/send-enquiries) accepts an `external_id` so a repeat is never stored twice.

## Webhook errors

The incoming webhook and website form are not token requests and answer in their own shorter form. See [Send enquiries in]({{site}}/docs/send-enquiries).
