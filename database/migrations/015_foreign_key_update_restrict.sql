-- =====================================================================
-- Migration 015: ON UPDATE RESTRICT for nine foreign keys
-- (Lab 06 RC3, compatibility with MariaDB 10.11)
-- Dammaanad Electronics - MariaDB 10.4+
--
-- PURPOSE
--   Newer MariaDB releases, among them 10.11 on the hosting server, refuse a
--   foreign key with ON UPDATE CASCADE on a column that a CHECK constraint or
--   a generated column also uses (MDEV-30606): ERROR 1901 "Function or
--   expression ... cannot be used in the CHECK clause" (or "GENERATED ALWAYS
--   AS clause"). MariaDB 10.4.32 (XAMPP) accepts it. Nine foreign keys were
--   defined that way:
--
--     table.key                                  column                       used by
--     products.fk_products_brand                 brand_id                     CHECK chk_products_publishable
--     products.fk_products_category              category_id                  CHECK chk_products_publishable
--     product_images.fk_product_images_product   product_id                   generated primary_product_id
--     replacements.fk_replacements_decider       decision_by                  CHECK chk_replacements_decision
--     replacements.fk_replacements_item          replacement_product_item_id  CHECK chk_replacements_finalize
--     order_item_units.fk_order_item_units_unit  product_item_id              generated active_item_id
--     demo_payments.fk_demo_payments_order       order_id                     generated succeeded_order_id
--     account_link_reviews.fk_link_review_customer customer_id                generated pending_key
--     return_requests.fk_returns_unit            order_item_unit_id           generated open_unit_id
--
--   This migration gives them ON UPDATE RESTRICT. ON DELETE stays RESTRICT.
--   The application never changes a primary key (they are AUTO_INCREMENT
--   identifiers), so nothing it does behaves differently: changing a
--   referenced identifier by hand is now refused instead of copied to the
--   rows that use it. No column, index, CHECK constraint, generated column,
--   unique key, trigger or row changes.
--
-- WHO NEEDS IT
--   Databases created before RC3 on MariaDB 10.4 (from database.sql, the RC2
--   install.sql or migrations 001-014). A database created from the
--   corrected install script (for example on MariaDB 10.11) already has
--   ON UPDATE RESTRICT: there every statement below changes nothing. Fresh
--   installs do not need it.
--
-- DEPENDS ON: 014.
-- HOW: for each key that still uses ON UPDATE CASCADE, B drops it and adds it
--   again with ON UPDATE RESTRICT (MariaDB cannot re-create a key under the
--   same name in one ALTER TABLE). Adding a key checks the existing rows; A.2
--   must return no rows first. Between the two statements the key is briefly
--   absent: run it while the site is quiet. If it is interrupted, run section
--   B again: the drop only happens to a key that still cascades and the add
--   uses IF NOT EXISTS.
-- BEFORE RUNNING: back up, select the database, run section A.
-- ROLLBACK: section C (only on a server that accepts the old definition).
-- =====================================================================

-- A. PREFLIGHT (read only)
SELECT DATABASE() AS selected_database, VERSION() AS server_version;
-- A.1 The nine keys and their rules. Before B: CASCADE where an older
-- definition is still in place. After B: update_rule RESTRICT for all nine.
SELECT table_name, constraint_name, update_rule, delete_rule
FROM information_schema.referential_constraints
WHERE constraint_schema = DATABASE()
  AND constraint_name IN ('fk_products_brand', 'fk_products_category', 'fk_product_images_product',
    'fk_replacements_decider', 'fk_replacements_item', 'fk_order_item_units_unit',
    'fk_demo_payments_order', 'fk_link_review_customer', 'fk_returns_unit')
ORDER BY table_name, constraint_name;
-- A.2 Rows a re-added key would refuse (only possible after an import with
-- foreign key checks disabled). Must return no rows.
SELECT 'products.brand_id' AS reference, p.id AS row_id FROM products p
  LEFT JOIN brands b ON b.id = p.brand_id WHERE p.brand_id IS NOT NULL AND b.id IS NULL
UNION ALL SELECT 'products.category_id', p.id FROM products p
  LEFT JOIN catalog_categories c ON c.id = p.category_id WHERE p.category_id IS NOT NULL AND c.id IS NULL
