-- =====================================================================
-- Migration 011: storefront settings, delivery zones and customer accounts
-- (Lab 06 Phase 6C/6D)
-- Dammaanad Electronics - MariaDB 10.4+
--
-- PURPOSE
--   users.email_verified_at        When the account's email address was
--                                  confirmed (NULL = not confirmed). Existing
--                                  accounts stay NULL: nothing is assumed.
--   users.self_registered_at       Set only for customers who created their own
--                                  account on the storefront.
--   email_verification_tokens      Hashed, single-use, expiring links.
--   store_settings                 Administrator-editable business settings
--                                  (contact numbers, opening hours, policies).
--                                  Rows are optional: the application falls
--                                  back to clearly labelled defaults.
--   delivery_zones                 Administrator-managed neighbourhood delivery
--                                  fees. Store pickup is not a zone and is
--                                  always free.
--   customer_addresses             A customer's saved delivery addresses.
--   wishlist_items                 Products a signed-in customer saved.
--
-- DEPENDS ON: 007-009 (catalog products). 010 is optional and not needed.
-- ADDITIVE: two nullable columns and five new tables; no existing row
-- changes. No demo delivery zone is inserted here: zones are created by an
-- administrator or by the labelled demo seed (cli/store_seed.php).
-- BEFORE RUNNING: back up, select the database, run section A.
-- ROLLBACK: section C (deletes the new tables and their data).
-- =====================================================================

-- A. PREFLIGHT (read only)
SELECT DATABASE() AS selected_database, VERSION() AS server_version;
-- Must return 1 row (migration 007 is applied).
SELECT table_name FROM information_schema.tables
WHERE table_schema = DATABASE() AND table_name = 'catalog_categories';

-- B. MIGRATION
ALTER TABLE users
  ADD COLUMN IF NOT EXISTS email_verified_at DATETIME NULL AFTER email,
  ADD COLUMN IF NOT EXISTS self_registered_at DATETIME NULL AFTER email_verified_at;

CREATE TABLE IF NOT EXISTS email_verification_tokens (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id BIGINT UNSIGNED NOT NULL,
  token_hash CHAR(64) NOT NULL,
  created_at DATETIME NOT NULL,
  expires_at DATETIME NOT NULL,
  used_at DATETIME NULL,
  invalidated_at DATETIME NULL,
  requested_ip VARCHAR(45) NULL,
  PRIMARY KEY (id),
  CONSTRAINT uq_email_verification_hash UNIQUE (token_hash),
  CONSTRAINT fk_email_verification_user FOREIGN KEY (user_id) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE CASCADE,
  INDEX idx_email_verification_user (user_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS store_settings (
  setting_key VARCHAR(64) NOT NULL,
  setting_value VARCHAR(500) NULL,
  updated_by BIGINT UNSIGNED NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (setting_key),
  CONSTRAINT fk_store_settings_user FOREIGN KEY (updated_by) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS delivery_zones (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  name_en VARCHAR(80) NOT NULL,
  name_so VARCHAR(80) NOT NULL,
  fee DECIMAL(10,2) NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  is_demo TINYINT(1) NOT NULL DEFAULT 1,
  sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  CONSTRAINT uq_delivery_zones_name UNIQUE (name_en),
  CONSTRAINT chk_delivery_zones_fee CHECK (fee >= 0 AND fee <= 1000),
  CONSTRAINT chk_delivery_zones_flags CHECK (is_active IN (0, 1) AND is_demo IN (0, 1)),
  INDEX idx_delivery_zones_active (is_active, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS customer_addresses (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  customer_id BIGINT UNSIGNED NOT NULL,
  label VARCHAR(60) NULL,
  recipient_name VARCHAR(160) NOT NULL,
  phone VARCHAR(32) NOT NULL,
  delivery_zone_id BIGINT UNSIGNED NULL,
  address_line VARCHAR(255) NOT NULL,
  directions VARCHAR(255) NULL,
  is_default TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  CONSTRAINT chk_customer_addresses_default CHECK (is_default IN (0, 1)),
  CONSTRAINT fk_customer_addresses_customer FOREIGN KEY (customer_id) REFERENCES customers (id)
    ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT fk_customer_addresses_zone FOREIGN KEY (delivery_zone_id) REFERENCES delivery_zones (id)
    ON UPDATE CASCADE ON DELETE SET NULL,
  INDEX idx_customer_addresses_customer (customer_id, is_default)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS wishlist_items (
  customer_id BIGINT UNSIGNED NOT NULL,
  product_id BIGINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (customer_id, product_id),
  CONSTRAINT fk_wishlist_customer FOREIGN KEY (customer_id) REFERENCES customers (id)
    ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT fk_wishlist_product FOREIGN KEY (product_id) REFERENCES products (id)
    ON UPDATE CASCADE ON DELETE CASCADE,
  INDEX idx_wishlist_product (product_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Verification: expect 5 tables and 2 columns.
SELECT COUNT(*) AS new_tables FROM information_schema.tables
WHERE table_schema = DATABASE() AND table_name IN
  ('email_verification_tokens', 'store_settings', 'delivery_zones', 'customer_addresses', 'wishlist_items');
SELECT COUNT(*) AS new_columns FROM information_schema.columns
WHERE table_schema = DATABASE() AND table_name = 'users' AND column_name IN ('email_verified_at', 'self_registered_at');

-- C. MANUAL ROLLBACK (commented out; deletes the new data)
-- DROP TABLE IF EXISTS wishlist_items;
-- DROP TABLE IF EXISTS customer_addresses;
-- DROP TABLE IF EXISTS delivery_zones;
-- DROP TABLE IF EXISTS store_settings;
-- DROP TABLE IF EXISTS email_verification_tokens;
-- ALTER TABLE users DROP COLUMN IF EXISTS self_registered_at, DROP COLUMN IF EXISTS email_verified_at;
