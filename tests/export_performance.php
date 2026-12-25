<?php
declare(strict_types=1);

// Command-line only: never runs through a web server.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/*
 * CSV export measurements (Phase 5D). Builds the schema in the disposable test
 * database, adds synthetic warranties up to each target size (0, 1, 5,000,
 * 5,001, 10,000, 50,000 by default), downloads the manager's "active" export
 * through a local PHP server and records what actually happened:
 *
 *   - wall time to the first byte and to the end (measured by curl),
 *   - the API's own peak memory and duration (its test-only log line),
 *   - file size, data rows, and integrity checks (BOM, header, every row once,
 *     newest first, row count equal to the X-Export-Row-Count header).
 *
 * It also stops one large download early and checks that the server notices
 * and keeps answering. All data is synthetic; the tables are dropped at the end.
 *
 *   php tests/export_performance.php [results-folder] [--sizes=0,1,5000]
 *
 * Results: export-performance.json and export-performance.md in the folder
 * (default: the system temporary folder). Numbers depend on the machine; the
 * script reports them, it does not judge them against fixed limits except the
 * integrity checks, which must all pass.
 */

require __DIR__ . '/support.php';

$outDir = sys_get_temp_dir();
$sizes = [0, 1, 5000, 5001, 10000, 50000];
foreach (array_slice($argv, 1) as $argument) {
    if (str_starts_with($argument, '--sizes=')) {
        $sizes = array_map('intval', explode(',', substr($argument, 8)));
    } else {
        $outDir = $argument;
    }
}
if (!is_dir($outDir)) {
    fwrite(STDERR, "Results folder not found: {$outDir}\n");
    exit(2);
}
sort($sizes);

$pdo = pdoTest($db);
$port = (int) (getenv('TEST_API_PORT') ?: random_int(19000, 19999));
$base = 'http://127.0.0.1:' . $port . '/lab3/api/v1';
dropSchemaTables($pdo);
runSqlScript((string) file_get_contents($root . '/database/database.sql'), $db, $mysqlCli);
[$server, $serverLog] = startServer($php, $root, $db, $port, ['MAIL_TRANSPORT' => 'capture', 'MAIL_CAPTURE_DIR' => sys_get_temp_dir()]);
$work = [];
register_shutdown_function(static function () use (&$server, &$serverLog, $pdo, &$work): void {
    stopServer($server);
    dropSchemaTables($pdo);
    foreach ($work as $file) {
        @unlink($file);
    }
    @unlink($serverLog);
});

// Synthetic accounts and catalogue -----------------------------------------
$pdo->exec("INSERT INTO roles (id, name, description) VALUES (1, 'administrator', 'Administration'), (2, 'manager', 'Management'), (3, 'staff', 'Operations'), (4, 'customer', 'Customer access')");
$password = newPassword();
$email = 'perf.manager.' . bin2hex(random_bytes(3)) . '@integration.example.test';
$pdo->prepare('INSERT INTO users (role_id, full_name, email, password_hash) VALUES (2, :name, :email, :hash)')
    ->execute(['name' => 'Performance Manager', 'email' => $email, 'hash' => password_hash($password, PASSWORD_DEFAULT)]);
$managerId = (int) $pdo->lastInsertId();
$pdo->exec("INSERT INTO products (sku, brand, model, category) VALUES ('PERF-PHONE', 'Synthetic', 'Model P1', 'Phones'), ('PERF-TAB', 'Synthetic', 'Tablet T2', 'Tablets, large')");
$productIds = array_map('intval', $pdo->query('SELECT id FROM products ORDER BY id')->fetchAll(PDO::FETCH_COLUMN));

