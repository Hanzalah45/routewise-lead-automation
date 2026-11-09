# Operations

What an operator must do to keep Routewise's customer data safe. Each item says exactly what was checked and what was not.

## Backups and the restore drill

| Command | What it does |
|---|---|
| `php artisan routewise:backup` | Writes one encrypted file of the whole database to `storage/app/backups` and keeps the newest 14 (`ROUTEWISE_BACKUP_KEEP`). |
| `php artisan routewise:backup-verify [file]` | Restores the newest (or a named) backup into a throw-away SQLite database built from the current migrations and checks it. The live database is never written. |

Setup: put `ROUTEWISE_BACKUP_PASSPHRASE` (16 characters or more) in the server environment and keep a copy in a password manager. It is deliberately **not** the application key. Once it is set, the scheduler takes a backup at 02:30 every night and runs the restore drill every Sunday at 04:00 (the scheduler needs `php artisan schedule:work` or a cron entry).

What the restore drill checks, with a clear pass or fail each time: the file opens and its checksum matches; an empty database builds from the migrations; every table loads; SQLite's integrity check; every table's row count equals the backup; no customer row points at a workspace that does not exist; and the app, running on the restored copy, sees each workspace's own leads and contacts in the same numbers the backup recorded.

What is **not** covered, plainly:
- **The backup stays on the same machine.** Nothing is copied off it automatically. Copy `storage/app/backups` to another place (another machine or storage account) on a schedule you control. A backup on the server that fails is lost with it.
- **Encrypted columns stay encrypted with the application key.** A restore needs the same `APP_KEY` as well as the backup passphrase. Keep both.
- **Sessions, cache and the queue are left out on purpose** (restoring a queue could send things twice). People are signed out after a restore.
- **Size limit.** The method holds the data in memory and refuses above 512 MB. Pilots are far below that. A bigger database also needs its provider's own snapshots.
- **Only a restore into SQLite is drilled.** The backup itself is written by ordinary queries and so works on any database, but a restore into MySQL or Postgres has not been run.
- **Point-in-time recovery does not exist.** You can go back to the last backup, not to a minute in between.
- **Tested locally only.** Run against the local database (617 rows in 40 tables) and in the test suite. It has not run on a production server, because there is none yet.

## Before real customer data goes in (release gate)

1. Tenant isolation: `tests/Feature/TenantIsolationTest.php` and `TenantCoverageTest.php` pass (every table with a `workspace_id` is behind the workspace scope or is named with a reason).
2. A backup has been taken on the production machine **and** the restore drill passed on it, and a copy was moved off the machine.
3. Real-provider checks in `docs/CAPABILITY_AUDIT.md` are green for every channel that is switched on for that customer (Zoom call, email, WhatsApp, Stripe).

## Health check and alerts

| What | How |
|---|---|
| Is the app up | Laravel's own `GET /up` (public; only says the app boots). |
| What is wrong | `GET /api/v1/health` with `Authorization: Bearer <ROUTEWISE_HEALTH_TOKEN>`. The endpoint does not exist (404) until a token of 24 characters or more is set, answers 401 for a wrong token and 503 when the database cannot be read. The answer holds counts, ages and yes/no only: no customer names, addresses or messages. |
| From the server | `php artisan routewise:health` prints each check and exits with 1 when anything needs attention. |
| Email alert | Set `ROUTEWISE_ALERT_EMAIL`; the scheduler runs `routewise:health --alert` every 5 minutes and sends **at most one email an hour** while something is wrong. |

Checks: database readable; scheduler heartbeat under 5 minutes old (the scheduler writes one every minute; without it SLA clocks, follow-up reminders and alerts stop without any error); queue backlog and failed jobs (only when the queue driver is `database`); no pending migrations; newest backup under 36 hours old (once a backup passphrase is set); disk free above `ROUTEWISE_MIN_FREE_DISK_PERCENT` (10 by default); whether the mail driver really delivers; and when a lead, a Zoom event and a payment event were last seen (information only).

Honest limits:
- The database check was tested on the working path only. A real outage of the database has not been simulated.
- The alert goes by email, so if the mail driver only records mail (`log`), nobody is told. The health answer says so under `mail`.
- An uptime monitor still has to be pointed at `/api/v1/health`: nothing outside this server watches it yet.
- On the developer's own machine the check reported a nearly full disk (about 5% free) and no scheduler, both true at that moment.

## Duplicate and out-of-order events

Each inbound channel already answered "the same event twice". What was added in Step 0:
- A WhatsApp delivery receipt can no longer move a message **backwards** (a late "sent" after "read" is ignored; a late failure after delivery is ignored).
- Two identical WhatsApp deliveries at the same moment are stopped by a unique rule on the message's provider id, and the handler treats that stop as "already stored".
- `IdempotencyGuardTest` fails if any of the unique rules that protect leads, payments, calls, provider events and messages is dropped by a later migration.
- Zoom: the five events of one call delivered in the reverse order produce the same single record and a single timeline entry (tested; no fix was needed).

Not covered: a real concurrent double-delivery (the race is stopped by the database rule and tested at that level, not by firing two requests at once).
