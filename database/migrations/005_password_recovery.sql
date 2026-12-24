-- =====================================================================
-- Migration 005: self-service password recovery (Phase 5C)
-- Dammaanad Product Warranty Management System - MariaDB 10.4+
--
-- PURPOSE
--   password_reset_tokens holds one row per recovery email. Only the SHA-256
--   hash of the random link token is stored; the token itself exists only in
--   the email. A token is single use (used_at), expires after a short period
--   (expires_at, PASSWORD_RESET_TTL_MINUTES) and is invalidated when a newer
--   link is requested or the password changes (invalidated_at).
--   Times are UTC.
--
-- RETENTION: rows older than PASSWORD_RESET_RETENTION_DAYS (default 30) are
-- deleted by "php cli/maintenance.php" (see docs/DATABASE_DESIGN.md).
--
-- STRICTLY ADDITIVE: one new table; no existing row changes.
-- BEFORE RUNNING: back up, select the database, run section A.
-- ROLLBACK: restore the backup or run section C. Without this table the
-- recovery endpoints answer 503 MIGRATION_REQUIRED; sign-in is unaffected.
-- =====================================================================

-- A. PREFLIGHT (read only)
SELECT DATABASE() AS selected_database, VERSION() AS server_version;
SELECT table_name FROM information_schema.tables
WHERE table_schema = DATABASE() AND table_name = 'password_reset_tokens';

-- B. MIGRATION
CREATE TABLE IF NOT EXISTS password_reset_tokens (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id BIGINT UNSIGNED NOT NULL,
  token_hash CHAR(64) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  expires_at DATETIME NOT NULL,
  used_at DATETIME NULL,
  invalidated_at DATETIME NULL,
  requested_ip VARCHAR(45) NULL,
  PRIMARY KEY (id),
  CONSTRAINT uq_password_reset_token_hash UNIQUE (token_hash),
  CONSTRAINT chk_password_reset_expiry CHECK (expires_at > created_at),
  CONSTRAINT fk_password_reset_user FOREIGN KEY (user_id) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE CASCADE,
  INDEX idx_password_reset_user_open (user_id, used_at, invalidated_at),
  INDEX idx_password_reset_expires (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- C. MANUAL ROLLBACK (commented out)
-- DROP TABLE password_reset_tokens;
