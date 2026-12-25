-- =============================================================================
-- Dammaanad - demonstration data cleanup (REVIEW BEFORE RUNNING)
-- =============================================================================
-- Purpose
--   Replace developer/test wording in the local demonstration database with
--   professional display names, using the records verified in phpMyAdmin.
--   Nothing is deleted. IDs, password hashes, roles and foreign keys are not
--   changed, so every account keeps signing in with its current password.
--
-- Verified records this file expects (any difference stops the section)
--   users 6  "Test Admin"     api.admin.local@example.test      administrator
--   users 7  "Test Manager"   api.manager.local@example.test    manager
--   users 8  "Test Staff"     api.staff.local@example.test      staff
--   users 9  "Test Customer"  api.customer.local@example.test   customer
--   users 10 "Role Test"      api.role-test.local@example.test  (no role) - left unchanged
--   customers 1-10            Somali names                      - left unchanged
--   customers 11 "Test Customer"         user_id 9
--   customers 12 "Test Customer <UUID>"  user_id NULL
--   products 1-10                                               - left unchanged
--   products 11 TestBrand / Lab Device / Smartphone,
--               SKU API-394d22aa-6eb1-426e-bdeb-69b093ded59c
--
-- Safety model
--   * This file has NOT been executed. Every section ends with an active
--     ROLLBACK; its COMMIT line is commented out.
--   * Each section matches rows by ID AND by their current values (and, for
--     accounts, by role). A guard variable is computed BEFORE any UPDATE runs;
--     every UPDATE in the section requires it, so either all rows of the
--     section change or none do. A section that was already applied, or whose
--     data differs from the verified values, changes 0 rows and says why.
--   * Target emails are checked for duplicates before anything changes.
--   * Take a backup first:
--       C:\xampp\mysql\bin\mysqldump.exe -u root dammaanad_db > dammaanad_backup.sql
--   * Run one section at a time. Read the preview, run the section, compare
--     the reported counts with "Expected", then replace that section's
--     ROLLBACK with COMMIT and run it again.
--
-- Rollback after a COMMIT
--   Restore the backup, or run the reverse statements listed in each section.
--   They also match on ID and on the new values, so they never touch other rows.
--
-- After committing section 1, update the Postman collection variables
-- (postman/Dammaanad.postman_collection.json or your Postman environment):
--   adminEmail    api.admin.local@example.test    -> administrator@example.com
--   managerEmail  api.manager.local@example.test  -> manager@example.com
--   staffEmail    api.staff.local@example.test    -> staff@example.com
--   customerEmail api.customer.local@example.test    (unchanged)
--   testUserEmail api.role-test.local@example.test   (unchanged)
-- Password variables are unchanged and stay empty in the collection file; type
-- them in your Postman environment only. Also update the local account list in
-- docs/API_TESTS.md and README.md.
-- =============================================================================

USE dammaanad_db;

-- -----------------------------------------------------------------------------
-- Section 0 - Preview (read-only)
-- -----------------------------------------------------------------------------
SELECT u.id, u.full_name, u.email, r.name AS role, u.is_active
FROM users u LEFT JOIN roles r ON r.id = u.role_id
WHERE u.id IN (6, 7, 8, 9, 10)
ORDER BY u.id;

SELECT id, user_id, full_name, email, phone
FROM customers
WHERE id IN (11, 12)
ORDER BY id;

SELECT id, sku, brand, model, category, description
FROM products
WHERE id = 11;

-- Target emails already in use by another account or customer (expect no rows).
SELECT 'users' AS source, id, email FROM users
WHERE email IN ('administrator@example.com', 'manager@example.com', 'staff@example.com', 'cabdifataax.nuur@example.com')
UNION ALL
SELECT 'customers', id, email FROM customers
WHERE email = 'cabdifataax.nuur@example.com';


