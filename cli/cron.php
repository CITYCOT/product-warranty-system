<?php
declare(strict_types=1);

/*
 * Scheduled-task dispatcher (RC2). The ONE command to schedule on hosting that
 * allows a single scheduled execution per minute, no overlapping runs and at
 * most 50 seconds per run (the LXI Free plan, support ticket #639):
 *
 *   php cli/cron.php [--dry-run] [--json] [--confirm-database=NAME] [--test-now=YYYY-MM-DDTHH:MM]
 *
 * Each run does, in this order, while CRON_TIME_BUDGET (default 40 seconds) lasts:
 *   1. orders       cancels unpaid orders whose reservation ran out; their units go back on sale;
 *   2. reminders    once per business day, from REMINDER_LOCAL_HOUR (default 7, that is 07:00 in
 *                   BUSINESS_TIMEZONE): warranty expiry reminders, queued as emails;
 *   3. maintenance  once per business day, from MAINTENANCE_LOCAL_HOUR (default 3): retention clean-up;
 *   4. outbox       sends queued emails with the rest of the time. A new message is only started
 *                   while MAIL_MESSAGE_TIME_LIMIT still fits in the time left.
 * Every step is safe to repeat. A run that stops early, or is killed, is continued by the next
 * one: unfinished reminders are found again, and an email whose sending was interrupted is retried
 * once its 5-minute claim has expired (with the same Message-ID, see processOutbox()).
 *
 * One run at a time: a run that starts while another is still busy exits at once with code 3.
 * A step whose own command (orders.php, notifications.php, maintenance.php) is running by hand
 * at that moment is skipped and reported as "busy". The day on which reminders and maintenance
 * last finished is kept in CLI_STATE_DIR (default: the system temporary folder); if that file is
 * lost the steps simply run again, which is harmless.
 *
 * --dry-run      reports what would be done; writes, sends and records nothing.
 * --test-now     test mode only (APP_ENV local or test): treats the given UTC time as now for
 *                the daily steps (business date and hour).
 * Exit codes: 0 every step finished or stopped at the time budget (the rest continues next
 * run); 1 a step failed, or email is not configured (the other steps still ran);
 * 2 usage or configuration error (nothing ran); 3 another run is still in progress (nothing ran).
 * Output: one line, or JSON with --json. Counts and states only: never names, email addresses,
 * order numbers or message text.
 */

require __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../api/helpers/commerce.php';

$started = microtime(true);
$options = cliOptions($argv);
$json = isset($options['json']);
$dryRun = isset($options['dry-run']);
if ($options['_'] !== [] || array_diff(array_keys($options), ['_', 'json', 'dry-run', 'confirm-database', 'test-now']) !== []) {
    cliFail('Usage: php cli/cron.php [--dry-run] [--json] [--confirm-database=NAME] [--test-now=YYYY-MM-DDTHH:MM]', 2);
}
if (!businessTimezoneValid()) {
    cliFail('BUSINESS_TIMEZONE "' . BUSINESS_TIMEZONE . '" is not a valid time zone.', 2);
}
cliGuardProtectedDatabase($options, true);

$nowUtc = new DateTimeImmutable('now', new DateTimeZone('UTC'));
if (isset($options['test-now'])) {
    if (!in_array(APP_ENV, ['local', 'test'], true)) {
        cliFail('--test-now is a test mode and is refused when APP_ENV is "' . APP_ENV . '".', 2);
    }
    $parsed = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', (string) $options['test-now'], new DateTimeZone('UTC'));
    if ($parsed === false || $parsed->format('Y-m-d\TH:i') !== $options['test-now']) {
        cliFail('--test-now must be a UTC time written as YYYY-MM-DDTHH:MM.', 2);
    }
    $nowUtc = $parsed;
}
$local = $nowUtc->setTimezone(new DateTimeZone(BUSINESS_TIMEZONE));
$businessDate = $local->format('Y-m-d');
$businessHour = (int) $local->format('G');
$deadline = $started + CRON_TIME_BUDGET;

$lock = cliSingleInstance('cron');
$pdo = cliDatabase();
$stateFile = cliStateDirectory() . DIRECTORY_SEPARATOR . 'dammaanad-cron-state.json';
$state = is_file($stateFile) ? (json_decode((string) file_get_contents($stateFile), true) ?: []) : [];
$failed = false;
$steps = [];

/** Runs one step and turns an unexpected error into a short, secret-free status. */
$runStep = static function (callable $step) use (&$failed): array {
    try {
        return $step();
    } catch (Throwable $exception) {
        $failed = true;
        return ['status' => 'failed', 'error' => get_class($exception) . ': ' . safeMailError($exception->getMessage())];
    }
};
$timeLeft = static fn (): float => $deadline - microtime(true);

