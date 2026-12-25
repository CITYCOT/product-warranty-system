-- Corrections for the DISPOSABLE TEST COPY of database/seed.sql (Lab 06 Phase 5B).
--
-- Applied only by tests/e2e_replay.php and tests/data_audit.php, after
-- seed.sql, inside the disposable "test" database. database/seed.sql itself and
-- the protected databases are NOT changed by this file; the same issues in a
-- real copy need manual review (see docs/DATA_INTEGRITY.md).
-- Each block names the finding of database/integrity_audit.sql it resolves.

-- 1. Record dates (CLAIM_HISTORY_BEFORE_CLAIM, REPLACEMENT_DECIDED_BEFORE_REQUEST,
--    REPAIR_BEFORE_CLAIM, CLAIM_OUTSIDE_COVERAGE, WARRANTY_REGISTERED_AFTER_EXPIRY).
--    seed.sql does not set created_at, so every seed record took the import
--    time ("requested 23 Dec 2026") beside fixed 2023-2026 business dates
--    ("decided 16 Jan 2025"). Give each record the date its own history implies.
UPDATE users SET created_at = '2023-01-02 08:00:00', updated_at = '2023-01-02 08:00:00' WHERE id BETWEEN 1 AND 5;
UPDATE products SET created_at = '2023-01-02 08:00:00', updated_at = '2023-01-02 08:00:00' WHERE id BETWEEN 1 AND 10;
UPDATE product_items SET created_at = '2023-01-02 08:30:00' WHERE id BETWEEN 1 AND 13;
UPDATE customers c
JOIN warranties w ON w.customer_id = c.id AND w.id BETWEEN 1 AND 10
SET c.created_at = TIMESTAMP(w.purchase_date, '09:00:00'), c.updated_at = TIMESTAMP(w.purchase_date, '09:00:00')
WHERE c.id BETWEEN 1 AND 10;
UPDATE warranties
SET created_at = TIMESTAMP(purchase_date, '09:15:00'), updated_at = TIMESTAMP(purchase_date, '09:15:00')
WHERE id BETWEEN 1 AND 10;

-- 1b. W-000004, W-000006 and W-000008 are 730-day warranties whose stored end
--     date is one day later than the inclusive rule (start + duration - 1)
--     because each two-year period contains 29 February (WARRANTY_EXPIRY_RULE).
--     Keep the end date the customer sees and record the matching duration.
UPDATE warranties SET coverage_duration_days = DATEDIFF(expires_on, coverage_start) + 1
WHERE id IN (4, 6, 8) AND coverage_duration_days = 730;

-- 2. CLM-000002 is 'approved' but has open repair RPR-000001; opening a repair
--    moves a claim to in_repair (APPROVED_CLAIM_WITH_OPEN_REPAIR).
UPDATE claims SET status = 'in_repair' WHERE id = 2 AND status = 'approved';
INSERT INTO claim_status_history (claim_id, changed_by, previous_status, new_status, reason, changed_at)
VALUES (2, 3, 'approved', 'in_repair', 'Repair opened.', '2026-01-21 09:00:00');

-- 3. CLM-000003 went submitted -> in_repair, skipping the approval that repairs
--    and replacements require (CLAIM_HISTORY_INVALID_STEP, SERVICE_ON_UNAPPROVED_CLAIM).
UPDATE claim_status_history
SET new_status = 'approved', reason = 'Approved for repair assessment.', changed_at = '2025-01-13 10:00:00'
WHERE id = 5 AND claim_id = 3 AND previous_status = 'submitted' AND new_status = 'in_repair';
INSERT INTO claim_status_history (claim_id, changed_by, previous_status, new_status, reason, changed_at)
VALUES (3, 3, 'approved', 'in_repair', 'Repair work started.', '2025-01-14 13:20:00');

-- Claims: created when first submitted, updated at their latest status change.
UPDATE claims c
JOIN (SELECT claim_id, MIN(changed_at) AS first_at, MAX(changed_at) AS last_at FROM claim_status_history GROUP BY claim_id) h
  ON h.claim_id = c.id
SET c.created_at = h.first_at, c.updated_at = h.last_at
WHERE c.id BETWEEN 1 AND 5;

-- Repairs: created when opened.
UPDATE repairs SET created_at = opened_at, updated_at = opened_at WHERE id BETWEEN 1 AND 2;

-- 4. RPL-000003 was requested on CLM-000004, which was rejected without ever
--    being approved; replacements require an approved claim
--    (SERVICE_ON_UNAPPROVED_CLAIM). The test copy leaves it out.
DELETE FROM replacements WHERE id = 3 AND claim_id = 4;

-- Replacements: requested after their claim (and repair), before the decision.
UPDATE replacements SET created_at = '2026-01-22 10:00:00', updated_at = '2026-01-22 10:00:00' WHERE id = 1;
UPDATE replacements SET created_at = '2025-01-15 09:30:00', updated_at = decision_at WHERE id = 2;
UPDATE replacements SET created_at = '2026-10-14 09:00:00', updated_at = finalized_at WHERE id = 4;

-- 5. RPL-000004 was completed before warranty transfers existed (migration
--    001): unit 13 has no warranty and W-000006 is not marked transferred
--    (FINALIZED_WITHOUT_TRANSFER). Record the transfer the way the application
--    does today. The QR hash is synthetic; no raw token exists for it.
INSERT INTO warranties
  (customer_id, product_item_id, registered_by, purchase_date, coverage_start, coverage_duration_days,
   expires_on, receipt_reference, qr_token_hash, transferred_from_warranty_id, created_at, updated_at)
SELECT w.customer_id, 13, 3, w.purchase_date, '2026-10-19', DATEDIFF(w.expires_on, '2026-10-19') + 1,
       w.expires_on, w.receipt_reference, '0000000000000000000000000000000000000000000000000000000000000011',
       w.id, '2026-10-19 10:15:00', '2026-10-19 10:15:00'
FROM warranties w
WHERE w.id = 6 AND w.transferred_at IS NULL;
UPDATE replacements SET replacement_warranty_id = LAST_INSERT_ID(), updated_at = finalized_at
WHERE id = 4 AND replacement_warranty_id IS NULL;
UPDATE warranties SET transferred_at = '2026-10-19 10:15:00', updated_at = '2026-10-19 10:15:00'
WHERE id = 6 AND transferred_at IS NULL;
