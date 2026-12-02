The usual path of an enquiry, step by step. `LEAD_ID` is the `id` of the lead. Changing steps need a **Read and change** token.

## 1. Find who is waiting

```bash
curl "{{base}}/leads?sla=open&tier=hot" \
  -H "Authorization: Bearer $HIZFLOW_TOKEN"
```

## 2. Read the lead and its history

```bash
curl "{{base}}/leads/LEAD_ID" -H "Authorization: Bearer $HIZFLOW_TOKEN"
curl "{{base}}/leads/LEAD_ID/events" -H "Authorization: Bearer $HIZFLOW_TOKEN"
```

## 3. Give it to someone

Get the ids from `GET /owners`.

```bash
curl -X POST "{{base}}/leads/LEAD_ID/assign" \
  -H "Authorization: Bearer $HIZFLOW_TOKEN" -H "Content-Type: application/json" \
  -d '{"owner_id":2,"reason":"Speaks French"}'
```

## 4. Record the first contact

This stops the reply clock. Use it when somebody has really been reached.

```bash
curl -X POST "{{base}}/leads/LEAD_ID/contacted" \
  -H "Authorization: Bearer $HIZFLOW_TOKEN" -H "Content-Type: application/json" \
  -d '{"channel":"call","note":"Spoke for five minutes"}'
```

## 5. Plan the next step

```bash
curl -X POST "{{base}}/leads/LEAD_ID/follow-ups" \
  -H "Authorization: Bearer $HIZFLOW_TOKEN" -H "Content-Type: application/json" \
  -d '{"kind":"call","due_at":"2026-12-04T10:00:00Z","note":"Confirm the date"}'
```

Or a meeting:

```bash
curl -X POST "{{base}}/leads/LEAD_ID/meetings" \
  -H "Authorization: Bearer $HIZFLOW_TOKEN" -H "Content-Type: application/json" \
  -d '{"title":"First consultation","starts_at":"2026-12-05T09:00:00Z","minutes":30}'
```

## 6. Close it

```bash
curl -X POST "{{base}}/leads/LEAD_ID/close" \
  -H "Authorization: Bearer $HIZFLOW_TOKEN" -H "Content-Type: application/json" \
  -d '{"reason":"customer"}'
```

`POST /leads/LEAD_ID/reopen` brings it back.

## Sending a message

`POST /leads/LEAD_ID/email` and `/whatsapp` send for real when the service is set up. Read the `status` in the answer: it says what really happened. People on the do-not-contact list are never sent to.