UNION ALL SELECT 'product_images.product_id', i.id FROM product_images i
  LEFT JOIN products p ON p.id = i.product_id WHERE p.id IS NULL
UNION ALL SELECT 'replacements.decision_by', r.id FROM replacements r
  LEFT JOIN users u ON u.id = r.decision_by WHERE r.decision_by IS NOT NULL AND u.id IS NULL
UNION ALL SELECT 'replacements.replacement_product_item_id', r.id FROM replacements r
  LEFT JOIN product_items pi ON pi.id = r.replacement_product_item_id WHERE r.replacement_product_item_id IS NOT NULL AND pi.id IS NULL
UNION ALL SELECT 'order_item_units.product_item_id', u.id FROM order_item_units u
  LEFT JOIN product_items pi ON pi.id = u.product_item_id WHERE pi.id IS NULL
UNION ALL SELECT 'demo_payments.order_id', d.id FROM demo_payments d
  LEFT JOIN orders o ON o.id = d.order_id WHERE o.id IS NULL
UNION ALL SELECT 'account_link_reviews.customer_id', a.id FROM account_link_reviews a
  LEFT JOIN customers c ON c.id = a.customer_id WHERE c.id IS NULL
UNION ALL SELECT 'return_requests.order_item_unit_id', r.id FROM return_requests r
  LEFT JOIN order_item_units u ON u.id = r.order_item_unit_id WHERE u.id IS NULL;

-- B. MIGRATION
-- Each block: drop the key only while it still uses ON UPDATE CASCADE (else
-- "DO 0", which does nothing), then add it unless it exists.

-- B.1 products.fk_products_brand
SET @dmd_015 = (SELECT IF(COUNT(*) = 0, 'DO 0', 'ALTER TABLE products DROP FOREIGN KEY fk_products_brand')
  FROM information_schema.referential_constraints
  WHERE constraint_schema = DATABASE() AND table_name = 'products' AND constraint_name = 'fk_products_brand' AND update_rule = 'CASCADE');
PREPARE dmd_015 FROM @dmd_015;
EXECUTE dmd_015;
DEALLOCATE PREPARE dmd_015;
ALTER TABLE products
  ADD CONSTRAINT fk_products_brand
    FOREIGN KEY IF NOT EXISTS (brand_id) REFERENCES brands (id)
    ON UPDATE RESTRICT ON DELETE RESTRICT;

-- B.2 products.fk_products_category
SET @dmd_015 = (SELECT IF(COUNT(*) = 0, 'DO 0', 'ALTER TABLE products DROP FOREIGN KEY fk_products_category')
  FROM information_schema.referential_constraints
  WHERE constraint_schema = DATABASE() AND table_name = 'products' AND constraint_name = 'fk_products_category' AND update_rule = 'CASCADE');
PREPARE dmd_015 FROM @dmd_015;
EXECUTE dmd_015;
DEALLOCATE PREPARE dmd_015;
ALTER TABLE products
  ADD CONSTRAINT fk_products_category
    FOREIGN KEY IF NOT EXISTS (category_id) REFERENCES catalog_categories (id)
    ON UPDATE RESTRICT ON DELETE RESTRICT;

-- B.3 product_images.fk_product_images_product
SET @dmd_015 = (SELECT IF(COUNT(*) = 0, 'DO 0', 'ALTER TABLE product_images DROP FOREIGN KEY fk_product_images_product')
  FROM information_schema.referential_constraints
  WHERE constraint_schema = DATABASE() AND table_name = 'product_images' AND constraint_name = 'fk_product_images_product' AND update_rule = 'CASCADE');
PREPARE dmd_015 FROM @dmd_015;
EXECUTE dmd_015;
DEALLOCATE PREPARE dmd_015;
ALTER TABLE product_images
  ADD CONSTRAINT fk_product_images_product
    FOREIGN KEY IF NOT EXISTS (product_id) REFERENCES products (id)
    ON UPDATE RESTRICT ON DELETE RESTRICT;

-- B.4 replacements.fk_replacements_decider
SET @dmd_015 = (SELECT IF(COUNT(*) = 0, 'DO 0', 'ALTER TABLE replacements DROP FOREIGN KEY fk_replacements_decider')
  FROM information_schema.referential_constraints
  WHERE constraint_schema = DATABASE() AND table_name = 'replacements' AND constraint_name = 'fk_replacements_decider' AND update_rule = 'CASCADE');
