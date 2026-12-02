The {{app}} API lets your own systems do what your team does on the screens: add enquiries, give them to owners, record the first reply, plan follow-ups and meetings, keep contacts, companies and deals, change settings and read reports.

Everything is JSON over HTTPS, signed in with an API token you make in {{app}}. Paths name the thing they work on, status codes are the usual ones, every error has the same shape, and rate-limit headers come with every answer.

## Base URL

```text
{{base}}
```

## A 30-second tour

Ask who your token is:

```bash
curl "{{base}}/me" \
  -H "Authorization: Bearer $HIZFLOW_TOKEN"
```

Add an enquiry. It is scored, given an owner and a reply deadline like any other:

```bash
curl -X POST "{{base}}/leads" \
  -H "Authorization: Bearer $HIZFLOW_TOKEN" \
  -H "Content-Type: application/json" \
  -d '{"name":"Amelia Brooks","email":"amelia@example.com","message":"Quote for a consultation today","consent":true}'
```

## What you can build

| You want to | Use |
|---|---|
| Put enquiries from your website or tools into {{app}} | [Send enquiries in]({{site}}/docs/send-enquiries) or `POST /leads` |
| Show hot leads that nobody has answered yet | `GET /leads?tier=hot&sla=open` |
| Log calls from your own phone system | `POST /leads/{lead}/contacted` |
| Keep your own CRM or accounting in step | [Contacts, companies and deals]({{site}}/docs/crm-records) |
| Build a wallboard or a weekly report | `GET /reports/dashboard`, `/reports/sources`, `/reports/pipeline` |
| Add and remove team members from your own systems | `/team/members`, `/team/invitations` |

## Two ways to explore

- [API Reference]({{site}}/docs/reference): every endpoint with its fields and examples in cURL, JavaScript, PHP and Python.
- [Try it live]({{site}}/api/docs): paste a token and send real requests from your browser.

> Try it live works on your real workspace. A request that changes something really changes it. Use a read-only token to look around.

## Need help?

Write to us from the [contact page]({{site}}/contact). Include the time of the request, the method and path, and the status you got. Never send your token.
