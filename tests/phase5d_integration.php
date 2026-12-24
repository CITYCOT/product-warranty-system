<?php
declare(strict_types=1);

// Command-line only: never runs through a web server.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/*
 * Phase 5D sections of tests/api_integration.php (included from it after the
 * Phase 5C file, in the same scope, so its helpers are available:
 * $restartServer, $makeUser, $newItem, $insertWarranty, $types, the role
 * clients and $p5Logs).
 *
 * Covers: who is told about a replacement decision, the report list fields
 * and stable order, the streaming CSV export (roles, filters, encoding,
 * escaping, formula injection, row counts), HTTPS readiness (production
 * configuration checks, the session cookie's Secure flag, trusted proxies,
 * QR links from APP_PUBLIC_URL) and the security headers.
 */

if (!isset($pdo, $base, $accounts, $restartServer, $makeUser, $insertWarranty)) {
    fwrite(STDERR, "Run tests/api_integration.php; this file is part of it.\n");
    exit(1);
}
$p5dLogStart = count($p5Logs);
$today = (new DateTimeImmutable('now', new DateTimeZone('Africa/Mogadishu')))->format('Y-m-d');
$shift = static fn (int $days): string => (new DateTimeImmutable($today))->modify(($days >= 0 ? '+' : '') . $days . ' days')->format('Y-m-d');
/** CSV text (without BOM) to rows. */
$parseCsv = static function (string $text): array {
    $handle = fopen('php://memory', 'r+');
    fwrite($handle, $text);
    rewind($handle);
    $rows = [];
    while (($row = fgetcsv($handle, 0, ',', '"', '')) !== false) {
        $rows[] = $row;
    }
    fclose($handle);
    return $rows;
};
/** Every row of a report category through the paginated list (limit per page). */
$listAll = function (Client $client, string $query, int $limit = 100): array {
    $rows = [];
    for ($page = 1; $page < 1000; $page++) {
        [$s, $b] = $client->request('GET', '/reports/warranties?' . $query . '&page=' . $page . '&limit=' . $limit);
        if ($s !== 200) {
            return ['error' => $s];
        }
        $rows = array_merge($rows, d($b));
        if (count(d($b)) < $limit) {
            break;
        }
    }
    return $rows;
};
$staffRoleId = (int) $pdo->query("SELECT id FROM roles WHERE name = 'staff'")->fetchColumn();
$newCustomer = function (string $name) use ($pdo): int {
    $pdo->prepare('INSERT INTO customers (full_name, phone, email) VALUES (:name, :phone, :email)')
        ->execute(['name' => $name, 'phone' => '+25261' . random_int(1000000, 9999999), 'email' => 'p5d.' . bin2hex(random_bytes(4)) . '@contact.example.test']);
    return (int) $pdo->lastInsertId();
};

