-- =====================================================================
-- Migration 012: carts, orders and DEMO payments (Lab 06 Phase 6E/6F)
-- Dammaanad Electronics - MariaDB 10.4+
--
-- PURPOSE
--   carts, cart_items        A signed-in customer's saved cart (guests keep
--                            theirs in the browser until they sign in).
--   orders                   Online and in-store orders. Totals are checked
--                            by the database: total = subtotal - discount +
--                            delivery fee, and store pickup is always free.
--   order_items              What was ordered, with the product name, SKU,
--                            prices and warranty days copied at order time,
--                            so later catalog changes never rewrite history.
--   order_item_units         The physical units allocated to each line. A
--                            unit can be in only one active (reserved or
--                            sold) allocation at a time (unique generated
--                            column), so it can never be sold twice.
--   order_status_history     Every status change, who made it and why.
--   demo_payments            SIMULATED payments only (EVC Plus, ZAAD, eDahab,
--   demo_refunds             Pay at Store). Every row must have
--                            is_simulated = 1 (CHECK), at most one payment
--                            per order can succeed (unique generated column),
--                            and repeated submissions with the same
--                            idempotency key return the first result. These
--                            tables never hold real financial records and no
--                            payment PIN, OTP, card or bank detail exists.
--   inventory_events.event_type gains order_reserved, order_released,
--                            order_sold and order_returned.
--   notifications.category and notification_preferences.category gain
--                            "order" (order and return updates).
--   orders keep a copy of the customer's name, phone and email as they were
--   when the order was placed (the customer record may change later).
--
-- DEPENDS ON: 009 (product_items stock columns), 011 (delivery_zones).
-- ADDITIVE: new tables; one ENUM is extended (existing values kept).
-- BEFORE RUNNING: back up, select the database, run section A.
-- ROLLBACK: section C (deletes orders and demo payments).
-- =====================================================================

-- A. PREFLIGHT (read only)
SELECT DATABASE() AS selected_database, VERSION() AS server_version;
-- Must return 1 row each (009 and 011 are applied).
SELECT column_name FROM information_schema.columns
WHERE table_schema = DATABASE() AND table_name = 'product_items' AND column_name = 'stock_status';
SELECT table_name FROM information_schema.tables
WHERE table_schema = DATABASE() AND table_name = 'delivery_zones';

