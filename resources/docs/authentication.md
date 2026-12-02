Every request carries an API token in the `Authorization` header:

```text
Authorization: Bearer hz_your_token
```

## Making a token

Account owners and admins make them under **Settings > API tokens**. A workspace can have up to 20 tokens at a time.

| Choice | Options |
|---|---|
| Access | **Read only**, or **Read and change** |
| Lifetime | 30 days, 90 days, 1 year, or no end date |

The token is shown only once. {{app}} stores a fingerprint of it, so nobody can read it back, including us. If it is lost, make a new one and revoke the old one.

## What a token may do

A token **acts as the person who made it**, with that person's role today:

- It can never do more than that person can do on the screens.
- If their role is lowered, the token is lowered too.
- If they leave the workspace, the token stops working.
- A **Read only** token is refused on anything that changes something, whatever the role.

See [Roles and permissions]({{site}}/docs/permissions).

## When a token is refused

| Status | `code` | Why |
|---|---|---|
| 401 | `unauthenticated` | Missing, mistyped, revoked or expired, or its person left or has not confirmed their email |
| 402 | `workspace_read_only` | The trial or plan ended: reading still works, changing does not |
| 403 | `token_read_only` | A read-only token tried to change something |
| 403 | `forbidden` | The person's role does not allow it |
| 403 | `workspace_suspended` | The workspace is switched off |

## Keeping tokens safe

- Keep tokens on your server, in an environment variable or a secret store.
- Never put one in a web page, a mobile app or a public repository: anyone who has it can use it.
- Use one token for each system, so you can revoke one without stopping the others.
- Give it an end date, and use **Read only** wherever reading is enough.
- If a token may have leaked, revoke it. It stops at once.

Settings > API tokens shows when each token was last used. Making and revoking tokens is written to the audit log.
