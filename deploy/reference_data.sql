-- Dammaanad Electronics: reference data for a NEW installation (Phase 6K).
--
-- The deployment package appends this to database/install.sql. It adds the
-- four roles the application needs (database/database.sql creates the tables
-- only; the development sample data in database/seed.sql adds its own copy).
-- No accounts are created here: the first administrator is made with
-- cli/create_admin.php, which generates the password.
--
-- Safe to run again: existing roles are left as they are. No CREATE DATABASE
-- or USE statement: it works on the database selected when it is imported.

INSERT IGNORE INTO roles (id, name, description) VALUES
  (1, 'administrator', 'Accounts and roles, catalog, store settings and reports'),
  (2, 'manager', 'Catalog, operational oversight, approvals, returns, refunds and reports'),
  (3, 'staff', 'Customers, inventory, sales, warranties, claims and repairs'),
  (4, 'customer', 'Own orders, devices, warranties and claims');