/** Adds synthetic warranties (each with its own customer and unit) until $target exist. */
$topUp = function (int $target) use ($pdo, $managerId, $productIds): float {
    $started = microtime(true);
    $have = (int) $pdo->query('SELECT COUNT(*) FROM warranties')->fetchColumn();
    $names = ['Cabdi Xasan', 'Faadumo Cali, Hargeysa', 'Maxamed "Dheere" Nuur', 'Hodan Axmed – Muqdisho', '=Synthetic Formula Test'];
    while ($have < $target) {
        $batch = min(1000, $target - $have);
        $pdo->beginTransaction();
        $customers = [];
        $items = [];
        for ($i = 0; $i < $batch; $i++) {
            $n = $have + $i + 1;
            $customers[] = $pdo->quote($names[$n % count($names)] . ' ' . $n);
            $items[] = '(' . $productIds[$n % 2] . ', ' . $pdo->quote('PERF-' . str_pad((string) $n, 7, '0', STR_PAD_LEFT)) . ')';
        }
        $pdo->exec('INSERT INTO customers (full_name) VALUES (' . implode('), (', $customers) . ')');
        $firstCustomer = (int) $pdo->lastInsertId();
        $pdo->exec('INSERT INTO product_items (product_id, serial_number) VALUES ' . implode(', ', $items));
        $firstItem = (int) $pdo->lastInsertId();
        $rows = [];
        for ($i = 0; $i < $batch; $i++) {
            $n = $have + $i + 1;
            $start = (new DateTimeImmutable('2026-01-01'))->modify('+' . ($n % 300) . ' days')->format('Y-m-d');
            $rows[] = sprintf("(%d, %d, %d, '%s', '%s', 1826, '%s', '%s')", $firstCustomer + $i, $firstItem + $i, $managerId, $start, $start, (new DateTimeImmutable($start))->modify('+1825 days')->format('Y-m-d'), hash('sha256', 'perf-' . $n . '-' . random_int(0, PHP_INT_MAX)));
        }
        $pdo->exec('INSERT INTO warranties (customer_id, product_item_id, registered_by, purchase_date, coverage_start, coverage_duration_days, expires_on, qr_token_hash) VALUES ' . implode(', ', $rows));
        $pdo->commit();
        $have += $batch;
    }
    return microtime(true) - $started;
};

// Sign in once ---------------------------------------------------------------
$cookieJar = tempnam(sys_get_temp_dir(), 'dmdperf');
$work[] = $cookieJar;
$curl = curl_init($base . '/auth/session');
curl_setopt_array($curl, [
    CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $cookieJar, CURLOPT_COOKIEFILE => $cookieJar,
    CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json'],
    CURLOPT_POSTFIELDS => json_encode(['email' => $email, 'password' => $password]),
]);
curl_exec($curl);
$signIn = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
// The cookie jar is written when the handle is destroyed (curl_close is a no-op in PHP 8).
unset($curl);
if ($signIn !== 200) {
    fwrite(STDERR, "Sign-in failed ({$signIn}).\n");
    exit(1);
}

/** Streams one export to a file; returns curl's measurements and the response headers. */
$download = function (string $query, ?int $stopAfterBytes = null) use ($base, $cookieJar, &$work): array {
    $file = tempnam(sys_get_temp_dir(), 'dmdcsv');
    $work[] = $file;
    $handle = fopen($file, 'wb');
    $headers = [];
    $curl = curl_init($base . '/reports/warranties/export?' . $query);
    curl_setopt_array($curl, [
        CURLOPT_FILE => $handle, CURLOPT_COOKIEFILE => $cookieJar, CURLOPT_TIMEOUT => 600,
        CURLOPT_HTTPHEADER => ['Accept: text/csv'],
        CURLOPT_HEADERFUNCTION => static function ($c, string $line) use (&$headers): int {
            $parts = explode(':', $line, 2);
            if (count($parts) === 2) {
                $headers[strtolower(trim($parts[0]))] = trim($parts[1]);
            }
            return strlen($line);
        },
    ]);
    if ($stopAfterBytes !== null) {
        curl_setopt($curl, CURLOPT_NOPROGRESS, false);
        curl_setopt($curl, CURLOPT_PROGRESSFUNCTION, static fn ($c, $dlTotal, $dlNow): int => $dlNow > $stopAfterBytes ? 1 : 0);
    }
    curl_exec($curl);
    $result = [
        'status' => curl_getinfo($curl, CURLINFO_RESPONSE_CODE),
        'firstByteSeconds' => round((float) curl_getinfo($curl, CURLINFO_STARTTRANSFER_TIME), 3),
        'totalSeconds' => round((float) curl_getinfo($curl, CURLINFO_TOTAL_TIME), 3),
        'bytes' => (int) curl_getinfo($curl, CURLINFO_SIZE_DOWNLOAD),
        'curlError' => curl_errno($curl),
        'headers' => $headers,
        'file' => $file,
    ];
    curl_close($curl);
    fclose($handle);
    return $result;
};

