-- =====================================================================
-- Migration 006: in-app notifications, preferences, email outbox and
-- warranty expiry reminders (Phase 5C)
-- Dammaanad Product Warranty Management System - MariaDB 10.4+
--
-- PURPOSE
--   users.preferred_language  Language of emails (en or so). The screen
--                             language is still chosen per device.
--   notifications             One row per recipient and event. The pair
--                             (user_id, event_key) is unique, so a retried
--                             request or a repeated reminder run can never
--                             create the same notification twice.
--                             audience_role is the role the notification was
--                             written for (NULL for personal notices); a
--                             notification is listed only while the account
--                             still has that role.
--   notification_preferences  Per user, category and channel (in_app, email).
--                             A missing row means the default. Security
--                             notices are mandatory and have no row.
--   email_outbox              Messages waiting to be delivered by
--                             "php cli/notifications.php outbox". event_key is
--                             unique (no duplicates on retry). Messages that
--                             carry a secret (password recovery links) are
--                             sent at once and stored without a body.
--   warranty_reminders        One row per warranty, reminder offset and expiry
--                             date, so each reminder is sent once.
--   Times are UTC; business dates use BUSINESS_TIMEZONE.
--
-- RETENTION ("php cli/maintenance.php"): read notifications older than
-- NOTIFICATION_RETENTION_DAYS (180), delivered or cancelled outbox rows older
-- than OUTBOX_RETENTION_DAYS (90). Reminder rows are kept (they are small and
-- prevent repeats).
--
-- STRICTLY ADDITIVE: one column with a default and four new tables.
-- BEFORE RUNNING: back up, select the database, run section A.
-- ROLLBACK: restore the backup or run section C. Without these tables the
-- business workflows keep working; notification endpoints answer
-- 503 MIGRATION_REQUIRED and no notifications or emails are created.
-- =====================================================================

-- A. PREFLIGHT (read only)
SELECT DATABASE() AS selected_database, VERSION() AS server_version;
SELECT table_name FROM information_schema.tables
WHERE table_schema = DATABASE()
  AND table_name IN ('notifications', 'notification_preferences', 'email_outbox', 'warranty_reminders');
SELECT column_name FROM information_schema.columns
WHERE table_schema = DATABASE() AND table_name = 'users' AND column_name = 'preferred_language';

-- B. MIGRATION
ALTER TABLE users
  ADD COLUMN IF NOT EXISTS preferred_language CHAR(2) NOT NULL DEFAULT 'en' AFTER password_change_required;

ALTER TABLE users
  ADD CONSTRAINT IF NOT EXISTS chk_users_language CHECK (preferred_language IN ('en', 'so'));

CREATE TABLE IF NOT EXISTS notifications (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id BIGINT UNSIGNED NOT NULL,
  audience_role VARCHAR(32) NULL,
  category ENUM('security', 'account', 'system', 'warranty', 'reminder', 'claim', 'repair', 'replacement') NOT NULL,
  type VARCHAR(60) NOT NULL,
  event_key VARCHAR(160) NOT NULL,
  entity_type VARCHAR(40) NULL,
  entity_id BIGINT UNSIGNED NULL,
  params TEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  read_at DATETIME NULL,
  PRIMARY KEY (id),
  CONSTRAINT uq_notifications_event UNIQUE (user_id, event_key),
  CONSTRAINT chk_notifications_params CHECK (params IS NULL OR JSON_VALID(params)),
  CONSTRAINT fk_notifications_user FOREIGN KEY (user_id) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE CASCADE,
  INDEX idx_notifications_user_unread (user_id, read_at, id),
  INDEX idx_notifications_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS notification_preferences (
  user_id BIGINT UNSIGNED NOT NULL,
  category ENUM('account', 'system', 'warranty', 'reminder', 'claim', 'repair', 'replacement') NOT NULL,
  channel ENUM('in_app', 'email') NOT NULL,
  enabled TINYINT(1) NOT NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, category, channel),
  CONSTRAINT chk_notification_preferences_enabled CHECK (enabled IN (0, 1)),
  CONSTRAINT fk_notification_preferences_user FOREIGN KEY (user_id) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS email_outbox (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  event_key VARCHAR(190) NOT NULL,
  user_id BIGINT UNSIGNED NULL,
  recipient_email VARCHAR(254) NOT NULL,
  template VARCHAR(60) NOT NULL,
  language CHAR(2) NOT NULL DEFAULT 'en',
  subject VARCHAR(255) NOT NULL,
  body_html MEDIUMTEXT NULL,
  body_text MEDIUMTEXT NULL,
  status ENUM('pending', 'sending', 'sent', 'failed', 'cancelled') NOT NULL DEFAULT 'pending',
  attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
  next_attempt_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  locked_until DATETIME NULL,
  last_error VARCHAR(255) NULL,
  message_id VARCHAR(190) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  sent_at DATETIME NULL,
  PRIMARY KEY (id),
  CONSTRAINT uq_email_outbox_event UNIQUE (event_key),
  CONSTRAINT chk_email_outbox_language CHECK (language IN ('en', 'so')),
  CONSTRAINT fk_email_outbox_user FOREIGN KEY (user_id) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE SET NULL,
  INDEX idx_email_outbox_due (status, next_attempt_at),
  INDEX idx_email_outbox_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS warranty_reminders (
  warranty_id BIGINT UNSIGNED NOT NULL,
  offset_days SMALLINT UNSIGNED NOT NULL,
  expires_on DATE NOT NULL,
  business_date DATE NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (warranty_id, offset_days, expires_on),
  CONSTRAINT fk_warranty_reminders_warranty FOREIGN KEY (warranty_id) REFERENCES warranties (id)
    ON UPDATE CASCADE ON DELETE CASCADE,
  INDEX idx_warranty_reminders_date (business_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- C. MANUAL ROLLBACK (commented out; drops notification history)
-- DROP TABLE warranty_reminders;
-- DROP TABLE email_outbox;
-- DROP TABLE notification_preferences;
-- DROP TABLE notifications;
-- ALTER TABLE users DROP CONSTRAINT chk_users_language;
-- ALTER TABLE users DROP COLUMN preferred_language;
