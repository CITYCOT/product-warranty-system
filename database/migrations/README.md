# Database migrations

Additive upgrades for an existing Dammaanad database. Fresh installs do not
need them, because `database/database.sql` already includes every change below.

| Order | File | Adds |
|---|---|---|
| 1 | `001_warranty_transfer_links.sql` | Warranty transfer columns, links, unique keys (needed for replacement finalization) |
| 2 | `002_user_password_change_flag.sql` | `users.password_change_required` |
| 3 | `003_audit_throttle_index.sql` | Index used by the rate limits |
| 4 | `004_replacement_coverage_audit_details.sql` | Replacement coverage snapshot at approval (`approved_on`, `approval_expires_on`, `approval_remaining_days`) and `audit_logs.details` (Phase 5C) |
| 5 | `005_password_recovery.sql` | `password_reset_tokens` (hashed, single-use, expiring recovery tokens) (Phase 5C) |
| 6 | `006_notifications.sql` | `users.preferred_language`, `notifications`, `notification_preferences`, `email_outbox`, `warranty_reminders` (Phase 5C) |

How to run (manual; none of these has been run against `dammaanad_db`):

1. Back up to a folder outside the project (never inside `C:\xampp\htdocs`).
   In Command Prompt:
   `mkdir "%USERPROFILE%\Backups\Dammaanad"`, then
   `C:\xampp\mysql\bin\mysqldump.exe -u root --result-file="%USERPROFILE%\Backups\Dammaanad\dammaanad_db_backup.sql" dammaanad_db`
   (in PowerShell, write `$env:USERPROFILE` instead of `%USERPROFILE%`).
   `--result-file` writes the dump as UTF-8; a PowerShell `>` redirect would
   not.
2. Select the database (phpMyAdmin: click `dammaanad_db`; CLI: `USE dammaanad_db;`).
   The scripts deliberately contain no `USE` statement.
3. For each file in order: run section A (read-only preflight) and read the
   results, then run the whole file. Running a file twice is safe
   (`IF NOT EXISTS`).
4. Sign in as an administrator. The dashboard's `system.migrations` should
   show all six as `true`.

Phase 5C (004–006) notes:

- 004 adds nullable columns only. Replacements approved before it have no
  snapshot: they are finalized only while the original warranty is still
  active; otherwise the API asks for a manual review (409
  `COVERAGE_REVIEW_REQUIRED`). No historical row is changed or back-filled.
- 005 and 006 add new tables (and one column with a default); no existing row
  changes. Until they are applied, recovery and notifications answer 503
  `MIGRATION_REQUIRED` and everything else keeps working.
- After 006, schedule `cli/notifications.php` (see the main README, "Reminders
  and email processing").
- Evidence: `tests/api_integration.php` loads the Lab 05 schema with data
  into the disposable `test` database and applies 001–006 twice; the second
  run must not fail. It then compares the result with a fresh `database.sql`
  install: every column (type, nullability, default), index and constraint
  must match exactly. None of these files has been run against
  `dammaanad_db` or `dammaanad_test`.

The scripts never drop, truncate or delete. ALTER TABLE commits immediately,
so to undo, restore the backup or use the commented rollback section at the
end of each file. Details: [../../docs/DATABASE_DESIGN.md](../../docs/DATABASE_DESIGN.md#migrations).

The demonstration data cleanup (`../demo_data_cleanup.sql`) is separate and
can be run before or after these migrations.
