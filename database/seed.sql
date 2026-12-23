-- Fictional academic demonstration data for dammaanad_db.
-- These password_hash values are deliberately unusable placeholders, not
-- credentials or valid hashes. Replace only in a controlled implementation
-- seed process; do not enable these accounts for authentication.
USE dammaanad_db;

INSERT INTO roles (id, name, description) VALUES
  (1, 'administrator', 'Proposed account and role administration'),
  (2, 'manager', 'Proposed replacement decisions and operational oversight'),
  (3, 'staff', 'Proposed customer, product, warranty and service operations'),
  (4, 'customer', 'Proposed access to own warranty and claim functions');

INSERT INTO users (id, role_id, full_name, email, password_hash, is_active) VALUES
  (1, 1, 'Ayaan Maxamed', 'ayaan.admin@example.test', '!SEED_ONLY_NO_LOGIN!', 1),
  (2, 2, 'Cabdiraxmaan Cali', 'cabdiraxmaan.manager@example.test', '!SEED_ONLY_NO_LOGIN!', 1),
  (3, 3, 'Hodan Xasan', 'hodan.staff@example.test', '!SEED_ONLY_NO_LOGIN!', 1),
  (4, 4, 'Sahra Nuur', 'sahra.customer@example.test', '!SEED_ONLY_NO_LOGIN!', 1),
  (5, 4, 'Ismaaciil Warsame', 'ismaaciil.customer@example.test', '!SEED_ONLY_NO_LOGIN!', 1);

INSERT INTO customers (id, user_id, full_name, phone, email) VALUES
  (1, 4, 'Sahra Nuur', '+252610000101', 'sahra.customer@example.test'),
  (2, 5, 'Ismaaciil Warsame', '+252610000102', 'ismaaciil.customer@example.test'),
  (3, NULL, 'Fadumo Cabdi', '+252610000103', 'fadumo.abdi@example.test'),
  (4, NULL, 'Yuusuf Axmed', '+252610000104', 'yuusuf.ahmed@example.test'),
  (5, NULL, 'Nimco Maxamed', '+252610000105', 'nimco.maxamed@example.test'),
  (6, NULL, 'Maxamuud Jaamac', '+252610000106', 'maxamuud.jaamac@example.test'),
  (7, NULL, 'Ifraax Cali', '+252610000107', 'ifraax.ali@example.test'),
  (8, NULL, 'Cabdiqaadir Xasan', '+252610000108', 'cabdiqaadir.xasan@example.test'),
  (9, NULL, 'Deeqa Faarax', '+252610000109', 'deeqa.faarax@example.test'),
  (10, NULL, 'Bashiir Cumar', '+252610000110', 'bashiir.cumar@example.test');

INSERT INTO products (id, sku, brand, model, category, description) VALUES
  (1, 'PH-SAM-A15', 'Samsung', 'Galaxy A15', 'Smartphone', 'Entry-level Android handset'),
  (2, 'PH-TEC-SPARK20', 'Tecno', 'Spark 20', 'Smartphone', 'Android smartphone'),
  (3, 'PH-IPH-13', 'Apple', 'iPhone 13', 'Smartphone', 'Apple smartphone'),
  (4, 'PH-RED-NOTE13', 'Xiaomi', 'Redmi Note 13', 'Smartphone', 'Android smartphone'),
  (5, 'LT-HP-250G10', 'HP', '250 G10', 'Laptop', 'Business laptop'),
  (6, 'LT-LEN-IDEA3', 'Lenovo', 'IdeaPad 3', 'Laptop', 'Consumer laptop'),
  (7, 'TB-SAM-A9', 'Samsung', 'Galaxy Tab A9', 'Tablet', 'Android tablet'),
  (8, 'TV-TCL-P635', 'TCL', 'P635 43-inch', 'Television', '4K television'),
  (9, 'AU-JBL-FLIP6', 'JBL', 'Flip 6', 'Audio', 'Portable Bluetooth speaker'),
  (10, 'PH-OPP-A58', 'OPPO', 'A58', 'Smartphone', 'Android smartphone');

INSERT INTO product_items (id, product_id, serial_number, imei) VALUES
  (1, 1, 'SN-SAM-A15-0001', '356789012340001'),
  (2, 2, 'SN-TEC-SP20-0002', '356789012340019'),
  (3, 3, 'SN-IPH13-0003', '356789012340027'),
  (4, 4, 'SN-REDN13-0004', '356789012340035'),
  (5, 5, 'SN-HP250-0005', NULL),
  (6, 6, 'SN-LENI3-0006', NULL),
  (7, 7, 'SN-SAMA9-0007', NULL),
  (8, 8, 'SN-TCLP635-0008', NULL),
  (9, 9, 'SN-JBLF6-0009', NULL),
  (10, 10, 'SN-OPPA58-0010', '356789012340043'),
  (11, 1, 'SN-SAM-A15-0011', '356789012340050'),
  (12, 5, 'SN-HP250-0012', NULL),
  (13, 6, 'SN-LENI3-0013', NULL);

-- Dates/durations are sample values only; not proposed warranty policy.
-- QR hashes are synthetic and no corresponding raw scan tokens are disclosed.
-- expires_on follows the inclusive coverage rule used by the API
-- (WARRANTY_DATE_BOUNDARY = inclusive): coverage_start + duration - 1 day.
-- A 365-day warranty starting 2026-01-15 therefore ends on 2027-01-14.
INSERT INTO warranties
  (id, customer_id, product_item_id, registered_by, purchase_date, coverage_start,
   coverage_duration_days, expires_on, receipt_reference, qr_token_hash, revoked_at)
