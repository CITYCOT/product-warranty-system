-- =====================================================================
-- Migration 013: store sales on warranties and secure purchase linking
-- (Lab 06 Phase 6D/6G)
-- Dammaanad Electronics - MariaDB 10.4+
--
-- PURPOSE
--   warranties (new nullable columns)
--     order_item_unit_id   The sold unit allocation the warranty came from.
--                          Unique: one warranty per sold device allocation.
--     sale_price           Price actually paid for the device (after any
--     sale_discount        discount) and the discount, copied at hand-over.
--     handover_date        Business date of the hand-over (coverage start).
--     terms_en, terms_so   Store warranty terms copied at sale time, so a later
--                          policy change never rewrites a past purchase.
--   Warranties registered without a sale (the existing screen) keep NULL in
--   all of these and work as before.
--
--   customers.merged_into_customer_id  Set when an in-store customer record
--                          was merged into an online account after an
--                          authorized review (kept for history).
--   purchase_link_codes    High-entropy, single-use receipt codes that let a
--                          customer attach an in-store purchase to an online
--                          account. Only a SHA-256 hash is stored; each code
--                          expires and failed attempts are counted.
--   account_link_reviews   Cases a manager must decide (contact details do
--                          not match, the purchase already belongs to another
--                          account, or the account already has purchases).
--
-- DEPENDS ON: 012 (orders).
-- ADDITIVE: nullable columns and two new tables; no existing row changes.
-- BEFORE RUNNING: back up, select the database, run section A.
-- ROLLBACK: section C.
-- =====================================================================

-- A. PREFLIGHT (read only)
SELECT DATABASE() AS selected_database, VERSION() AS server_version;
-- Must return 1 row (012 is applied).
SELECT table_name FROM information_schema.tables
WHERE table_schema = DATABASE() AND table_name = 'order_item_units';

-- B. MIGRATION
ALTER TABLE warranties
  ADD COLUMN IF NOT EXISTS order_item_unit_id BIGINT UNSIGNED NULL AFTER product_item_id,
  ADD COLUMN IF NOT EXISTS sale_price DECIMAL(10,2) NULL AFTER receipt_reference,
  ADD COLUMN IF NOT EXISTS sale_discount DECIMAL(10,2) NULL AFTER sale_price,
  ADD COLUMN IF NOT EXISTS handover_date DATE NULL AFTER sale_discount,
  ADD COLUMN IF NOT EXISTS terms_en VARCHAR(500) NULL AFTER handover_date,
  ADD COLUMN IF NOT EXISTS terms_so VARCHAR(500) NULL AFTER terms_en;
ALTER TABLE warranties
  ADD UNIQUE INDEX IF NOT EXISTS uq_warranties_order_unit (order_item_unit_id);
ALTER TABLE warranties
  ADD CONSTRAINT fk_warranties_order_unit
    FOREIGN KEY IF NOT EXISTS (order_item_unit_id) REFERENCES order_item_units (id)
    ON UPDATE CASCADE ON DELETE RESTRICT;

ALTER TABLE customers
  ADD COLUMN IF NOT EXISTS merged_into_customer_id BIGINT UNSIGNED NULL AFTER email;
ALTER TABLE customers
  ADD CONSTRAINT fk_customers_merged_into
    FOREIGN KEY IF NOT EXISTS (merged_into_customer_id) REFERENCES customers (id)
    ON UPDATE CASCADE ON DELETE RESTRICT;

CREATE TABLE IF NOT EXISTS purchase_link_codes (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  order_id BIGINT UNSIGNED NOT NULL,
  customer_id BIGINT UNSIGNED NOT NULL,
  code_hash CHAR(64) NOT NULL,
  code_hint CHAR(4) NOT NULL,
  expires_at DATETIME NOT NULL,
  used_at DATETIME NULL,
  used_by_user_id BIGINT UNSIGNED NULL,
  revoked_at DATETIME NULL,
  failed_attempts SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  created_by BIGINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  CONSTRAINT uq_purchase_link_codes_hash UNIQUE (code_hash),
  CONSTRAINT fk_purchase_link_order FOREIGN KEY (order_id) REFERENCES orders (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_purchase_link_customer FOREIGN KEY (customer_id) REFERENCES customers (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_purchase_link_used_by FOREIGN KEY (used_by_user_id) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT fk_purchase_link_creator FOREIGN KEY (created_by) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  INDEX idx_purchase_link_order (order_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS account_link_reviews (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id BIGINT UNSIGNED NOT NULL,
  customer_id BIGINT UNSIGNED NOT NULL,
  order_id BIGINT UNSIGNED NULL,
  link_code_id BIGINT UNSIGNED NULL,
  reason ENUM('contact_mismatch', 'customer_already_linked', 'account_has_purchases') NOT NULL,
  status ENUM('pending', 'approved', 'rejected') NOT NULL DEFAULT 'pending',
  pending_key BIGINT UNSIGNED AS (CASE WHEN status = 'pending' THEN customer_id ELSE NULL END) PERSISTENT,
  decided_by BIGINT UNSIGNED NULL,
  decided_at DATETIME NULL,
  decision_note VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  CONSTRAINT uq_account_link_reviews_pending UNIQUE (pending_key, user_id),
  CONSTRAINT fk_link_review_user FOREIGN KEY (user_id) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT fk_link_review_customer FOREIGN KEY (customer_id) REFERENCES customers (id)
    ON UPDATE RESTRICT ON DELETE RESTRICT,
  CONSTRAINT fk_link_review_order FOREIGN KEY (order_id) REFERENCES orders (id)
    ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT fk_link_review_code FOREIGN KEY (link_code_id) REFERENCES purchase_link_codes (id)
    ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT fk_link_review_decider FOREIGN KEY (decided_by) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE SET NULL,
  INDEX idx_link_reviews_status (status, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Verification: expect 6 warranty columns, 1 customer column, 2 tables.
SELECT COUNT(*) AS warranty_columns FROM information_schema.columns
WHERE table_schema = DATABASE() AND table_name = 'warranties'
  AND column_name IN ('order_item_unit_id', 'sale_price', 'sale_discount', 'handover_date', 'terms_en', 'terms_so');
SELECT COUNT(*) AS new_tables FROM information_schema.tables
WHERE table_schema = DATABASE() AND table_name IN ('purchase_link_codes', 'account_link_reviews');

-- C. MANUAL ROLLBACK (commented out)
-- DROP TABLE IF EXISTS account_link_reviews;
-- DROP TABLE IF EXISTS purchase_link_codes;
-- ALTER TABLE customers DROP FOREIGN KEY IF EXISTS fk_customers_merged_into;
-- ALTER TABLE customers DROP COLUMN IF EXISTS merged_into_customer_id;
-- ALTER TABLE warranties DROP FOREIGN KEY IF EXISTS fk_warranties_order_unit;
-- ALTER TABLE warranties DROP INDEX IF EXISTS uq_warranties_order_unit;
-- ALTER TABLE warranties DROP COLUMN IF EXISTS terms_so, DROP COLUMN IF EXISTS terms_en, DROP COLUMN IF EXISTS handover_date, DROP COLUMN IF EXISTS sale_discount, DROP COLUMN IF EXISTS sale_price, DROP COLUMN IF EXISTS order_item_unit_id;
