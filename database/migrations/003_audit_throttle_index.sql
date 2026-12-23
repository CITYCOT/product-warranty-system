-- =====================================================================
-- Migration 003: audit log index for rate limiting
-- Dammaanad Product Warranty Management System - MariaDB 10.4+
--
-- PURPOSE
--   Sign-in throttling, re-authentication limits and public QR verification
--   limits count recent audit_logs rows by action and network address. This
--   index keeps those counts fast as the log grows. Performance only: the API
--   behaves the same with or without it.
--
-- STRICTLY ADDITIVE: adds one secondary index; no rows change.
-- BEFORE RUNNING: back up, select dammaanad_db. Building the index briefly
-- locks audit_logs for writes; run it outside busy hours.
-- ROLLBACK: ALTER TABLE audit_logs DROP INDEX idx_audit_action_ip_time;
-- =====================================================================

-- A. PREFLIGHT (read only)
SELECT DATABASE() AS selected_database, COUNT(*) AS audit_rows FROM audit_logs;
SELECT DISTINCT index_name FROM information_schema.statistics
WHERE table_schema = DATABASE() AND table_name = 'audit_logs' AND index_name = 'idx_audit_action_ip_time';

-- B. MIGRATION
ALTER TABLE audit_logs
  ADD INDEX IF NOT EXISTS idx_audit_action_ip_time (action, ip_address, occurred_at);