// ===========================================================================
section('Replacement decisions go to the staff member who asked (Phase 5D)');
$requester = $makeUser($staffRoleId, 'Phase 5D Requesting Staff');
$requesterClient = new Client($base);
$requesterClient->login($requester['email'], $requester['password']);
$replacementFor = function (Client $by) use ($insertWarranty, $accounts, $newItem, $shift, $customer, $manager): int {
    $warranty = $insertWarranty($accounts['customer']['customerId'], $newItem(), $shift(-20), $shift(300));
    [, $b] = $customer->request('POST', '/warranties/' . $warranty . '/claims', ['description' => 'Phase 5D: screen goes black after a minute.']);
    $claim = (int) (d($b)['id'] ?? 0);
    $manager->request('POST', '/claims/' . $claim . '/decision', ['decision' => 'approved']);
    [, $b] = $by->request('POST', '/claims/' . $claim . '/replacements', []);
    return (int) (d($b)['id'] ?? 0);
};
$noticesAbout = function (Client $client, int $replacementId): array {
    [, $b] = $client->request('GET', '/notifications?limit=100');
    return array_values(array_filter(d($b) ?? [], static fn (array $n): bool => $n['type'] === 'replacement.decided' && (int) $n['entityId'] === $replacementId));
};
$asked = $replacementFor($requesterClient);
[$s] = $manager->request('POST', '/replacements/' . $asked . '/decision', ['decision' => 'approved']);
check('The requesting staff member is told about the decision', $s === 200 && count($noticesAbout($requesterClient, $asked)) === 1, (string) $s);
check('Other staff are not told about a decision on someone else\'s request', $noticesAbout($staff, $asked) === []);
$customerNotice = array_values(array_filter(d($customer->request('GET', '/notifications?limit=100')[1]) ?? [], static fn (array $n): bool => $n['type'] === 'replacement.decided' && (int) $n['entityId'] === $asked));
check('The customer is still told about the decision', count($customerNotice) === 1);
$leaver = $makeUser($staffRoleId, 'Phase 5D Leaving Staff');
$leaverClient = new Client($base);
$leaverClient->login($leaver['email'], $leaver['password']);
$orphan = $replacementFor($leaverClient);
$pdo->prepare('UPDATE users SET is_active = 0 WHERE id = :id')->execute(['id' => $leaver['id']]);
[$s] = $manager->request('POST', '/replacements/' . $orphan . '/decision', ['decision' => 'rejected', 'reason' => 'Phase 5D: repair is possible.']);
$staffGot = count($noticesAbout($staff, $orphan));
$requesterGot = count($noticesAbout($requesterClient, $orphan));
$leaverStored = (int) $pdo->query("SELECT COUNT(*) FROM notifications WHERE type = 'replacement.decided' AND entity_id = " . $orphan . ' AND user_id = ' . $leaver['id'])->fetchColumn();
check('When the requester is no longer active staff, every active staff member is told instead', $s === 200 && $staffGot === 1 && $requesterGot === 1 && $leaverStored === 0, "$s staff=$staffGot requester=$requesterGot leaver=$leaverStored");

// ===========================================================================
section('Warranty report: complete fields and a stable order (Phase 5D)');
$oddCustomer = $newCustomer("=HYPERLINK(\"http://evil.example\",\"click\"), \"Quoted\"\nSecond line");
$somaliCustomer = $newCustomer('Cabdiraxmaan Xuseen – Muqdisho ✓');
$oddWarranty = $insertWarranty($oddCustomer, $newItem(), $shift(-5), $shift(200));
$somaliWarranty = $insertWarranty($somaliCustomer, $newItem(), $shift(-4), $shift(200));
$pdo->exec("UPDATE products SET category = '+Phones, tablets' WHERE id = " . (int) $productId);
// Two claims on one warranty: the claim-related report has one row per claim.
$twoClaims = $insertWarranty($accounts['customer']['customerId'], $newItem(), $shift(-30), $shift(200));
foreach (['first', 'second'] as $label) {
    $pdo->prepare("INSERT INTO claims (warranty_id, submitted_by, description, status) VALUES (:w, :u, :d, 'submitted')")
        ->execute(['w' => $twoClaims, 'u' => $accounts['customer']['id'], 'd' => 'Phase 5D ' . $label . ' claim']);
}
[$s, $b] = $manager->request('GET', '/reports/warranties?category=active&limit=100');
$oddRow = array_values(array_filter(d($b) ?? [], static fn (array $r): bool => (int) $r['id'] === $oddWarranty))[0] ?? [];
check('Report rows include the purchase date and product category (they were missing from the CSV)', ($oddRow['purchaseDate'] ?? '') === $shift(-5) && ($oddRow['category'] ?? '') === '+Phones, tablets', json_encode(array_intersect_key($oddRow, ['purchaseDate' => 1, 'category' => 1])));
$claimRows = $listAll($manager, 'category=claim-related', 1);
[, $b] = $manager->request('GET', '/reports/warranties?category=claim-related&limit=1');
$claimTotal = (int) ($b['meta']['total'] ?? -1);
$pairs = array_map(static fn (array $r): string => $r['id'] . '-' . $r['claimId'], isset($claimRows['error']) ? [] : $claimRows);
check('Claim-related report pages hold every warranty-claim pair once (one row per page, no repeats or gaps)', count($pairs) === $claimTotal && count(array_unique($pairs)) === $claimTotal && $claimTotal >= 2, count($pairs) . ' rows, ' . count(array_unique($pairs)) . ' distinct, total ' . $claimTotal);
$twoClaimPairs = array_values(array_filter($pairs, static fn (string $p): bool => str_starts_with($p, $twoClaims . '-')));
check('Both claims of one warranty are listed, newest claim first', count($twoClaimPairs) === 2 && (int) explode('-', $twoClaimPairs[0])[1] > (int) explode('-', $twoClaimPairs[1])[1], json_encode($twoClaimPairs));

