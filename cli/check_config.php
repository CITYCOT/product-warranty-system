<?php
declare(strict_types=1);

/*
 * Deployment readiness check (Phase 5D). Reads the same environment as the
 * API and reports what would stop it or weaken it. Prints setting names and
 * safe facts only (scheme, host, transport), never passwords or tokens, and
 * changes nothing.
 *
 *   php cli/check_config.php            checks the configuration
 *   php cli/check_config.php --db       also connects to DB_NAME and checks the migrations
 *   php cli/check_config.php --json     machine-readable output
 *
 * Exit code: 0 ready (warnings allowed), 1 errors found.
 */
require __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../api/helpers/deployment.php';

$options = cliOptions($argv);
$errors = deploymentConfigurationErrors();
$warnings = deploymentConfigurationWarnings();
$mailError = mailConfigurationError();
if ($mailError !== null) {
    // Email problems do not stop the API (recovery answers 503), but they matter for deployment.
    (APP_ENV === 'production' ? $errors[] = 'Email: ' . $mailError : $warnings[] = 'Email: ' . $mailError);
}
if (!businessTimezoneValid()) {
    $errors[] = 'BUSINESS_TIMEZONE is not a valid time zone.';
}

$publicUrl = parse_url(APP_PUBLIC_URL) ?: [];
$report = [
    'environment' => APP_ENV,
    'publicUrlScheme' => $publicUrl['scheme'] ?? '',
    'publicUrlHost' => $publicUrl['host'] ?? '',
    'sessionCookieSecure' => APP_ENV === 'production' ? 'always (production)' : SESSION_COOKIE_SECURE,
    'trustedProxies' => count(trustedProxies()),
    'mailTransport' => MAIL_TRANSPORT,
    'businessTimezone' => BUSINESS_TIMEZONE,
    'database' => DB_NAME,
];

if (isset($options['db'])) {
    try {
        $pdo = cliDatabase();
        $report['databaseConnection'] = 'ok';
        $missing = [];
        foreach (['notifications', 'notification_preferences', 'email_outbox', 'password_reset_tokens', 'warranty_reminders'] as $table) {
            $found = $pdo->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = :t');
            $found->execute(['t' => $table]);
            if ((int) $found->fetchColumn() === 0) {
                $missing[] = $table;
            }
        }
        if ($missing !== []) {
            $errors[] = 'Database is missing Phase 5C tables (' . implode(', ', $missing) . '): apply database/migrations 004-006 first.';
        }
    } catch (Throwable) {
        $errors[] = 'Cannot connect to the database with the configured DB_* settings.';
    }
}

$report['errors'] = $errors;
$report['warnings'] = $warnings;
$report['ready'] = $errors === [];
if (isset($options['json'])) {
    cliOutput($report, true);
} else {
    foreach ($report as $key => $value) {
        if (in_array($key, ['errors', 'warnings', 'ready'], true)) {
            continue;
        }
        echo str_pad($key, 22), is_scalar($value) ? (string) $value : json_encode($value), PHP_EOL;
    }
    echo PHP_EOL;
    foreach ($errors as $message) {
        echo 'ERROR    ', $message, PHP_EOL;
    }
    foreach ($warnings as $message) {
        echo 'WARNING  ', $message, PHP_EOL;
    }
    echo $errors === [] ? 'READY: no blocking problems found.' . PHP_EOL : 'NOT READY: fix the errors above.' . PHP_EOL;
}
exit($errors === [] ? 0 : 1);
