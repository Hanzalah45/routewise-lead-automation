## Requests

- Send JSON, with `Content-Type: application/json`.
- Use HTTPS on a live server.
- A `PATCH` changes only the fields you send. A `PUT` is described on its own endpoint.

## Answers

| Case | Shape | Status |
|---|---|---|
| One item | `{"data": { }}` | 200 |
| A paged list | `{"data": [ ], "meta": { }}` | 200 |
| Something was created | `{"data": { }}` | 201 |
| An action with nothing to return | `{"data": {"ok": true, "message": "..."}}` | 200 |
| A refusal | `{"error": { }}` | 4xx |

## Ids

Leads, contacts, companies, deals, follow-ups and meetings are named by a public id (a UUID such as `9b2f6a1e-4c3d-4f5a-8b7e-2d1c0a9f8e76`). Owners, sources, pipelines, stages and tags are numbers.

## Times

Times are ISO 8601. Answers carry their time zone. A time you send **without** a zone is read in the workspace's own time zone, so send the zone (`Z` or `+05:00`) when you mean a particular one.

## Language

Field names, codes and messages from the API are in English.

## New fields

New fields may be added to answers within version 1. Ignore the fields you do not know.
