-- Dammaanad schema for MariaDB / MySQL (XAMPP), including migrations 001-009.
-- Fresh installs only. Existing databases: apply database/migrations/ in order.
-- Non-destructive: creates the database if absent and never drops objects.
-- Final policy choices (identifier scope, warranty dates/statuses, role
-- permissions and retention) require human approval before implementation.
CREATE DATABASE IF NOT EXISTS dammaanad_db
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;
USE dammaanad_db;

CREATE TABLE IF NOT EXISTS roles (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  name VARCHAR(32) NOT NULL,
  description VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  CONSTRAINT uq_roles_name UNIQUE (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS users (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  role_id BIGINT UNSIGNED NULL,
  full_name VARCHAR(160) NOT NULL,
  email VARCHAR(254) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  password_change_required TINYINT(1) NOT NULL DEFAULT 0,
  preferred_language CHAR(2) NOT NULL DEFAULT 'en',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  CONSTRAINT uq_users_email UNIQUE (email),
  CONSTRAINT chk_users_active CHECK (is_active IN (0, 1)),
  CONSTRAINT chk_users_password_change CHECK (password_change_required IN (0, 1)),
  CONSTRAINT chk_users_language CHECK (preferred_language IN ('en', 'so')),
  CONSTRAINT fk_users_role FOREIGN KEY (role_id) REFERENCES roles (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  INDEX idx_users_role_active (role_id, is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS customers (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id BIGINT UNSIGNED NULL,
  full_name VARCHAR(160) NOT NULL,
  phone VARCHAR(32) NULL,
  email VARCHAR(254) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  CONSTRAINT uq_customers_user UNIQUE (user_id),
  CONSTRAINT fk_customers_user FOREIGN KEY (user_id) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE SET NULL,
  INDEX idx_customers_name (full_name),
  INDEX idx_customers_email (email),
  INDEX idx_customers_phone (phone)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Phase 6B (migration 007): store categories (reference rows) and brands.
CREATE TABLE IF NOT EXISTS catalog_categories (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  slug VARCHAR(60) NOT NULL,
  name_en VARCHAR(80) NOT NULL,
  name_so VARCHAR(80) NOT NULL,
  sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  CONSTRAINT uq_catalog_categories_slug UNIQUE (slug),
  CONSTRAINT chk_catalog_categories_active CHECK (is_active IN (0, 1)),
  CONSTRAINT chk_catalog_categories_slug CHECK (slug REGEXP '^[a-z0-9]+(-[a-z0-9]+)*$')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO catalog_categories (slug, name_en, name_so, sort_order) VALUES
  ('smartphones', 'Smartphones', 'Telefoonnada casriga ah', 10),
  ('laptops', 'Laptops', 'Laabtoobyada', 20),
  ('tablets', 'Tablets', 'Taabletyada', 30),
  ('televisions', 'Televisions', 'Telefishannada', 40),
  ('audio', 'Audio', 'Qalabka codka', 50),
  ('accessories', 'Accessories', 'Qalabka dheeraadka ah', 60);

CREATE TABLE IF NOT EXISTS brands (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  name VARCHAR(100) NOT NULL,
  slug VARCHAR(100) NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  CONSTRAINT uq_brands_name UNIQUE (name),
  CONSTRAINT uq_brands_slug UNIQUE (slug),
  CONSTRAINT chk_brands_active CHECK (is_active IN (0, 1)),
  CONSTRAINT chk_brands_slug CHECK (slug REGEXP '^[a-z0-9]+(-[a-z0-9]+)*$')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- brand and category (text) are what warranty, claim and report screens show;
-- brand_id, category_id and the other catalog columns are Phase 6B (007).
CREATE TABLE IF NOT EXISTS products (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  sku VARCHAR(64) NOT NULL,
  brand VARCHAR(100) NOT NULL,
  brand_id BIGINT UNSIGNED NULL,
  model VARCHAR(120) NOT NULL,
  name VARCHAR(160) NULL,
  slug VARCHAR(160) NULL,
  category VARCHAR(80) NOT NULL,
  category_id BIGINT UNSIGNED NULL,
  description VARCHAR(500) NULL,
  description_en TEXT NULL,
  description_so TEXT NULL,
  specifications TEXT NULL,
  release_year SMALLINT UNSIGNED NULL,
  warranty_days SMALLINT UNSIGNED NULL,
  warranty_summary_en VARCHAR(500) NULL,
  warranty_summary_so VARCHAR(500) NULL,
  is_published TINYINT(1) NOT NULL DEFAULT 0,
  published_at DATETIME NULL,
  is_featured TINYINT(1) NOT NULL DEFAULT 0,
  archived_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  CONSTRAINT uq_products_sku UNIQUE (sku),
  CONSTRAINT uq_products_slug UNIQUE (slug),
  CONSTRAINT chk_products_published CHECK (is_published IN (0, 1)),
  CONSTRAINT chk_products_featured CHECK (is_featured IN (0, 1)),
  CONSTRAINT chk_products_specifications CHECK (specifications IS NULL OR JSON_VALID(specifications)),
  CONSTRAINT chk_products_release_year CHECK (release_year IS NULL OR release_year BETWEEN 2000 AND 2100),
  CONSTRAINT chk_products_warranty_days CHECK (warranty_days IS NULL OR warranty_days BETWEEN 1 AND 3650),
  CONSTRAINT chk_products_slug CHECK (slug IS NULL OR slug REGEXP '^[a-z0-9]+(-[a-z0-9]+)*$'),
  CONSTRAINT chk_products_publishable CHECK (is_published = 0 OR
    (archived_at IS NULL AND slug IS NOT NULL AND name IS NOT NULL AND brand_id IS NOT NULL AND category_id IS NOT NULL)),
  CONSTRAINT fk_products_brand FOREIGN KEY (brand_id) REFERENCES brands (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_products_category FOREIGN KEY (category_id) REFERENCES catalog_categories (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  INDEX idx_products_brand_model (brand, model),
  INDEX idx_products_category (category),
  INDEX idx_products_catalog (is_published, archived_at, category_id),
  INDEX idx_products_featured (is_featured, is_published),
  INDEX idx_products_brand_id (brand_id),
  INDEX idx_products_category_id (category_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Phase 6B (migration 008): sellable configurations with prices (USD) and the
-- product gallery. Colour is stored per physical unit.
CREATE TABLE IF NOT EXISTS product_variants (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  product_id BIGINT UNSIGNED NOT NULL,
  sku VARCHAR(64) NOT NULL,
  item_condition ENUM('new', 'used', 'refurbished') NOT NULL DEFAULT 'new',
  ram_gb SMALLINT UNSIGNED NULL,
  storage_gb SMALLINT UNSIGNED NULL,
  processor VARCHAR(120) NULL,
  config_key VARCHAR(200) AS (CONCAT_WS('|', item_condition, IFNULL(ram_gb, '-'), IFNULL(storage_gb, '-'), IFNULL(processor, '-'))) STORED,
  list_price DECIMAL(10,2) NOT NULL,
  sale_price DECIMAL(10,2) NULL,
  price_is_demo TINYINT(1) NOT NULL DEFAULT 1,
  warranty_days SMALLINT UNSIGNED NULL,
  low_stock_threshold SMALLINT UNSIGNED NOT NULL DEFAULT 2,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  CONSTRAINT uq_product_variants_sku UNIQUE (sku),
  CONSTRAINT uq_product_variants_product UNIQUE (id, product_id),
  CONSTRAINT uq_product_variants_config UNIQUE (product_id, config_key),
  CONSTRAINT chk_product_variants_list_price CHECK (list_price > 0),
  CONSTRAINT chk_product_variants_sale_price CHECK (sale_price IS NULL OR (sale_price > 0 AND sale_price < list_price)),
  CONSTRAINT chk_product_variants_demo CHECK (price_is_demo IN (0, 1)),
  CONSTRAINT chk_product_variants_active CHECK (is_active IN (0, 1)),
  CONSTRAINT chk_product_variants_warranty CHECK (warranty_days IS NULL OR warranty_days BETWEEN 1 AND 3650),
  CONSTRAINT chk_product_variants_threshold CHECK (low_stock_threshold <= 1000),
  CONSTRAINT chk_product_variants_memory CHECK ((ram_gb IS NULL OR ram_gb BETWEEN 1 AND 1024) AND (storage_gb IS NULL OR storage_gb BETWEEN 1 AND 16384)),
  CONSTRAINT fk_product_variants_product FOREIGN KEY (product_id) REFERENCES products (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  INDEX idx_product_variants_product (product_id, is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS product_images (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  product_id BIGINT UNSIGNED NOT NULL,
  file_name VARCHAR(80) NOT NULL,
  thumb_file_name VARCHAR(80) NOT NULL,
  mime_type VARCHAR(20) NOT NULL,
  width SMALLINT UNSIGNED NOT NULL,
  height SMALLINT UNSIGNED NOT NULL,
  byte_size INT UNSIGNED NOT NULL,
  alt_en VARCHAR(200) NOT NULL,
  alt_so VARCHAR(200) NULL,
  sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  is_primary TINYINT(1) NOT NULL DEFAULT 0,
  primary_product_id BIGINT UNSIGNED AS (IF(is_primary = 1, product_id, NULL)) STORED,
  source_note VARCHAR(255) NULL,
  uploaded_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  CONSTRAINT uq_product_images_file UNIQUE (file_name),
  CONSTRAINT uq_product_images_thumb UNIQUE (thumb_file_name),
  CONSTRAINT uq_product_images_primary UNIQUE (primary_product_id),
  CONSTRAINT chk_product_images_mime CHECK (mime_type IN ('image/webp', 'image/jpeg')),
  CONSTRAINT chk_product_images_primary CHECK (is_primary IN (0, 1)),
  CONSTRAINT fk_product_images_product FOREIGN KEY (product_id) REFERENCES products (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_product_images_uploader FOREIGN KEY (uploaded_by) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE SET NULL,
  INDEX idx_product_images_order (product_id, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- variant_id .. status_changed_at: Phase 6B inventory (migration 009). A unit
-- is tracked inventory when variant_id and stock_status are both set; units
-- registered before Phase 6B stay untracked (both NULL).
CREATE TABLE IF NOT EXISTS product_items (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  product_id BIGINT UNSIGNED NOT NULL,
  variant_id BIGINT UNSIGNED NULL,
  serial_number VARCHAR(100) NULL,
  imei CHAR(15) NULL,
  secondary_imei CHAR(15) NULL,
  color VARCHAR(40) NULL,
  stock_status ENUM('in_stock', 'reserved', 'sold', 'returned', 'under_repair', 'replaced', 'damaged', 'unavailable') NULL,
  acquired_on DATE NULL,
  acquisition_source ENUM('supplier', 'trade_in', 'customer_return', 'other') NULL,
  acquisition_cost DECIMAL(10,2) NULL,
  supplier_reference VARCHAR(100) NULL,
  notes VARCHAR(500) NULL,
  status_changed_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  CONSTRAINT uq_product_items_serial UNIQUE (serial_number),
  CONSTRAINT uq_product_items_imei UNIQUE (imei),
  CONSTRAINT uq_product_items_secondary_imei UNIQUE (secondary_imei),
  CONSTRAINT chk_product_items_identifier CHECK
    (serial_number IS NOT NULL OR imei IS NOT NULL),
  CONSTRAINT chk_product_items_imei CHECK
    (imei IS NULL OR imei REGEXP '^[0-9]{15}$'),
  CONSTRAINT chk_product_items_secondary_imei CHECK
    (secondary_imei IS NULL OR (secondary_imei REGEXP '^[0-9]{15}$' AND imei IS NOT NULL AND secondary_imei <> imei)),
  CONSTRAINT chk_product_items_tracking CHECK
    ((variant_id IS NULL AND stock_status IS NULL) OR (variant_id IS NOT NULL AND stock_status IS NOT NULL)),
  CONSTRAINT chk_product_items_cost CHECK (acquisition_cost IS NULL OR acquisition_cost >= 0),
  CONSTRAINT fk_product_items_product FOREIGN KEY (product_id) REFERENCES products (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_product_items_variant FOREIGN KEY (variant_id, product_id) REFERENCES product_variants (id, product_id)
    ON UPDATE RESTRICT ON DELETE RESTRICT,
  INDEX idx_product_items_product (product_id),
  INDEX idx_product_items_variant_product (variant_id, product_id),
  INDEX idx_product_items_variant_status (variant_id, stock_status),
  INDEX idx_product_items_status (stock_status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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

-- Migration 010: every IMEI in use, primary or secondary, has one row here
-- (the IMEI is the primary key), so the same IMEI can never be used twice,
-- in either slot. The triggers keep the table in step with product_items.
CREATE TABLE IF NOT EXISTS product_item_imeis (
  imei CHAR(15) NOT NULL,
  product_item_id BIGINT UNSIGNED NOT NULL,
  slot ENUM('primary', 'secondary') NOT NULL,
  PRIMARY KEY (imei),
  CONSTRAINT uq_product_item_imeis_slot UNIQUE (product_item_id, slot),
  CONSTRAINT fk_product_item_imeis_item FOREIGN KEY (product_item_id) REFERENCES product_items (id)
    ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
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

CREATE TABLE IF NOT EXISTS warranties (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  customer_id BIGINT UNSIGNED NOT NULL,
  product_item_id BIGINT UNSIGNED NOT NULL,
  registered_by BIGINT UNSIGNED NOT NULL,
  purchase_date DATE NULL,
  coverage_start DATE NOT NULL,
  coverage_duration_days SMALLINT UNSIGNED NOT NULL,
  expires_on DATE NOT NULL,
  receipt_reference VARCHAR(120) NULL,
  qr_token_hash CHAR(64) NOT NULL,
  revoked_at DATETIME NULL,
  transferred_from_warranty_id BIGINT UNSIGNED NULL,
  transferred_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  CONSTRAINT uq_warranties_qr_hash UNIQUE (qr_token_hash),
  CONSTRAINT uq_warranties_transferred_from UNIQUE (transferred_from_warranty_id),
  CONSTRAINT chk_warranties_duration CHECK (coverage_duration_days > 0),
  CONSTRAINT chk_warranties_dates CHECK (expires_on >= coverage_start),
  CONSTRAINT fk_warranties_customer FOREIGN KEY (customer_id) REFERENCES customers (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_warranties_item FOREIGN KEY (product_item_id) REFERENCES product_items (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_warranties_registrar FOREIGN KEY (registered_by) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_warranties_transferred_from FOREIGN KEY (transferred_from_warranty_id) REFERENCES warranties (id)
    ON UPDATE RESTRICT ON DELETE RESTRICT,
  INDEX idx_warranties_customer (customer_id, created_at),
  INDEX idx_warranties_item (product_item_id),
  INDEX idx_warranties_expiry (expires_on),
  INDEX idx_warranties_revoked (revoked_at),
  INDEX idx_warranties_transferred_at (transferred_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS claims (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  warranty_id BIGINT UNSIGNED NOT NULL,
  submitted_by BIGINT UNSIGNED NULL,
  description TEXT NOT NULL,
  status ENUM('submitted', 'approved', 'rejected', 'in_repair', 'resolved', 'closed')
    NOT NULL DEFAULT 'submitted',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  CONSTRAINT fk_claims_warranty FOREIGN KEY (warranty_id) REFERENCES warranties (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_claims_submitter FOREIGN KEY (submitted_by) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE SET NULL,
  INDEX idx_claims_warranty (warranty_id, created_at),
  INDEX idx_claims_status_created (status, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS claim_status_history (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  claim_id BIGINT UNSIGNED NOT NULL,
  changed_by BIGINT UNSIGNED NULL,
  previous_status ENUM('submitted', 'approved', 'rejected', 'in_repair', 'resolved', 'closed') NULL,
  new_status ENUM('submitted', 'approved', 'rejected', 'in_repair', 'resolved', 'closed') NOT NULL,
  reason TEXT NULL,
  changed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  CONSTRAINT fk_claim_history_claim FOREIGN KEY (claim_id) REFERENCES claims (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_claim_history_user FOREIGN KEY (changed_by) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE SET NULL,
  INDEX idx_claim_history_claim_time (claim_id, changed_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS repairs (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  claim_id BIGINT UNSIGNED NOT NULL,
  created_by BIGINT UNSIGNED NOT NULL,
  status ENUM('requested', 'in_progress', 'completed', 'cancelled') NOT NULL DEFAULT 'requested',
  opened_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  completed_at DATETIME NULL,
  notes TEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  CONSTRAINT chk_repairs_dates CHECK (completed_at IS NULL OR completed_at >= opened_at),
  CONSTRAINT fk_repairs_claim FOREIGN KEY (claim_id) REFERENCES claims (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_repairs_user FOREIGN KEY (created_by) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  INDEX idx_repairs_claim (claim_id),
  INDEX idx_repairs_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS replacements (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  claim_id BIGINT UNSIGNED NOT NULL,
  requested_by BIGINT UNSIGNED NOT NULL,
  status ENUM('pending', 'approved', 'rejected', 'finalized') NOT NULL DEFAULT 'pending',
  decision_by BIGINT UNSIGNED NULL,
  decision_at DATETIME NULL,
  decision_reason TEXT NULL,
  approved_on DATE NULL,
  approval_expires_on DATE NULL,
  approval_remaining_days SMALLINT UNSIGNED NULL,
  replacement_product_item_id BIGINT UNSIGNED NULL,
  replacement_warranty_id BIGINT UNSIGNED NULL,
  finalized_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  CONSTRAINT chk_replacements_decision CHECK (
    (status = 'pending' AND decision_by IS NULL AND decision_at IS NULL) OR
    (status IN ('approved', 'rejected', 'finalized') AND decision_by IS NOT NULL AND decision_at IS NOT NULL)
  ),
  CONSTRAINT chk_replacements_finalize CHECK (
    (status = 'finalized' AND finalized_at IS NOT NULL AND replacement_product_item_id IS NOT NULL) OR
    (status <> 'finalized' AND finalized_at IS NULL)
  ),
  CONSTRAINT fk_replacements_claim FOREIGN KEY (claim_id) REFERENCES claims (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_replacements_requester FOREIGN KEY (requested_by) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_replacements_decider FOREIGN KEY (decision_by) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_replacements_item FOREIGN KEY (replacement_product_item_id) REFERENCES product_items (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_replacements_warranty FOREIGN KEY (replacement_warranty_id) REFERENCES warranties (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT uq_replacements_item UNIQUE (replacement_product_item_id),
  CONSTRAINT uq_replacements_warranty UNIQUE (replacement_warranty_id),
  INDEX idx_replacements_claim (claim_id),
  INDEX idx_replacements_status (status, created_at),
  INDEX idx_replacements_decider (decision_by)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS audit_logs (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  actor_user_id BIGINT UNSIGNED NULL,
  action VARCHAR(80) NOT NULL,
  entity_type VARCHAR(40) NOT NULL,
  entity_id BIGINT UNSIGNED NULL,
  occurred_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  ip_address VARCHAR(45) NULL,
  details TEXT NULL,
  PRIMARY KEY (id),
  CONSTRAINT chk_audit_details_json CHECK (details IS NULL OR JSON_VALID(details)),
  CONSTRAINT fk_audit_actor FOREIGN KEY (actor_user_id) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE SET NULL,
  INDEX idx_audit_entity (entity_type, entity_id, occurred_at),
  INDEX idx_audit_actor_time (actor_user_id, occurred_at),
  INDEX idx_audit_action_ip_time (action, ip_address, occurred_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS password_reset_tokens (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id BIGINT UNSIGNED NOT NULL,
  token_hash CHAR(64) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  expires_at DATETIME NOT NULL,
  used_at DATETIME NULL,
  invalidated_at DATETIME NULL,
  requested_ip VARCHAR(45) NULL,
  PRIMARY KEY (id),
  CONSTRAINT uq_password_reset_token_hash UNIQUE (token_hash),
  CONSTRAINT chk_password_reset_expiry CHECK (expires_at > created_at),
  CONSTRAINT fk_password_reset_user FOREIGN KEY (user_id) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE CASCADE,
  INDEX idx_password_reset_user_open (user_id, used_at, invalidated_at),
  INDEX idx_password_reset_expires (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS notifications (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id BIGINT UNSIGNED NOT NULL,
  audience_role VARCHAR(32) NULL,
  category ENUM('security', 'account', 'system', 'warranty', 'reminder', 'claim', 'repair', 'replacement') NOT NULL,
  type VARCHAR(60) NOT NULL,
  event_key VARCHAR(160) NOT NULL,
  entity_type VARCHAR(40) NULL,
  entity_id BIGINT UNSIGNED NULL,
  params TEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  read_at DATETIME NULL,
  PRIMARY KEY (id),
  CONSTRAINT uq_notifications_event UNIQUE (user_id, event_key),
  CONSTRAINT chk_notifications_params CHECK (params IS NULL OR JSON_VALID(params)),
  CONSTRAINT fk_notifications_user FOREIGN KEY (user_id) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE CASCADE,
  INDEX idx_notifications_user_unread (user_id, read_at, id),
  INDEX idx_notifications_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS notification_preferences (
  user_id BIGINT UNSIGNED NOT NULL,
  category ENUM('account', 'system', 'warranty', 'reminder', 'claim', 'repair', 'replacement') NOT NULL,
  channel ENUM('in_app', 'email') NOT NULL,
  enabled TINYINT(1) NOT NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, category, channel),
  CONSTRAINT chk_notification_preferences_enabled CHECK (enabled IN (0, 1)),
  CONSTRAINT fk_notification_preferences_user FOREIGN KEY (user_id) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS email_outbox (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  event_key VARCHAR(190) NOT NULL,
  user_id BIGINT UNSIGNED NULL,
  recipient_email VARCHAR(254) NOT NULL,
  template VARCHAR(60) NOT NULL,
  language CHAR(2) NOT NULL DEFAULT 'en',
  subject VARCHAR(255) NOT NULL,
  body_html MEDIUMTEXT NULL,
  body_text MEDIUMTEXT NULL,
  status ENUM('pending', 'sending', 'sent', 'failed', 'cancelled') NOT NULL DEFAULT 'pending',
  attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
  next_attempt_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  locked_until DATETIME NULL,
  last_error VARCHAR(255) NULL,
  message_id VARCHAR(190) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  sent_at DATETIME NULL,
  PRIMARY KEY (id),
  CONSTRAINT uq_email_outbox_event UNIQUE (event_key),
  CONSTRAINT chk_email_outbox_language CHECK (language IN ('en', 'so')),
  CONSTRAINT fk_email_outbox_user FOREIGN KEY (user_id) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE SET NULL,
  INDEX idx_email_outbox_due (status, next_attempt_at),
  INDEX idx_email_outbox_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS warranty_reminders (
  warranty_id BIGINT UNSIGNED NOT NULL,
  offset_days SMALLINT UNSIGNED NOT NULL,
  expires_on DATE NOT NULL,
  business_date DATE NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (warranty_id, offset_days, expires_on),
  CONSTRAINT fk_warranty_reminders_warranty FOREIGN KEY (warranty_id) REFERENCES warranties (id)
    ON UPDATE CASCADE ON DELETE CASCADE,
  INDEX idx_warranty_reminders_date (business_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
