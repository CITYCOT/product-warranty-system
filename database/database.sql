-- Dammaanad schema for MariaDB / MySQL (XAMPP), including migrations 001-006.
-- Fresh installs only. Existing databases: apply database/migrations/ in order.
-- Non-destructive: creates the database if absent and never drops objects.
-- Final policy choices (identifier scope, warranty dates/statuses, role
-- permissions and retention) require human approval before implementation.
CREATE DATABASE IF NOT EXISTS dammaanad_db
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;
USE dammaanad_db;

CREATE TABLE IF NOT EXISTS roles (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  name VARCHAR(32) NOT NULL,
  description VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  CONSTRAINT uq_roles_name UNIQUE (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS users (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  role_id BIGINT UNSIGNED NULL,
  full_name VARCHAR(160) NOT NULL,
  email VARCHAR(254) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  password_change_required TINYINT(1) NOT NULL DEFAULT 0,
  preferred_language CHAR(2) NOT NULL DEFAULT 'en',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  CONSTRAINT uq_users_email UNIQUE (email),
  CONSTRAINT chk_users_active CHECK (is_active IN (0, 1)),
  CONSTRAINT chk_users_password_change CHECK (password_change_required IN (0, 1)),
  CONSTRAINT chk_users_language CHECK (preferred_language IN ('en', 'so')),
  CONSTRAINT fk_users_role FOREIGN KEY (role_id) REFERENCES roles (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  INDEX idx_users_role_active (role_id, is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS customers (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id BIGINT UNSIGNED NULL,
  full_name VARCHAR(160) NOT NULL,
  phone VARCHAR(32) NULL,
  email VARCHAR(254) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  CONSTRAINT uq_customers_user UNIQUE (user_id),
  CONSTRAINT fk_customers_user FOREIGN KEY (user_id) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE SET NULL,
  INDEX idx_customers_name (full_name),
  INDEX idx_customers_email (email),
  INDEX idx_customers_phone (phone)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS products (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  sku VARCHAR(64) NOT NULL,
  brand VARCHAR(100) NOT NULL,
  model VARCHAR(120) NOT NULL,
  category VARCHAR(80) NOT NULL,
  description VARCHAR(500) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  CONSTRAINT uq_products_sku UNIQUE (sku),
  INDEX idx_products_brand_model (brand, model),
  INDEX idx_products_category (category)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS product_items (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  product_id BIGINT UNSIGNED NOT NULL,
  serial_number VARCHAR(100) NULL,
  imei CHAR(15) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  CONSTRAINT uq_product_items_serial UNIQUE (serial_number),
  CONSTRAINT uq_product_items_imei UNIQUE (imei),
  CONSTRAINT chk_product_items_identifier CHECK
    (serial_number IS NOT NULL OR imei IS NOT NULL),
  CONSTRAINT chk_product_items_imei CHECK
    (imei IS NULL OR imei REGEXP '^[0-9]{15}$'),
  CONSTRAINT fk_product_items_product FOREIGN KEY (product_id) REFERENCES products (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  INDEX idx_product_items_product (product_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS warranties (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  customer_id BIGINT UNSIGNED NOT NULL,
  product_item_id BIGINT UNSIGNED NOT NULL,
  registered_by BIGINT UNSIGNED NOT NULL,
  purchase_date DATE NULL,
  coverage_start DATE NOT NULL,
  coverage_duration_days SMALLINT UNSIGNED NOT NULL,
  expires_on DATE NOT NULL,
  receipt_reference VARCHAR(120) NULL,
  qr_token_hash CHAR(64) NOT NULL,
  revoked_at DATETIME NULL,
  transferred_from_warranty_id BIGINT UNSIGNED NULL,
  transferred_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  CONSTRAINT uq_warranties_qr_hash UNIQUE (qr_token_hash),
  CONSTRAINT uq_warranties_transferred_from UNIQUE (transferred_from_warranty_id),
  CONSTRAINT chk_warranties_duration CHECK (coverage_duration_days > 0),
  CONSTRAINT chk_warranties_dates CHECK (expires_on >= coverage_start),
  CONSTRAINT fk_warranties_customer FOREIGN KEY (customer_id) REFERENCES customers (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_warranties_item FOREIGN KEY (product_item_id) REFERENCES product_items (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_warranties_registrar FOREIGN KEY (registered_by) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_warranties_transferred_from FOREIGN KEY (transferred_from_warranty_id) REFERENCES warranties (id)
    ON UPDATE RESTRICT ON DELETE RESTRICT,
  INDEX idx_warranties_customer (customer_id, created_at),
  INDEX idx_warranties_item (product_item_id),
  INDEX idx_warranties_expiry (expires_on),
  INDEX idx_warranties_revoked (revoked_at),
  INDEX idx_warranties_transferred_at (transferred_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS claims (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  warranty_id BIGINT UNSIGNED NOT NULL,
  submitted_by BIGINT UNSIGNED NULL,
  description TEXT NOT NULL,
  status ENUM('submitted', 'approved', 'rejected', 'in_repair', 'resolved', 'closed')
    NOT NULL DEFAULT 'submitted',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  CONSTRAINT fk_claims_warranty FOREIGN KEY (warranty_id) REFERENCES warranties (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_claims_submitter FOREIGN KEY (submitted_by) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE SET NULL,
  INDEX idx_claims_warranty (warranty_id, created_at),
  INDEX idx_claims_status_created (status, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS claim_status_history (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  claim_id BIGINT UNSIGNED NOT NULL,
  changed_by BIGINT UNSIGNED NULL,
  previous_status ENUM('submitted', 'approved', 'rejected', 'in_repair', 'resolved', 'closed') NULL,
  new_status ENUM('submitted', 'approved', 'rejected', 'in_repair', 'resolved', 'closed') NOT NULL,
  reason TEXT NULL,
  changed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  CONSTRAINT fk_claim_history_claim FOREIGN KEY (claim_id) REFERENCES claims (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_claim_history_user FOREIGN KEY (changed_by) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE SET NULL,
  INDEX idx_claim_history_claim_time (claim_id, changed_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS repairs (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  claim_id BIGINT UNSIGNED NOT NULL,
  created_by BIGINT UNSIGNED NOT NULL,
  status ENUM('requested', 'in_progress', 'completed', 'cancelled') NOT NULL DEFAULT 'requested',
  opened_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  completed_at DATETIME NULL,
  notes TEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  CONSTRAINT chk_repairs_dates CHECK (completed_at IS NULL OR completed_at >= opened_at),
  CONSTRAINT fk_repairs_claim FOREIGN KEY (claim_id) REFERENCES claims (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_repairs_user FOREIGN KEY (created_by) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  INDEX idx_repairs_claim (claim_id),
  INDEX idx_repairs_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS replacements (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  claim_id BIGINT UNSIGNED NOT NULL,
  requested_by BIGINT UNSIGNED NOT NULL,
  status ENUM('pending', 'approved', 'rejected', 'finalized') NOT NULL DEFAULT 'pending',
  decision_by BIGINT UNSIGNED NULL,
  decision_at DATETIME NULL,
  decision_reason TEXT NULL,
  approved_on DATE NULL,
  approval_expires_on DATE NULL,
  approval_remaining_days SMALLINT UNSIGNED NULL,
  replacement_product_item_id BIGINT UNSIGNED NULL,
  replacement_warranty_id BIGINT UNSIGNED NULL,
  finalized_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  CONSTRAINT chk_replacements_decision CHECK (
    (status = 'pending' AND decision_by IS NULL AND decision_at IS NULL) OR
    (status IN ('approved', 'rejected', 'finalized') AND decision_by IS NOT NULL AND decision_at IS NOT NULL)
  ),
  CONSTRAINT chk_replacements_finalize CHECK (
    (status = 'finalized' AND finalized_at IS NOT NULL AND replacement_product_item_id IS NOT NULL) OR
    (status <> 'finalized' AND finalized_at IS NULL)
  ),
  CONSTRAINT fk_replacements_claim FOREIGN KEY (claim_id) REFERENCES claims (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_replacements_requester FOREIGN KEY (requested_by) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_replacements_decider FOREIGN KEY (decision_by) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_replacements_item FOREIGN KEY (replacement_product_item_id) REFERENCES product_items (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_replacements_warranty FOREIGN KEY (replacement_warranty_id) REFERENCES warranties (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT uq_replacements_item UNIQUE (replacement_product_item_id),
  CONSTRAINT uq_replacements_warranty UNIQUE (replacement_warranty_id),
  INDEX idx_replacements_claim (claim_id),
  INDEX idx_replacements_status (status, created_at),
  INDEX idx_replacements_decider (decision_by)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS audit_logs (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  actor_user_id BIGINT UNSIGNED NULL,
  action VARCHAR(80) NOT NULL,
  entity_type VARCHAR(40) NOT NULL,
  entity_id BIGINT UNSIGNED NULL,
  occurred_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  ip_address VARCHAR(45) NULL,
  details TEXT NULL,
  PRIMARY KEY (id),
  CONSTRAINT chk_audit_details_json CHECK (details IS NULL OR JSON_VALID(details)),
  CONSTRAINT fk_audit_actor FOREIGN KEY (actor_user_id) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE SET NULL,
  INDEX idx_audit_entity (entity_type, entity_id, occurred_at),
  INDEX idx_audit_actor_time (actor_user_id, occurred_at),
  INDEX idx_audit_action_ip_time (action, ip_address, occurred_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
