The built-in CRM has contacts, companies and deals. All three have a list, one record, create, change, delete, tags and your own fields.

## Create a contact

A name, an email or a phone is required. A `company` name is matched to an existing company, or a new one is created.

```bash
curl -X POST "{{base}}/contacts" \
  -H "Authorization: Bearer $HIZFLOW_TOKEN" -H "Content-Type: application/json" \
  -d '{"first_name":"Amelia","last_name":"Brooks","email":"amelia@example.com","company":"Brooks and Co","country":"GB"}'
```

## Change it

Only the fields you send change.

```bash
curl -X PATCH "{{base}}/contacts/CONTACT_ID" \
  -H "Authorization: Bearer $HIZFLOW_TOKEN" -H "Content-Type: application/json" \
  -d '{"job_title":"Director"}'
```

## Create a deal and move it

Stage ids come from `GET /pipelines`.

```bash
curl -X POST "{{base}}/deals" \
  -H "Authorization: Bearer $HIZFLOW_TOKEN" -H "Content-Type: application/json" \
  -d '{"name":"Brooks yearly plan","amount":12500.50,"currency":"GBP","contact_id":"CONTACT_ID"}'

curl -X POST "{{base}}/deals/DEAL_ID/move" \
  -H "Authorization: Bearer $HIZFLOW_TOKEN" -H "Content-Type: application/json" \
  -d '{"stage_id":3}'
```

A won or lost stage closes the deal. An open stage reopens it.

## Delete and restore

`DELETE` moves a record to the trash and answers with a `trash_id`. It stays there for 30 days.

```bash
curl -X DELETE "{{base}}/contacts/CONTACT_ID" -H "Authorization: Bearer $HIZFLOW_TOKEN"
curl -X POST "{{base}}/trash/TRASH_ID/restore" -H "Authorization: Bearer $HIZFLOW_TOKEN"
```

## Keeping two systems in step

- Store the {{app}} `id` next to your own record.
- Search before creating: `GET /contacts?q=amelia@example.com`.
- Compare `updated_at` to know which side changed last.
