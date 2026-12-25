-- =====================================================================
-- Migration 014: returns, inspections, exchanges and demo refunds
-- (Lab 06 Phase 6H)
-- Dammaanad Electronics - MariaDB 10.4+
--
-- PURPOSE
--   return_requests   One request per returned device (sold unit allocation),
--                     with the manager's decision, the inspection result and
--                     the outcome (simulated refund or exchange). Only one
--                     open request per device at a time (unique generated
--                     column). A returned device goes to stock status
--                     "returned" and is never put back on sale automatically:
--                     a manager decides after inspection. An exchange
--                     gives the customer another unit of the same
--                     configuration (exchange_unit_id) on the same order line.
--   demo_refunds.return_request_id  Which return a simulated refund settled.
--
-- DEPENDS ON: 012, 013.
-- ADDITIVE: one new table and one nullable column.
-- BEFORE RUNNING: back up, select the database, run section A.
-- ROLLBACK: section C.
-- =====================================================================

-- A. PREFLIGHT (read only)
SELECT DATABASE() AS selected_database, VERSION() AS server_version;
-- Must return 1 row (013 is applied).
SELECT table_name FROM information_schema.tables
WHERE table_schema = DATABASE() AND table_name = 'purchase_link_codes';

-- B. MIGRATION
CREATE TABLE IF NOT EXISTS return_requests (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  order_id BIGINT UNSIGNED NOT NULL,
  order_item_unit_id BIGINT UNSIGNED NOT NULL,
  customer_id BIGINT UNSIGNED NOT NULL,
  reason VARCHAR(500) NOT NULL,
  preferred_resolution ENUM('refund', 'exchange') NOT NULL DEFAULT 'refund',
  status ENUM('requested', 'approved', 'rejected', 'received', 'inspected', 'refunded', 'exchanged', 'closed') NOT NULL DEFAULT 'requested',
  open_unit_id BIGINT UNSIGNED AS (CASE WHEN status IN ('requested', 'approved', 'received', 'inspected') THEN order_item_unit_id ELSE NULL END) PERSISTENT,
  requested_by BIGINT UNSIGNED NOT NULL,
  decided_by BIGINT UNSIGNED NULL,
  decided_at DATETIME NULL,
  decision_note VARCHAR(255) NULL,
  received_by BIGINT UNSIGNED NULL,
  received_at DATETIME NULL,
  inspection_result ENUM('resellable', 'damaged', 'faulty') NULL,
  inspection_note VARCHAR(255) NULL,
  inspected_by BIGINT UNSIGNED NULL,
  inspected_at DATETIME NULL,
  exchange_unit_id BIGINT UNSIGNED NULL,
  warranty_revoked TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  CONSTRAINT uq_return_requests_open UNIQUE (open_unit_id),
  CONSTRAINT chk_return_requests_revoked CHECK (warranty_revoked IN (0, 1)),
  CONSTRAINT fk_returns_order FOREIGN KEY (order_id) REFERENCES orders (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_returns_unit FOREIGN KEY (order_item_unit_id) REFERENCES order_item_units (id)
    ON UPDATE RESTRICT ON DELETE RESTRICT,
  CONSTRAINT fk_returns_customer FOREIGN KEY (customer_id) REFERENCES customers (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_returns_requested_by FOREIGN KEY (requested_by) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_returns_decided_by FOREIGN KEY (decided_by) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT fk_returns_received_by FOREIGN KEY (received_by) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT fk_returns_inspected_by FOREIGN KEY (inspected_by) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT fk_returns_exchange_unit FOREIGN KEY (exchange_unit_id) REFERENCES order_item_units (id)
    ON UPDATE CASCADE ON DELETE SET NULL,
  INDEX idx_returns_status (status, created_at),
  INDEX idx_returns_customer (customer_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE demo_refunds
  ADD COLUMN IF NOT EXISTS return_request_id BIGINT UNSIGNED NULL AFTER payment_id;
ALTER TABLE demo_refunds
  ADD UNIQUE INDEX IF NOT EXISTS uq_demo_refunds_return (return_request_id);
ALTER TABLE demo_refunds
  ADD CONSTRAINT fk_demo_refunds_return
    FOREIGN KEY IF NOT EXISTS (return_request_id) REFERENCES return_requests (id)
    ON UPDATE CASCADE ON DELETE RESTRICT;

-- Verification: expect 1 table and 1 column.
SELECT COUNT(*) AS new_tables FROM information_schema.tables
WHERE table_schema = DATABASE() AND table_name = 'return_requests';
SELECT COUNT(*) AS new_columns FROM information_schema.columns
WHERE table_schema = DATABASE() AND table_name = 'demo_refunds' AND column_name = 'return_request_id';

-- C. MANUAL ROLLBACK (commented out)
-- ALTER TABLE demo_refunds DROP FOREIGN KEY IF EXISTS fk_demo_refunds_return;
-- ALTER TABLE demo_refunds DROP INDEX IF EXISTS uq_demo_refunds_return;
-- ALTER TABLE demo_refunds DROP COLUMN IF EXISTS return_request_id;
-- DROP TABLE IF EXISTS return_requests;
