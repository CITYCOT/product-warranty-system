-- =====================================================================
-- Migration 004: replacement coverage snapshot and audit details (Phase 5C)
-- Dammaanad Product Warranty Management System - MariaDB 10.4+
--
-- PURPOSE
--   1. replacements.approved_on, approval_expires_on, approval_remaining_days
--      record, when a manager approves a replacement, the business date of the
--      approval, the original warranty's expiry on that day and the coverage
--      days that were left (inclusive). Finalization gives the new unit exactly
--      that remaining coverage, counted from the day the unit is issued, so a
--      delay between approval and issue never costs the customer coverage and
--      an already-expired warranty is never created (docs/DATA_INTEGRITY.md).
--   2. audit_logs.details holds a small JSON object with the facts of an event
--      (for example the coverage calculation of a replacement). It never holds
--      passwords, tokens or other secrets.
--
-- STRICTLY ADDITIVE: nullable columns only. Existing rows keep NULL:
--   - an approved replacement without a snapshot is finalized only while its
--     original warranty is still active; otherwise the API asks for a manual
--     review (409 COVERAGE_REVIEW_REQUIRED). Historical decision times are
--     never reinterpreted to invent a snapshot.
--   - existing audit rows simply have no details.
--
-- BEFORE RUNNING: back up, select the database, run section A.
-- ROLLBACK: ALTER TABLE commits immediately; restore the backup or run
-- section C. Without these columns the API refuses replacement finalization
-- with 503 MIGRATION_REQUIRED (it never falls back to the old calculation).
-- =====================================================================

-- A. PREFLIGHT (read only)
SELECT DATABASE() AS selected_database, VERSION() AS server_version;
SELECT table_name, column_name FROM information_schema.columns
WHERE table_schema = DATABASE()
  AND ((table_name = 'replacements' AND column_name IN ('approved_on', 'approval_expires_on', 'approval_remaining_days'))
    OR (table_name = 'audit_logs' AND column_name = 'details'));
SELECT status, COUNT(*) AS replacements FROM replacements GROUP BY status;

-- B. MIGRATION
ALTER TABLE replacements
  ADD COLUMN IF NOT EXISTS approved_on DATE NULL AFTER decision_reason,
  ADD COLUMN IF NOT EXISTS approval_expires_on DATE NULL AFTER approved_on,
  ADD COLUMN IF NOT EXISTS approval_remaining_days SMALLINT UNSIGNED NULL AFTER approval_expires_on;

ALTER TABLE audit_logs
  ADD COLUMN IF NOT EXISTS details TEXT NULL AFTER ip_address;

ALTER TABLE audit_logs
  ADD CONSTRAINT IF NOT EXISTS chk_audit_details_json CHECK (details IS NULL OR JSON_VALID(details));

-- Verification: approved replacements without a snapshot (finalized only while
-- the original warranty is active; otherwise reviewed by a person).
SELECT id, claim_id, decision_at FROM replacements
WHERE status = 'approved' AND approved_on IS NULL;

-- C. MANUAL ROLLBACK (commented out)
-- ALTER TABLE audit_logs DROP CONSTRAINT chk_audit_details_json;
-- ALTER TABLE audit_logs DROP COLUMN details;
-- ALTER TABLE replacements DROP COLUMN approval_remaining_days, DROP COLUMN approval_expires_on, DROP COLUMN approved_on;
