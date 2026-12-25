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
| 7 | `007_catalog_foundation.sql` | `catalog_categories` (six store categories, English and Somali names), `brands`, and catalog columns on `products`: brand and category links, display name, unique web address (slug), English and Somali descriptions, specifications (JSON), release year, warranty days and summaries, publication, featured flag, archive date (Phase 6B) |
| 8 | `008_product_variants_images.sql` | `product_variants` (unique SKU, condition, RAM, storage, processor option, original and sale price as DECIMAL, warranty override, low-stock level) and `product_images` (gallery metadata, one primary image per product) (Phase 6B) |
| 9 | `009_inventory_units.sql` | Inventory columns on `product_items` (variant, second IMEI, colour, stock status, acquisition details, internal cost) and `inventory_events` (unit history) (Phase 6B) |
| 10 | `010_imei_registry.sql` | Optional. `product_item_imeis` and three triggers, so the database itself refuses an IMEI already used in the other IMEI column of another unit (Phase 6B final corrections) |
| 11 | `011_storefront_customers.sql` | Customer self-registration and email confirmation, `store_settings`, `delivery_zones`, `customer_addresses`, `wishlist_items` (Phase 6C/6D) |
| 12 | `012_orders_demo_payments.sql` | Carts, orders, order items and units, order history, simulated payments and refunds (Phase 6E/6F) |
| 13 | `013_sales_warranty_links.sql` | Sale details on warranties, purchase link codes, account link reviews, customer merges (Phase 6D/6G) |
| 14 | `014_returns.sql` | Returns with inspection and exchange (`return_requests`) and their refund link (Phase 6H) |
| 15 | `015_foreign_key_update_restrict.sql` | Nine foreign keys from `ON UPDATE CASCADE` to `ON UPDATE RESTRICT`, which MariaDB 10.11 requires; no column, index, constraint or row changes (RC3) |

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
   show all fifteen as `true` (010 may stay `false` where the hosting account
   cannot create triggers; the application works without it).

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

Phase 6B (007–010) notes:

- Dependencies: 007 needs 001–006 (it is written for the Phase 5E schema);
  008 needs 007 (variants belong to catalog products); 009 needs 008
  (a unit's variant must belong to the unit's own product: composite foreign
  key `(variant_id, product_id)`). Run them in order. Section A of 009 checks
  that `product_variants` exists; section A of 010 checks that
  `product_items.secondary_imei` exists and lists any IMEI already used in
  both columns (it must return no rows before section B is run).
- 010 needs the `TRIGGER` privilege (with binary logging on and no `SUPER`,
  also `log_bin_trust_function_creators = 1`, set by the hosting provider).
  Section A shows `CURRENT_USER()`, `@@log_bin` and that setting, and A.3
  whether an earlier run left 010 half-applied.
- Section B stops before any change in two cases:
  - an IMEI is used in both columns: its first statement, a guard, fails
    with error 1242 ("Subquery returns more than 1 row"); fix the rows A.2
    lists;
  - triggers cannot be created: the test trigger fails.
- If the hosting account cannot create triggers, skip 010: the application
  check still refuses cross-column duplicates for everything written
  through the API.
- Section B is repeatable. Run it again after an interruption, or after
  restoring a backup made without triggers. It creates any missing triggers,
  removes registry rows that no longer match their unit and registers the
  current IMEIs. Its last two queries compare the registry with the units in
  both directions and must return no rows.
- Older units are never linked to stock by a migration. A manager links them
  one at a time in the inventory screen ("Older units (not tracked)"); a unit with any warranty or issued as a replacement is linked
  as sold or replaced, never as stock (see `docs/API_DESIGN.md`).
- Existing data is never changed: every new column is nullable or has a
  default. Existing products stay unpublished, unlinked drafts (brand and
  category text are kept); existing units stay *untracked* (`variant_id` and
  `stock_status` both NULL, enforced by `chk_product_items_tracking`), so they
  are not counted as stock and keep working in every warranty, claim, repair
  and replacement screen exactly as before. 007 inserts only the six category
  reference rows (`INSERT IGNORE`).
