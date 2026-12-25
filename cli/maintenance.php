<?php
declare(strict_types=1);

/*
 * Retention clean-up (Phase 5C).
 *
 *   php cli/maintenance.php [--dry-run] [--json]
 *
 * Deletes, in the configured database:
 *   - read notifications older than NOTIFICATION_RETENTION_DAYS (default 180);
 *   - delivered, cancelled or failed outbox rows older than OUTBOX_RETENTION_DAYS (90);
 *   - password reset token rows older than PASSWORD_RESET_RETENTION_DAYS (30).
 * Unread notifications, business records and the audit log are never deleted.
 * --dry-run reports the counts only. On hosting with one scheduled task, cli/cron.php
 * runs this clean-up once a day; run it here by hand or from Task Scheduler.
 *
 * Safety: dammaanad_db and dammaanad_test are refused unless DB_NAME names them
 * explicitly (an operational scheduled task) or --confirm-database repeats the
 * name; a test run (APP_ENV=test) never uses them. Checked before connecting.
 */

require __DIR__ . '/bootstrap.php';

$options = cliOptions($argv);
cliGuardProtectedDatabase($options, true);
$pdo = cliDatabase();
$lock = cliSingleInstance('maintenance');
$dryRun = isset($options['dry-run']);
cliOutput(['database' => DB_NAME, 'dryRun' => $dryRun, 'deleted' => applyRetention($pdo, $dryRun)], isset($options['json']));
flock($lock, LOCK_UN);
exit(0);
