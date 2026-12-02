## The limits

| What | Limit |
|---|---|
| All API requests | 120 a minute for each token |
| Sending an email or WhatsApp message to a lead | 20 a minute |
| Some endpoints that create or change many things | A lower limit of their own |
| Incoming webhook | 120 a minute for each source |

Each endpoint with its own limit says so in the [API Reference]({{site}}/docs/reference).

## Headers

Answers carry:

| Header | Meaning |
|---|---|
| `X-RateLimit-Limit` | Requests allowed in the window |
| `X-RateLimit-Remaining` | Requests left |
| `Retry-After` | Seconds to wait (on `429` only) |

## At the limit

You get `429` with `code` `too_many_requests`. Wait for the seconds in `Retry-After`, then send the request again.

```python
import time
import requests

def get(url, headers):
    while True:
        response = requests.get(url, headers=headers, timeout=30)
        if response.status_code != 429:
            return response
        time.sleep(int(response.headers.get("Retry-After", 60)))
```

## Staying under it

- Ask for up to 100 items a page (`per_page=100`) instead of many small pages.
- Use filters (`status`, `from`, `owner`) so you only read what you need.
- Spread scheduled jobs out instead of running them all on the hour.