-- -----------------------------------------------------------------------------
-- Section 1 - Accounts 6-9 and customer record 11 (all or nothing)
-- Expected: guard_passed = 1, then 1 row for each of the five UPDATEs.
-- Reverse (after COMMIT):
--   UPDATE users SET full_name = 'Test Admin',   email = 'api.admin.local@example.test'   WHERE id = 6 AND email = 'administrator@example.com';
--   UPDATE users SET full_name = 'Test Manager', email = 'api.manager.local@example.test' WHERE id = 7 AND email = 'manager@example.com';
--   UPDATE users SET full_name = 'Test Staff',   email = 'api.staff.local@example.test'   WHERE id = 8 AND email = 'staff@example.com';
--   UPDATE users SET full_name = 'Test Customer' WHERE id = 9 AND full_name = 'Aamina Maxamuud Warsame';
--   UPDATE customers SET full_name = 'Test Customer' WHERE id = 11 AND user_id = 9 AND full_name = 'Aamina Maxamuud Warsame';
-- -----------------------------------------------------------------------------
START TRANSACTION;

-- Lock the rows so nothing changes between the checks and the updates.
SELECT id FROM users WHERE id IN (6, 7, 8, 9) FOR UPDATE;
SELECT id FROM customers WHERE id = 11 FOR UPDATE;

SET @accounts_matching = (
  SELECT COUNT(*) FROM users u JOIN roles r ON r.id = u.role_id
  WHERE (u.id = 6 AND u.full_name = 'Test Admin'    AND u.email = 'api.admin.local@example.test'    AND r.name = 'administrator')
     OR (u.id = 7 AND u.full_name = 'Test Manager'  AND u.email = 'api.manager.local@example.test'  AND r.name = 'manager')
     OR (u.id = 8 AND u.full_name = 'Test Staff'    AND u.email = 'api.staff.local@example.test'    AND r.name = 'staff')
     OR (u.id = 9 AND u.full_name = 'Test Customer' AND u.email = 'api.customer.local@example.test' AND r.name = 'customer')
);
SET @customer11_matching = (
  SELECT COUNT(*) FROM customers WHERE id = 11 AND user_id = 9 AND full_name = 'Test Customer'
);
SET @emails_taken = (
  SELECT COUNT(*) FROM users
  WHERE email IN ('administrator@example.com', 'manager@example.com', 'staff@example.com')
);
SET @accounts_ok = (@accounts_matching = 4 AND @customer11_matching = 1 AND @emails_taken = 0);

SELECT @accounts_matching AS accounts_matching_expected_4,
       @customer11_matching AS customer11_matching_expected_1,
       @emails_taken AS target_emails_in_use_expected_0,
       @accounts_ok AS guard_passed,
       CASE
         WHEN @accounts_ok = 1 THEN 'OK - all five rows will be updated'
         WHEN @emails_taken > 0 AND @accounts_matching = 0 THEN 'STOP - section already applied (or the emails belong to other accounts)'
         ELSE 'STOP - records differ from the verified values; nothing will change'
       END AS guard_message;

UPDATE users SET full_name = 'Administrator', email = 'administrator@example.com'
WHERE @accounts_ok = 1 AND id = 6 AND email = 'api.admin.local@example.test';
SELECT ROW_COUNT() AS administrator_updated;  -- expected 1

UPDATE users SET full_name = 'Manager', email = 'manager@example.com'
WHERE @accounts_ok = 1 AND id = 7 AND email = 'api.manager.local@example.test';
SELECT ROW_COUNT() AS manager_updated;  -- expected 1

UPDATE users SET full_name = 'Staff', email = 'staff@example.com'
WHERE @accounts_ok = 1 AND id = 8 AND email = 'api.staff.local@example.test';
SELECT ROW_COUNT() AS staff_updated;  -- expected 1

-- Customer sign-in: new display name, same sign-in email.
UPDATE users SET full_name = 'Aamina Maxamuud Warsame'
WHERE @accounts_ok = 1 AND id = 9 AND email = 'api.customer.local@example.test';
SELECT ROW_COUNT() AS customer_account_updated;  -- expected 1

