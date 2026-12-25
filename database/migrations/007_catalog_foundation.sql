-- =====================================================================
-- Migration 007: catalog foundation - categories, brands and catalog
-- fields on products (Lab 06 Phase 6B)
-- Dammaanad Electronics - MariaDB 10.4+
--
-- PURPOSE
--   catalog_categories  Fixed list of store categories with English and
--                       Somali names (reference rows are inserted below).
--   brands              Manufacturers. Names are unique (case-insensitive).
--   products            New nullable catalog columns: brand and category
--                       links, display name, URL slug, English and Somali
--                       descriptions, structured specifications (JSON),
--                       release year, default warranty duration and coverage
--                       summary, publication, featured and archive state.
--
-- HISTORICAL DATA
--   Existing rows are not changed. Every new products column is NULL or has
--   a default of 0, so existing products stay unpublished drafts with their
--   current sku, brand, model, category and description text. The text
--   columns brand and category remain the values every warranty, claim and
--   report screen shows; the catalog editor keeps them in step with the
--   linked brand and category.
--
-- DEPENDS ON: the Lab 05 schema (products). Independent of 001-006.
-- STRICTLY ADDITIVE: two new tables, new nullable columns, constraints that
-- every existing row already satisfies (all new values are NULL or 0).
-- BEFORE RUNNING: back up, select the database, run section A.
-- ROLLBACK: restore the backup, or run section C only after migrations 009
-- and 008 have been rolled back (product_variants and product_images
-- reference products; inventory units reference variants).
-- =====================================================================

-- A. PREFLIGHT (read only)
SELECT DATABASE() AS selected_database, VERSION() AS server_version;
SELECT table_name FROM information_schema.tables
WHERE table_schema = DATABASE() AND table_name IN ('catalog_categories', 'brands');
SELECT column_name FROM information_schema.columns
WHERE table_schema = DATABASE() AND table_name = 'products'
  AND column_name IN ('brand_id', 'category_id', 'name', 'slug', 'description_en', 'description_so',
                      'specifications', 'release_year', 'warranty_days', 'warranty_summary_en',
                      'warranty_summary_so', 'is_published', 'published_at', 'is_featured', 'archived_at');

-- B. MIGRATION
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

-- Reference rows (vocabulary, not demonstration data). Re-running inserts nothing.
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

ALTER TABLE products
  ADD COLUMN IF NOT EXISTS brand_id BIGINT UNSIGNED NULL AFTER brand,
  ADD COLUMN IF NOT EXISTS name VARCHAR(160) NULL AFTER model,
  ADD COLUMN IF NOT EXISTS slug VARCHAR(160) NULL AFTER name,
  ADD COLUMN IF NOT EXISTS category_id BIGINT UNSIGNED NULL AFTER category,
  ADD COLUMN IF NOT EXISTS description_en TEXT NULL AFTER description,
  ADD COLUMN IF NOT EXISTS description_so TEXT NULL AFTER description_en,
  ADD COLUMN IF NOT EXISTS specifications TEXT NULL AFTER description_so,
  ADD COLUMN IF NOT EXISTS release_year SMALLINT UNSIGNED NULL AFTER specifications,
  ADD COLUMN IF NOT EXISTS warranty_days SMALLINT UNSIGNED NULL AFTER release_year,
  ADD COLUMN IF NOT EXISTS warranty_summary_en VARCHAR(500) NULL AFTER warranty_days,
  ADD COLUMN IF NOT EXISTS warranty_summary_so VARCHAR(500) NULL AFTER warranty_summary_en,
  ADD COLUMN IF NOT EXISTS is_published TINYINT(1) NOT NULL DEFAULT 0 AFTER warranty_summary_so,
  ADD COLUMN IF NOT EXISTS published_at DATETIME NULL AFTER is_published,
  ADD COLUMN IF NOT EXISTS is_featured TINYINT(1) NOT NULL DEFAULT 0 AFTER published_at,
  ADD COLUMN IF NOT EXISTS archived_at DATETIME NULL AFTER is_featured;

ALTER TABLE products
  ADD UNIQUE INDEX IF NOT EXISTS uq_products_slug (slug),
  ADD INDEX IF NOT EXISTS idx_products_catalog (is_published, archived_at, category_id),
  ADD INDEX IF NOT EXISTS idx_products_featured (is_featured, is_published),
  ADD INDEX IF NOT EXISTS idx_products_brand_id (brand_id),
  ADD INDEX IF NOT EXISTS idx_products_category_id (category_id);

