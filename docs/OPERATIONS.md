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