VALUES
  (1, 1, 1, 3, '2026-01-15', '2026-01-15', 365, '2027-01-14', 'SAMPLE-REC-001',
   '0000000000000000000000000000000000000000000000000000000000000001', NULL),
  (2, 2, 2, 3, '2025-11-02', '2025-11-02', 365, '2026-11-01', NULL,
   '0000000000000000000000000000000000000000000000000000000000000002', NULL),
  (3, 3, 3, 3, '2024-03-10', '2024-03-10', 365, '2025-03-09', 'SAMPLE-REC-003',
   '0000000000000000000000000000000000000000000000000000000000000003', NULL),
  (4, 4, 4, 3, '2023-08-20', '2023-08-20', 730, '2025-08-19', NULL,
   '0000000000000000000000000000000000000000000000000000000000000004', NULL),
  (5, 5, 5, 3, '2025-02-01', '2025-02-01', 365, '2026-01-31', 'SAMPLE-REC-005',
   '0000000000000000000000000000000000000000000000000000000000000005', NULL),
  (6, 6, 6, 3, '2026-06-05', '2026-06-05', 730, '2028-06-04', NULL,
   '0000000000000000000000000000000000000000000000000000000000000006', NULL),
  (7, 7, 7, 3, '2024-12-12', '2024-12-12', 365, '2025-12-11', NULL,
   '0000000000000000000000000000000000000000000000000000000000000007', NULL),
  (8, 8, 8, 3, '2026-04-14', '2026-04-14', 730, '2028-04-13', 'SAMPLE-REC-008',
   '0000000000000000000000000000000000000000000000000000000000000008', NULL),
  (9, 9, 9, 3, '2023-01-05', '2023-01-05', 365, '2024-01-04', NULL,
   '0000000000000000000000000000000000000000000000000000000000000009', NULL),
  (10, 10, 10, 3, '2026-09-01', '2026-09-01', 365, '2027-08-31', NULL,
   '0000000000000000000000000000000000000000000000000000000000000010', NULL);

INSERT INTO claims (id, warranty_id, submitted_by, description, status) VALUES
  (1, 1, 4, 'Phone intermittently loses mobile network connection.', 'submitted'),
  (2, 2, 5, 'Battery drains unusually quickly during normal use.', 'approved'),
  (3, 3, NULL, 'Display has a persistent vertical line.', 'in_repair'),
  (4, 5, NULL, 'Laptop keyboard has several unresponsive keys.', 'rejected'),
  (5, 6, NULL, 'Laptop charging port is loose.', 'resolved');

INSERT INTO claim_status_history
  (id, claim_id, changed_by, previous_status, new_status, reason, changed_at) VALUES
  (1, 1, 4, NULL, 'submitted', 'Initial customer claim submission.', '2026-02-10 09:00:00'),
  (2, 2, 5, NULL, 'submitted', 'Initial customer claim submission.', '2026-01-18 10:30:00'),
  (3, 2, 3, 'submitted', 'approved', 'Approved for service assessment.', '2026-01-20 11:15:00'),
  (4, 3, 3, NULL, 'submitted', 'Claim recorded by staff.', '2025-01-12 08:40:00'),
  (5, 3, 3, 'submitted', 'in_repair', 'Repair work started.', '2025-01-14 13:20:00'),
  (6, 4, 3, NULL, 'submitted', 'Claim recorded by staff.', '2025-03-01 09:10:00'),
  (7, 4, 3, 'submitted', 'rejected', 'Inspection found no covered defect.', '2025-03-04 15:00:00'),
  (8, 5, 3, NULL, 'submitted', 'Claim recorded by staff.', '2026-10-12 09:30:00'),
  (9, 5, 3, 'submitted', 'approved', 'Approved for repair.', '2026-10-13 11:00:00'),
  (10, 5, 3, 'approved', 'resolved', 'Replacement issued after assessment.', '2026-10-19 10:15:00');

INSERT INTO repairs
  (id, claim_id, created_by, status, opened_at, completed_at, notes) VALUES
  (1, 2, 3, 'requested', '2026-01-21 09:00:00', NULL, 'Pending initial diagnostic.'),
  (2, 3, 3, 'in_progress', '2025-01-14 13:20:00', NULL, 'Display assessment underway.');

INSERT INTO replacements
  (id, claim_id, requested_by, status, decision_by, decision_at, decision_reason,
   replacement_product_item_id, finalized_at) VALUES
  (1, 2, 3, 'pending', NULL, NULL, NULL, NULL, NULL),
  (2, 3, 3, 'approved', 2, '2025-01-16 10:00:00', 'Replacement approved after repair assessment.', NULL, NULL),
  (3, 4, 3, 'rejected', 2, '2025-03-06 14:30:00', 'Request rejected; claim is not covered.', NULL, NULL),
  (4, 5, 3, 'finalized', 2, '2026-10-19 10:00:00', 'Approved exchange for demonstration.', 13, '2026-10-19 10:15:00');

INSERT INTO audit_logs (id, actor_user_id, action, entity_type, entity_id, occurred_at, ip_address) VALUES
  (1, 1, 'role.seeded', 'role', 1, '2026-01-01 08:00:00', NULL),
  (2, 3, 'customer.created', 'customer', 1, '2026-01-15 09:00:00', '192.0.2.10'),
  (3, 3, 'warranty.registered', 'warranty', 1, '2026-01-15 09:15:00', '192.0.2.10'),
  (4, 4, 'claim.submitted', 'claim', 1, '2026-02-10 09:00:00', '192.0.2.20'),
  (5, 2, 'replacement.approved', 'replacement', 2, '2025-01-16 10:00:00', '192.0.2.11'),
  (6, 3, 'repair.updated', 'repair', 2, '2025-01-14 13:20:00', '192.0.2.10'),
  (7, 2, 'replacement.finalized', 'replacement', 4, '2026-10-19 10:15:00', '192.0.2.11');