<?php
declare(strict_types=1);

function apiEnv(string $name, ?string $default = null): ?string
{
    $value = getenv($name);
    return $value === false ? $default : $value;
}

define('APP_ENV', apiEnv('APP_ENV', 'local'));
define('APP_BASE_PATH', rtrim(apiEnv('APP_BASE_PATH', '/lab3'), '/'));
define('API_BASE_PATH', rtrim(apiEnv('API_BASE_PATH', APP_BASE_PATH . '/api/v1'), '/'));
define('DB_HOST', apiEnv('DB_HOST', '127.0.0.1'));
define('DB_PORT', apiEnv('DB_PORT', '3306'));
define('DB_NAME', apiEnv('DB_NAME', 'dammaanad_db'));
define('DB_USER', apiEnv('DB_USER', 'root'));
define('DB_PASSWORD', apiEnv('DB_PASSWORD', ''));
define('SESSION_NAME', apiEnv('SESSION_NAME', 'DAMMAANADSESSID'));
define('SESSION_IDLE_TIMEOUT', max(60, (int) apiEnv('SESSION_IDLE_TIMEOUT', '1800')));
define('SESSION_ABSOLUTE_TIMEOUT', max(SESSION_IDLE_TIMEOUT, (int) apiEnv('SESSION_ABSOLUTE_TIMEOUT', '28800')));
define('WARRANTY_DATE_BOUNDARY', apiEnv('WARRANTY_DATE_BOUNDARY', 'inclusive'));

// Public web address used in printable QR verification links (set to an https or LAN
// address when phones scan the codes). Tokens are placed in the URL fragment.
define('APP_PUBLIC_URL', rtrim(apiEnv('APP_PUBLIC_URL', 'http://localhost' . APP_BASE_PATH), '/'));
define('LOGIN_THROTTLE_WINDOW_MINUTES', max(1, (int) apiEnv('LOGIN_THROTTLE_WINDOW_MINUTES', '15')));
define('LOGIN_MAX_ACCOUNT_FAILURES', max(3, (int) apiEnv('LOGIN_MAX_ACCOUNT_FAILURES', '5')));
define('LOGIN_MAX_IP_FAILURES', max(5, (int) apiEnv('LOGIN_MAX_IP_FAILURES', '20')));
define('QR_VERIFY_MAX_IP_FAILURES', max(5, (int) apiEnv('QR_VERIFY_MAX_IP_FAILURES', '30')));
define('QR_REISSUE_MAX_PER_WARRANTY_DAY', max(1, (int) apiEnv('QR_REISSUE_MAX_PER_WARRANTY_DAY', '3')));
define('QR_REISSUE_MAX_PER_ACTOR_HOUR', max(1, (int) apiEnv('QR_REISSUE_MAX_PER_ACTOR_HOUR', '10')));

// HTTPS readiness (Phase 5D, see docs/HTTPS_SETUP.md). SESSION_COOKIE_SECURE:
// auto (default: Secure on https requests, so http://localhost still works) or
// always; production always sets it. TRUSTED_PROXIES: comma-separated IP
// addresses of reverse proxies whose X-Forwarded-Proto / X-Forwarded-For are
// believed (empty: forwarded headers are ignored).
define('SESSION_COOKIE_SECURE', strtolower((string) apiEnv('SESSION_COOKIE_SECURE', 'auto')));
define('TRUSTED_PROXIES', (string) apiEnv('TRUSTED_PROXIES', ''));

// The web app is served from the API's own origin, so production needs no
// cross-origin list unless one is set explicitly (Phase 5D).
$allowedOrigins = apiEnv('CORS_ALLOWED_ORIGINS', APP_ENV === 'production' ? '' : 'http://localhost,http://127.0.0.1');
define('CORS_ALLOWED_ORIGINS', array_values(array_filter(array_map('trim', explode(',', $allowedOrigins)))));

/*
 * Time (Phase 5C). Every stored time is UTC (PHP and the database session both
 * use UTC). Business dates - "today", warranty status, expiry reminders,
 * replacement coverage - are calendar dates in BUSINESS_TIMEZONE. Warranty
 * dates (purchase, coverage start, expiry) are stored as plain dates and are
 * never shifted. APP_TIMEZONE is no longer read: it used to change the PHP
 * zone, which made stored times depend on server settings.
 */
define('BUSINESS_TIMEZONE', apiEnv('BUSINESS_TIMEZONE', 'Africa/Mogadishu'));

// Self-service password recovery (Phase 5C).
define('PASSWORD_RESET_TTL_MINUTES', min(120, max(5, (int) apiEnv('PASSWORD_RESET_TTL_MINUTES', '30'))));
define('RECOVERY_WINDOW_MINUTES', max(5, (int) apiEnv('RECOVERY_WINDOW_MINUTES', '60')));
define('RECOVERY_MAX_PER_ACCOUNT', max(1, (int) apiEnv('RECOVERY_MAX_PER_ACCOUNT', '3')));
define('RECOVERY_MAX_PER_IP', max(3, (int) apiEnv('RECOVERY_MAX_PER_IP', '10')));
define('RESET_MAX_IP_FAILURES', max(5, (int) apiEnv('RESET_MAX_IP_FAILURES', '20')));

