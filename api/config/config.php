<?php
declare(strict_types=1);

function apiEnv(string $name, ?string $default = null): ?string
{
    $value = getenv($name);
    if ($value !== false) {
        return $value;
    }
    return apiPrivateSettings()[$name] ?? $default;
}

/**
 * Phase 6K: optional private settings file, for hosting where the web
 * server's environment cannot be set and for its scheduled tasks (which do not
 * inherit the web server's environment). A PHP file that returns
 * ['SETTING_NAME' => 'value', ...]; only upper-case names with string or
 * integer values are used. Real environment variables always win.
 *
 * Location: DAMMAANAD_SETTINGS_FILE, or config/settings.php beside api/ and
 * cli/ (the private folder of the deployment package, outside the public web
 * folder). DAMMAANAD_SETTINGS_FILE=none turns the file off (the automated
 * tests do this). The file is not in Git; never put it in a public folder.
 * Template: deploy/settings.example.php.
 */
function apiPrivateSettings(): array
{
    static $settings = null;
    if ($settings !== null) {
        return $settings;
    }
    $settings = [];
    $configured = getenv('DAMMAANAD_SETTINGS_FILE');
    if ($configured === 'none') {
        return $settings;
    }
    $file = $configured !== false && $configured !== ''
        ? $configured
        : dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'settings.php';
    if (!is_file($file)) {
        return $settings;
    }
    $loaded = (static fn (string $path): mixed => require $path)($file);
    if (!is_array($loaded)) {
        error_log('[Dammaanad API] The private settings file does not return an array; it is ignored.');
        return $settings;
    }
    foreach ($loaded as $key => $value) {
        if (is_string($key) && preg_match('/^[A-Z][A-Z0-9_]{0,63}$/D', $key) === 1 && (is_string($value) || is_int($value))) {
            $settings[$key] = (string) $value;
        }
    }
    return $settings;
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

/*
 * Bounded email work (RC2). Hosting such as the LXI Free plan stops a scheduled
 * task after 50 seconds, and PHPMailer on its own may wait up to 300 seconds for
 * each reply of a slow server.
 * MAIL_MESSAGE_TIME_LIMIT  hard limit, in seconds, for one SMTP delivery attempt
 *                          (connection, TLS, login and message), also when an
 *                          account email is sent during a web request (20).
 * OUTBOX_BATCH_LIMIT       most queued messages one outbox run looks at (50).
 * OUTBOX_TIME_BUDGET       seconds a `notifications.php outbox` run may spend (30,
 *                          at least 10). A new message is only started while a
 *                          whole MAIL_MESSAGE_TIME_LIMIT still fits; the rest waits
 *                          for the next run. cli/cron.php uses CRON_TIME_BUDGET.
 * One message must always fit into a run, or no run would ever start one: the
 * limit is kept at least 5 seconds below OUTBOX_TIME_BUDGET and CRON_TIME_BUDGET
 * (cli/check_config.php reports it when it lowers the configured value).
 */
define('OUTBOX_BATCH_LIMIT', min(500, max(1, (int) apiEnv('OUTBOX_BATCH_LIMIT', '50'))));
define('OUTBOX_TIME_BUDGET', min(300, max(10, (int) apiEnv('OUTBOX_TIME_BUDGET', '30'))));
// CRON_TIME_BUDGET is described with the scheduled tasks below.
define('CRON_TIME_BUDGET', min(300, max(10, (int) apiEnv('CRON_TIME_BUDGET', '40'))));
define('MAIL_MESSAGE_TIME_LIMIT_REQUESTED', min(120, max(5, (int) apiEnv('MAIL_MESSAGE_TIME_LIMIT', '20'))));
define('MAIL_MESSAGE_TIME_LIMIT', max(5, min(MAIL_MESSAGE_TIME_LIMIT_REQUESTED, OUTBOX_TIME_BUDGET - 5, CRON_TIME_BUDGET - 5)));

// Notifications and reminders (Phase 5C).
define('REMINDER_OFFSETS', apiEnv('REMINDER_OFFSETS', '30,7,1,0'));
define('NOTIFICATION_RETENTION_DAYS', max(30, (int) apiEnv('NOTIFICATION_RETENTION_DAYS', '180')));
define('OUTBOX_RETENTION_DAYS', max(7, (int) apiEnv('OUTBOX_RETENTION_DAYS', '90')));
define('PASSWORD_RESET_RETENTION_DAYS', max(1, (int) apiEnv('PASSWORD_RESET_RETENTION_DAYS', '30')));

/*
 * Scheduled tasks (RC2, cli/cron.php).
 * CRON_TIME_BUDGET        seconds one dispatcher run may spend (40; the LXI limit is 50).
 * REMINDER_LOCAL_HOUR     hour in BUSINESS_TIMEZONE from which the daily warranty
 *                         reminders are sent (7, that is 07:00 in Boosaaso).
 * MAINTENANCE_LOCAL_HOUR  hour from which the daily retention clean-up runs (3).
 * CLI_STATE_DIR           folder for the command-line tools' lock files and the
 *                         dispatcher's record of finished daily steps (default:
 *                         the system temporary folder). Private; never public.
 * CLI_PROTECTED_DATABASES extra database names (comma separated) that the tools
 *                         treat like dammaanad_db and dammaanad_test.
 */
define('REMINDER_LOCAL_HOUR', min(23, max(0, (int) apiEnv('REMINDER_LOCAL_HOUR', '7'))));
define('MAINTENANCE_LOCAL_HOUR', min(23, max(0, (int) apiEnv('MAINTENANCE_LOCAL_HOUR', '3'))));
define('CLI_STATE_DIR', rtrim((string) apiEnv('CLI_STATE_DIR', sys_get_temp_dir()), '\\/'));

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

/*
 * Online store, orders and demo payments (Lab 06 Phase 6C-6H).
 * DEMO_PAYMENTS             on | off. SIMULATED payments (EVC Plus, ZAAD,
 *                           eDahab, Pay at Store): nothing is charged and no
 *                           payment PIN, OTP, card or bank detail is ever
 *                           requested. Default on for local development and
 *                           off in production. Production may turn it on only
 *                           together with ACADEMIC_DEMO_SITE=on (a clearly
 *                           labelled academic demonstration, never a real
 *                           shop); otherwise the API refuses to start.
 * ORDER_RESERVATION_HOURS   how long an unpaid order holds its units (24).
 * MAX_OPEN_UNPAID_ORDERS    unpaid online orders one customer may hold at a time (3).
 * MAX_OPEN_ONLINE_UNITS     devices one customer may hold in online orders that
 *                           are not handed over yet, paid or not (10); larger
 *                           purchases are made at the store.
 * RETURN_WINDOW_DAYS        demonstration return policy, days after hand-over (7).
 * EMAIL_VERIFICATION_TTL_HOURS  life of an email confirmation link (24).
 * PURCHASE_LINK_TTL_DAYS    life of an in-store purchase linking code (30).
 * REGISTRATION_MAX_PER_IP   self-registrations per address and hour (5).
 */
define('ACADEMIC_DEMO_SITE', strtolower((string) apiEnv('ACADEMIC_DEMO_SITE', 'off')));
define('DEMO_PAYMENTS', strtolower((string) apiEnv('DEMO_PAYMENTS', APP_ENV === 'production' ? 'off' : 'on')));
define('ORDER_RESERVATION_HOURS', min(168, max(1, (int) apiEnv('ORDER_RESERVATION_HOURS', '24'))));
define('MAX_OPEN_UNPAID_ORDERS', min(20, max(1, (int) apiEnv('MAX_OPEN_UNPAID_ORDERS', '3'))));
define('MAX_OPEN_ONLINE_UNITS', min(200, max(1, (int) apiEnv('MAX_OPEN_ONLINE_UNITS', '10'))));
define('RETURN_WINDOW_DAYS', min(60, max(1, (int) apiEnv('RETURN_WINDOW_DAYS', '7'))));
define('EMAIL_VERIFICATION_TTL_HOURS', min(168, max(1, (int) apiEnv('EMAIL_VERIFICATION_TTL_HOURS', '24'))));
define('PURCHASE_LINK_TTL_DAYS', min(365, max(1, (int) apiEnv('PURCHASE_LINK_TTL_DAYS', '30'))));
define('REGISTRATION_MAX_PER_IP', max(2, (int) apiEnv('REGISTRATION_MAX_PER_IP', '5')));

date_default_timezone_set('UTC');
ini_set('display_errors', '0');
ini_set('log_errors', '1');