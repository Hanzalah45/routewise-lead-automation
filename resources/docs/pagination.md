Long lists come a page at a time.

## Parameters

| Parameter | Default | Meaning |
|---|---|---|
| `page` | 1 | Which page, starting at 1 |
| `per_page` | 25 | Items on a page, 1 to 100 |

## The answer

```json
{
  "data": [ ],
  "meta": { "page": 1, "per_page": 25, "total": 61, "last_page": 3 }
}
```

Some short lists (for example owners or pipelines) are not paged and answer with `data` only. The [API Reference]({{site}}/docs/reference) shows `page` and `per_page` on every endpoint that is paged.

## Reading every page

```js
const leads = [];
let page = 1;
let last = 1;
do {
  const response = await fetch(`{{base}}/leads?per_page=100&page=${page}`, {
    headers: { Authorization: `Bearer ${process.env.HIZFLOW_TOKEN}` },
  });
  if (!response.ok) throw new Error(`HTTP ${response.status}`);
  const result = await response.json();
  leads.push(...result.data);
  last = result.meta.last_page;
  page += 1;
} while (page <= last);
```

> New records arriving while you read can move items between pages. For a regular sync, filter by date (`from` and `to`) and match on `id`.
