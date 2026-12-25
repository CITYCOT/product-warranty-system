-- =====================================================================
-- Migration 008: product variants (configuration, condition, prices) and
-- product images (Lab 06 Phase 6B)
-- Dammaanad Electronics - MariaDB 10.4+
--
-- PURPOSE
--   product_variants  One sellable configuration of a product: condition
--                     (new, used, refurbished), RAM, storage and optional
--                     processor, with its own SKU and prices. Money is
--                     DECIMAL(10,2) in USD.
--                       list_price  original (regular) price, > 0
--                       sale_price  selling price while discounted; NULL
--                                   means "sold at list_price". It must be
--                                   lower than list_price, so a discount is
--                                   always list_price - sale_price.
--                       price_is_demo  1 = demonstration price (academic
--                                   project); shown as such in the store.
--                     Colour is recorded per physical unit (migration 009),
--                     not per variant. A variant is deactivated, never deleted,
--                     once units refer to it.
--                     (id, product_id) is unique so that inventory units can
--                     reference both columns and can never point at a variant
--                     of a different product.
--   product_images    Gallery images. Files are re-encoded by the API (WebP or
--                     JPEG, large and thumbnail sizes) and stored under
--                     generated names; only the names are kept here. At most
--                     one primary image per product (primary_product_id is
--                     unique; it is NULL for non-primary images).
--
-- DEPENDS ON: 007 (products catalog columns are not referenced, but the
-- catalog editor needs both). STRICTLY ADDITIVE: two new tables.
-- BEFORE RUNNING: back up, select the database, run section A.
-- ROLLBACK: restore the backup, or roll back 009 first and then run section C.
-- Image files under the upload folder are not removed by the rollback.
-- =====================================================================

-- A. PREFLIGHT (read only)
SELECT DATABASE() AS selected_database, VERSION() AS server_version;
SELECT table_name FROM information_schema.tables
WHERE table_schema = DATABASE() AND table_name IN ('product_variants', 'product_images');

-- B. MIGRATION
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
    ON UPDATE RESTRICT ON DELETE RESTRICT,
  CONSTRAINT fk_product_images_uploader FOREIGN KEY (uploaded_by) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE SET NULL,
  INDEX idx_product_images_order (product_id, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Verification: expect 2.
SELECT COUNT(*) AS new_tables FROM information_schema.tables
WHERE table_schema = DATABASE() AND table_name IN ('product_variants', 'product_images');

-- C. MANUAL ROLLBACK (commented out; roll back 009 first; drops variants, prices and image records)
-- DROP TABLE product_images;
-- DROP TABLE product_variants;
