-- =====================================================================
-- Migration 001: warranty transfer links (finding B3)
-- Dammaanad Product Warranty Management System - MariaDB 10.4+
--
-- PURPOSE
--   When a staff member finalizes an approved replacement, the remaining
--   coverage moves to the replacement unit:
--     warranties.transferred_from_warranty_id  new warranty -> original warranty
--     warranties.transferred_at                when the original stopped covering
--     replacements.replacement_warranty_id     replacement -> new warranty
--
-- STRICTLY ADDITIVE
--   Adds nullable columns, indexes and foreign keys. It does not drop,
--   truncate, delete or update any existing row.
--
-- BEFORE RUNNING
--   1. Back up the database (phpMyAdmin > Export, or
--      mysqldump -u root dammaanad_db > dammaanad_db_before_001.sql).
--   2. Select the application database (phpMyAdmin: click dammaanad_db;
--      mysql CLI: USE dammaanad_db;). The script has no USE statement so it
--      cannot run against a database you did not choose.
--   3. Run section A and read the results.
--
-- ROLLBACK
--   ALTER TABLE statements commit immediately; a transaction cannot undo them.
--   To reverse this migration, restore the backup or run section D.
--
-- EXISTING RECORDS
--   Warranties keep NULL in the new columns, so their status is unchanged.
--   Replacements finalized before this migration keep
--   replacement_warranty_id = NULL. Their original warranty is NOT marked
--   transferred automatically, because the remaining coverage for those units
--   was never recorded and must be decided by a manager. Section A lists them.
--   The API treats them as historical records; new finalizations always
--   transfer coverage.
-- =====================================================================

-- ---------------------------------------------------------------------
-- A. PREFLIGHT (read only)
-- ---------------------------------------------------------------------
SELECT DATABASE() AS selected_database, VERSION() AS server_version;

-- Columns already present (empty on a database that has not been migrated).
SELECT table_name, column_name
FROM information_schema.columns
WHERE table_schema = DATABASE()
  AND ((table_name = 'warranties' AND column_name IN ('transferred_from_warranty_id', 'transferred_at'))
    OR (table_name = 'replacements' AND column_name = 'replacement_warranty_id'));

-- Must return no rows. A row means one unit was issued by two replacements;
-- statement C3 would then fail, so resolve the data with a manager first.
SELECT replacement_product_item_id, COUNT(*) AS times_issued
FROM replacements
WHERE replacement_product_item_id IS NOT NULL
GROUP BY replacement_product_item_id
HAVING COUNT(*) > 1;

-- Replacements finalized before this migration (left as historical records).
SELECT r.id AS replacement_id, r.claim_id, c.warranty_id AS original_warranty_id,
       r.replacement_product_item_id, r.finalized_at
FROM replacements r
JOIN claims c ON c.id = r.claim_id
WHERE r.status = 'finalized';

-- ---------------------------------------------------------------------
-- B. WARRANTY COLUMNS
-- ---------------------------------------------------------------------
ALTER TABLE warranties
  ADD COLUMN IF NOT EXISTS transferred_from_warranty_id BIGINT UNSIGNED NULL AFTER revoked_at,
  ADD COLUMN IF NOT EXISTS transferred_at DATETIME NULL AFTER transferred_from_warranty_id;

-- One successor per original warranty: a warranty can be transferred only once.
ALTER TABLE warranties
  ADD UNIQUE INDEX IF NOT EXISTS uq_warranties_transferred_from (transferred_from_warranty_id),
  ADD INDEX IF NOT EXISTS idx_warranties_transferred_at (transferred_at);

ALTER TABLE warranties
  ADD CONSTRAINT fk_warranties_transferred_from
    FOREIGN KEY IF NOT EXISTS (transferred_from_warranty_id) REFERENCES warranties (id)
    ON UPDATE RESTRICT ON DELETE RESTRICT;

-- ---------------------------------------------------------------------
-- C. REPLACEMENT LINK
-- ---------------------------------------------------------------------
-- C1
ALTER TABLE replacements
  ADD COLUMN IF NOT EXISTS replacement_warranty_id BIGINT UNSIGNED NULL AFTER replacement_product_item_id;

-- C2
ALTER TABLE replacements
  ADD UNIQUE INDEX IF NOT EXISTS uq_replacements_warranty (replacement_warranty_id),
  ADD CONSTRAINT fk_replacements_warranty
    FOREIGN KEY IF NOT EXISTS (replacement_warranty_id) REFERENCES warranties (id)
    ON UPDATE CASCADE ON DELETE RESTRICT;

-- C3: a unit can be issued by at most one replacement (database-level guard
-- in addition to the API check). Fails without changes if section A found
-- duplicates.
ALTER TABLE replacements
  ADD UNIQUE INDEX IF NOT EXISTS uq_replacements_item (replacement_product_item_id);

-- Verification: expect 3 rows.
SELECT table_name, column_name, is_nullable, column_type
FROM information_schema.columns
WHERE table_schema = DATABASE()
  AND ((table_name = 'warranties' AND column_name IN ('transferred_from_warranty_id', 'transferred_at'))
    OR (table_name = 'replacements' AND column_name = 'replacement_warranty_id'));

-- ---------------------------------------------------------------------
-- D. MANUAL ROLLBACK (commented out; only before any transfer is recorded)
-- Check first: SELECT COUNT(*) FROM warranties WHERE transferred_at IS NOT NULL;
-- If that is not 0, restore the backup instead: dropping the columns would
-- lose transfer history and leave transferred warranties looking active.
-- ---------------------------------------------------------------------
-- ALTER TABLE replacements DROP INDEX uq_replacements_item;
-- ALTER TABLE replacements DROP FOREIGN KEY fk_replacements_warranty;
-- ALTER TABLE replacements DROP INDEX uq_replacements_warranty, DROP COLUMN replacement_warranty_id;
-- ALTER TABLE warranties DROP FOREIGN KEY fk_warranties_transferred_from;
-- ALTER TABLE warranties DROP INDEX uq_warranties_transferred_from, DROP INDEX idx_warranties_transferred_at;
-- ALTER TABLE warranties DROP COLUMN transferred_at, DROP COLUMN transferred_from_warranty_id;
