Two things decide what a request may do: the **token's access** and the **role** of the person who made it. Both must allow it.

## Token access

| Access | `GET` | `POST`, `PUT`, `PATCH`, `DELETE` |
|---|---|---|
| Read only | Yes | No (`403 token_read_only`) |
| Read and change | Yes | Yes, if the role allows |

## Roles

| Role | In short |
|---|---|
| `viewer` | Reads only |
| `member` | Works leads and CRM records |
| `manager` | Also reviews calls and takes records out |
| `admin` | Also changes the workspace's settings and team |
| `owner` | Everything, including what only the account owner may do |

Custom roles you make in {{app}} apply to API requests too. Each endpoint that needs more than a member says so in the [API Reference]({{site}}/docs/reference); some also apply finer rules, which answer `403` or `422` with a message.

## Which records are visible

The same rules as on screen. If a person only sees their own or their team's leads, their token only sees those too: lists leave the others out, and asking for one by id answers `404`.

## One workspace

A token belongs to one workspace and can never reach another one.