/** Reads the file row by row (bounded memory) and checks its integrity. */
$inspect = function (string $file, int $expectedRows): array {
    $handle = fopen($file, 'rb');
    $bom = fread($handle, 3) === "\u{FEFF}";
    $header = fgetcsv($handle, 0, ',', '"', '');
    $rows = 0;
    $previous = PHP_INT_MAX;
    $ordered = true;
    $seen = [];
    $incomplete = false;
    while (($row = fgetcsv($handle, 0, ',', '"', '')) !== false) {
        if ($row === [null]) {
            continue;
        }
        if (str_starts_with((string) $row[0], '# EXPORT INCOMPLETE')) {
            $incomplete = true;
            continue;
        }
        $rows++;
        $id = (int) substr((string) $row[0], 2);
        $ordered = $ordered && $id < $previous;
        $previous = $id;
        $seen[$id] = true;
    }
    fclose($handle);
    return [
        'bom' => $bom,
        'headerOk' => is_array($header) && ($header[0] ?? '') === 'Warranty' && count($header) === 12,
        'rowsReadBack' => $rows,
        'uniqueRows' => count($seen),
        'newestFirst' => $ordered,
        'incompleteMarker' => $incomplete,
        'ok' => $bom && is_array($header) && $rows === $expectedRows && count($seen) === $expectedRows && $ordered && !$incomplete,
    ];
};

/** The API's own measurement line for the latest export (test environment only). */
$measured = 0;
$serverMeasure = function (float $waitSeconds = 2.0) use (&$serverLog, &$measured): array {
    // Only a line written by this download counts (never an earlier one). An
    // interrupted export logs once the server notices, which can take a while.
    $deadline = microtime(true) + $waitSeconds;
    do {
        usleep(200000);
        preg_match_all('/\[Dammaanad export\] category=(\S+) rows=(\d+) of (\d+) chunks=(\d+) peak_memory_bytes=(\d+) seconds=([\d.]+) aborted=(\d) query_seconds=([\d.]+)/', (string) file_get_contents($serverLog), $m, PREG_SET_ORDER);
    } while (count($m) <= $measured && microtime(true) < $deadline);
    if (count($m) <= $measured) {
        return [];
    }
    $measured = count($m);
    $last = end($m);
    return $last ? ['rowsWritten' => (int) $last[2], 'rowsMatching' => (int) $last[3], 'chunks' => (int) $last[4], 'peakMemoryBytes' => (int) $last[5], 'serverSeconds' => (float) $last[6], 'aborted' => $last[7] === '1', 'queryCount' => (int) $last[4], 'querySeconds' => (float) $last[8]] : [];
};

// Measurements --------------------------------------------------------------
$results = [];
$failures = 0;
echo "CSV export measurements (machine: " . php_uname('s') . ' ' . php_uname('r') . ", PHP " . PHP_VERSION . ")\n";
foreach ($sizes as $size) {
    $insertSeconds = $topUp($size);
    foreach ([1, 2] as $run) {
        $d = $download('category=active');
        $check = $inspect($d['file'], $size);
        $measure = $serverMeasure();
        $headerCount = (int) ($d['headers']['x-export-row-count'] ?? -1);
        $ok = $d['status'] === 200 && $check['ok'] && $headerCount === $size && ($measure['rowsWritten'] ?? -1) === $size;
        $failures += $ok ? 0 : 1;
        $results[] = [
            'rows' => $size, 'run' => $run, 'ok' => $ok, 'status' => $d['status'],
            'firstByteSeconds' => $d['firstByteSeconds'], 'totalSeconds' => $d['totalSeconds'], 'bytes' => $d['bytes'],
            'headerRowCount' => $headerCount, 'syntheticInsertSeconds' => $run === 1 ? round($insertSeconds, 2) : null,
        ] + $check + $measure;
        printf(
            "  %s  %6d rows  run %d: %6.3f s total (first byte %.3f s, database %.3f s), %9s bytes, server peak %5.1f MB, %d rows read back%s\n",
            $ok ? 'PASS' : 'FAIL', $size, $run, $d['totalSeconds'], $d['firstByteSeconds'], $measure['querySeconds'] ?? -1, number_format($d['bytes']),
            ($measure['peakMemoryBytes'] ?? 0) / 1048576, $check['rowsReadBack'], $ok ? '' : ' ' . json_encode($check + $measure)
        );
        @unlink($d['file']);
    }
}

