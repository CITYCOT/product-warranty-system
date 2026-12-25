-- =====================================================================
-- Migration 002: password change flag (finding B8)
-- Dammaanad Product Warranty Management System - MariaDB 10.4+
--
-- PURPOSE
--   users.password_change_required is set to 1 when an administrator creates
--   an account or resets a password with a temporary password. It is cleared
--   when the user changes their password (POST /api/v1/me/password).
--   GET /me and the sign-in response report it as passwordChangeRequired;
--   the Phase 3 interface will require the change before other work.
--
-- STRICTLY ADDITIVE: one column with default 0. Existing users get 0, so
-- nobody is forced to change a password and every sign-in keeps working.
--
-- BEFORE RUNNING: back up, select dammaanad_db, run section A.
-- ROLLBACK: ALTER TABLE commits immediately; restore the backup or run
-- section C. Without this column the API keeps working; it simply reports
-- passwordChangeRequired = false.
-- =====================================================================

-- A. PREFLIGHT (read only)
SELECT DATABASE() AS selected_database, VERSION() AS server_version;
SELECT column_name FROM information_schema.columns
WHERE table_schema = DATABASE() AND table_name = 'users' AND column_name = 'password_change_required';

-- B. MIGRATION
ALTER TABLE users
  ADD COLUMN IF NOT EXISTS password_change_required TINYINT(1) NOT NULL DEFAULT 0 AFTER is_active;

ALTER TABLE users
  ADD CONSTRAINT IF NOT EXISTS chk_users_password_change CHECK (password_change_required IN (0, 1));

-- Verification: every existing account reports 0.
SELECT password_change_required, COUNT(*) AS accounts FROM users GROUP BY password_change_required;

-- C. MANUAL ROLLBACK (commented out)
-- ALTER TABLE users DROP CONSTRAINT chk_users_password_change;
-- ALTER TABLE users DROP COLUMN password_change_required;
