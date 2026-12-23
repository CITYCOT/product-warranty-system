# Database migrations

Additive upgrades for an existing Dammaanad database. Fresh installs do not
need them, because `database/database.sql` already includes every change below.

| Order | File | Adds |
|---|---|---|
| 1 | `001_warranty_transfer_links.sql` | Warranty transfer columns, links, unique keys (needed for replacement finalization) |
| 2 | `002_user_password_change_flag.sql` | `users.password_change_required` |
| 3 | `003_audit_throttle_index.sql` | Index used by the rate limits |

How to run (manual; none of these has been run against `dammaanad_db`):

1. Back up: `C:\xampp\mysql\bin\mysqldump.exe -u root dammaanad_db > dammaanad_db_backup.sql`
2. Select the database (phpMyAdmin: click `dammaanad_db`; CLI: `USE dammaanad_db;`).
   The scripts deliberately contain no `USE` statement.
3. For each file in order: run section A (read-only preflight) and read the
   results, then run the whole file. Running a file twice is safe
   (`IF NOT EXISTS`).
4. Sign in as an administrator. The dashboard's `system.migrations` should
   show all three as `true`.

The scripts never drop, truncate or delete. ALTER TABLE commits immediately,
so to undo, restore the backup or use the commented rollback section at the
end of each file. Details: [../../docs/DATABASE_DESIGN.md](../../docs/DATABASE_DESIGN.md#migrations).

The demonstration data cleanup (`../demo_data_cleanup.sql`) is separate and
can be run before or after these migrations.
