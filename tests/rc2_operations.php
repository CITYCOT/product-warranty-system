<?php
declare(strict_types=1);

/*
 * RC2: operations on the hosting. Included by tests/api_integration.php (same
 * scope: check(), section(), runCliTool(), $pdo, $php, $root, $db, $base,
 * $admin, $accounts). Every database used here is the disposable test
 * database; the protected names are only ever given together with a closed
 * port (127.0.0.1:9), so even a broken guard could not reach a real database.
 *
 * - The protected-database guard shared by every command-line tool.
 * - Email delivery limits with a local SMTP fixture (tests/smtp_fixture.php):
 *   authentication and sender, STARTTLS that is missing or untrusted, the hard
 *   time limit of one message, the time budget of a run, a server that never
 *   confirms a message, an interrupted run, temporary failures.
 * - Production email settings (the LXI values from support ticket #640).
 * - The scheduled-task dispatcher cli/cron.php: dry run, daily steps by
 *   business date, overlapping runs, busy steps, exit codes, time budget.
 */

/** A private, empty folder for the dispatcher's lock and state files (removed at the end). */
$rc2StateDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'dmdstate-' . bin2hex(random_bytes(6));
mkdir($rc2StateDir, 0700, true);
$rc2RemoveStateDir = static function () use ($rc2StateDir): void {
    foreach (glob($rc2StateDir . DIRECTORY_SEPARATOR . 'dammaanad-*') ?: [] as $file) {
        if (preg_match('/^dammaanad-[a-z-]+\.(lock|json|json\.tmp)$/', basename($file)) === 1) {
            @unlink($file);
        }
    }
    @rmdir($rc2StateDir);
};
register_shutdown_function($rc2RemoveStateDir);

/** Environment of runCliTool(), for a tool started in the background. */
$rc2CliEnv = static function (array $extraEnv) use ($db): array {
    $env = $extraEnv + getenv();
    $env['DB_NAME'] = $db['name'];
    $env['DB_HOST'] = $db['host'];
    $env['DB_PORT'] = $db['port'];
    $env['DB_USER'] = $db['user'];
    $env['DB_PASSWORD'] = $db['pass'];
    $env['APP_ENV'] = $extraEnv['APP_ENV'] ?? 'test';
    $env['DAMMAANAD_SETTINGS_FILE'] = $extraEnv['DAMMAANAD_SETTINGS_FILE'] ?? 'none';
    return $env;
};

// ===========================================================================
section('RC2 - protected databases in every command-line tool');
$closedDb = $db;
$closedDb['host'] = '127.0.0.1';
$closedDb['port'] = '9';
$guarded = [
    ['cli/maintenance.php', '--dry-run'],
    ['cli/maintenance.php'],
    ['cli/notifications.php', 'run', '--dry-run'],
    ['cli/notifications.php', 'outbox'],
    ['cli/notifications.php', 'status'],
    ['cli/cron.php', '--dry-run'],
    ['cli/cron.php'],
    ['cli/orders.php', 'expire', '--dry-run'],
    ['cli/catalog_seed.php', 'store', '--apply'],
    ['cli/catalog_images.php', 'add', '--apply'],
    ['cli/create_admin.php', '--email=guard.check@example.test', '--name=Guard Check'],
];
$guardFailures = [];
foreach ($guarded as $arguments) {
    foreach (['dammaanad_db', 'dammaanad_test'] as $name) {
        $closedDb['name'] = $name;
        [$code, , $err] = runCliTool($php, $root, $closedDb, $arguments);
        if ($code !== 2 || !str_contains($err, 'Refusing to use the protected database')) {
            $guardFailures[] = implode(' ', $arguments) . " on {$name}: {$code} " . trim($err);
        }
    }
}
check('Every command-line tool refuses dammaanad_db and dammaanad_test in a test run, before connecting (exit 2)', $guardFailures === [], implode(' | ', $guardFailures));
$closedDb['name'] = 'dammaanad_db';
[$code, , $err] = runCliTool($php, $root, $closedDb, ['cli/maintenance.php', '--confirm-database=dammaanad_db']);
check('A test run is refused even when it repeats the protected name (APP_ENV=test never uses them)', $code === 2 && str_contains($err, 'APP_ENV=test'), $code . ' ' . trim($err));