- Protected relationships: no foreign key into `warranties`, `claims`,
  `repairs` or `replacements` changes. New foreign keys use `RESTRICT` (brand,
  category, product, variant, unit history), except image uploader and history
  actor (`SET NULL`, so a removed account does not erase history).
- Until 007–009 are applied, the catalog and inventory endpoints answer 503
  `MIGRATION_REQUIRED`; everything else keeps working.
- Optional data after migrating: `php cli/catalog_seed.php plan` (47 store
  models as drafts, no specifications or prices) and `php cli/catalog_seed.php
  fixtures` (a small fictional set for demonstrations). Both are dry runs
  unless `--apply` is added, are safe to repeat, and refuse `dammaanad_db` and
  `dammaanad_test` unless `--confirm-database=<exact name>` is given.
- Rollback: section C of each file (commented). Roll back in reverse order:
  010, then 009, then 008, then 007 (rolling back 010 alone only removes the
  registry and its triggers). Rolling back 009 deletes catalog content, variants,
  prices, image records and unit history, so restore the backup instead when
  that data matters (uploaded photo files are not deleted by SQL; remove
  `web/uploads/products/` by hand if wanted).
- Evidence (disposable `test` database only): `tests/phase6b_migrations.php`
  loads the Phase 5E schema (commit `c0815da`) with `seed.sql`, applies
  007–010 twice, proves that no existing value changed (hash of every
  original column of every table), that the registry holds exactly the IMEIs
  in use and that the result equals a fresh `database.sql` (triggers
  included), runs the four rollback sections, proves the schema and every row
  equal the state before the upgrade, and applies 007–010 again.
  `tests/phase6b_corrections.php` checks the registry directly in SQL
  (cross-column and reversed duplicates refused, swaps allowed, two
  connections racing for the same IMEI in different columns).
  `tests/api_integration.php` also applies 001–010 twice to the Lab 05
  schema with data. None of these files has been run against `dammaanad_db`
  or `dammaanad_test`.

The scripts 001–006 never drop, truncate or delete; 007–010 drop only in
their commented rollback sections. Two exceptions, both in 010: the test
trigger it creates and drops at once to check the privilege, and B.5, which
deletes rows of its own registry that no longer match their unit. ALTER TABLE commits immediately,
so to undo, restore the backup or use the commented rollback section at the
end of each file. Details: [../../docs/DATABASE_DESIGN.md](../../docs/DATABASE_DESIGN.md#migrations).

RC3 (015) notes:

- MariaDB 10.11 refuses `ON UPDATE CASCADE` on a foreign key whose column a
  CHECK constraint or a generated column also uses (error 1901,
  MDEV-30606). Nine keys did that; 007, 008, 012, 013 and 014 now define them
  with `ON UPDATE RESTRICT`, and 015 converts a database created earlier on
  MariaDB 10.4. Identifiers are never changed by the application, so nothing
  behaves differently.
- Section B drops each key only while it still cascades, then adds it with
  `IF NOT EXISTS`, so it can be run again after an interruption. Run A.2 first:
  it must return no rows.
- Section C (rollback) restores `CASCADE` and works only where the server
  accepts it (MariaDB 10.4.32). MariaDB 10.11 refuses it; if it is tried there
  by mistake, run section B again.
- A database created from the corrected install script (such as the live
  site, per the site owner) already has `RESTRICT`: 015 changes nothing there.
- Evidence: `tests/phase6b_migrations.php` (RC2 schema with data, 015 twice,
  rows unchanged, equal to a fresh install, rollback, reapply) on MariaDB
  10.4.32, and the same migrations plus the full `tests/api_integration.php`
  on a separate MariaDB 10.11.14 test server. Details:
  [../../docs/DATABASE_DESIGN.md](../../docs/DATABASE_DESIGN.md#mariadb-1011-compatibility-rc3-migration-015).

The demonstration data cleanup (`../demo_data_cleanup.sql`) is separate and
can be run before or after these migrations.