// ===========================================================================
section('CSV export: every matching row, streamed (Phase 5D)');
[$s] = $anon->download('/reports/warranties/export?category=active');
check('Export needs a session (401)', $s === 401, (string) $s);
[$s] = $staff->download('/reports/warranties/export?category=active');
check('Staff cannot export reports (403)', $s === 403, (string) $s);
[$s] = $customer->download('/reports/warranties/export?category=active');
check('Customers cannot export reports (403)', $s === 403, (string) $s);
[$s] = $manager->download('/reports/warranties/export?category=everything');
check('An unknown report type is refused (422)', $s === 422, (string) $s);
[$s] = $manager->download('/reports/warranties/export?category=active&lang=fr');
check('An unknown language is refused (422)', $s === 422, (string) $s);
[$s] = $manager->download('/reports/warranties/export?category=active&from=2026-05-01&to=2026-01-01');
check('A reversed date range is refused (422)', $s === 422, (string) $s);

$started = microtime(true);
[$s, $body, $headers] = $manager->download('/reports/warranties/export?category=active');
$elapsed = microtime(true) - $started;
$expected = $listAll($manager, 'category=active');
$hasBom = str_starts_with($body, "\u{FEFF}");
$rows = $parseCsv($hasBom ? substr($body, 3) : $body);
$header = array_shift($rows);
check('Manager export answers 200 as a UTF-8 CSV attachment', $s === 200 && ($headers['content-type'] ?? '') === 'text/csv; charset=utf-8' && preg_match('/^attachment; filename="dammaanad-active-warranties_all-dates_\d{8}-\d{6}Z\.csv"$/', $headers['content-disposition'] ?? '') === 1, $s . ' ' . ($headers['content-type'] ?? '') . ' ' . ($headers['content-disposition'] ?? ''));
check('The file starts with a byte-order mark (Excel reads Somali text correctly)', $hasBom);
check('Header row: the documented columns only, no internal fields', $header === ['Warranty', 'Customer', 'SKU', 'Brand', 'Model', 'Category', 'Serial number', 'IMEI', 'Purchase date', 'Coverage start', 'Expires', 'Status'], json_encode($header));
check('Row count equals the X-Export-Row-Count header and the report total', count($rows) === (int) ($headers['x-export-row-count'] ?? -1) && count($rows) === count($expected) && count($rows) > 0, count($rows) . ' rows, header ' . ($headers['x-export-row-count'] ?? '?') . ', list ' . count($expected));
check('Rows are in the report order (newest warranty first), each exactly once', array_column($rows, 0) === array_map(static fn (array $r): string => 'W-' . str_pad((string) $r['id'], 6, '0', STR_PAD_LEFT), $expected) && count(array_unique(array_column($rows, 0))) === count($rows));
check('Lines end with CRLF', str_contains($body, "\"\r\n\"") && !preg_match('/[^\r]\n"W-/', $body));
$oddLine = array_values(array_filter($rows, static fn (array $r): bool => $r[0] === 'W-' . str_pad((string) $oddWarranty, 6, '0', STR_PAD_LEFT)))[0] ?? [];
check('A value that a spreadsheet would run as a formula is stored as text (apostrophe prefix)', ($oddLine[1] ?? '') === "'=HYPERLINK(\"http://evil.example\",\"click\"), \"Quoted\"\nSecond line", json_encode($oddLine[1] ?? null));
check('Commas, quotes and line breaks survive inside a cell', str_contains($body, '"\'=HYPERLINK(""http://evil.example"",""click""), ""Quoted""' . "\n" . 'Second line"'));
check('A category starting with + is also neutralised', ($oddLine[5] ?? '') === "'+Phones, tablets", json_encode($oddLine[5] ?? null));
$somaliLine = array_values(array_filter($rows, static fn (array $r): bool => $r[0] === 'W-' . str_pad((string) $somaliWarranty, 6, '0', STR_PAD_LEFT)))[0] ?? [];
check('Unicode customer names are exported unchanged (UTF-8)', ($somaliLine[1] ?? '') === 'Cabdiraxmaan Xuseen – Muqdisho ✓' && ($somaliLine[8] ?? '') === $shift(-4), json_encode($somaliLine));
check('Purchase date and category are filled in', ($somaliLine[8] ?? '') !== '' && ($somaliLine[5] ?? '') !== '');
check('The export sends the security headers and no caching', ($headers['x-content-type-options'] ?? '') === 'nosniff' && ($headers['cache-control'] ?? '') === 'no-store', json_encode(array_intersect_key($headers, ['x-content-type-options' => 1, 'cache-control' => 1])));
check('The export finished quickly (' . round($elapsed, 2) . ' s)', $elapsed < 30);

