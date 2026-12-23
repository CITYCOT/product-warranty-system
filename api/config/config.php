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

$allowedOrigins = apiEnv('CORS_ALLOWED_ORIGINS', 'http://localhost,http://127.0.0.1');
define('CORS_ALLOWED_ORIGINS', array_values(array_filter(array_map('trim', explode(',', $allowedOrigins)))));

date_default_timezone_set(apiEnv('APP_TIMEZONE', 'UTC'));
ini_set('display_errors', '0');
ini_set('log_errors', '1');