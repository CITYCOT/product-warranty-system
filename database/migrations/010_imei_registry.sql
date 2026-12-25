-- =====================================================================
-- Migration 010: database-level IMEI uniqueness across both SIM slots
-- (Lab 06 Phase 6B final corrections)
-- Dammaanad Electronics - MariaDB 10.4+
--
-- PURPOSE
--   Migration 009 keeps primary IMEIs unique and secondary IMEIs unique
--   (one unique index each), but an index cannot cover two columns as one
--   set: the database alone would accept unit A with primary IMEI X and
--   unit B with secondary IMEI X. The API refuses that inside a locked
--   transaction; this migration makes the database refuse it as well, for
--   every writer (API, seed tool, scripts, manual SQL).
--
--   product_item_imeis  One row per IMEI in use: the IMEI is the primary
--                       key, so the same 15 digits can never belong to two
--                       units or to both slots. (product_item_id, slot) is
--                       unique: one primary and one secondary per unit.
--   Triggers on product_items keep the table in step automatically:
--     trg_product_items_imeis_insert          AFTER INSERT: registers the
--                                             unit's IMEIs.
--     trg_product_items_imeis_update_release  AFTER UPDATE: releases the
--                                             IMEIs that changed.
--     trg_product_items_imeis_update_claim    AFTER UPDATE (after release):
--                                             registers the new values.
--   Deleting a unit removes its rows (ON DELETE CASCADE); units are never
--   deleted by the application.
--
--   A conflicting write fails with a duplicate-key error (1062) and the
--   whole statement is undone; the API answers 409. Two concurrent
--   registrations of the same IMEI in either slot are serialized by the
--   primary-key lock: the second waits and then fails. This holds in every
--   transaction isolation level. The API's own checks and locks are kept,
--   and they remain the only cross-slot protection where 010 is not applied.
--
--   Each trigger body is a single statement, so no DELIMITER is needed (the
--   mysql client and phpMyAdmin run the file as it is).
--
-- HOSTING
--   Creating triggers needs the TRIGGER privilege on this database. On some
--   servers with binary logging enabled it also needs SUPER, or
--   log_bin_trust_function_creators = 1. Section B checks two things before
--   it changes anything: B.1 stops if an IMEI is already used in both slots
--   (see A.2), and B.2 creates and drops a harmless trigger, so a missing
--   privilege stops the script there. In both cases nothing has been
--   changed; the application keeps working with its own checks (this
--   migration is optional and the dashboard shows whether it is applied).
--
-- REPEATABLE, INTERRUPTED RUNS AND RESTORES
--   Section B can be run again at any time. If it stops part-way (privilege,
--   conflict, lost connection), fix the cause and run all of section B again.
--   After restoring a backup: if the backup included the triggers (the
--   default for mysqldump and phpMyAdmin exports), run only the
--   verification queries at the end of B. If the triggers are missing (a dump
--   made without triggers, or tables restored one by one), writes made
--   without them are not in the registry: run section A, then all of section
--   B. B.5 removes registry rows that no longer match their unit and B.6
--   registers the current IMEIs. B.5 deletes rows of this migration's own
--   registry only; it never changes product_items or any other table.
--
-- DEPENDS ON: 009 (product_items.secondary_imei). ADDITIVE: one new table
-- and three triggers; existing rows and columns are unchanged.
-- BEFORE RUNNING: back up, select the database, stop writes (maintenance),
-- run section A. Every query in A.2 must return no rows.
-- ROLLBACK: run section C (the registry holds no data of its own).
-- =====================================================================

-- A. PREFLIGHT (read only)
-- A.1 Database, server and account.
SELECT DATABASE() AS selected_database, VERSION() AS server_version, CURRENT_USER() AS account;
SELECT @@log_bin AS binary_logging, @@log_bin_trust_function_creators AS trust_function_creators;
-- Must return 1 row: 009 is applied.
SELECT column_name FROM information_schema.columns
WHERE table_schema = DATABASE() AND table_name = 'product_items' AND column_name = 'secondary_imei';

-- A.2 Must return no rows: an IMEI used as the primary IMEI of one unit and
-- the secondary IMEI of another (resolve these before running B).
SELECT a.id AS unit_with_primary, b.id AS unit_with_secondary, a.imei
FROM product_items a JOIN product_items b ON b.secondary_imei = a.imei AND b.id <> a.id;

-- A.3 Information: whether an earlier run left part of 010 behind
-- (0 and 0 = never applied; 1 and 3 = applied; anything else = run B again).
SELECT (SELECT COUNT(*) FROM information_schema.tables
         WHERE table_schema = DATABASE() AND table_name = 'product_item_imeis') AS registry_table,
       (SELECT COUNT(*) FROM information_schema.triggers
         WHERE trigger_schema = DATABASE() AND trigger_name IN
           ('trg_product_items_imeis_insert', 'trg_product_items_imeis_update_release', 'trg_product_items_imeis_update_claim')) AS registry_triggers;

-- B. MIGRATION
-- B.1 Conflict guard: stops here, before any change, when A.2 would return a
-- row. The subquery repeats every conflict twice, so any conflict produces
-- the error "Subquery returns more than 1 row" (1242); with no conflict it
-- returns nothing and the script continues.
SET @dammaanad_010_conflict = (
  SELECT a.id FROM product_items a JOIN product_items b ON b.secondary_imei = a.imei AND b.id <> a.id
  UNION ALL
  SELECT a.id FROM product_items a JOIN product_items b ON b.secondary_imei = a.imei AND b.id <> a.id);