[$s, $body, $headers] = $manager->download('/reports/warranties/export?category=active&lang=so');
$soRows = $parseCsv(substr($body, 3));
check('Somali export: Somali headings and status labels, data unchanged', $s === 200 && ($soRows[0][0] ?? '') === 'Dammaanad' && ($soRows[0][11] ?? '') === 'Xaalad' && ($soRows[1][11] ?? '') === 'Shaqaynaya' && count($soRows) === count($rows) + 1, json_encode([$soRows[0][0] ?? null, $soRows[0][11] ?? null, $soRows[1][11] ?? null, count($soRows)]));

[$s, $body, $headers] = $admin->download('/reports/warranties/export?category=claim-related');
$claimCsv = $parseCsv(substr($body, 3));
$claimHeader = array_shift($claimCsv);
$csvPairs = array_map(static fn (array $r): string => ltrim(substr($r[0], 2), '0') . '-' . ltrim(substr($r[12], 4), '0'), $claimCsv);
check('Administrator can export; claim-related files add the claim and its status', $s === 200 && array_slice($claimHeader, 12) === ['Claim', 'Claim status'] && count($claimCsv) === $claimTotal, $s . ' ' . count($claimCsv) . '/' . $claimTotal);
check('Claim-related export rows match the paginated report exactly (same pairs, same order)', $csvPairs === $pairs, json_encode(array_slice($csvPairs, 0, 3)) . ' vs ' . json_encode(array_slice($pairs, 0, 3)));

[$s, $body, $headers] = $manager->download('/reports/warranties/export?category=active&from=1990-01-01&to=1990-12-31');
$empty = $parseCsv(substr($body, 3));
check('No matching rows: a file with the header row only, and a dated file name', $s === 200 && count($empty) === 1 && ($headers['x-export-row-count'] ?? '') === '0' && str_contains($headers['content-disposition'] ?? '', '_1990-01-01_to_1990-12-31_'), $s . ' ' . count($empty));
[$s, $body] = $manager->download('/reports/warranties/export?category=active&from=' . $shift(-5) . '&to=' . $shift(-5));
$one = $parseCsv(substr($body, 3));
check('Date filters are applied as in the report (one warranty started on that day)', $s === 200 && count($one) === 2 && $one[1][0] === 'W-' . str_pad((string) $oddWarranty, 6, '0', STR_PAD_LEFT), count($one) . ' lines');
$exportLog = (string) @file_get_contents($serverLog);
check('No export stopped early', !str_contains($exportLog, 'CSV export stopped'));

