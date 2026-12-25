<?php
declare(strict_types=1);

/*
 * Background processing for notifications (Phase 5C).
 *
 *   php cli/notifications.php reminders [--dry-run] [--test-date=YYYY-MM-DD] [--json]
 *   php cli/notifications.php outbox    [--dry-run] [--limit=50] [--json]
 *   php cli/notifications.php run       [--dry-run] [--json]        (reminders, then outbox)
 *   php cli/notifications.php status    [--json]
 *
 * reminders  Creates warranty expiry reminders (REMINDER_OFFSETS, default 30,
 *            7, 1 and 0 days before expiry) for today's business date in
 *            BUSINESS_TIMEZONE. Each reminder is recorded once, so running the
 *            command several times a day is safe.
 * outbox     Delivers queued emails with the configured MAIL_TRANSPORT, with
 *            retries and back-off; never sends a row twice concurrently.
 * --dry-run  Lists what would happen; writes and sends nothing.
 * --test-date  Test mode: treats the given date as today. Only allowed when
 *            APP_ENV is local or test; refused in production.
 *
 * Schedule it with Windows Task Scheduler (see README.md, "Reminders and email
 * processing"); this command never registers a scheduled task itself. On hosting
 * that allows one scheduled task (LXI), schedule cli/cron.php instead: it runs
 * the same reminders and outbox steps within the hosting's time limit.
 * outbox stops starting new messages before OUTBOX_TIME_BUDGET (30 s) runs out
 * and looks at OUTBOX_BATCH_LIMIT (50) messages at most; --limit overrides that.
 * Safety: dammaanad_db and dammaanad_test are refused unless DB_NAME names them
 * explicitly or --confirm-database repeats the name; a test run never uses them.
 * Exit codes: 0 success, 1 error, 2 usage, 3 another run in progress.
 */

require __DIR__ . '/bootstrap.php';

$options = cliOptions($argv);
$command = $options['_'][0] ?? '';
$json = isset($options['json']);
$dryRun = isset($options['dry-run']);
if (!in_array($command, ['reminders', 'outbox', 'run', 'status'], true)) {
    fwrite(STDERR, "Usage: php cli/notifications.php reminders|outbox|run|status [--dry-run] [--test-date=YYYY-MM-DD] [--limit=N] [--json]\n");
    exit(2);
}
if (!businessTimezoneValid()) {
    cliFail('BUSINESS_TIMEZONE "' . BUSINESS_TIMEZONE . '" is not a valid time zone.');
}
cliGuardProtectedDatabase($options, true);
$pdo = cliDatabase();
if (!notificationsEnabled($pdo)) {
    cliFail('Database "' . DB_NAME . '" needs migration 006_notifications.sql.');
}

$today = businessToday();
if (isset($options['test-date'])) {
    if (!in_array(APP_ENV, ['local', 'test'], true)) {
        cliFail('--test-date is a test mode and is refused when APP_ENV is "' . APP_ENV . '".', 2);
    }
    $candidate = (string) $options['test-date'];
    $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $candidate);
    if ($parsed === false || $parsed->format('Y-m-d') !== $candidate) {
        cliFail('--test-date must be a valid YYYY-MM-DD date.', 2);
    }
    $today = $candidate;
}

if ($command === 'status') {
    $counts = [];
    foreach ($pdo->query('SELECT status, COUNT(*) AS total FROM email_outbox GROUP BY status')->fetchAll() as $row) {
        $counts[$row['status']] = (int) $row['total'];
    }
    cliOutput([
        'database' => DB_NAME,
        'environment' => APP_ENV,
        'businessDate' => $today,
        'businessZone' => BUSINESS_TIMEZONE,
        'transport' => MAIL_TRANSPORT,
        'mailConfig' => mailConfigurationError() ?? 'ok',
        'outbox' => $counts,
        'reminderOffsets' => reminderOffsets(),
    ], $json);
    exit(0);
}

$lock = cliSingleInstance('notifications');
$result = ['database' => DB_NAME, 'businessDate' => $today, 'dryRun' => $dryRun];
if ($command === 'reminders' || $command === 'run') {
    $reminders = processReminders($pdo, $today, $dryRun);
    $result['reminders'] = ['considered' => $reminders['considered'], 'sent' => $dryRun ? 0 : $reminders['sent'], 'wouldSend' => $dryRun ? count($reminders['items']) : null, 'alreadySent' => $reminders['alreadySent'], 'noRecipient' => $reminders['noRecipient']];
    if ($dryRun) {
        $result['reminderItems'] = $reminders['items'];
    }
}
if ($command === 'outbox' || $command === 'run') {
    $configError = mailConfigurationError();
    if ($configError !== null && !$dryRun) {
        cliFail('Email is not configured: ' . $configError);
    }
    $limit = isset($options['limit']) ? max(1, min(500, (int) $options['limit'])) : OUTBOX_BATCH_LIMIT;
    $result['outbox'] = processOutbox($pdo, $limit, $dryRun, microtime(true) + OUTBOX_TIME_BUDGET);
    $result['transport'] = MAIL_TRANSPORT;
}
cliOutput($result, $json);
flock($lock, LOCK_UN);
exit(0);