/*
 * Email (Phase 5C). MAIL_TRANSPORT:
 *   capture  - local development and tests: each message is written as an .eml
 *              file (and an .html preview) to MAIL_CAPTURE_DIR, outside the web
 *              root. Nothing leaves the computer. Refused in production.
 *   smtp     - SMTP through PHPMailer (vendor/, installed by Composer), with TLS
 *              certificate verification always on.
 *   disabled - no email is sent; messages stay queued. Refused in production.
 * Production has no default: an unset or non-SMTP transport is a configuration
 * error, never a silent fallback to capture.
 */
define('MAIL_TRANSPORT', strtolower((string) apiEnv('MAIL_TRANSPORT', APP_ENV === 'production' ? '' : 'capture')));
define('MAIL_CAPTURE_DIR', apiEnv('MAIL_CAPTURE_DIR', sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'dammaanad-mail'));
define('MAIL_FROM_ADDRESS', apiEnv('MAIL_FROM_ADDRESS', 'no-reply@dammaanad.example'));
define('MAIL_FROM_NAME', apiEnv('MAIL_FROM_NAME', 'Dammaanad'));
define('MAIL_MAX_ATTEMPTS', min(10, max(1, (int) apiEnv('MAIL_MAX_ATTEMPTS', '5'))));
define('SMTP_HOST', apiEnv('SMTP_HOST', ''));
define('SMTP_PORT', max(1, (int) apiEnv('SMTP_PORT', '587')));
// starttls (port 587), smtps (implicit TLS, port 465) or none (local test servers only; refused in production).
define('SMTP_ENCRYPTION', strtolower((string) apiEnv('SMTP_ENCRYPTION', 'starttls')));
define('SMTP_USERNAME', apiEnv('SMTP_USERNAME', ''));
define('SMTP_PASSWORD', apiEnv('SMTP_PASSWORD', ''));
define('SMTP_TIMEOUT', min(60, max(5, (int) apiEnv('SMTP_TIMEOUT', '15'))));
// Optional extra certificate authority file (for a private mail server). Peer
// verification stays on; self-signed certificates are never accepted blindly.
define('SMTP_CA_FILE', apiEnv('SMTP_CA_FILE', ''));

// Notifications and reminders (Phase 5C).
define('REMINDER_OFFSETS', apiEnv('REMINDER_OFFSETS', '30,7,1,0'));
define('NOTIFICATION_RETENTION_DAYS', max(30, (int) apiEnv('NOTIFICATION_RETENTION_DAYS', '180')));
define('OUTBOX_RETENTION_DAYS', max(7, (int) apiEnv('OUTBOX_RETENTION_DAYS', '90')));
define('PASSWORD_RESET_RETENTION_DAYS', max(1, (int) apiEnv('PASSWORD_RESET_RETENTION_DAYS', '30')));

/*
 * Store catalog and inventory (Phase 6B).
 * STAFF_DISCOUNT_LIMIT_PERCENT  approved store policy (5): larger discounts
 *                               need a manager (used by the sales phases).
 * PRODUCT_IMAGE_DIR / _URL      where re-encoded product images are written
 *                               and the address they are served from. The
 *                               default folder web/uploads/products is
 *                               ignored by Git; web/uploads/.htaccess serves
 *                               only .webp and .jpg files from it.
 * PRODUCT_IMAGE_MAX_BYTES       largest accepted upload (default 5 MB; the
 *                               server's upload_max_filesize and post_max_size
 *                               must be at least this large).
 * PRODUCT_IMAGE_MAX_PIXELS      largest accepted picture area, checked before
 *                               decoding so a huge image cannot exhaust memory.
 */
define('STAFF_DISCOUNT_LIMIT_PERCENT', min(100, max(0, (int) apiEnv('STAFF_DISCOUNT_LIMIT_PERCENT', '5'))));
define('PRODUCT_IMAGE_DIR', rtrim((string) apiEnv('PRODUCT_IMAGE_DIR', dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'web' . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'products'), '\\/'));
define('PRODUCT_IMAGE_URL', rtrim((string) apiEnv('PRODUCT_IMAGE_URL', APP_BASE_PATH . '/web/uploads/products'), '/'));
define('PRODUCT_IMAGE_MAX_BYTES', min(10485760, max(262144, (int) apiEnv('PRODUCT_IMAGE_MAX_BYTES', '5242880'))));
define('PRODUCT_IMAGE_MAX_PIXELS', min(40000000, max(1000000, (int) apiEnv('PRODUCT_IMAGE_MAX_PIXELS', '16000000'))));
define('PRODUCT_IMAGES_PER_PRODUCT', 12);

date_default_timezone_set('UTC');
ini_set('display_errors', '0');
ini_set('log_errors', '1');