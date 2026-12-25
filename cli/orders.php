<?php
declare(strict_types=1);

/*
 * Order reservations (Lab 06 Phase 6F).
 *
 *   php cli/orders.php expire [--limit=200] [--dry-run] [--confirm-database=NAME] [--json]
 *
 * Cancels unpaid orders whose reservation (ORDER_RESERVATION_HOURS, default
 * 24) has run out and puts their units back in stock. Each order is handled
 * in its own short transaction and re-checked under lock, so the command is
 * safe to run while the shop is in use and safe to repeat. Schedule it every
 * 15 minutes (it finishes in well under the hosting limit of 50 seconds).
 * Without a scheduled task the API does the same lazily whenever orders or
 * stock are read, so stock is never held for ever.
 *
 * Safety: the protected databases dammaanad_db and dammaanad_test are refused
 * unless --confirm-database repeats the exact name (checked before
 * connecting, also for --dry-run); a test run (APP_ENV=test) never uses them.
 * On hosting with one scheduled task, cli/cron.php runs this step every time.
 */

require __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../api/helpers/commerce.php';

$options = cliOptions($argv);
if (($options['_'][0] ?? '') !== 'expire') {
    cliFail('Usage: php cli/orders.php expire [--limit=200] [--dry-run] [--confirm-database=NAME] [--json]', 2);
}
cliGuardProtectedDatabase($options);
$pdo = cliDatabase();
if (!ordersEnabled($pdo)) {
    cliFail('Apply database migration 012 first.');
}
$limit = max(1, min(500, (int) ($options['limit'] ?? 200)));
$lock = cliSingleInstance('orders-expire');
$dryRun = isset($options['dry-run']);
if ($dryRun) {
    $due = (int) $pdo->query(
        "SELECT COUNT(*) FROM orders WHERE status IN ('pending', 'confirmed', 'preparing', 'ready_for_pickup') AND payment_status = 'unpaid'
           AND reserved_until IS NOT NULL AND reserved_until < UTC_TIMESTAMP()"
    )->fetchColumn();
    cliOutput(['database' => DB_NAME, 'dryRun' => true, 'due' => $due], isset($options['json']));
} else {
    $started = microtime(true);
    $expired = 0;
    // Batches until nothing is due or 40 seconds have passed (hosting cron limit: 50 s).
    do {
        $batch = expireStaleReservations($pdo, min(50, $limit - $expired));
        $expired += $batch;
    } while ($batch > 0 && $expired < $limit && microtime(true) - $started < 40);
    cliOutput(['database' => DB_NAME, 'dryRun' => false, 'expired' => $expired], isset($options['json']));
}
flock($lock, LOCK_UN);
exit(0);