-- Linked customer record keeps the same name as its account.
UPDATE customers SET full_name = 'Aamina Maxamuud Warsame'
WHERE @accounts_ok = 1 AND id = 11 AND user_id = 9 AND full_name = 'Test Customer';
SELECT ROW_COUNT() AS customer11_updated;  -- expected 1

-- Result inside the transaction (role-test account 10 must be unchanged).
SELECT u.id, u.full_name, u.email, r.name AS role
FROM users u LEFT JOIN roles r ON r.id = u.role_id
WHERE u.id IN (6, 7, 8, 9, 10) ORDER BY u.id;

ROLLBACK;
-- COMMIT;


-- -----------------------------------------------------------------------------
-- Section 2 - Unlinked customer record 12
-- Gives the Postman-created record a fictional Somali name and a unique
-- fictional contact email (example.com is reserved for documentation).
-- Expected: guard_passed = 1, then 1 row.
-- Reverse (after COMMIT): the original name contained a one-off UUID; restore
-- it from the backup, or from the Section 0 preview output you saved.
-- -----------------------------------------------------------------------------
START TRANSACTION;

SELECT id FROM customers WHERE id = 12 FOR UPDATE;

SET @customer12_matching = (
  SELECT COUNT(*) FROM customers
  WHERE id = 12 AND user_id IS NULL AND full_name LIKE 'Test Customer %'
);
SET @customer12_email_taken = (
  (SELECT COUNT(*) FROM customers WHERE email = 'cabdifataax.nuur@example.com')
  + (SELECT COUNT(*) FROM users WHERE email = 'cabdifataax.nuur@example.com')
);
SET @customer12_ok = (@customer12_matching = 1 AND @customer12_email_taken = 0);

SELECT @customer12_matching AS customer12_matching_expected_1,
       @customer12_email_taken AS email_in_use_expected_0,
       @customer12_ok AS guard_passed;

UPDATE customers
SET full_name = 'Cabdifataax Siciid Nuur', email = 'cabdifataax.nuur@example.com'
WHERE @customer12_ok = 1 AND id = 12 AND user_id IS NULL AND full_name LIKE 'Test Customer %';
SELECT ROW_COUNT() AS customer12_updated;  -- expected 1

ROLLBACK;
-- COMMIT;


-- -----------------------------------------------------------------------------
-- Section 3 - Product 11 (Postman-created catalog entry)
-- Relabels it as a Dammaanad demonstration smartphone. SKU, ID, category,
-- product items, warranties and claims stay linked exactly as before.
-- Expected: guard_passed = 1, then 1 row.
-- Reverse (after COMMIT):
--   UPDATE products SET brand = 'TestBrand', model = 'Lab Device', description = <value from Section 0>
--   WHERE id = 11 AND sku = 'API-394d22aa-6eb1-426e-bdeb-69b093ded59c' AND brand = 'Dammaanad';
-- -----------------------------------------------------------------------------
START TRANSACTION;

SELECT id FROM products WHERE id = 11 FOR UPDATE;

SET @product11_ok = (
  SELECT COUNT(*) = 1 FROM products
  WHERE id = 11 AND sku = 'API-394d22aa-6eb1-426e-bdeb-69b093ded59c'
    AND brand = 'TestBrand' AND model = 'Lab Device' AND category = 'Smartphone'
);
SELECT @product11_ok AS guard_passed;

UPDATE products
SET brand = 'Dammaanad',
    model = 'Demo Smartphone',
    description = 'Demonstration smartphone used to show warranty registration, claims, repairs and replacements in Dammaanad.'
WHERE @product11_ok = 1 AND id = 11
  AND sku = 'API-394d22aa-6eb1-426e-bdeb-69b093ded59c'
  AND brand = 'TestBrand' AND model = 'Lab Device';
SELECT ROW_COUNT() AS product11_updated;  -- expected 1