-- B.2 Privilege probe: stops here, before any change, if triggers cannot be created.
CREATE TRIGGER IF NOT EXISTS trg_dammaanad_privilege_probe BEFORE INSERT ON product_items FOR EACH ROW SET @dammaanad_probe = 1;
DROP TRIGGER IF EXISTS trg_dammaanad_privilege_probe;

-- B.3 Registry table.
CREATE TABLE IF NOT EXISTS product_item_imeis (
  imei CHAR(15) NOT NULL,
  product_item_id BIGINT UNSIGNED NOT NULL,
  slot ENUM('primary', 'secondary') NOT NULL,
  PRIMARY KEY (imei),
  CONSTRAINT uq_product_item_imeis_slot UNIQUE (product_item_id, slot),
  CONSTRAINT fk_product_item_imeis_item FOREIGN KEY (product_item_id) REFERENCES product_items (id)
    ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- B.4 Triggers, created before the registry is filled, so no write made
-- while B.5 and B.6 run can be missed.
CREATE TRIGGER IF NOT EXISTS trg_product_items_imeis_insert AFTER INSERT ON product_items FOR EACH ROW
  INSERT INTO product_item_imeis (imei, product_item_id, slot)
  SELECT NEW.imei, NEW.id, 'primary' FROM DUAL WHERE NEW.imei IS NOT NULL
  UNION ALL
  SELECT NEW.secondary_imei, NEW.id, 'secondary' FROM DUAL WHERE NEW.secondary_imei IS NOT NULL;
CREATE TRIGGER IF NOT EXISTS trg_product_items_imeis_update_release AFTER UPDATE ON product_items FOR EACH ROW
  DELETE FROM product_item_imeis
  WHERE product_item_id = NEW.id
    AND ((slot = 'primary' AND NOT (NEW.imei <=> OLD.imei))
      OR (slot = 'secondary' AND NOT (NEW.secondary_imei <=> OLD.secondary_imei)));
CREATE TRIGGER IF NOT EXISTS trg_product_items_imeis_update_claim AFTER UPDATE ON product_items FOR EACH ROW FOLLOWS trg_product_items_imeis_update_release
  INSERT INTO product_item_imeis (imei, product_item_id, slot)
  SELECT NEW.imei, NEW.id, 'primary' FROM DUAL WHERE NEW.imei IS NOT NULL AND NOT (NEW.imei <=> OLD.imei)
  UNION ALL
  SELECT NEW.secondary_imei, NEW.id, 'secondary' FROM DUAL WHERE NEW.secondary_imei IS NOT NULL AND NOT (NEW.secondary_imei <=> OLD.secondary_imei);

-- B.5 Remove registry rows that no longer match their unit (left by a restore
-- without triggers or an interrupted run). Registry rows only.
DELETE r FROM product_item_imeis r
LEFT JOIN product_items pi ON pi.id = r.product_item_id
WHERE pi.id IS NULL
   OR (r.slot = 'primary' AND NOT (pi.imei <=> r.imei))
   OR (r.slot = 'secondary' AND NOT (pi.secondary_imei <=> r.imei));

-- B.6 Register the IMEIs in use (repeatable: slots already registered with
-- their current value are skipped).
INSERT INTO product_item_imeis (imei, product_item_id, slot)
SELECT pi.imei, pi.id, 'primary' FROM product_items pi
WHERE pi.imei IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM product_item_imeis r WHERE r.product_item_id = pi.id AND r.slot = 'primary');
INSERT INTO product_item_imeis (imei, product_item_id, slot)
SELECT pi.secondary_imei, pi.id, 'secondary' FROM product_items pi
WHERE pi.secondary_imei IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM product_item_imeis r WHERE r.product_item_id = pi.id AND r.slot = 'secondary');

-- B.7 Verification (also after a restore): expect 1 table and 3 triggers,
-- and both of the following queries must return no rows.
SELECT COUNT(*) AS registry_table FROM information_schema.tables
WHERE table_schema = DATABASE() AND table_name = 'product_item_imeis';
SELECT COUNT(*) AS registry_triggers FROM information_schema.triggers
WHERE trigger_schema = DATABASE() AND trigger_name IN
  ('trg_product_items_imeis_insert', 'trg_product_items_imeis_update_release', 'trg_product_items_imeis_update_claim');
-- IMEIs in use that are not registered exactly (unit, slot and value):
SELECT pi.id AS product_item_id, 'primary' AS slot, pi.imei FROM product_items pi
LEFT JOIN product_item_imeis r ON r.product_item_id = pi.id AND r.slot = 'primary' AND r.imei = pi.imei
WHERE pi.imei IS NOT NULL AND r.imei IS NULL
UNION ALL
SELECT pi.id, 'secondary', pi.secondary_imei FROM product_items pi
LEFT JOIN product_item_imeis r ON r.product_item_id = pi.id AND r.slot = 'secondary' AND r.imei = pi.secondary_imei
WHERE pi.secondary_imei IS NOT NULL AND r.imei IS NULL;
-- Registry rows that do not match their unit:
SELECT r.product_item_id, r.slot, r.imei FROM product_item_imeis r
LEFT JOIN product_items pi ON pi.id = r.product_item_id
WHERE pi.id IS NULL
   OR (r.slot = 'primary' AND NOT (pi.imei <=> r.imei))
   OR (r.slot = 'secondary' AND NOT (pi.secondary_imei <=> r.imei));

-- C. MANUAL ROLLBACK (commented out; the API's own checks remain)
-- DROP TRIGGER IF EXISTS trg_product_items_imeis_update_claim;
-- DROP TRIGGER IF EXISTS trg_product_items_imeis_update_release;
-- DROP TRIGGER IF EXISTS trg_product_items_imeis_insert;
-- DROP TABLE IF EXISTS product_item_imeis;