// Interrupted download: the client stops after ~256 KB of a large export.
$largest = max($sizes);
$interrupted = null;
if ($largest >= 5000) {
    $d = $download('category=active', 256 * 1024);
    $measure = $serverMeasure(60.0);
    $curl = curl_init($base . '/health');
    curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
    curl_exec($curl);
    $health = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    curl_close($curl);
    // PHP's built-in server notices a closed connection only when a write fails,
    // so "aborted" may be reported a chunk or more after the client stopped.
    $ok = $d['curlError'] !== 0 && $health === 200 && ($measure['aborted'] ?? false) === true && ($measure['rowsWritten'] ?? $largest) < $largest;
    $failures += $ok ? 0 : 1;
    $interrupted = ['clientStoppedAfterBytes' => $d['bytes'], 'serverRowsWritten' => $measure['rowsWritten'] ?? null, 'serverAborted' => $measure['aborted'] ?? null, 'healthAfter' => $health, 'ok' => $ok];
    printf("  %s  interrupted download: client stopped at %s bytes; server wrote %s of %s rows (aborted flag %s); API healthy afterwards: %s\n", $ok ? 'PASS' : 'FAIL', number_format($d['bytes']), $measure['rowsWritten'] ?? '?', $measure['rowsMatching'] ?? '?', json_encode($measure['aborted'] ?? null), $health === 200 ? 'yes' : 'no');
    @unlink($d['file']);
}

$report = [
    'generatedAtUtc' => gmdate('Y-m-d\TH:i:s\Z'),
    'environment' => ['os' => php_uname('s') . ' ' . php_uname('r'), 'php' => PHP_VERSION, 'server' => 'PHP built-in development server (single process)', 'database' => 'MariaDB/MySQL test database on 127.0.0.1', 'chunkRows' => 1000],
    'results' => $results,
    'interrupted' => $interrupted,
    'failures' => $failures,
];
file_put_contents($outDir . DIRECTORY_SEPARATOR . 'export-performance.json', json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
$md = "# CSV export measurements\n\nGenerated " . $report['generatedAtUtc'] . " by `php tests/export_performance.php` on " . $report['environment']['os'] . ", PHP " . PHP_VERSION . ", PHP built-in server, local MariaDB test database. Synthetic data only.\n\n";
$md .= "| Rows | Run | Result | Total time (s) | First byte (s) | File size | Server peak memory | Server time (s) | Database time (s) | Rows read back |\n|---:|---:|---|---:|---:|---:|---:|---:|---:|---:|\n";
foreach ($results as $r) {
    $md .= sprintf("| %s | %d | %s | %.3f | %.3f | %s KB | %.1f MB | %s | %s | %s |\n", number_format($r['rows']), $r['run'], $r['ok'] ? 'pass' : 'FAIL', $r['totalSeconds'], $r['firstByteSeconds'], number_format($r['bytes'] / 1024, 1), ($r['peakMemoryBytes'] ?? 0) / 1048576, isset($r['serverSeconds']) ? number_format($r['serverSeconds'], 3) : '-', isset($r['querySeconds']) ? number_format($r['querySeconds'], 3) : '-', number_format($r['rowsReadBack']));
}
if ($interrupted !== null) {
    $md .= "\nInterrupted download: the client stopped after " . number_format($interrupted['clientStoppedAfterBytes']) . " bytes; the server wrote " . ($interrupted['serverRowsWritten'] ?? '?') . " rows before stopping (aborted flag: " . json_encode($interrupted['serverAborted']) . "); the API answered /health with " . $interrupted['healthAfter'] . " afterwards.\n";
}
file_put_contents($outDir . DIRECTORY_SEPARATOR . 'export-performance.md', $md);
echo "\nResults written to export-performance.json and export-performance.md in the results folder.\n";
echo $failures === 0 ? "Export measurement result: all integrity checks passed\n" : "Export measurement result: {$failures} failed\n";
exit($failures === 0 ? 0 : 1);
