-- =====================================================================
-- Migration 009: serialized inventory units and inventory history
-- (Lab 06 Phase 6B)
-- Dammaanad Electronics - MariaDB 10.4+
--
-- PURPOSE
--   product_items (existing physical units) gain nullable inventory columns:
--     variant_id          the sellable variant the unit belongs to. Together
--                         with product_id it references
--                         product_variants (id, product_id), so a unit can
--                         never belong to a variant of another product.
--     secondary_imei      second IMEI of dual-SIM phones (15 digits; it must
--                         differ from the primary IMEI and needs one).
--     color               colour of this unit.
--     stock_status        in_stock, reserved, sold, returned, under_repair,
--                         replaced, damaged, unavailable. Available stock is
--                         counted from units in_stock; no counter is stored.
--     acquired_on, acquisition_source, acquisition_cost, supplier_reference,
--     notes               how and when the store obtained the unit (the cost
--                         is internal and shown to managers and
--                         administrators only).
--     status_changed_at   time of the last status change (UTC).
--   A unit is "tracked inventory" when variant_id and stock_status are both
--   set, and "untracked" when both are NULL (chk_product_items_tracking).
--   Every existing unit stays untracked: its warranties, claims, repairs and
--   replacements are unchanged and it is never counted as stock.
--
--   inventory_events  Append-only history of tracked units: received, status
--                     changes (with the reason), detail changes, and the
--                     changes made by warranty registration (in_stock ->
--                     sold) and replacement finalization (in_stock ->
--                     replaced), and a manager linking an older untracked
--                     unit to a variant (legacy_linked). Units are never
--                     deleted, so the history is kept (ON DELETE RESTRICT).
--
-- IDENTIFIERS
--   Primary IMEIs and secondary IMEIs are each unique (unique indexes). An
--   IMEI may also not appear as the primary IMEI of one unit and the
--   secondary IMEI of another: the API checks both columns inside the
--   transaction that inserts or changes the unit, holding locks on both
--   unique indexes. A unique index cannot cover two columns as one set, so
--   with this migration alone the database itself would accept such a pair
--   from a direct SQL write; migration 010 adds that database-level check.
--
-- DEPENDS ON: 008 (product_variants). STRICTLY ADDITIVE: new nullable
-- columns, one new table; existing rows satisfy every new constraint.
-- BEFORE RUNNING: back up, select the database, run section A.
-- ROLLBACK: restore the backup or run section C (loses inventory data).
-- =====================================================================

-- A. PREFLIGHT (read only)
SELECT DATABASE() AS selected_database, VERSION() AS server_version;
SELECT column_name FROM information_schema.columns
WHERE table_schema = DATABASE() AND table_name = 'product_items'
  AND column_name IN ('variant_id', 'secondary_imei', 'color', 'stock_status', 'acquired_on',
                      'acquisition_source', 'acquisition_cost', 'supplier_reference', 'notes', 'status_changed_at');
SELECT table_name FROM information_schema.tables
WHERE table_schema = DATABASE() AND table_name = 'inventory_events';
-- Must return 1 row: 008 is applied.
SELECT table_name FROM information_schema.tables
WHERE table_schema = DATABASE() AND table_name = 'product_variants';

-- B. MIGRATION
ALTER TABLE product_items
  ADD COLUMN IF NOT EXISTS variant_id BIGINT UNSIGNED NULL AFTER product_id,
  ADD COLUMN IF NOT EXISTS secondary_imei CHAR(15) NULL AFTER imei,
  ADD COLUMN IF NOT EXISTS color VARCHAR(40) NULL AFTER secondary_imei,
  ADD COLUMN IF NOT EXISTS stock_status ENUM('in_stock', 'reserved', 'sold', 'returned', 'under_repair', 'replaced', 'damaged', 'unavailable') NULL AFTER color,
  ADD COLUMN IF NOT EXISTS acquired_on DATE NULL AFTER stock_status,
  ADD COLUMN IF NOT EXISTS acquisition_source ENUM('supplier', 'trade_in', 'customer_return', 'other') NULL AFTER acquired_on,
  ADD COLUMN IF NOT EXISTS acquisition_cost DECIMAL(10,2) NULL AFTER acquisition_source,
  ADD COLUMN IF NOT EXISTS supplier_reference VARCHAR(100) NULL AFTER acquisition_cost,
  ADD COLUMN IF NOT EXISTS notes VARCHAR(500) NULL AFTER supplier_reference,
  ADD COLUMN IF NOT EXISTS status_changed_at DATETIME NULL AFTER notes;