-- B. MIGRATION
CREATE TABLE IF NOT EXISTS carts (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  customer_id BIGINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  CONSTRAINT uq_carts_customer UNIQUE (customer_id),
  CONSTRAINT fk_carts_customer FOREIGN KEY (customer_id) REFERENCES customers (id)
    ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cart_items (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  cart_id BIGINT UNSIGNED NOT NULL,
  variant_id BIGINT UNSIGNED NOT NULL,
  color VARCHAR(40) NOT NULL DEFAULT '',
  quantity SMALLINT UNSIGNED NOT NULL,
  price_seen DECIMAL(10,2) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  CONSTRAINT uq_cart_items_line UNIQUE (cart_id, variant_id, color),
  CONSTRAINT chk_cart_items_quantity CHECK (quantity BETWEEN 1 AND 10),
  CONSTRAINT fk_cart_items_cart FOREIGN KEY (cart_id) REFERENCES carts (id)
    ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT fk_cart_items_variant FOREIGN KEY (variant_id) REFERENCES product_variants (id)
    ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS orders (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  order_number VARCHAR(24) NULL,
  customer_id BIGINT UNSIGNED NOT NULL,
  customer_name VARCHAR(160) NOT NULL,
  customer_phone VARCHAR(32) NULL,
  customer_email VARCHAR(254) NULL,
  channel ENUM('online', 'in_store') NOT NULL,
  status ENUM('pending', 'confirmed', 'preparing', 'ready_for_pickup', 'out_for_delivery', 'delivered', 'completed', 'cancelled', 'returned', 'refunded') NOT NULL DEFAULT 'pending',
  fulfilment ENUM('pickup', 'delivery') NOT NULL,
  delivery_zone_id BIGINT UNSIGNED NULL,
  delivery_zone_name VARCHAR(80) NULL,
  delivery_fee DECIMAL(10,2) NOT NULL DEFAULT 0,
  recipient_name VARCHAR(160) NULL,
  recipient_phone VARCHAR(32) NULL,
  address_line VARCHAR(255) NULL,
  delivery_directions VARCHAR(255) NULL,
  subtotal DECIMAL(10,2) NOT NULL,
  discount_total DECIMAL(10,2) NOT NULL DEFAULT 0,
  total DECIMAL(10,2) NOT NULL,
  currency CHAR(3) NOT NULL DEFAULT 'USD',
  payment_method ENUM('evc_plus', 'zaad', 'edahab', 'pay_at_store') NULL,
  payment_status ENUM('unpaid', 'paid', 'partially_refunded', 'refunded') NOT NULL DEFAULT 'unpaid',
  reserved_until DATETIME NULL,
  idempotency_key VARCHAR(64) NULL,
  created_by BIGINT UNSIGNED NOT NULL,
  discount_approval ENUM('not_required', 'pending', 'approved', 'rejected') NOT NULL DEFAULT 'not_required',
  discount_approved_by BIGINT UNSIGNED NULL,
  discount_approved_at DATETIME NULL,
  paid_at DATETIME NULL,
  handed_over_at DATETIME NULL,
  completed_at DATETIME NULL,
  cancelled_at DATETIME NULL,
  cancel_reason VARCHAR(255) NULL,
  is_demo TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  CONSTRAINT uq_orders_number UNIQUE (order_number),
  CONSTRAINT uq_orders_idempotency UNIQUE (customer_id, idempotency_key),
  CONSTRAINT chk_orders_amounts CHECK (subtotal >= 0 AND discount_total >= 0 AND delivery_fee >= 0 AND total >= 0 AND discount_total <= subtotal),
  CONSTRAINT chk_orders_total CHECK (total = subtotal - discount_total + delivery_fee),
  CONSTRAINT chk_orders_pickup_free CHECK (fulfilment = 'delivery' OR delivery_fee = 0),
  CONSTRAINT chk_orders_delivery_zone CHECK (fulfilment = 'pickup' OR delivery_zone_name IS NOT NULL),
  CONSTRAINT chk_orders_demo CHECK (is_demo IN (0, 1)),
  CONSTRAINT fk_orders_customer FOREIGN KEY (customer_id) REFERENCES customers (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_orders_zone FOREIGN KEY (delivery_zone_id) REFERENCES delivery_zones (id)
    ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT fk_orders_created_by FOREIGN KEY (created_by) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_orders_discount_approver FOREIGN KEY (discount_approved_by) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE SET NULL,
  INDEX idx_orders_status (status, created_at),
  INDEX idx_orders_customer (customer_id, created_at),
  INDEX idx_orders_reservation (status, payment_status, reserved_until),
  INDEX idx_orders_channel (channel, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS order_items (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  order_id BIGINT UNSIGNED NOT NULL,
  product_id BIGINT UNSIGNED NOT NULL,
  variant_id BIGINT UNSIGNED NOT NULL,
  sku VARCHAR(64) NOT NULL,
  product_name VARCHAR(200) NOT NULL,
  variant_label VARCHAR(200) NOT NULL,
  item_condition ENUM('new', 'used', 'refurbished') NOT NULL,
  color VARCHAR(40) NULL,
  quantity SMALLINT UNSIGNED NOT NULL,
  list_price DECIMAL(10,2) NOT NULL,
  unit_price DECIMAL(10,2) NOT NULL,
  discount_per_unit DECIMAL(10,2) NOT NULL DEFAULT 0,
  line_total DECIMAL(10,2) NOT NULL,
  warranty_days SMALLINT UNSIGNED NOT NULL,
  warranty_summary_en VARCHAR(500) NULL,
  warranty_summary_so VARCHAR(500) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  CONSTRAINT chk_order_items_quantity CHECK (quantity BETWEEN 1 AND 10),
  CONSTRAINT chk_order_items_prices CHECK (list_price > 0 AND unit_price > 0 AND unit_price <= list_price AND discount_per_unit >= 0 AND discount_per_unit < unit_price),
  CONSTRAINT chk_order_items_total CHECK (line_total = (unit_price - discount_per_unit) * quantity),
  CONSTRAINT chk_order_items_warranty CHECK (warranty_days > 0),
  CONSTRAINT fk_order_items_order FOREIGN KEY (order_id) REFERENCES orders (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_order_items_product FOREIGN KEY (product_id) REFERENCES products (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_order_items_variant FOREIGN KEY (variant_id) REFERENCES product_variants (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  INDEX idx_order_items_order (order_id),
  INDEX idx_order_items_variant (variant_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS order_item_units (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  order_item_id BIGINT UNSIGNED NOT NULL,
  product_item_id BIGINT UNSIGNED NOT NULL,
  status ENUM('reserved', 'sold', 'released', 'returned') NOT NULL DEFAULT 'reserved',
  active_item_id BIGINT UNSIGNED AS (CASE WHEN status IN ('reserved', 'sold') THEN product_item_id ELSE NULL END) PERSISTENT,
  serial_number VARCHAR(100) NULL,
  imei CHAR(15) NULL,
  secondary_imei CHAR(15) NULL,
  unit_price DECIMAL(10,2) NOT NULL,
  discount DECIMAL(10,2) NOT NULL DEFAULT 0,
  handed_over_at DATETIME NULL,
  handed_over_by BIGINT UNSIGNED NULL,
  released_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  CONSTRAINT uq_order_item_units_active UNIQUE (active_item_id),
  CONSTRAINT chk_order_item_units_price CHECK (unit_price > 0 AND discount >= 0 AND discount < unit_price),
  CONSTRAINT fk_order_item_units_item FOREIGN KEY (order_item_id) REFERENCES order_items (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_order_item_units_unit FOREIGN KEY (product_item_id) REFERENCES product_items (id)
    ON UPDATE RESTRICT ON DELETE RESTRICT,
  CONSTRAINT fk_order_item_units_handover FOREIGN KEY (handed_over_by) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE SET NULL,
  INDEX idx_order_item_units_item (order_item_id),
  INDEX idx_order_item_units_unit (product_item_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS order_status_history (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  order_id BIGINT UNSIGNED NOT NULL,
  from_status VARCHAR(24) NULL,
  to_status VARCHAR(24) NOT NULL,
  actor_user_id BIGINT UNSIGNED NULL,
  note VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  CONSTRAINT fk_order_history_order FOREIGN KEY (order_id) REFERENCES orders (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_order_history_actor FOREIGN KEY (actor_user_id) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE SET NULL,
  INDEX idx_order_history_order (order_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS demo_payments (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  order_id BIGINT UNSIGNED NOT NULL,
  method ENUM('evc_plus', 'zaad', 'edahab', 'pay_at_store') NOT NULL,
  scenario ENUM('success', 'failure', 'cancelled', 'pending') NOT NULL,
  status ENUM('pending', 'succeeded', 'failed', 'cancelled') NOT NULL,
  succeeded_order_id BIGINT UNSIGNED AS (CASE WHEN status = 'succeeded' THEN order_id ELSE NULL END) PERSISTENT,
  amount DECIMAL(10,2) NOT NULL,
  reference VARCHAR(40) NOT NULL,
  idempotency_key VARCHAR(64) NOT NULL,
  is_simulated TINYINT(1) NOT NULL DEFAULT 1,
  created_by BIGINT UNSIGNED NOT NULL,
  resolved_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  resolved_at DATETIME NULL,
  PRIMARY KEY (id),
  CONSTRAINT uq_demo_payments_reference UNIQUE (reference),
  CONSTRAINT uq_demo_payments_idempotency UNIQUE (order_id, idempotency_key),
  CONSTRAINT uq_demo_payments_one_success UNIQUE (succeeded_order_id),
  CONSTRAINT chk_demo_payments_simulated CHECK (is_simulated = 1),
  CONSTRAINT chk_demo_payments_amount CHECK (amount > 0),
  CONSTRAINT fk_demo_payments_order FOREIGN KEY (order_id) REFERENCES orders (id)
    ON UPDATE RESTRICT ON DELETE RESTRICT,
  CONSTRAINT fk_demo_payments_creator FOREIGN KEY (created_by) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_demo_payments_resolver FOREIGN KEY (resolved_by) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE SET NULL,
  INDEX idx_demo_payments_order (order_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS demo_refunds (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  order_id BIGINT UNSIGNED NOT NULL,
  payment_id BIGINT UNSIGNED NOT NULL,
  amount DECIMAL(10,2) NOT NULL,
  reason VARCHAR(255) NOT NULL,
  reference VARCHAR(40) NOT NULL,
  idempotency_key VARCHAR(64) NOT NULL,
  is_simulated TINYINT(1) NOT NULL DEFAULT 1,
  created_by BIGINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  CONSTRAINT uq_demo_refunds_reference UNIQUE (reference),
  CONSTRAINT uq_demo_refunds_idempotency UNIQUE (order_id, idempotency_key),
  CONSTRAINT chk_demo_refunds_simulated CHECK (is_simulated = 1),
  CONSTRAINT chk_demo_refunds_amount CHECK (amount > 0),
  CONSTRAINT fk_demo_refunds_order FOREIGN KEY (order_id) REFERENCES orders (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_demo_refunds_payment FOREIGN KEY (payment_id) REFERENCES demo_payments (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_demo_refunds_creator FOREIGN KEY (created_by) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  INDEX idx_demo_refunds_order (order_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE inventory_events
  MODIFY COLUMN event_type ENUM('received', 'status_changed', 'details_updated', 'warranty_registered', 'replacement_issued', 'legacy_linked',
    'order_reserved', 'order_released', 'order_sold', 'order_returned') NOT NULL;

ALTER TABLE notifications
  MODIFY COLUMN category ENUM('security', 'account', 'system', 'warranty', 'reminder', 'claim', 'repair', 'replacement', 'order') NOT NULL;
ALTER TABLE notification_preferences
  MODIFY COLUMN category ENUM('account', 'system', 'warranty', 'reminder', 'claim', 'repair', 'replacement', 'order') NOT NULL;

-- Verification: expect 8 tables.
SELECT COUNT(*) AS new_tables FROM information_schema.tables
WHERE table_schema = DATABASE() AND table_name IN
  ('carts', 'cart_items', 'orders', 'order_items', 'order_item_units', 'order_status_history', 'demo_payments', 'demo_refunds');

-- C. MANUAL ROLLBACK (commented out; deletes orders and demo payments).
-- Inventory history rows of the new types must be removed before the ENUM
-- can be narrowed again.
-- DROP TABLE IF EXISTS demo_refunds;
-- DROP TABLE IF EXISTS demo_payments;
-- DROP TABLE IF EXISTS order_status_history;
-- DROP TABLE IF EXISTS order_item_units;
-- DROP TABLE IF EXISTS order_items;
-- DROP TABLE IF EXISTS orders;
-- DROP TABLE IF EXISTS cart_items;
-- DROP TABLE IF EXISTS carts;
-- DELETE FROM inventory_events WHERE event_type IN ('order_reserved', 'order_released', 'order_sold', 'order_returned');
-- ALTER TABLE inventory_events MODIFY COLUMN event_type ENUM('received', 'status_changed', 'details_updated', 'warranty_registered', 'replacement_issued', 'legacy_linked') NOT NULL;
-- DELETE FROM notifications WHERE category = 'order';
-- DELETE FROM notification_preferences WHERE category = 'order';
-- ALTER TABLE notifications MODIFY COLUMN category ENUM('security', 'account', 'system', 'warranty', 'reminder', 'claim', 'repair', 'replacement') NOT NULL;
-- ALTER TABLE notification_preferences MODIFY COLUMN category ENUM('account', 'system', 'warranty', 'reminder', 'claim', 'repair', 'replacement') NOT NULL;