// ===========================================================================
section('HTTPS readiness: configuration, cookies and links (Phase 5D)');
/** Signs in with raw curl and returns the Set-Cookie header for the session. */
$sessionCookie = function (array $account, array $headers = []) use ($base): string {
    $curl = curl_init($base . '/auth/session');
    $cookies = [];
    curl_setopt_array($curl, [
        CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30,
        CURLOPT_POSTFIELDS => json_encode(['email' => $account['email'], 'password' => $account['password']]),
        CURLOPT_HTTPHEADER => array_merge(['Accept: application/json', 'Content-Type: application/json'], $headers),
        CURLOPT_HEADERFUNCTION => function ($curl, string $line) use (&$cookies): int {
            if (stripos($line, 'Set-Cookie:') === 0) {
                $cookies[] = trim(substr($line, 11));
            }
            return strlen($line);
        },
    ]);
    curl_exec($curl);
    curl_close($curl);
    return strtolower(implode("\n", $cookies));
};
$plainCookie = $sessionCookie($accounts['manager']);
check('Local http: the session cookie is HttpOnly and SameSite=Strict without Secure (http://localhost keeps working)', str_contains($plainCookie, 'httponly') && str_contains($plainCookie, 'samesite=strict') && !str_contains($plainCookie, 'secure'), $plainCookie === '' ? 'no cookie' : 'flags: ' . preg_replace('/^[^;]*;/', '', $plainCookie));
$spoofed = $sessionCookie($accounts['manager'], ['X-Forwarded-Proto: https']);
check('X-Forwarded-Proto from an untrusted client is ignored', $spoofed !== '' && !str_contains($spoofed, 'secure'));
[$s, $b] = $staff->request('GET', '/health');
check('API answers carry nosniff, no-referrer and DENY framing headers', ($staff->lastHeaders['x-content-type-options'] ?? '') === 'nosniff' && ($staff->lastHeaders['referrer-policy'] ?? '') === 'no-referrer' && ($staff->lastHeaders['x-frame-options'] ?? '') === 'DENY', json_encode(array_intersect_key($staff->lastHeaders, ['x-content-type-options' => 1, 'referrer-policy' => 1, 'x-frame-options' => 1])));