ALTER TABLE product_items
  ADD UNIQUE INDEX IF NOT EXISTS uq_product_items_secondary_imei (secondary_imei),
  ADD INDEX IF NOT EXISTS idx_product_items_variant_product (variant_id, product_id),
  ADD INDEX IF NOT EXISTS idx_product_items_variant_status (variant_id, stock_status),
  ADD INDEX IF NOT EXISTS idx_product_items_status (stock_status);

ALTER TABLE product_items
  ADD CONSTRAINT IF NOT EXISTS chk_product_items_secondary_imei CHECK
    (secondary_imei IS NULL OR (secondary_imei REGEXP '^[0-9]{15}$' AND imei IS NOT NULL AND secondary_imei <> imei));
ALTER TABLE product_items
  ADD CONSTRAINT IF NOT EXISTS chk_product_items_tracking CHECK
    ((variant_id IS NULL AND stock_status IS NULL) OR (variant_id IS NOT NULL AND stock_status IS NOT NULL));
ALTER TABLE product_items
  ADD CONSTRAINT IF NOT EXISTS chk_product_items_cost CHECK (acquisition_cost IS NULL OR acquisition_cost >= 0);

ALTER TABLE product_items
  ADD CONSTRAINT fk_product_items_variant
    FOREIGN KEY IF NOT EXISTS (variant_id, product_id) REFERENCES product_variants (id, product_id)
    ON UPDATE RESTRICT ON DELETE RESTRICT;

CREATE TABLE IF NOT EXISTS inventory_events (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  product_item_id BIGINT UNSIGNED NOT NULL,
  event_type ENUM('received', 'status_changed', 'details_updated', 'warranty_registered', 'replacement_issued', 'legacy_linked') NOT NULL,
  from_status ENUM('in_stock', 'reserved', 'sold', 'returned', 'under_repair', 'replaced', 'damaged', 'unavailable') NULL,
  to_status ENUM('in_stock', 'reserved', 'sold', 'returned', 'under_repair', 'replaced', 'damaged', 'unavailable') NULL,
  reason VARCHAR(255) NULL,
  details TEXT NULL,
  actor_user_id BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  CONSTRAINT chk_inventory_events_details CHECK (details IS NULL OR JSON_VALID(details)),
  CONSTRAINT fk_inventory_events_item FOREIGN KEY (product_item_id) REFERENCES product_items (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_inventory_events_actor FOREIGN KEY (actor_user_id) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE SET NULL,
  INDEX idx_inventory_events_item (product_item_id, id),
  INDEX idx_inventory_events_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Verification: expect 10 columns and 1 table; and 0 tracked units right
-- after the first run (existing units stay untracked).
SELECT COUNT(*) AS new_item_columns FROM information_schema.columns
WHERE table_schema = DATABASE() AND table_name = 'product_items'
  AND column_name IN ('variant_id', 'secondary_imei', 'color', 'stock_status', 'acquired_on',
                      'acquisition_source', 'acquisition_cost', 'supplier_reference', 'notes', 'status_changed_at');
SELECT COUNT(*) AS inventory_events_table FROM information_schema.tables
WHERE table_schema = DATABASE() AND table_name = 'inventory_events';
SELECT COUNT(*) AS tracked_units FROM product_items WHERE stock_status IS NOT NULL;

-- C. MANUAL ROLLBACK (commented out; drops inventory status, history and acquisition data)
-- DROP TABLE inventory_events;
-- ALTER TABLE product_items DROP FOREIGN KEY fk_product_items_variant;
-- ALTER TABLE product_items DROP CONSTRAINT chk_product_items_cost;
-- ALTER TABLE product_items DROP CONSTRAINT chk_product_items_tracking;
-- ALTER TABLE product_items DROP CONSTRAINT chk_product_items_secondary_imei;
-- ALTER TABLE product_items DROP INDEX uq_product_items_secondary_imei, DROP INDEX idx_product_items_variant_product, DROP INDEX idx_product_items_variant_status, DROP INDEX idx_product_items_status;
-- ALTER TABLE product_items DROP COLUMN status_changed_at, DROP COLUMN notes, DROP COLUMN supplier_reference, DROP COLUMN acquisition_cost, DROP COLUMN acquisition_source, DROP COLUMN acquired_on, DROP COLUMN stock_status, DROP COLUMN color, DROP COLUMN secondary_imei, DROP COLUMN variant_id;