ALTER TABLE products
  ADD CONSTRAINT IF NOT EXISTS chk_products_published CHECK (is_published IN (0, 1));
ALTER TABLE products
  ADD CONSTRAINT IF NOT EXISTS chk_products_featured CHECK (is_featured IN (0, 1));
ALTER TABLE products
  ADD CONSTRAINT IF NOT EXISTS chk_products_specifications CHECK (specifications IS NULL OR JSON_VALID(specifications));
ALTER TABLE products
  ADD CONSTRAINT IF NOT EXISTS chk_products_release_year CHECK (release_year IS NULL OR release_year BETWEEN 2000 AND 2100);
ALTER TABLE products
  ADD CONSTRAINT IF NOT EXISTS chk_products_warranty_days CHECK (warranty_days IS NULL OR warranty_days BETWEEN 1 AND 3650);
ALTER TABLE products
  ADD CONSTRAINT IF NOT EXISTS chk_products_slug CHECK (slug IS NULL OR slug REGEXP '^[a-z0-9]+(-[a-z0-9]+)*$');
-- A published product must be complete and not archived (the API checks the
-- same rule first, with a clear message; this is the database-level guard).
ALTER TABLE products
  ADD CONSTRAINT IF NOT EXISTS chk_products_publishable CHECK (is_published = 0 OR
    (archived_at IS NULL AND slug IS NOT NULL AND name IS NOT NULL AND brand_id IS NOT NULL AND category_id IS NOT NULL));

ALTER TABLE products
  ADD CONSTRAINT fk_products_brand
    FOREIGN KEY IF NOT EXISTS (brand_id) REFERENCES brands (id)
    ON UPDATE RESTRICT ON DELETE RESTRICT;
ALTER TABLE products
  ADD CONSTRAINT fk_products_category
    FOREIGN KEY IF NOT EXISTS (category_id) REFERENCES catalog_categories (id)
    ON UPDATE RESTRICT ON DELETE RESTRICT;

-- Verification: expect 2 tables and 15 columns.
SELECT COUNT(*) AS new_tables FROM information_schema.tables
WHERE table_schema = DATABASE() AND table_name IN ('catalog_categories', 'brands');
SELECT COUNT(*) AS new_product_columns FROM information_schema.columns
WHERE table_schema = DATABASE() AND table_name = 'products'
  AND column_name IN ('brand_id', 'category_id', 'name', 'slug', 'description_en', 'description_so',
                      'specifications', 'release_year', 'warranty_days', 'warranty_summary_en',
                      'warranty_summary_so', 'is_published', 'published_at', 'is_featured', 'archived_at');

-- C. MANUAL ROLLBACK (commented out; roll back 009 and 008 first; drops catalog content)
-- ALTER TABLE products DROP FOREIGN KEY fk_products_category;
-- ALTER TABLE products DROP FOREIGN KEY fk_products_brand;
-- ALTER TABLE products DROP CONSTRAINT chk_products_publishable;
-- ALTER TABLE products DROP CONSTRAINT chk_products_slug;
-- ALTER TABLE products DROP CONSTRAINT chk_products_warranty_days;
-- ALTER TABLE products DROP CONSTRAINT chk_products_release_year;
-- ALTER TABLE products DROP CONSTRAINT chk_products_specifications;
-- ALTER TABLE products DROP CONSTRAINT chk_products_featured;
-- ALTER TABLE products DROP CONSTRAINT chk_products_published;
-- ALTER TABLE products DROP INDEX uq_products_slug, DROP INDEX idx_products_catalog, DROP INDEX idx_products_featured, DROP INDEX idx_products_brand_id, DROP INDEX idx_products_category_id;
-- ALTER TABLE products DROP COLUMN archived_at, DROP COLUMN is_featured, DROP COLUMN published_at, DROP COLUMN is_published, DROP COLUMN warranty_summary_so, DROP COLUMN warranty_summary_en, DROP COLUMN warranty_days, DROP COLUMN release_year, DROP COLUMN specifications, DROP COLUMN description_so, DROP COLUMN description_en, DROP COLUMN category_id, DROP COLUMN slug, DROP COLUMN name, DROP COLUMN brand_id;
-- DROP TABLE brands;
-- DROP TABLE catalog_categories;