$restartServer(['TRUSTED_PROXIES' => '127.0.0.1']);
$proxied = $sessionCookie($accounts['manager'], ['X-Forwarded-Proto: https']);
check('Behind a trusted proxy that reports https, the cookie is Secure', str_contains($proxied, 'secure'), $proxied === '' ? 'no cookie' : 'no secure flag');
$forwardedFrom = '203.0.113.' . random_int(10, 250);
$curl = curl_init($base . '/auth/session');
curl_setopt_array($curl, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_POSTFIELDS => json_encode(['email' => 'nobody.p5d@integration.example.test', 'password' => 'Wrong-password-5d']), CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-Forwarded-For: 198.51.100.9, ' . $forwardedFrom]]);
curl_exec($curl);
curl_close($curl);
$loggedIp = $pdo->query("SELECT ip_address FROM audit_logs WHERE action = 'auth.login_failed' ORDER BY id DESC LIMIT 1")->fetchColumn();
check('Behind a trusted proxy, rate limits and audits use the client address from X-Forwarded-For', $loggedIp === $forwardedFrom, (string) $loggedIp);
$restartServer(['SESSION_COOKIE_SECURE' => 'always']);
check('SESSION_COOKIE_SECURE=always marks the cookie Secure even on http', str_contains($sessionCookie($accounts['manager']), 'secure'));
$restartServer(['SESSION_COOKIE_SECURE' => 'sometimes']);
[$s, $b] = (new Client($base))->request('GET', '/health');
check('An invalid SESSION_COOKIE_SECURE stops the API (500 CONFIGURATION_ERROR)', $s === 500 && code($b) === 'CONFIGURATION_ERROR', $s . ' ' . code($b));

$restartServer(['APP_ENV' => 'production', 'APP_PUBLIC_URL' => 'http://dammaanad.example.test/lab3', 'CORS_ALLOWED_ORIGINS' => '']);
[$s, $b] = (new Client($base))->request('GET', '/health');
check('Production over an http APP_PUBLIC_URL is refused (500 CONFIGURATION_ERROR, details only in the log)', $s === 500 && code($b) === 'CONFIGURATION_ERROR' && !str_contains(json_encode($b), 'APP_PUBLIC_URL'), $s . ' ' . code($b));
check('The server log names the setting to fix', str_contains((string) @file_get_contents($serverLog), 'Production requires an https APP_PUBLIC_URL'));
$restartServer(['APP_ENV' => 'production', 'APP_PUBLIC_URL' => 'https://dammaanad.example.test/lab3', 'CORS_ALLOWED_ORIGINS' => 'http://dammaanad.example.test']);
[$s, $b] = (new Client($base))->request('GET', '/health');
check('Production refuses plain-http CORS origins', $s === 500 && code($b) === 'CONFIGURATION_ERROR', (string) $s);
$restartServer(['APP_ENV' => 'production', 'APP_PUBLIC_URL' => 'https://dammaanad.example.test/lab3', 'MAIL_TRANSPORT' => 'smtp', 'SMTP_HOST' => '127.0.0.1']);
[$s] = (new Client($base))->request('GET', '/health');
$productionCookie = $sessionCookie($accounts['manager']);
check('Production with an https address runs, and its session cookie is always Secure', $s === 200 && str_contains($productionCookie, 'secure') && str_contains($productionCookie, 'httponly'), $s . ' ' . ($productionCookie === '' ? 'no cookie' : 'cookie flags checked'));
$restartServer(['APP_PUBLIC_URL' => 'https://dammaanad.example.test/lab3']);
$qrClient = new Client($base);
$qrClient->login($requester['email'], $requester['password']);
[$s, $b] = $qrClient->request('POST', '/warranties/' . $somaliWarranty . '/qr-token', []);
$link = (string) (d($b)['qr']['verificationUrl'] ?? '');
check('QR verification links use the configured https APP_PUBLIC_URL, with the code in the fragment', $s === 201 && str_starts_with($link, 'https://dammaanad.example.test/lab3/web/?page=verify#token='), $s . ' ' . preg_replace('/token=.*/', 'token=…', $link));
$restartServer(['APP_PUBLIC_URL' => 'https://dammaanad.example.test/lab3?x=1']);
[$s, $b] = (new Client($base))->request('GET', '/health');
check('An APP_PUBLIC_URL with a query string is refused', $s === 500 && code($b) === 'CONFIGURATION_ERROR', (string) $s);
$restartServer();

// Command-line readiness check (prints names and safe facts, never secrets).
[$code, $out] = runCliTool($php, $root, $db, ['cli/check_config.php'], []);
check('cli/check_config.php reports a ready local configuration (exit 0)', $code === 0 && str_contains($out, 'READY'), $code . ' ' . substr($out, -80));
[$code, $out, $err] = runCliTool($php, $root, $db, ['cli/check_config.php'], ['APP_ENV' => 'production', 'APP_PUBLIC_URL' => 'http://dammaanad.example.test/lab3', 'DB_PASSWORD' => 'P5d-not-printed-secret', 'SMTP_PASSWORD' => 'P5d-smtp-secret']);
check('cli/check_config.php refuses production over http (exit 1) and prints no secrets', $code === 1 && str_contains($out, 'Production requires an https APP_PUBLIC_URL') && !str_contains($out . $err, 'P5d-not-printed-secret') && !str_contains($out . $err, 'P5d-smtp-secret'), $code . ' ' . substr($out, 0, 120));
[$code, $out] = runCliTool($php, $root, $db, ['cli/check_config.php', '--db', '--json'], []);
$report = json_decode($out, true);
check('cli/check_config.php --db finds the Phase 5C tables in the test database', $code === 0 && ($report['databaseConnection'] ?? '') === 'ok' && ($report['ready'] ?? false) === true, $code . ' ' . substr($out, 0, 160));

// ===========================================================================
section('QR verification states (Phase 5D audit)');
$restartServer(['QR_VERIFY_MAX_IP_FAILURES' => '30']);
$qrStates = new Client($base);
$qrStates->login($requester['email'], $requester['password']);
[, $b] = $qrStates->request('POST', '/warranties/' . $oddWarranty . '/qr-token', []);
$firstCode = (string) (d($b)['qr']['opaqueToken'] ?? '');
[, $b] = $qrStates->request('POST', '/warranties/' . $oddWarranty . '/qr-token', []);
$secondCode = (string) (d($b)['qr']['opaqueToken'] ?? '');
[$s, $b] = $anon->request('POST', '/verification/qr', ['opaqueToken' => $firstCode]);
check('A code replaced by a newer one is no longer recognised (404 QR_NOT_FOUND)', $firstCode !== '' && $s === 404 && code($b) === 'QR_NOT_FOUND', $s . ' ' . code($b));
[$s, $b] = $anon->request('POST', '/verification/qr', ['opaqueToken' => strtoupper($secondCode)]);
check('The current code verifies (upper case accepted) and shows status and expiry only', $s === 200 && (d($b)['warrantyStatus'] ?? '') === 'active' && array_keys(d($b)) === ['codeRecognized', 'warrantyStatus', 'expiresOn'], $s . ' ' . json_encode(array_keys(d($b) ?? [])));
$expiredCode = bin2hex(random_bytes(32));
$expiredWarranty = $insertWarranty($accounts['customer']['customerId'], $newItem(), $shift(-400), $shift(-35));
$pdo->prepare('UPDATE warranties SET qr_token_hash = :h WHERE id = :id')->execute(['h' => hash('sha256', $expiredCode), 'id' => $expiredWarranty]);
[$s, $b] = $anon->request('POST', '/verification/qr', ['opaqueToken' => $expiredCode]);
check('An expired warranty verifies as expired with its end date', $s === 200 && (d($b)['warrantyStatus'] ?? '') === 'expired' && (d($b)['expiresOn'] ?? '') === $shift(-35), $s . ' ' . json_encode(d($b)));
$pdo->prepare('UPDATE warranties SET revoked_at = UTC_TIMESTAMP() WHERE id = :id')->execute(['id' => $expiredWarranty]);
[$s, $b] = $anon->request('POST', '/verification/qr', ['opaqueToken' => $expiredCode]);
check('A revoked warranty is not confirmed to the public (404, like an unknown code)', $s === 404 && code($b) === 'QR_NOT_FOUND', $s . ' ' . code($b));
[$s, $b] = $anon->request('POST', '/verification/qr', ['opaqueToken' => 'not-a-code']);
check('A malformed code is refused the same way (404)', $s === 404 && code($b) === 'QR_NOT_FOUND', (string) $s);

foreach (array_slice($p5Logs, $p5dLogStart) as $log) {
    $text = (string) @file_get_contents($log);
    $errors = preg_match_all('/PHP (Fatal|Warning|Notice|Deprecated|Parse)/', $text);
    check('No PHP errors in a Phase 5D server log', $errors === 0, $errors . ' found: ' . substr((string) preg_replace('/\s+/', ' ', $text), 0, 300));
    @unlink($log);
}
$restartServer();