PREPARE dmd_015 FROM @dmd_015;
EXECUTE dmd_015;
DEALLOCATE PREPARE dmd_015;
ALTER TABLE replacements
  ADD CONSTRAINT fk_replacements_decider
    FOREIGN KEY IF NOT EXISTS (decision_by) REFERENCES users (id)
    ON UPDATE RESTRICT ON DELETE RESTRICT;

-- B.5 replacements.fk_replacements_item
SET @dmd_015 = (SELECT IF(COUNT(*) = 0, 'DO 0', 'ALTER TABLE replacements DROP FOREIGN KEY fk_replacements_item')
  FROM information_schema.referential_constraints
  WHERE constraint_schema = DATABASE() AND table_name = 'replacements' AND constraint_name = 'fk_replacements_item' AND update_rule = 'CASCADE');
PREPARE dmd_015 FROM @dmd_015;
EXECUTE dmd_015;
DEALLOCATE PREPARE dmd_015;
ALTER TABLE replacements
  ADD CONSTRAINT fk_replacements_item
    FOREIGN KEY IF NOT EXISTS (replacement_product_item_id) REFERENCES product_items (id)
    ON UPDATE RESTRICT ON DELETE RESTRICT;

-- B.6 order_item_units.fk_order_item_units_unit
SET @dmd_015 = (SELECT IF(COUNT(*) = 0, 'DO 0', 'ALTER TABLE order_item_units DROP FOREIGN KEY fk_order_item_units_unit')
  FROM information_schema.referential_constraints
  WHERE constraint_schema = DATABASE() AND table_name = 'order_item_units' AND constraint_name = 'fk_order_item_units_unit' AND update_rule = 'CASCADE');
PREPARE dmd_015 FROM @dmd_015;
EXECUTE dmd_015;
DEALLOCATE PREPARE dmd_015;
ALTER TABLE order_item_units
  ADD CONSTRAINT fk_order_item_units_unit
    FOREIGN KEY IF NOT EXISTS (product_item_id) REFERENCES product_items (id)
    ON UPDATE RESTRICT ON DELETE RESTRICT;

-- B.7 demo_payments.fk_demo_payments_order
SET @dmd_015 = (SELECT IF(COUNT(*) = 0, 'DO 0', 'ALTER TABLE demo_payments DROP FOREIGN KEY fk_demo_payments_order')
  FROM information_schema.referential_constraints
  WHERE constraint_schema = DATABASE() AND table_name = 'demo_payments' AND constraint_name = 'fk_demo_payments_order' AND update_rule = 'CASCADE');
PREPARE dmd_015 FROM @dmd_015;
EXECUTE dmd_015;
DEALLOCATE PREPARE dmd_015;
ALTER TABLE demo_payments
  ADD CONSTRAINT fk_demo_payments_order
    FOREIGN KEY IF NOT EXISTS (order_id) REFERENCES orders (id)
    ON UPDATE RESTRICT ON DELETE RESTRICT;

-- B.8 account_link_reviews.fk_link_review_customer
SET @dmd_015 = (SELECT IF(COUNT(*) = 0, 'DO 0', 'ALTER TABLE account_link_reviews DROP FOREIGN KEY fk_link_review_customer')
  FROM information_schema.referential_constraints
  WHERE constraint_schema = DATABASE() AND table_name = 'account_link_reviews' AND constraint_name = 'fk_link_review_customer' AND update_rule = 'CASCADE');
PREPARE dmd_015 FROM @dmd_015;
EXECUTE dmd_015;
DEALLOCATE PREPARE dmd_015;
ALTER TABLE account_link_reviews
  ADD CONSTRAINT fk_link_review_customer
    FOREIGN KEY IF NOT EXISTS (customer_id) REFERENCES customers (id)
    ON UPDATE RESTRICT ON DELETE RESTRICT;

-- B.9 return_requests.fk_returns_unit
SET @dmd_015 = (SELECT IF(COUNT(*) = 0, 'DO 0', 'ALTER TABLE return_requests DROP FOREIGN KEY fk_returns_unit')
  FROM information_schema.referential_constraints
  WHERE constraint_schema = DATABASE() AND table_name = 'return_requests' AND constraint_name = 'fk_returns_unit' AND update_rule = 'CASCADE');