ROLLBACK;
-- COMMIT;


-- =============================================================================
-- OPTIONAL SECTIONS (independent of sections 1-3; run only if wanted)
-- =============================================================================

-- -----------------------------------------------------------------------------
-- Section 4 (optional) - Claim and repair wording from Postman runs
-- Replaces test sentences with neutral service wording. Statuses, history,
-- dates and links are unchanged.
-- Preview first:
--   SELECT id, description FROM claims WHERE description LIKE 'Dedicated Postman claim test%';
--   SELECT id, notes FROM repairs WHERE notes IN ('Dedicated Postman repair test', 'Test repair complete');
-- Expected: the counts shown by the preview.
-- Reverse: restore from backup (original text contained run timestamps).
-- -----------------------------------------------------------------------------
START TRANSACTION;

UPDATE claims
SET description = 'Device does not power on after an overnight charge.'
WHERE description LIKE 'Dedicated Postman claim test%';
SELECT ROW_COUNT() AS postman_claims_reworded;

UPDATE repairs SET notes = 'Diagnostic inspection booked.'
WHERE notes = 'Dedicated Postman repair test';
SELECT ROW_COUNT() AS repair_notes_opened;

UPDATE repairs SET notes = 'Repair completed and device tested.'
WHERE notes = 'Test repair complete';
SELECT ROW_COUNT() AS repair_notes_completed;

ROLLBACK;
-- COMMIT;


-- -----------------------------------------------------------------------------
-- Section 5 (optional) - Align original seed warranty expiry dates (finding B9)
-- The API calculates expiry inclusively (start + duration - 1 day), but seven
-- seed rows used start + duration. Each UPDATE only matches the untouched seed
-- values, so edited rows are skipped. As of 2026-12-23 no status changes.
-- Expected: up to 7 rows.
-- Reverse: run the same statements with old/new expires_on swapped.
-- -----------------------------------------------------------------------------
SELECT id, coverage_start, coverage_duration_days, expires_on,
       DATE_ADD(coverage_start, INTERVAL coverage_duration_days - 1 DAY) AS inclusive_expiry
FROM warranties
WHERE id IN (1, 2, 3, 5, 7, 9, 10)
ORDER BY id;

START TRANSACTION;

UPDATE warranties SET expires_on = '2027-01-14' WHERE id = 1  AND coverage_start = '2026-01-15' AND coverage_duration_days = 365 AND expires_on = '2027-01-15';
UPDATE warranties SET expires_on = '2026-11-01' WHERE id = 2  AND coverage_start = '2025-11-02' AND coverage_duration_days = 365 AND expires_on = '2026-11-02';
UPDATE warranties SET expires_on = '2025-03-09' WHERE id = 3  AND coverage_start = '2024-03-10' AND coverage_duration_days = 365 AND expires_on = '2025-03-10';
UPDATE warranties SET expires_on = '2026-01-31' WHERE id = 5  AND coverage_start = '2025-02-01' AND coverage_duration_days = 365 AND expires_on = '2026-02-01';
UPDATE warranties SET expires_on = '2025-12-11' WHERE id = 7  AND coverage_start = '2024-12-12' AND coverage_duration_days = 365 AND expires_on = '2025-12-12';
UPDATE warranties SET expires_on = '2024-01-04' WHERE id = 9  AND coverage_start = '2023-01-05' AND coverage_duration_days = 365 AND expires_on = '2024-01-05';
UPDATE warranties SET expires_on = '2027-08-31' WHERE id = 10 AND coverage_start = '2026-09-01' AND coverage_duration_days = 365 AND expires_on = '2027-09-01';

SELECT COUNT(*) AS seed_rows_now_inclusive
FROM warranties
WHERE id IN (1, 2, 3, 5, 7, 9, 10)
  AND expires_on = DATE_ADD(coverage_start, INTERVAL coverage_duration_days - 1 DAY);  -- expected 7

ROLLBACK;
-- COMMIT;