// 1. Order reservations.
$steps['orders'] = $runStep(static function () use ($pdo, $dryRun, $timeLeft): array {
    if (!ordersEnabled($pdo)) {
        return ['status' => 'not_installed'];
    }
    $taskLock = cliTryLock('orders-expire');
    if ($taskLock === null) {
        return ['status' => 'busy'];
    }
    try {
        if ($dryRun) {
            $due = (int) $pdo->query(
                "SELECT COUNT(*) FROM orders WHERE status IN ('pending', 'confirmed', 'preparing', 'ready_for_pickup') AND payment_status = 'unpaid'
                   AND reserved_until IS NOT NULL AND reserved_until < UTC_TIMESTAMP()"
            )->fetchColumn();
            return ['status' => 'dry_run', 'due' => $due];
        }
        $expired = 0;
        do {
            $batch = expireStaleReservations($pdo, 25);
            $expired += $batch;
        } while ($batch > 0 && $timeLeft() > 5);
        return ['status' => $batch > 0 ? 'time_budget' : 'done', 'expired' => $expired];
    } finally {
        flock($taskLock, LOCK_UN);
    }
});

// 2 and 3. Daily steps: due once per business date, from their local hour.
$daily = static function (string $name, int $fromHour, callable $work) use ($runStep, &$state, $businessDate, $businessHour, $dryRun): array {
    if ($businessHour < $fromHour) {
        return ['status' => 'not_due', 'from' => sprintf('%02d:00', $fromHour)];
    }
    if (($state[$name] ?? '') === $businessDate) {
        return ['status' => 'already_done', 'date' => $businessDate];
    }
    $result = $runStep($work);
    if (!$dryRun && ($result['status'] ?? '') === 'done') {
        $state[$name] = $businessDate;
    }
    return $result;
};

$notificationsReady = notificationsEnabled($pdo);
$steps['reminders'] = $daily('reminders', REMINDER_LOCAL_HOUR, static function () use ($pdo, $notificationsReady, $businessDate, $dryRun, $deadline): array {
    if (!$notificationsReady) {
        return ['status' => 'not_installed'];
    }
    $taskLock = cliTryLock('notifications');
    if ($taskLock === null) {
        return ['status' => 'busy'];
    }
    try {
        // Leave time for the outbox step: stop reminders 10 seconds before the budget ends.
        $result = processReminders($pdo, $businessDate, $dryRun, $deadline - 10);
        return [
            'status' => $dryRun ? 'dry_run' : ($result['complete'] ? 'done' : 'time_budget'),
            'date' => $businessDate,
            'considered' => $result['considered'],
            ($dryRun ? 'wouldQueue' : 'queued') => $dryRun ? count($result['items']) : $result['sent'],
            'alreadySent' => $result['alreadySent'],
        ];
    } finally {
        flock($taskLock, LOCK_UN);
    }
});

$steps['maintenance'] = $daily('maintenance', MAINTENANCE_LOCAL_HOUR, static function () use ($pdo, $dryRun): array {
    $taskLock = cliTryLock('maintenance');
    if ($taskLock === null) {
        return ['status' => 'busy'];
    }
    try {
        return ['status' => $dryRun ? 'dry_run' : 'done', ($dryRun ? 'wouldDelete' : 'deleted') => applyRetention($pdo, $dryRun)];
    } finally {
        flock($taskLock, LOCK_UN);
    }
});

// 4. Email outbox, with the time that is left.
$steps['outbox'] = $runStep(static function () use ($pdo, $notificationsReady, $dryRun, $deadline, &$failed): array {
    if (!$notificationsReady) {
        return ['status' => 'not_installed'];
    }
    $configError = mailConfigurationError();
    if ($configError !== null && !$dryRun) {
        $failed = true;
        return ['status' => 'not_configured', 'error' => $configError];
    }
    $taskLock = cliTryLock('notifications');
    if ($taskLock === null) {
        return ['status' => 'busy'];
    }
    try {
        $counts = processOutbox($pdo, OUTBOX_BATCH_LIMIT, $dryRun, $deadline);
        $status = $dryRun ? 'dry_run' : ($counts['waiting'] > 0 ? 'time_budget' : 'done');
        return ['status' => $status, 'transport' => MAIL_TRANSPORT] + $counts + ($configError !== null ? ['configError' => $configError] : []);
    } finally {
        flock($taskLock, LOCK_UN);
    }
});

if (!$dryRun) {
    cliWriteState($stateFile, $state);
}
$exitCode = $failed ? 1 : 0;
$report = [
    'startedAt' => gmdate('Y-m-d\TH:i:s\Z', (int) $started),
    'database' => DB_NAME,
    'businessDate' => $businessDate,
    'businessTime' => $local->format('H:i') . ' ' . BUSINESS_TIMEZONE,
    'dryRun' => $dryRun,
    'steps' => $steps,
    'seconds' => round(microtime(true) - $started, 1),
    'exitCode' => $exitCode,
];
if ($json) {
    cliOutput($report, true);
} else {
    $parts = [];
    foreach ($steps as $name => $step) {
        $details = array_filter($step, static fn ($value, $key): bool => $key !== 'status' && is_scalar($value), ARRAY_FILTER_USE_BOTH);
        $parts[] = $name . ' ' . $step['status'] . ($details === [] ? '' : ' (' . implode(', ', array_map(static fn ($key, $value): string => $key . ' ' . (is_bool($value) ? ($value ? 'yes' : 'no') : $value), array_keys($details), $details)) . ')');
    }
    echo 'cron ', $report['startedAt'], ' ', $exitCode === 0 ? 'ok' : 'attention', $dryRun ? ' dry-run' : '', ' | ', implode(' | ', $parts), ' | ', $report['seconds'], ' s', PHP_EOL;
}
flock($lock, LOCK_UN);
exit($exitCode);