// DB_NAME not set anywhere: the built-in default dammaanad_db is refused (a forgotten setting).
$defaultEnv = getenv();
unset($defaultEnv['DB_NAME']);
$defaultEnv = ['APP_ENV' => 'local', 'DAMMAANAD_SETTINGS_FILE' => 'none', 'DB_HOST' => '127.0.0.1', 'DB_PORT' => '9', 'DB_USER' => $db['user'], 'DB_PASSWORD' => $db['pass']] + $defaultEnv;
$defaultFailures = [];
foreach ([['cli/maintenance.php', '--dry-run'], ['cli/notifications.php', 'run'], ['cli/cron.php']] as $arguments) {
    $process = proc_open(array_merge([$php], $arguments), [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $root, $defaultEnv);
    fclose($pipes[0]);
    stream_get_contents($pipes[1]);
    $err = (string) stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $code = proc_close($process);
    if ($code !== 2 || !str_contains($err, 'built-in default')) {
        $defaultFailures[] = implode(' ', $arguments) . ": {$code} " . trim($err);
    }
}
check('A protected database that only comes from the built-in default is refused (exit 2)', $defaultFailures === [], implode(' | ', $defaultFailures));

// Explicit operational configuration (as the local scheduled task sets it) is still allowed. The
// disposable test database is marked as protected for this check with CLI_PROTECTED_DATABASES.
$markedEnv = ['APP_ENV' => 'local', 'CLI_PROTECTED_DATABASES' => $db['name'], 'CLI_STATE_DIR' => $rc2StateDir];
[$code, $out] = runCliTool($php, $root, $db, ['cli/maintenance.php', '--dry-run', '--json'], $markedEnv);
[$code2, $out2] = runCliTool($php, $root, $db, ['cli/notifications.php', 'status', '--json'], $markedEnv);
check('Notification and maintenance jobs keep working on a protected database named explicitly in DB_NAME (local scheduled task)', $code === 0 && $code2 === 0
    && (json_decode($out, true)['dryRun'] ?? null) === true, $code . ' ' . $code2 . ' ' . substr($out . $out2, 0, 200));
[$code, , $err] = runCliTool($php, $root, $db, ['cli/orders.php', 'expire', '--dry-run'], $markedEnv);
[$code2] = runCliTool($php, $root, $db, ['cli/orders.php', 'expire', '--dry-run', '--confirm-database=' . $db['name']], $markedEnv);
check('Other tools still need --confirm-database for a protected database', $code === 2 && str_contains($err, 'Refusing') && $code2 === 0, $code . ' ' . $code2 . ' ' . trim($err));
[$code, , $err] = runCliTool($php, $root, $db, ['cli/maintenance.php', '--dry-run'], ['CLI_PROTECTED_DATABASES' => $db['name']]);
check('A test run (APP_ENV=test) never uses a protected database, even one named explicitly', $code === 2 && str_contains($err, 'Refusing'), $code . ' ' . trim($err));

// ===========================================================================
section('RC2 - email delivery limits (local SMTP fixture)');
$pdo->exec("UPDATE email_outbox SET status = 'cancelled', locked_until = NULL WHERE status IN ('pending', 'sending')");
$rc2Mailbox = 'noreply@shop.example.test';
$rc2Password = 'synthetic-' . bin2hex(random_bytes(8));
$smtpFixture = static function (string $mode, int $seconds, int $delayMs = 0) use ($php, $root): array {
    $log = createTestTempFile('dmdsmtp');
    $cert = $mode === 'starttls-selfsigned' ? createTestTempFile('dmdcrt') : '';
    for ($attempt = 0; $attempt < 5; $attempt++) {
        $port = random_int(20000, 29999);
        $process = proc_open([$php, $root . '/tests/smtp_fixture.php', (string) $port, (string) $seconds, $mode, $log, (string) $delayMs, $cert], [0 => ['pipe', 'r'], 1 => ['file', 'NUL', 'w'], 2 => ['file', 'NUL', 'w']], $pipes, $root);
        fclose($pipes[0]);
        $until = microtime(true) + 10;
        while (microtime(true) < $until && !preg_match('/^(ready|listen-failed|setup-failed)$/m', (string) @file_get_contents($log))) {
            usleep(50000);
        }
        $state = (string) @file_get_contents($log);
        if (str_contains($state, 'ready')) {
            return ['process' => $process, 'log' => $log, 'port' => $port, 'cert' => $cert];
        }
        proc_terminate($process);
        proc_close($process);
        file_put_contents($log, '');
    }
    throw new RuntimeException('The SMTP fixture did not start.');
};
$stopFixture = static function (array $fixture): string {
    proc_terminate($fixture['process']);
    proc_close($fixture['process']);
    $log = (string) @file_get_contents($fixture['log']);
    removeTestTempFile($fixture['log']);
    if ($fixture['cert'] !== '') {
        removeTestTempFile($fixture['cert']);
    }
    return $log;
};
$smtpEnv = static fn (array $fixture, array $extra = []): array => $extra + [
    'MAIL_TRANSPORT' => 'smtp', 'SMTP_HOST' => '127.0.0.1', 'SMTP_PORT' => (string) $fixture['port'], 'SMTP_ENCRYPTION' => 'none',
    'SMTP_TIMEOUT' => '5', 'SMTP_USERNAME' => $rc2Mailbox, 'SMTP_PASSWORD' => $rc2Password, 'MAIL_FROM_ADDRESS' => $rc2Mailbox, 'CLI_STATE_DIR' => $rc2StateDir,
];
$queueMail = static function (int $count, string $tag) use ($pdo): array {
    $ids = [];
    $insert = $pdo->prepare(
        "INSERT INTO email_outbox (event_key, user_id, recipient_email, template, language, subject, body_html, body_text, status, next_attempt_at, created_at)
         VALUES (:key, NULL, :email, 'rc2_test', 'en', 'RC2 delivery test', '<p>Synthetic test message.</p>', 'Synthetic test message.', 'pending', UTC_TIMESTAMP(), UTC_TIMESTAMP())"
    );
    for ($i = 1; $i <= $count; $i++) {
        $insert->execute(['key' => 'rc2:' . $tag . ':' . $i . ':' . bin2hex(random_bytes(3)), 'email' => 'rc2.reader' . $i . '@example.test']);
        $ids[] = (int) $pdo->lastInsertId();
    }
    return $ids;
};
$outboxRows = static function (array $ids) use ($pdo): array {
    return $pdo->query('SELECT id, status, attempts, last_error, message_id, locked_until > UTC_TIMESTAMP() AS claimed, TIMESTAMPDIFF(SECOND, UTC_TIMESTAMP(), next_attempt_at) AS wait
        FROM email_outbox WHERE id IN (' . implode(',', array_map('intval', $ids ?: [0])) . ') ORDER BY id')->fetchAll();
};
$runOutbox = static function (array $env) use ($php, $root, $db): array {
    $started = microtime(true);
    [$code, $out, $err] = runCliTool($php, $root, $db, ['cli/notifications.php', 'outbox', '--json'], $env);
    return [$code, json_decode($out, true) ?? [], microtime(true) - $started, $out . $err];
};
$messageIds = static fn (string $log): array => preg_match_all('/^data (\S+) from=/m', $log, $m) ? $m[1] : [];

// A normal server: authenticated, sender = login mailbox, stable Message-IDs.
$fixture = $smtpFixture('ok', 30);
$ids = $queueMail(3, 'ok');
[$code, $result, , $raw] = $runOutbox($smtpEnv($fixture));
$log = $stopFixture($fixture);
$rows = $outboxRows($ids);
check('SMTP delivery authenticates with the mailbox and sends from the same address (envelope and From)', $code === 0 && ($result['outbox']['sent'] ?? 0) === 3
    && substr_count($log, 'auth ' . $rc2Mailbox) === 3 && substr_count($log, 'mail-from ' . $rc2Mailbox) === 3 && substr_count($log, 'from=' . $rc2Mailbox) === 3, $code . ' ' . trim($log) . ' ' . substr($raw, 0, 200));
check('Each delivered row keeps the Message-ID the server received', array_column($rows, 'message_id') === $messageIds($log) && count(array_filter($rows, static fn (array $r): bool => $r['status'] === 'sent')) === 3, json_encode(array_column($rows, 'message_id')) . ' ' . json_encode($messageIds($log)));
check('The SMTP password appears neither in the output nor in the fixture log', !str_contains($raw, $rc2Password) && !str_contains($log, $rc2Password));

// STARTTLS required: not offered, or offered with an untrusted certificate -> nothing is sent in plain text.
$fixture = $smtpFixture('ok', 20);
$ids = $queueMail(1, 'notls');
[$code, $result] = $runOutbox($smtpEnv($fixture, ['SMTP_ENCRYPTION' => 'starttls']));
$log = $stopFixture($fixture);
$rows = $outboxRows($ids);
check('With SMTP_ENCRYPTION=starttls, a server without STARTTLS gets no login and no message (no plain-text fallback)', ($result['outbox']['retry'] ?? 0) === 1 && str_contains($log, 'starttls')
    && !str_contains($log, 'auth ') && !str_contains($log, 'mail-from') && $rows[0]['status'] === 'pending', trim($log) . ' ' . json_encode($rows));
$fixture = $smtpFixture('starttls-selfsigned', 20);
$ids = $queueMail(1, 'selfsigned');
[$code, $result] = $runOutbox($smtpEnv($fixture, ['SMTP_ENCRYPTION' => 'starttls']));
$log = $stopFixture($fixture);
$rows = $outboxRows($ids);
check('STARTTLS with a certificate that cannot be verified is refused before the login (certificate and host name checked)', ($result['outbox']['retry'] ?? 0) === 1 && str_contains($log, 'tls-failed')
    && !str_contains($log, 'tls-ok') && !str_contains($log, 'auth ') && !str_contains($log, 'mail-from') && $rows[0]['status'] === 'pending', trim($log));

// A temporary refusal (451) is retried with back-off.
$fixture = $smtpFixture('tempfail', 20);
$ids = $queueMail(1, 'tempfail');
[$code, $result] = $runOutbox($smtpEnv($fixture));
$stopFixture($fixture);
$rows = $outboxRows($ids);
check('A temporary refusal (451) is kept for a retry about a minute later', ($result['outbox']['retry'] ?? 0) === 1 && $rows[0]['status'] === 'pending' && (int) $rows[0]['attempts'] === 1
    && (int) $rows[0]['wait'] >= 50 && (int) $rows[0]['wait'] <= 70, json_encode($rows));

// One message has a hard time limit (MAIL_MESSAGE_TIME_LIMIT): a server that answers every
// command after a second cannot hold the run (PHPMailer alone would wait up to 300 s per reply).
$fixture = $smtpFixture('slow', 40, 1000);
$ids = $queueMail(1, 'slowest');
[$code, $result, $elapsed] = $runOutbox($smtpEnv($fixture, ['MAIL_MESSAGE_TIME_LIMIT' => '5', 'OUTBOX_TIME_BUDGET' => '30']));
$log = $stopFixture($fixture);
$rows = $outboxRows($ids);
check('A message that takes longer than MAIL_MESSAGE_TIME_LIMIT is stopped and retried later', ($result['outbox']['retry'] ?? 0) === 1 && $elapsed < 9.0
    && $rows[0]['status'] === 'pending' && str_contains((string) $rows[0]['last_error'], 'time limit') && !str_contains($log, 'accepted'), round($elapsed, 1) . ' s ' . json_encode($rows));

// The run's time budget (OUTBOX_TIME_BUDGET): a new message is only started while a whole
// message (MAIL_MESSAGE_TIME_LIMIT) still fits; the rest waits, untouched, for the next run.
$fixture = $smtpFixture('slow', 40, 300);
$ids = $queueMail(5, 'budget');
[$code, $result, $elapsed] = $runOutbox($smtpEnv($fixture, ['MAIL_MESSAGE_TIME_LIMIT' => '5', 'OUTBOX_TIME_BUDGET' => '10']));
$stopFixture($fixture);
$rows = $outboxRows($ids);
$untouched = count(array_filter($rows, static fn (array $r): bool => $r['status'] === 'pending' && (int) $r['attempts'] === 0));
check('A run stops starting messages when the time budget would be exceeded; the rest wait untouched', $code === 0 && ($result['outbox']['sent'] ?? 0) >= 1
    && ($result['outbox']['waiting'] ?? 0) >= 1 && ($result['outbox']['sent'] ?? 0) + ($result['outbox']['waiting'] ?? 0) === 5 && $untouched === ($result['outbox']['waiting'] ?? -1)
    && $elapsed < 12.5, round($elapsed, 1) . ' s ' . json_encode($result['outbox'] ?? null));
$pdo->exec("UPDATE email_outbox SET status = 'cancelled' WHERE id IN (" . implode(',', $ids) . ") AND status = 'pending'");
// One message must always fit into a run: a message limit as long as the run's budget would
// make every run stop before its first message, and no email would ever be sent.
$limitProbe = 'require "api/config/config.php"; require "api/helpers/deployment.php"; echo json_encode([MAIL_MESSAGE_TIME_LIMIT, array_values(array_filter(deploymentConfigurationWarnings(), static fn ($w) => str_contains($w, "MAIL_MESSAGE_TIME_LIMIT")))]);';
[, $out] = runCliTool($php, $root, $db, ['-r', $limitProbe], ['MAIL_MESSAGE_TIME_LIMIT' => '120', 'OUTBOX_TIME_BUDGET' => '30', 'CRON_TIME_BUDGET' => '40']);
[$effectiveLimit, $limitWarnings] = json_decode($out, true) ?? [0, []];
[, $out] = runCliTool($php, $root, $db, ['-r', $limitProbe], ['MAIL_MESSAGE_TIME_LIMIT' => '20']);
$defaultLimit = json_decode($out, true) ?? [0, ['?']];
check('The time limit for one message is kept 5 s below both run budgets (120 becomes 25), and the configuration check says so', $effectiveLimit === 25
    && count($limitWarnings) === 1 && str_contains($limitWarnings[0], 'from 120 to 25') && $defaultLimit === [20, []], trim($out) . ' ' . json_encode([$effectiveLimit, $limitWarnings]));

// A server that takes the message but never confirms it: delivery is uncertain, so the row is
// retried, with the same Message-ID (receivers can drop the repeat). Exactly-once delivery is not promised.
$fixture = $smtpFixture('hang-after-data', 30);
$ids = $queueMail(1, 'unconfirmed');
[$code, $result, $elapsed] = $runOutbox($smtpEnv($fixture, ['MAIL_MESSAGE_TIME_LIMIT' => '6']));
$firstLog = $stopFixture($fixture);
$rows = $outboxRows($ids);
check('A message the server never confirms is kept for a retry (the server did receive its text)', ($result['outbox']['retry'] ?? 0) === 1 && $rows[0]['status'] === 'pending'
    && count($messageIds($firstLog)) === 1 && $elapsed < 8.5, round($elapsed, 1) . ' s ' . trim($firstLog));
$pdo->exec('UPDATE email_outbox SET next_attempt_at = UTC_TIMESTAMP() - INTERVAL 1 SECOND WHERE id = ' . $ids[0]);
$fixture = $smtpFixture('ok', 20);
[$code, $result] = $runOutbox($smtpEnv($fixture));
$secondLog = $stopFixture($fixture);
$rows = $outboxRows($ids);
check('The retry is sent with the same Message-ID as the unconfirmed attempt', ($result['outbox']['sent'] ?? 0) === 1 && $rows[0]['status'] === 'sent' && (int) $rows[0]['attempts'] === 2
    && $messageIds($secondLog) === $messageIds($firstLog), json_encode([$messageIds($firstLog), $messageIds($secondLog)]));

// An interrupted run (the hosting stops it, or the process is killed mid-message): the row stays
// claimed, so no other run sends it at the same time; after the claim expires it is retried.
$fixture = $smtpFixture('hang-after-data', 40);
$ids = $queueMail(1, 'interrupted');
$background = proc_open([$php, 'cli/notifications.php', 'outbox', '--json'], [0 => ['pipe', 'r'], 1 => ['file', 'NUL', 'w'], 2 => ['file', 'NUL', 'w']], $pipes, $root,
    $rc2CliEnv($smtpEnv($fixture, ['MAIL_MESSAGE_TIME_LIMIT' => '30', 'SMTP_TIMEOUT' => '30'])));
fclose($pipes[0]);
$until = microtime(true) + 15;
while (microtime(true) < $until && $messageIds((string) @file_get_contents($fixture['log'])) === []) {
    usleep(100000);
}
$status = proc_get_status($background);
if (PHP_OS_FAMILY === 'Windows' && !empty($status['pid'])) {
    exec('taskkill /F /T /PID ' . (int) $status['pid'] . ' >NUL 2>&1');
}
proc_terminate($background);
proc_close($background);
$interruptedLog = $stopFixture($fixture);
$rows = $outboxRows($ids);
check('A run killed while sending leaves the row claimed (sending, claim still valid)', count($messageIds($interruptedLog)) === 1 && $rows[0]['status'] === 'sending' && (int) $rows[0]['claimed'] === 1, json_encode($rows) . ' ' . trim($interruptedLog));
$fixture = $smtpFixture('ok', 20);
[$code, $result] = $runOutbox($smtpEnv($fixture));
$pdo->exec('UPDATE email_outbox SET locked_until = UTC_TIMESTAMP() - INTERVAL 1 SECOND WHERE id = ' . $ids[0]);
[$code2, $result2] = $runOutbox($smtpEnv($fixture));
$recoveredLog = $stopFixture($fixture);
$rows = $outboxRows($ids);
check('While the claim lasts no other run sends it; after it expires the message is retried once, with the same Message-ID', ($result['outbox']['due'] ?? -1) === 0
    && ($result2['outbox']['sent'] ?? 0) === 1 && $rows[0]['status'] === 'sent' && (int) $rows[0]['attempts'] === 2 && $messageIds($recoveredLog) === $messageIds($interruptedLog),
    json_encode([$result['outbox'] ?? null, $result2['outbox'] ?? null, $rows]));
$uniqueKey = (int) $pdo->query("SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'email_outbox' AND column_name = 'event_key' AND non_unique = 0")->fetchColumn();
$duplicate = $pdo->prepare("INSERT IGNORE INTO email_outbox (event_key, recipient_email, template, language, subject, status, next_attempt_at, created_at)
    SELECT event_key, recipient_email, template, language, subject, 'pending', UTC_TIMESTAMP(), UTC_TIMESTAMP() FROM email_outbox WHERE id = :id");
$duplicate->execute(['id' => $ids[0]]);
check('An email event is queued once: the outbox event key is unique, a repeat is ignored', $uniqueKey === 1 && $duplicate->rowCount() === 0, $uniqueKey . ' ' . $duplicate->rowCount());

// ===========================================================================
section('RC2 - production email settings (LXI SMTP, ticket #640)');
$lxi = ['APP_ENV' => 'production', 'APP_PUBLIC_URL' => 'https://dammaanad.lxi.be', 'MAIL_TRANSPORT' => 'smtp', 'SMTP_HOST' => 'mail.lxi.be', 'SMTP_PORT' => '587',
    'SMTP_ENCRYPTION' => 'starttls', 'SMTP_USERNAME' => 'noreply@dammaanad.lxi.be', 'MAIL_FROM_ADDRESS' => 'noreply@dammaanad.lxi.be', 'SMTP_PASSWORD' => 'Synthetic-' . bin2hex(random_bytes(6))];
$mailErrors = static function (array $env) use ($php, $root, $db): array {
    [, $out] = runCliTool($php, $root, $db, ['cli/check_config.php', '--json'], $env);
    $report = json_decode($out, true) ?? [];
    return [array_values(array_filter($report['errors'] ?? [], static fn (string $e): bool => str_starts_with($e, 'Email:'))), $out];
};
[$errors, $out] = $mailErrors($lxi);
check('The confirmed LXI settings (mail.lxi.be, 587, STARTTLS, login = sender mailbox) pass the configuration check', $errors === [] && !str_contains($out, $lxi['SMTP_PASSWORD']), json_encode($errors));
[$errors] = $mailErrors(['MAIL_FROM_ADDRESS' => 'shop@dammaanad.lxi.be'] + $lxi);
check('Production refuses a sender that is not the authenticated mailbox', count($errors) === 1 && str_contains($errors[0], 'MAIL_FROM_ADDRESS must be the mailbox'), json_encode($errors));
[$errors] = $mailErrors(['SMTP_PASSWORD' => ''] + $lxi);
check('Production refuses SMTP without authentication', count($errors) === 1 && str_contains($errors[0], 'SMTP_USERNAME and SMTP_PASSWORD'), json_encode($errors));
[$errors] = $mailErrors(['SMTP_PASSWORD' => 'CHANGE-ME'] + $lxi);
check('Production refuses the CHANGE-ME placeholder of the settings template', count($errors) === 1 && str_contains($errors[0], 'CHANGE-ME'), json_encode($errors));
[$errors] = $mailErrors(['SMTP_ENCRYPTION' => 'none'] + $lxi);
[$errors2] = $mailErrors(['MAIL_TRANSPORT' => 'capture'] + $lxi);
check('Production refuses unencrypted SMTP and the development transports (no silent mock email)', count($errors) === 1 && str_contains($errors[0], 'starttls or smtps')
    && count($errors2) === 1 && str_contains($errors2[0], 'MAIL_TRANSPORT=smtp'), json_encode([$errors, $errors2]));

// ===========================================================================
section('RC2 - scheduled task dispatcher (cli/cron.php)');
$cronEnv = ['MAIL_TRANSPORT' => 'capture', 'MAIL_CAPTURE_DIR' => $mailDir, 'CLI_STATE_DIR' => $rc2StateDir];
$runCron = static function (array $arguments, array $env = []) use ($php, $root, $db, $cronEnv): array {
    $started = microtime(true);
    [$code, $out, $err] = runCliTool($php, $root, $db, array_merge(['cli/cron.php'], $arguments), $env + $cronEnv);
    return [$code, json_decode($out, true) ?? [], microtime(true) - $started, $out . $err];
};
$stepStates = static fn (array $report): string => implode(',', array_map(static fn (string $name): string => $name . ':' . ($report['steps'][$name]['status'] ?? '?'), ['orders', 'reminders', 'maintenance', 'outbox']));
$snapshot = static fn (): string => implode('|', array_map(static fn (string $sql): string => (string) $pdo->query($sql)->fetchColumn(), [
    "SELECT COUNT(*) FROM orders WHERE status = 'cancelled'",
    "SELECT GROUP_CONCAT(status, ':', attempts ORDER BY id) FROM email_outbox",
    'SELECT COUNT(*) FROM notifications',
    'SELECT COUNT(*) FROM warranty_reminders',
]));
// An unpaid online order whose reservation ran out, for the orders step.
$expiring = (int) $pdo->query("SELECT id FROM orders WHERE channel = 'online' AND payment_status = 'unpaid' AND status IN ('pending', 'confirmed') AND reserved_until IS NOT NULL ORDER BY id DESC LIMIT 1")->fetchColumn();
if ($expiring > 0) {
    $pdo->exec('UPDATE orders SET reserved_until = UTC_TIMESTAMP() - INTERVAL 1 MINUTE WHERE id = ' . $expiring);
}
$ids = $queueMail(2, 'cron');
$before = $snapshot();
[$code, $report, , $raw] = $runCron(['--dry-run', '--json', '--test-now=' . gmdate('Y-m-d') . 'T05:00']);
check('cron.php --dry-run reports every step and changes nothing (exit 0, no state file)', $code === 0 && $stepStates($report) === 'orders:dry_run,reminders:dry_run,maintenance:dry_run,outbox:dry_run'
    && $snapshot() === $before && !is_file($rc2StateDir . DIRECTORY_SEPARATOR . 'dammaanad-cron-state.json') && ($report['steps']['outbox']['due'] ?? 0) >= 2, $code . ' ' . $stepStates($report) . ' ' . substr($raw, 0, 300));
[$code, $report, , $raw] = $runCron(['--json', '--test-now=' . gmdate('Y-m-d') . 'T05:00']);
$rows = $outboxRows($ids);
check('At 08:00 in Somalia one run expires reservations, sends reminders, cleans up and sends queued email (exit 0)', $code === 0
    && $stepStates($report) === 'orders:done,reminders:done,maintenance:done,outbox:done' && count(array_filter($rows, static fn (array $r): bool => $r['status'] === 'sent')) === 2
    && ($expiring === 0 || $pdo->query('SELECT status FROM orders WHERE id = ' . $expiring)->fetchColumn() === 'cancelled'), $code . ' ' . $stepStates($report) . ' ' . substr($raw, 0, 400));
check('The run reports counts only: no email address or message text', !preg_match('/[^\s"@]+@[^\s"@]+\.[a-z]{2,}/i', $raw) && !str_contains($raw, 'Synthetic test message'), substr($raw, 0, 300));
[$code, $report] = $runCron(['--json', '--test-now=' . gmdate('Y-m-d') . 'T05:05']);
check('Later runs on the same business date do not repeat the daily steps', $code === 0 && $stepStates($report) === 'orders:done,reminders:already_done,maintenance:already_done,outbox:done', $stepStates($report));
$nextDay = gmdate('Y-m-d', time() + 86400);
[$code, $report] = $runCron(['--json', '--test-now=' . $nextDay . 'T01:00']);
check('Business dates follow Africa/Mogadishu: at 04:00 there the next day the clean-up runs and reminders wait for 07:00', $code === 0
    && ($report['businessDate'] ?? '') === $nextDay && ($report['steps']['reminders']['status'] ?? '') === 'not_due' && ($report['steps']['maintenance']['status'] ?? '') === 'done', json_encode([$report['businessDate'] ?? null, $stepStates($report)]));
$held = fopen($rc2StateDir . DIRECTORY_SEPARATOR . 'dammaanad-cron.lock', 'c');
flock($held, LOCK_EX);
[$code, , , $raw] = $runCron(['--json']);
flock($held, LOCK_UN);
fclose($held);
check('A run that starts while another is still busy exits at once with code 3 (no overlap)', $code === 3 && str_contains($raw, 'still in progress'), $code . ' ' . trim($raw));
$held = fopen($rc2StateDir . DIRECTORY_SEPARATOR . 'dammaanad-notifications.lock', 'c');
flock($held, LOCK_EX);
[$code, $report] = $runCron(['--json', '--test-now=' . $nextDay . 'T05:00']);
flock($held, LOCK_UN);
fclose($held);
check('Steps whose own command is running by hand are skipped as busy (exit 0)', $code === 0 && ($report['steps']['reminders']['status'] ?? '') === 'busy' && ($report['steps']['outbox']['status'] ?? '') === 'busy'
    && ($report['steps']['orders']['status'] ?? '') === 'done', $code . ' ' . $stepStates($report));
[$code, $report] = $runCron(['--json'], ['MAIL_TRANSPORT' => 'smtp', 'SMTP_HOST' => '']);
check('Email that is not configured makes the run exit 1, while the other steps still run', $code === 1 && ($report['steps']['outbox']['status'] ?? '') === 'not_configured' && ($report['steps']['orders']['status'] ?? '') === 'done', $code . ' ' . $stepStates($report));
$fixture = $smtpFixture('slow', 40, 300);
$ids = $queueMail(6, 'cron-budget');
[$code, $report, $elapsed] = $runCron(['--json'], $smtpEnv($fixture, ['MAIL_MESSAGE_TIME_LIMIT' => '5', 'CRON_TIME_BUDGET' => '10']));
$stopFixture($fixture);
check('The dispatcher keeps to CRON_TIME_BUDGET: it stops starting emails in time and exits 0 (the rest is sent next run)', $code === 0 && ($report['steps']['outbox']['status'] ?? '') === 'time_budget'
    && ($report['steps']['outbox']['waiting'] ?? 0) >= 1 && $elapsed < 12.5, round($elapsed, 1) . ' s ' . json_encode($report['steps']['outbox'] ?? null));
$pdo->exec("UPDATE email_outbox SET status = 'cancelled' WHERE id IN (" . implode(',', $ids) . ") AND status IN ('pending', 'sending')");
[$code, , , $raw] = $runCron(['--test-now=2026-12-25T05:00'], ['APP_ENV' => 'production', 'APP_PUBLIC_URL' => 'https://shop.example.test']);
check('--test-now is refused in production (exit 2)', $code === 2 && str_contains($raw, 'test mode'), $code . ' ' . trim($raw));
[$code, , , $raw] = $runCron(['--unknown-option']);
check('An unknown option is a usage error (exit 2)', $code === 2 && str_contains($raw, 'Usage'), $code . ' ' . trim($raw));
$rc2RemoveStateDir();

// ===========================================================================
section('RC2 - security corrections');
// Login CSRF: a cross-site form can send text/plain whose body happens to be valid JSON.
$loginsBefore = (int) $pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action = 'auth.login'")->fetchColumn();
[$s, $b] = $rawPost('/auth/session', (string) json_encode(['email' => $accounts['customer']['email'], 'password' => $accounts['customer']['password'], 'x' => '=']), 'text/plain');
check('Sign-in accepts JSON only: a cross-site text/plain form cannot sign a visitor in to an account (415)', $s === 415 && code($b) === 'UNSUPPORTED_MEDIA_TYPE'
    && (int) $pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action = 'auth.login'")->fetchColumn() === $loginsBefore, (string) $s);

// An administrator's change of a sign-in email must be confirmed by the new address.
$target = $accounts['customer'];
$original = $pdo->query('SELECT email, email_verified_at FROM users WHERE id = ' . (int) $target['id'])->fetch();
$pdo->exec('UPDATE users SET email_verified_at = UTC_TIMESTAMP() WHERE id = ' . (int) $target['id']);
$pdo->prepare('INSERT INTO email_verification_tokens (user_id, token_hash, created_at, expires_at) VALUES (:u, :h, UTC_TIMESTAMP(), UTC_TIMESTAMP() + INTERVAL 1 DAY)')
    ->execute(['u' => (int) $target['id'], 'h' => hash('sha256', 'rc2-' . bin2hex(random_bytes(8)))]);
[$s, $b] = $admin->request('PATCH', '/users/' . (int) $target['id'], ['email' => 'rc2.changed.' . bin2hex(random_bytes(3)) . '@example.test']);
$verifiedAfter = $pdo->query('SELECT email_verified_at FROM users WHERE id = ' . (int) $target['id'])->fetchColumn();
$openLinks = (int) $pdo->query('SELECT COUNT(*) FROM email_verification_tokens WHERE user_id = ' . (int) $target['id'] . ' AND used_at IS NULL AND invalidated_at IS NULL')->fetchColumn();
check('When an administrator changes a sign-in email, the address counts as unconfirmed again and open confirmation links stop working', $s === 200 && $verifiedAfter === null && $openLinks === 0, $s . ' ' . var_export($verifiedAfter, true) . ' ' . $openLinks);
$admin->request('PATCH', '/users/' . (int) $target['id'], ['email' => $original['email']]);
$pdo->prepare('UPDATE users SET email_verified_at = :v WHERE id = :id')->execute(['v' => $original['email_verified_at'], 'id' => (int) $target['id']]);