PREPARE dmd_015 FROM @dmd_015;
EXECUTE dmd_015;
DEALLOCATE PREPARE dmd_015;
ALTER TABLE return_requests
  ADD CONSTRAINT fk_returns_unit
    FOREIGN KEY IF NOT EXISTS (order_item_unit_id) REFERENCES order_item_units (id)
    ON UPDATE RESTRICT ON DELETE RESTRICT;

SET @dmd_015 = NULL;

-- B.10 Check: must return no rows.
SELECT table_name, constraint_name, update_rule
FROM information_schema.referential_constraints
WHERE constraint_schema = DATABASE() AND update_rule <> 'RESTRICT'
  AND constraint_name IN ('fk_products_brand', 'fk_products_category', 'fk_product_images_product',
    'fk_replacements_decider', 'fk_replacements_item', 'fk_order_item_units_unit',
    'fk_demo_payments_order', 'fk_link_review_customer', 'fk_returns_unit');

-- C. MANUAL ROLLBACK (commented out)
-- Restores ON UPDATE CASCADE. Only on a server that accepted the old
-- definitions (MariaDB 10.4.32 does). MariaDB 10.11 refuses each ADD below with
-- error 1901, and there ON UPDATE RESTRICT must stay. If tried there by
-- mistake, the first DROP has already run when its ADD is refused, so that
-- key is missing: run section B again, which adds it back.
-- ALTER TABLE return_requests DROP FOREIGN KEY fk_returns_unit;
-- ALTER TABLE return_requests ADD CONSTRAINT fk_returns_unit FOREIGN KEY (order_item_unit_id) REFERENCES order_item_units (id) ON UPDATE CASCADE ON DELETE RESTRICT;
-- ALTER TABLE account_link_reviews DROP FOREIGN KEY fk_link_review_customer;
-- ALTER TABLE account_link_reviews ADD CONSTRAINT fk_link_review_customer FOREIGN KEY (customer_id) REFERENCES customers (id) ON UPDATE CASCADE ON DELETE RESTRICT;
-- ALTER TABLE demo_payments DROP FOREIGN KEY fk_demo_payments_order;
-- ALTER TABLE demo_payments ADD CONSTRAINT fk_demo_payments_order FOREIGN KEY (order_id) REFERENCES orders (id) ON UPDATE CASCADE ON DELETE RESTRICT;
-- ALTER TABLE order_item_units DROP FOREIGN KEY fk_order_item_units_unit;
-- ALTER TABLE order_item_units ADD CONSTRAINT fk_order_item_units_unit FOREIGN KEY (product_item_id) REFERENCES product_items (id) ON UPDATE CASCADE ON DELETE RESTRICT;
-- ALTER TABLE replacements DROP FOREIGN KEY fk_replacements_item;
-- ALTER TABLE replacements ADD CONSTRAINT fk_replacements_item FOREIGN KEY (replacement_product_item_id) REFERENCES product_items (id) ON UPDATE CASCADE ON DELETE RESTRICT;
-- ALTER TABLE replacements DROP FOREIGN KEY fk_replacements_decider;
-- ALTER TABLE replacements ADD CONSTRAINT fk_replacements_decider FOREIGN KEY (decision_by) REFERENCES users (id) ON UPDATE CASCADE ON DELETE RESTRICT;
-- ALTER TABLE product_images DROP FOREIGN KEY fk_product_images_product;
-- ALTER TABLE product_images ADD CONSTRAINT fk_product_images_product FOREIGN KEY (product_id) REFERENCES products (id) ON UPDATE CASCADE ON DELETE RESTRICT;
-- ALTER TABLE products DROP FOREIGN KEY fk_products_category;
-- ALTER TABLE products ADD CONSTRAINT fk_products_category FOREIGN KEY (category_id) REFERENCES catalog_categories (id) ON UPDATE CASCADE ON DELETE RESTRICT;
-- ALTER TABLE products DROP FOREIGN KEY fk_products_brand;
-- ALTER TABLE products ADD CONSTRAINT fk_products_brand FOREIGN KEY (brand_id) REFERENCES brands (id) ON UPDATE CASCADE ON DELETE RESTRICT;
